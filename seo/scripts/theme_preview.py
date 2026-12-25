"""Render a dashboard article through the real theme4 + tchp-content stack.

The dashboard stores articles as Markdown, while WordPress receives HTML.
This module converts only the preview document: it feeds the same post data
to ``theme4/single.php`` in our WordPress harness, so shortcodes, theme CSS,
TOCs, FAQ, passport metadata and figures are rendered by the real theme
instead of a second, hand-written preview layout.
"""
from __future__ import annotations

import html as _html
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
from datetime import datetime
from pathlib import Path
from urllib.parse import unquote, urlparse

HERE = Path(__file__).resolve().parent
if str(HERE) not in sys.path:
    sys.path.insert(0, str(HERE))

from db import get_connection  # noqa: E402
from package_contract import markdown_to_html  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
HARNESS = ROOT / "tests" / "e2e" / "lib" / "wp_harness.php"


class PreviewRenderError(RuntimeError):
    """The theme harness could not produce a usable page."""


def find_php_binary() -> str:
    """Locate PHP CLI without assuming it is on PATH (as in this workspace)."""
    for env_name in ("TCHP_PHP_BIN", "PHP_BIN"):
        env_value = os.environ.get(env_name)
        if env_value and Path(env_value).is_file():
            return str(Path(env_value))
    on_path = shutil.which("php")
    if on_path:
        return on_path
    candidates = [
        Path.home() / "php_portable" / "php.exe",
        Path("C:/Users/nadya/php_portable/php.exe"),
        ROOT / "php" / "php.exe",
        ROOT / "tools" / "php" / "php.exe",
    ]
    for candidate in candidates:
        if candidate.is_file():
            return str(candidate)
    raise PreviewRenderError(
        "PHP CLI не найден. Укажите путь к php.exe в переменной TCHP_PHP_BIN."
    )


def _load_package(topic_id: int) -> dict:
    pkg_path = ROOT / "seo" / "data" / f"package_{topic_id}.json"
    if not pkg_path.exists():
        return {}
    try:
        value = json.loads(pkg_path.read_text(encoding="utf-8", errors="replace"))
    except Exception:
        return {}
    return value if isinstance(value, dict) else {}


def _topic_row(topic_id: int):
    with get_connection() as conn:
        return conn.execute("SELECT * FROM topics WHERE id = ?", (topic_id,)).fetchone()


def _article_text(topic_id: int, fallback: str) -> str:
    """Same source priority as the historical preview: newest saved article file."""
    art_dir = ROOT / "articles"
    if art_dir.exists():
        candidates = sorted(
            [
                p
                for p in art_dir.glob("*.md")
                if p.name.startswith(f"{topic_id}-") or p.name.endswith(f"-{topic_id}.md")
            ],
            key=lambda p: p.stat().st_mtime,
            reverse=True,
        )
        if candidates:
            text = candidates[0].read_text(encoding="utf-8", errors="replace")
            if text.strip():
                return text
    return fallback or ""


def _metadata(topic_row, package: dict) -> dict:
    """Merge delivery package with the newer passport stored in the DB."""
    meta = dict(package or {})
    passport_raw = topic_row["passport_json"] if "passport_json" in topic_row.keys() else None
    if passport_raw:
        try:
            passport = json.loads(passport_raw)
        except Exception:
            passport = {}
        if isinstance(passport, dict):
            for key, value in passport.items():
                if key == "content_html":
                    continue
                if value not in (None, "", [], {}):
                    meta[key] = value
    meta["title"] = topic_row["title"] or meta.get("title") or f"Статья #{topic_row['id']}"
    meta["slug"] = topic_row["slug"] or meta.get("slug") or f"article-{topic_row['id']}"
    return meta


def _strip_frontmatter(md: str) -> str:
    return re.sub(r"^---\s*\n[\s\S]+?\n---\s*\n*", "", md.lstrip("\ufeff").strip())


def _strip_faq_section(md: str) -> str:
    """FAQ lives in post meta and is rendered by single.php; don't duplicate it."""
    lines = md.splitlines()
    out: list[str] = []
    skip = False
    skip_level = 0
    for line in lines:
        h = re.match(r"^(#{1,6})\s+(.*)$", line)
        if h and re.search(r"(?i)\b(?:FAQ|Частые вопросы|Часто задаваемые|Вопросы и ответы)\b", h.group(2)):
            skip = True
            skip_level = len(h.group(1))
            continue
        if skip:
            if h and len(h.group(1)) <= min(skip_level, 2):
                skip = False
            else:
                continue
        out.append(line)
    return "\n".join(out).strip()


def _strip_leading_h1(md: str) -> str:
    lines = md.splitlines()
    for i, line in enumerate(lines):
        if not line.strip():
            continue
        if re.match(r"^#\s+", line):
            del lines[i]
        break
    return "\n".join(lines).strip()


def _inline_markdown(text: str) -> str:
    """Small inline converter that leaves shortcode brackets untouched."""
    protected: list[str] = []

    def stash(value: str) -> str:
        protected.append(value)
        return f"\x00{len(protected) - 1}\x00"

    text = re.sub(r"`([^`]+)`", lambda m: stash(f"<code>{m.group(1)}</code>"), text)
    text = re.sub(
        r"!\[([^\]]*)\]\(([^)\s]+)(?:\s+\"[^\"]*\")?\)",
        lambda m: stash(
            f'<img src="{m.group(2)}" alt="{_html.escape(m.group(1), quote=True)}" loading="lazy" decoding="async" />'
        ),
        text,
    )
    text = re.sub(r"\[([^\]]+)\]\(([^)]+)\)", r'<a href="\2">\1</a>', text)
    text = re.sub(r"\*\*([^*]+)\*\*", r"<strong>\1</strong>", text)
    text = re.sub(r"(?<!\*)\*([^*]+)\*(?!\*)", r"<em>\1</em>", text)
    for idx, value in enumerate(protected):
        text = text.replace(f"\x00{idx}\x00", value)
    return text


def _is_html_content(md: str) -> bool:
    """Module-rich WP articles are already HTML and must not pass through MD."""
    if re.search(r"(?m)^#{1,6}\s+", md) or re.search(r"(?m)^\|\s*[^|]+\|", md):
        return False
    return bool(
        re.search(
            r"<(?:p|figure|div|section|article|h[1-6]|table|ul|ol|details|blockquote)\b",
            md,
            re.I,
        )
    )


def _convert_mixed_markdown(md: str) -> str:
    """Convert Markdown while preserving raw HTML blocks and tchp shortcodes."""
    lines = md.replace("\r\n", "\n").replace("\r", "\n").split("\n")
    shortcode_names = {name.lower() for name in re.findall(r"\[/(tchp_[a-z0-9_]+)\]", md, re.I)}
    blocks: list[str] = []
    para: list[str] = []

    def flush_para() -> None:
        if para:
            text = " ".join(x.strip() for x in para).strip()
            if text:
                blocks.append(f"<p>{_inline_markdown(text)}</p>")
            para.clear()

    def collect_html(start_idx: int, tag: str) -> tuple[str, int]:
        depth = 0
        part: list[str] = []
        i = start_idx
        close_re = re.compile(rf"</{re.escape(tag)}\s*>", re.I)
        open_re = re.compile(rf"<{re.escape(tag)}\b", re.I)
        while i < len(lines):
            line = lines[i]
            part.append(line)
            depth += len(open_re.findall(line)) - len(close_re.findall(line))
            i += 1
            if depth <= 0:
                break
        return "\n".join(part), i

    i = 0
    while i < len(lines):
        raw = lines[i]
        stripped = raw.strip()
        if not stripped:
            flush_para()
            i += 1
            continue

        if stripped.startswith("<!--"):
            flush_para()
            part: list[str] = []
            while i < len(lines):
                part.append(lines[i])
                if "-->" in lines[i]:
                    i += 1
                    break
                i += 1
            blocks.append("\n".join(part))
            continue

        if stripped.startswith("<"):
            tag_match = re.match(r"<([a-zA-Z][a-zA-Z0-9]*)\b", stripped)
            if tag_match and tag_match.group(1).lower() not in ("a", "strong", "em", "code", "span", "br", "img"):
                tag = tag_match.group(1).lower()
                if not re.search(rf"</{re.escape(tag)}\s*>", stripped, re.I) and not stripped.endswith("/>"):
                    flush_para()
                    block, i = collect_html(i, tag)
                    blocks.append(block)
                    continue
                if re.search(rf"</{re.escape(tag)}\s*>", stripped, re.I):
                    flush_para()
                    blocks.append(stripped)
                    i += 1
                    continue

        sc_match = re.match(r"\[(tchp_[a-z0-9_]+)(?=[\s\]/])", stripped, re.I)
        if sc_match:
            flush_para()
            name = sc_match.group(1).lower()
            part = [raw]
            if name in shortcode_names and not re.search(
                rf"\[/{re.escape(name)}\]", stripped, re.I
            ):
                depth = len(re.findall(rf"\[{re.escape(name)}(?=[\s\]])", stripped, re.I)) - len(
                    re.findall(rf"\[/{re.escape(name)}\]", stripped, re.I)
                )
                i += 1
                while i < len(lines) and depth > 0:
                    part.append(lines[i])
                    depth += len(re.findall(rf"\[{re.escape(name)}(?=[\s\]])", lines[i], re.I))
                    depth -= len(re.findall(rf"\[/{re.escape(name)}\]", lines[i], re.I))
                    i += 1
            else:
                i += 1
            blocks.append("\n".join(part).strip())
            continue

        heading = re.match(r"^(#{1,6})\s+(.+)$", stripped)
        if heading:
            flush_para()
            level = len(heading.group(1))
            blocks.append(f"<h{level}>{_inline_markdown(heading.group(2).strip())}</h{level}>")
            i += 1
            continue

        if re.match(r"^([-*_])\1{2,}\s*$", stripped):
            flush_para()
            blocks.append("<hr />")
            i += 1
            continue

        if stripped.startswith("|") and stripped.endswith("|"):
            flush_para()
            table_lines: list[str] = []
            while i < len(lines):
                row = lines[i].strip()
                if not (row.startswith("|") and row.endswith("|")):
                    break
                table_lines.append(row)
                i += 1
            if len(table_lines) >= 2:
                headers = [c.strip() for c in table_lines[0].split("|")[1:-1]]
                sep = [c.strip() for c in table_lines[1].split("|")[1:-1]]
                has_sep = len(sep) == len(headers) and all(re.match(r"^:?-+:?$", c) for c in sep)
                body_rows = table_lines[2:] if has_sep else table_lines[1:]
                out = ['<div class="table-responsive"><table class="article-table">']
                if headers:
                    out.append("<thead><tr>" + "".join(f"<th>{_inline_markdown(h)}</th>" for h in headers) + "</tr></thead>")
                out.append("<tbody>")
                for row in body_rows:
                    cells = [c.strip() for c in row.split("|")[1:-1]]
                    out.append("<tr>" + "".join(f"<td>{_inline_markdown(c)}</td>" for c in cells) + "</tr>")
                out.append("</tbody></table></div>")
                blocks.append("\n".join(out))
            else:
                blocks.append(f"<p>{_inline_markdown(' '.join(table_lines))}</p>")
            continue

        list_match = re.match(r"^([-*]|\d+\.)\s+(.+)$", stripped)
        if list_match:
            flush_para()
            ordered = list_match.group(1) not in ("-", "*")
            items: list[str] = []
            while i < len(lines):
                line = lines[i]
                m = re.match(r"^([-*]|\d+\.)\s+(.+)$", line.strip())
                if m and (m.group(1) not in ("-", "*")) == ordered:
                    items.append(m.group(2).strip())
                    i += 1
                elif line.startswith((" ", "\t")) and items and line.strip():
                    items[-1] += " " + line.strip()
                    i += 1
                else:
                    break
            tag = "ol" if ordered else "ul"
            blocks.append(f"<{tag}>" + "".join(f"<li>{_inline_markdown(x)}</li>" for x in items) + f"</{tag}>")
            continue

        para.append(raw)
        i += 1

    flush_para()
    return "\n\n".join(blocks)


def article_to_html(md: str) -> str:
    """Prepare dashboard Markdown for WordPress' the_content pipeline."""
    md = _strip_frontmatter(md or "")
    if not md.strip():
        return ""
    if _is_html_content(md):
        return md
    md = _strip_faq_section(_strip_leading_h1(md)).strip()
    if not md:
        return ""
    if re.search(r"<figure\b|\[/?tchp_", md, re.I):
        return _convert_mixed_markdown(md)
    return markdown_to_html(md)


def _url_exists(url: str, root: Path = ROOT) -> bool:
    parsed = urlparse(url)
    if parsed.scheme in ("http", "https"):
        return True
    if parsed.scheme or not parsed.path:
        return False
    rel = unquote(parsed.path).lstrip("/")
    candidates = [root / rel, root / "theme4" / rel, root / "public" / rel]
    return any(candidate.is_file() for candidate in candidates)


def _media_stem(url: str) -> str:
    return Path(unquote(urlparse(url).path)).stem.lower()


def _collect_media(raw_media) -> dict:
    """Normalize both media_json dialects in the DB into one shape."""
    result = {"hero": None, "items": []}
    if isinstance(raw_media, str):
        try:
            raw_media = json.loads(raw_media)
        except Exception:
            raw_media = None

    def add_item(url, *, role, alt="", caption="", width=None, height=None, kind="image"):
        if not isinstance(url, str) or not url.strip():
            return
        url = url.strip()
        if not _url_exists(url):
            return
        item = {
            "url": url,
            "role": role or "image",
            "alt": alt or "",
            "caption": caption or "",
            "width": width,
            "height": height,
            "kind": kind,
        }
        if item["role"] == "hero":
            if result["hero"] is None:
                result["hero"] = item
        else:
            result["items"].append(item)

    if isinstance(raw_media, dict):
        hero = raw_media.get("hero_image")
        if isinstance(hero, dict):
            add_item(
                hero.get("url"),
                role="hero",
                alt=hero.get("alt", ""),
                width=hero.get("width"),
                height=hero.get("height"),
                kind="hero",
            )
        illustrations = raw_media.get("illustrations") or raw_media.get("images") or []
        if isinstance(illustrations, list):
            for item in illustrations:
                if not isinstance(item, dict):
                    continue
                add_item(
                    item.get("content_or_url") or item.get("url") or item.get("file_url"),
                    role=item.get("role") or "illustration",
                    alt=item.get("alt", ""),
                    caption=item.get("caption", ""),
                    width=item.get("width"),
                    height=item.get("height"),
                    kind="illustration",
                )
    elif isinstance(raw_media, list):
        for item in raw_media:
            if not isinstance(item, dict):
                continue
            add_item(
                item.get("file_url") or item.get("url"),
                role=item.get("role") or "image",
                alt=item.get("alt", ""),
                caption=item.get("caption", ""),
                width=item.get("width"),
                height=item.get("height"),
                kind="image",
            )
    return result


def _rewrite_media_srcs(content: str, media_items: list[dict]) -> str:
    by_stem: dict[str, str] = {}
    for item in media_items:
        by_stem.setdefault(_media_stem(item["url"]), item["url"])
    if not by_stem:
        return content

    def replace(match: re.Match) -> str:
        src = _html.unescape(match.group(3))
        target = by_stem.get(_media_stem(src))
        if not target:
            return match.group(0)
        quote = match.group(2)
        return f"{match.group(1)}{quote}{_html.escape(target, quote=True)}{quote}"

    return re.sub(
        r"(<img\b[^>]*?\bsrc\s*=\s*)([\"'])(.*?)\2",
        replace,
        content,
        flags=re.I | re.S,
    )


def _figure_html(item: dict) -> str:
    url = _html.escape(item["url"], quote=True)
    caption = item.get("caption") or ""
    alt = item.get("alt") or caption or "Иллюстрация к статье"
    alt = re.sub(r"<[^>]+>", "", alt).strip()
    attrs = [f'src="{url}"', f'alt="{_html.escape(alt, quote=True)}"', 'loading="lazy"', 'decoding="async"']
    if item.get("width"):
        attrs.append(f'width="{int(item["width"])}"')
    if item.get("height"):
        attrs.append(f'height="{int(item["height"])}"')
    cap = (
        f"<figcaption>{_html.escape(re.sub(r'<[^>]+>', '', caption))}</figcaption>"
        if caption
        else ""
    )
    return (
        '<figure class="article-figure article-figure--full">'
        f'<img {" ".join(attrs)} />{cap}</figure>'
    )


def _insert_before_sources(content: str, block: str) -> str:
    if not block.strip():
        return content
    pattern = re.compile(
        r"(?is)(<h2\b[^>]*>(?:(?!</h2>).)*?(?:Источники|Источник и норматив)[\s\S]*?</h2>)"
    )
    match = None
    for match in pattern.finditer(content):
        pass
    if match is not None:
        return content[: match.start()] + block + "\n\n" + content[match.start():]
    return content.rstrip() + "\n\n" + block


def _prepare_media(content_html: str, media: dict) -> tuple[str, str]:
    """Use existing media_json files in the content and as featured image."""
    hero = media.get("hero")
    items = list(media.get("items") or [])
    all_items = ([hero] if hero else []) + items
    content_html = _rewrite_media_srcs(content_html, all_items)

    missing: list[dict] = []
    for item in items:
        if item["url"] in content_html or _media_stem(item["url"]) in {
            _media_stem(x) for x in re.findall(r'<img\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)', content_html, re.I)
        }:
            continue
        missing.append(item)
    if missing:
        content_html = _insert_before_sources(
            content_html, "\n\n".join(_figure_html(item) for item in missing)
        )

    thumbnail = ""
    if hero and hero["url"] not in content_html and _media_stem(hero["url"]) not in {
        _media_stem(x) for x in re.findall(r'<img\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)', content_html, re.I)
    }:
        thumbnail = hero["url"]
    return content_html, thumbnail


CATEGORY_NAMES = {
    "start-i-baza": "Старт и база",
    "materialy": "Материалы и сплавы",
    "oborudovanie": "Оборудование",
    "paiка": "Пайка",
    "remont": "Ремонт",
    "instrumenty": "Инструменты",
    "technologii": "Технологии",
    "bezopasnost": "Безопасность",
}


def _category_name(slug: str, topic_row, meta: dict) -> str:
    if slug in CATEGORY_NAMES:
        return CATEGORY_NAMES[slug]
    if slug:
        return slug.replace("-", " ").replace("_", " ").strip().capitalize()
    cluster = (topic_row["cluster"] if "cluster" in topic_row.keys() else "") or ""
    return str(cluster).split(" / ")[0] or "Статья"


def _slug(value: str) -> str:
    digest = hashlib.md5(str(value).encode("utf-8")).hexdigest()[:10]
    return f"tag-{digest}"


def _post_date(topic_row) -> str:
    raw = ""
    for key in ("updated_at", "created_at"):
        if key in topic_row.keys() and topic_row[key]:
            raw = str(topic_row[key])
            break
    m = re.match(r"(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})", raw)
    if m:
        return f"{m.group(1)} {m.group(2)}"
    return datetime.now().strftime("%Y-%m-%d %H:%M:%S")


def _build_spec(topic_row, content_html: str, thumbnail: str, media: dict) -> dict:
    topic_id = int(topic_row["id"])
    package = _load_package(topic_id)
    meta = _metadata(topic_row, package)
    title = str(meta.get("title") or topic_row["title"] or f"Статья #{topic_id}")
    slug = str(meta.get("slug") or topic_row["slug"] or f"article-{topic_id}")
    temp = meta.get("temp_data") if isinstance(meta.get("temp_data"), dict) else {}
    temp_kind = temp.get("kind") or meta.get("temp_kind") or "station_setpoint"
    temp_range = temp.get("range") or meta.get("temp_range") or ""
    temp_peak = temp.get("peak") or meta.get("temp_peak") or ""
    tools = [t for t in (meta.get("tools") or []) if isinstance(t, dict) and t.get("name")]
    faq = [f for f in (meta.get("faq") or []) if isinstance(f, dict) and f.get("q") and f.get("a")]
    sources = [s for s in (meta.get("sources") or []) if isinstance(s, dict) and (s.get("title") or s.get("url"))]
    tags = [str(t).strip() for t in (meta.get("tags") or []) if str(t).strip()]
    category_slug = str(meta.get("category_slug") or "article").strip()
    category_name = _category_name(category_slug, topic_row, meta)
    post_date = _post_date(topic_row)
    raw_media = topic_row["media_json"] if "media_json" in topic_row.keys() else None
    post_meta = {
        "tchp_content_id": str(meta.get("content_id") or f"tchp-{topic_id}-{slug}"),
        "tchp_schema_version": str(meta.get("schema_version") or "1.1"),
        "tchp_reading_time": meta.get("reading_time") or 1,
        "tchp_difficulty": str(meta.get("difficulty") or "Практик"),
        "tchp_solder_alloy": str(meta.get("solder_alloy") or ""),
        "tchp_temp_kind": temp_kind,
        "tchp_temp_range": temp_range,
        "tchp_temp_peak": temp_peak,
        "tchp_standard": str(meta.get("standard") or ""),
        "tchp_standard_class": str(meta.get("standard_class") or ""),
        "tchp_standard_description": str(meta.get("standard_description") or ""),
        "tchp_tools": tools,
        "tchp_tools_needed": tools,
        "tchp_faq_items": faq,
        "tchp_sources": sources,
        "tchp_tool_step": str(meta.get("tool_step") or ""),
        "tchp_media_json": raw_media or "",
    }
    post = {
        "ID": topic_id,
        "post_title": title,
        "post_content": content_html,
        "post_excerpt": str(meta.get("excerpt") or "").strip(),
        "post_name": slug,
        "post_status": "publish",
        "post_type": "post",
        "post_author": 42,
        "post_date": post_date,
        "post_date_gmt": post_date,
        "comment_status": "closed",
        "thumbnail_url": thumbnail,
        "meta": post_meta,
        "categories": [
            {
                "term_id": 101,
                "name": category_name,
                "slug": category_slug,
                "description": "",
            }
        ],
        "tags": [
            {
                "term_id": 201 + i,
                "name": name,
                "slug": _slug(name),
            }
            for i, name in enumerate(tags)
        ],
    }
    return {
        "theme_dir": "theme4",
        "theme_uri": "/theme4",
        "home_url": "/",
        "load_plugin": True,
        "action": "render_template",
        "template": "single.php",
        "posts": [post],
        "request": {
            "uri": f"/{slug}/",
            "is_single": True,
            "is_singular": True,
            "queried_object_id": topic_id,
        },
    }


def render_theme_preview(topic_id: int) -> tuple[str, dict]:
    """Return (html, diagnostics) for a topic rendered by the real theme."""
    row = _topic_row(topic_id)
    if row is None:
        raise PreviewRenderError(f"Статья #{topic_id} не найдена")
    md_text = _article_text(topic_id, row["content_markdown"] if "content_markdown" in row.keys() else "")
    if not md_text.strip():
        raise PreviewRenderError(f"Статья #{topic_id} пуста")
    package = _load_package(topic_id)
    meta = _metadata(row, package)
    media = _collect_media(row["media_json"] if "media_json" in row.keys() else None)
    content_html = article_to_html(md_text)
    content_html, thumbnail = _prepare_media(content_html, media)
    spec = _build_spec(row, content_html, thumbnail, media)
    php = find_php_binary()
    if not HARNESS.is_file():
        raise PreviewRenderError(f"Не найден рендерер WordPress: {HARNESS}")
    try:
        done = subprocess.run(
            [php, str(HARNESS)],
            input=json.dumps(spec, ensure_ascii=False).encode("utf-8"),
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            cwd=str(ROOT),
            timeout=90,
        )
    except subprocess.TimeoutExpired as exc:
        raise PreviewRenderError("Рендерер темы не ответил за 90 секунд") from exc
    stdout = done.stdout.decode("utf-8", errors="replace").strip()
    stderr = done.stderr.decode("utf-8", errors="replace").strip()
    if done.returncode != 0:
        raise PreviewRenderError(
            f"PHP рендерер завершился с кодом {done.returncode}: {(stderr or stdout)[-800:]}"
        )
    try:
        result = json.loads(stdout)
    except Exception as exc:
        raise PreviewRenderError(
            f"Некорректный ответ PHP рендерера: {stdout[-500:] or stderr[-500:]}"
        ) from exc
    errors = result.get("diagnostics", {}).get("errors") or []
    if result.get("status_code") != 200 or not result.get("body"):
        raise PreviewRenderError(
            "Тема не отдала страницу"
            + (f": {errors[:3]}" if errors else f" (HTTP {result.get('status_code')})")
        )
    return str(result["body"]), {
        "topic_id": topic_id,
        "title": meta.get("title") or row["title"],
        "warnings": errors,
        "thumbnail": thumbnail,
        "media_items": len(media.get("items") or []) + (1 if media.get("hero") else 0),
    }


if __name__ == "__main__":
    import argparse

    parser = argparse.ArgumentParser(description="Render a topic with the real theme4 stack")
    parser.add_argument("topic_id", type=int)
    parser.add_argument("--out", type=Path)
    args = parser.parse_args()
    page, info = render_theme_preview(args.topic_id)
    if args.out:
        args.out.write_text(page, encoding="utf-8")
    print(json.dumps(info, ensure_ascii=False, indent=2))
