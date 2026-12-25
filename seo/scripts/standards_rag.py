"""Локальный RAG-проверяльщик стандартов и нормативов (NODE-2) для проекта «Точка Плавления».

Читает `seo/data/standards/standards_registry.json`, сверяет упомянутые в тексте
стандарты, сплавы и классы флюсов, указывает точную версию стандарта и сообщает,
если в тексте встретился стандарт/норматив, отсутствующий в локальной базе.
"""
from __future__ import annotations

import json
import re
import urllib.request
from html.parser import HTMLParser
from pathlib import Path
from typing import Any

REGISTRY_PATH = Path(__file__).resolve().parents[1] / "data" / "standards" / "standards_registry.json"
DOCS_DIR = Path(__file__).resolve().parents[1] / "data" / "standards" / "docs"
DOCS_TXT_DIR = Path(__file__).resolve().parents[1] / "data" / "standards" / "docs_txt"


class _HTMLTextExtractor(HTMLParser):
    def __init__(self) -> None:
        super().__init__()
        self._skip = False
        self._parts: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        if tag.lower() in ("script", "style", "noscript"):
            self._skip = True

    def handle_endtag(self, tag: str) -> None:
        if tag.lower() in ("script", "style", "noscript"):
            self._skip = False
        elif tag.lower() in ("p", "div", "li", "tr", "h1", "h2", "h3", "h4", "br"):
            self._parts.append("\n")

    def handle_data(self, data: str) -> None:
        if not self._skip and data.strip():
            self._parts.append(data.strip() + " ")

    def get_text(self) -> str:
        raw = "".join(self._parts)
        return re.sub(r"\n{3,}", "\n\n", re.sub(r"[ \t]+", " ", raw)).strip()


def _extract_pdf_text(pdf_path: Path) -> str:
    try:
        import PyPDF2
        reader = PyPDF2.PdfReader(str(pdf_path))
        pages = []
        for i, page in enumerate(reader.pages, start=1):
            txt = (page.extract_text() or "").strip()
            if txt:
                pages.append(f"## Page {i}\n{txt}")
        return "\n\n".join(pages).strip()
    except Exception as ex:
        return f"<!-- PDF extract error: {ex} -->"


def sync_docs_to_text() -> list[str]:
    """Конвертирует PDF/HTML из `docs/` в текстовые `.md` файлы в `docs_txt/`."""
    if not DOCS_DIR.exists():
        return []
    DOCS_TXT_DIR.mkdir(parents=True, exist_ok=True)
    converted: list[str] = []
    for src in sorted(DOCS_DIR.iterdir()):
        if not src.is_file():
            continue
        ext = src.suffix.lower()
        if ext not in (".pdf", ".html", ".htm", ".txt", ".md"):
            continue
        out_md = DOCS_TXT_DIR / f"{src.stem}.md"
        if out_md.exists() and out_md.stat().st_mtime >= src.stat().st_mtime and out_md.stat().st_size > 100:
            continue
        text = ""
        if ext == ".pdf":
            text = _extract_pdf_text(src)
        elif ext in (".html", ".htm"):
            parser = _HTMLTextExtractor()
            parser.feed(src.read_text(encoding="utf-8", errors="replace"))
            text = parser.get_text()
        else:
            text = src.read_text(encoding="utf-8", errors="replace").strip()
        if text:
            out_md.write_text(f"# {src.name}\n\n{text}\n", encoding="utf-8")
            converted.append(out_md.name)
    return converted


def ingest_standard_document(std_id: str, source_url: str = "", raw_text: str = "") -> str | None:
    """Скачивает PDF/HTML по URL в `docs/` или сохраняет raw_text и переводит в `docs_txt/<std_id>.md`."""
    DOCS_DIR.mkdir(parents=True, exist_ok=True)
    DOCS_TXT_DIR.mkdir(parents=True, exist_ok=True)
    safe_id = re.sub(r"[^A-Za-z0-9\-_]+", "_", (std_id or "standard").strip())
    if source_url and source_url.strip().startswith(("http://", "https://")):
        url = source_url.strip()
        req = urllib.request.Request(url, headers={"User-Agent": "TochkaPlavleniya-OTK/1.0"})
        with urllib.request.urlopen(req, timeout=20) as resp:
            raw_bytes = resp.read()
        ct = (resp.headers.get("Content-Type") or "").lower()
        ext = ".pdf" if (".pdf" in url.lower() or "pdf" in ct) else (".html" if "html" in ct else ".txt")
        doc_path = DOCS_DIR / f"{safe_id}{ext}"
        doc_path.write_bytes(raw_bytes)
        sync_docs_to_text()
        out_md = DOCS_TXT_DIR / f"{safe_id}.md"
        return str(out_md) if out_md.exists() else None
    if raw_text and raw_text.strip():
        out_md = DOCS_TXT_DIR / f"{safe_id}.md"
        out_md.write_text(f"# {std_id}\n\n{raw_text.strip()}\n", encoding="utf-8")
        return str(out_md)
    return None


def search_standards_docs_txt(text: str, max_snippets: int = 4) -> list[dict[str, str]]:
    """Ищет подтверждающие выдержки из текстовых первоисточников в `docs_txt/*.md`."""
    sync_docs_to_text()
    if not DOCS_TXT_DIR.exists():
        return []
    low = (text or "").lower()
    terms: list[str] = []
    for kw in ("0,05", "0.05", "0,1", "0.1", "colophony", "rosin", "asthma", "indg249", "indg 249", "19113", "21931", "610", "j-std-004", "канифоль", "астм", "пос-61"):
        if kw in low:
            terms.append(kw.replace(",", "."))
    if not terms:
        terms = ["rosin", "colophony", "solder"]

    results: list[dict[str, str]] = []
    for md_file in sorted(DOCS_TXT_DIR.glob("*.md")):
        content = md_file.read_text(encoding="utf-8", errors="replace")
        content_low = content.lower()
        best_pos = -1
        best_term = ""
        for t in terms:
            pos = content_low.find(t)
            if pos >= 0:
                best_pos = pos
                best_term = t
                break
        if best_pos >= 0:
            start = max(0, best_pos - 90)
            end = min(len(content), best_pos + 220)
            snip = re.sub(r"\s+", " ", content[start:end]).strip()
            results.append({"file": md_file.name, "term": best_term, "snippet": snip})
            if len(results) >= max_snippets:
                break
    return results


def load_standards_registry() -> dict[str, Any]:
    if not REGISTRY_PATH.exists():
        return {"standards": [], "alloys": {}}
    try:
        return json.loads(REGISTRY_PATH.read_text(encoding="utf-8"))
    except Exception:
        return {"standards": [], "alloys": {}}


def verify_text_against_standards(text: str) -> dict[str, Any]:
    registry = load_standards_registry()
    standards = registry.get("standards") or []
    alloys = registry.get("alloys") or {}

    matched: list[dict[str, str]] = []
    seen_ids: set[str] = set()

    for std in standards:
        aliases = std.get("aliases") or []
        for alias in aliases:
            if alias.lower() in text.lower():
                sid = std["id"]
                if sid not in seen_ids:
                    seen_ids.add(sid)
                    matched.append({
                        "id": sid,
                        "title": std.get("title", ""),
                        "version": std.get("version", "версия не указана"),
                    })
                break

    # Поиск упомятых в тексте ГОСТ / IPC / МЭК / IEC / ISO / ASTM / HSE / ГН / СанПиН, которых нет в базе
    raw_refs = set()
    ref_pattern = (
        r"(?:ГОСТ\s*(?:Р\s*)?(?:МЭК\s*)?\d[\d\.\-]*|"
        r"IPC[\s\-](?:J[\-\s]STD|A|WHMA|TM|2221)[\-\s]*\d[\dA-Z\.\-]*|"
        r"(?:МЭК|IEC|ISO|ASTM)\s+\d[\d\.\-]*|"
        r"HSE\s+[A-Z]+\s*\d+|"
        r"ГН\s*\d[\d\.\-]*|"
        r"СанПиН\s*\d[\d\.\-]*)"
    )
    for m in re.finditer(ref_pattern, text, flags=re.IGNORECASE):
        raw_refs.add(re.sub(r"\s+", " ", m.group(0)).strip().rstrip("."))

    all_known_aliases = {a.lower() for s in standards for a in (s.get("aliases") or [])}
    missing: list[str] = []
    for ref in sorted(raw_refs):
        ref_low = ref.lower()
        if not any(ka in ref_low or ref_low in ka for ka in all_known_aliases):
            missing.append(ref)

    issues: list[str] = []
    # Проверка устаревших / некорректных обозначений
    if re.search(r"\bкласс(?:а|у|ом|е)?\s+RO\b", text):
        issues.append("Упомянут неполный класс флюса «RO» — по IPC J-STD-004 укажите активность (ROL0, ROL1, ROM0, ROM1 и т.д.).")
    if re.search(r"ПДК[^.\n]{0,40}ГОСТ\s*12\.1\.005", text, flags=re.IGNORECASE):
        issues.append("ПДК привязана к ГОСТ 12.1.005-88 — сам ГОСТ задаёт общие требования, конкретные ПДК нужно проверять по ГН или NIOSH/OSHA.")

    # Проверка упомянутых сплавов
    matched_alloys: list[str] = []
    for alloy_name, info in alloys.items():
        if alloy_name.lower() in text.lower():
            matched_alloys.append(f"{alloy_name} ({info.get('melting_c')} °C, жало {info.get('iron_tip_c')} °C · {info.get('standard')})")

    status = "ok"
    if issues or missing:
        status = "fix" if issues else "missing"

    parts = []
    if matched:
        parts.append("Подтверждено по базе: " + "; ".join(f"{m['id']} [{m['version']}]" for m in matched))
    if matched_alloys:
        parts.append("Сплавы: " + "; ".join(matched_alloys))
    if missing:
        parts.append("Не найдено в seo/data/standards/ (нужно добавить): " + ", ".join(missing))
    if issues:
        parts.append("Замечания: " + " ".join(issues))

    evidence_snippets = search_standards_docs_txt(text)

    return {
        "status": status,
        "matched": matched,
        "matched_alloys": matched_alloys,
        "missing": missing,
        "issues": issues,
        "evidence_snippets": evidence_snippets,
        "summary": "\n".join(parts) if parts else "В тексте не найдено ссылок на стандарты из seo/data/standards/.",
    }


def add_standard_to_registry(
    code: str,
    title: str = "",
    version: str = "",
    scope: str = "",
) -> dict[str, Any]:
    """Добавляет или обновляет стандарт в `seo/data/standards/standards_registry.json`."""
    from datetime import date

    clean_code = re.sub(r"\s+", " ", (code or "").strip())
    if not clean_code:
        raise ValueError("Код стандарта не может быть пустым")

    std_id = re.sub(
        r"[^A-Za-z0-9\-]+",
        "-",
        clean_code.upper().replace("ГОСТ", "GOST").replace("МЭК", "IEC").replace("САНПИН", "SANPIN"),
    ).strip("-")
    aliases = [clean_code]
    if "-" in clean_code:
        aliases.append(clean_code.replace("-", " "))
    num_part = re.search(r"\d[\d\.\-]{2,}", clean_code)
    if num_part and num_part.group(0) not in aliases:
        aliases.append(num_part.group(0))

    registry = load_standards_registry()
    standards = registry.setdefault("standards", [])
    existing = next(
        (s for s in standards if s.get("id") == std_id or any(a.lower() == clean_code.lower() for a in (s.get("aliases") or []))),
        None,
    )
    entry = {
        "id": std_id,
        "aliases": list(dict.fromkeys(aliases)),
        "title": (title or f"Нормативный документ {clean_code}").strip(),
        "version": (version or "добавлен через ОТК").strip(),
        "scope": (scope or "пайка и электроника").strip(),
    }
    if existing:
        existing["aliases"] = list(dict.fromkeys((existing.get("aliases") or []) + entry["aliases"]))
        if title:
            existing["title"] = entry["title"]
        if version:
            existing["version"] = entry["version"]
        if scope:
            existing["scope"] = entry["scope"]
        saved = existing
    else:
        standards.append(entry)
        saved = entry

    registry["updated_at"] = date.today().isoformat()
    REGISTRY_PATH.parent.mkdir(parents=True, exist_ok=True)
    REGISTRY_PATH.write_text(json.dumps(registry, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return saved


def auto_fetch_and_register_missing_standards(
    missing_codes: list[str],
    gateway_url: str = "http://192.168.31.48:8000",
    max_items: int = 3,
) -> list[dict[str, Any]]:
    """Автоматически подгружает отсутствующие стандарты через локальный шлюз NODE-3 (:8000)
    и сохраняет их в `standards_registry.json` + `docs_txt/<ID>.md`.
    """
    if not missing_codes:
        return []
    added: list[dict[str, Any]] = []
    for raw_code in missing_codes[:max_items]:
        code = re.sub(r"\s+", " ", (raw_code or "").strip())
        if not code:
            continue
        prompt = (
            f"Дай краткую официальную справку по нормативному документу: {code}.\n"
            "Формат ответа строго 3 строки:\n"
            "Название: <полное официальное название>\n"
            "Статус: <год и статус действия>\n"
            "Область: <область применения, 5-10 слов>\n"
            "Если не знаешь точного названия, ответь одним словом: НЕИЗВЕСТНО."
        )
        num_match = re.search(r"\d[\d\.\-]{2,}", code)
        num_token = num_match.group(0).lower() if num_match else code.lower()

        def _query_endpoint(url: str, model_id: str) -> str:
            body = {
                "model": model_id,
                "messages": [
                    {"role": "system", "content": "Ты — справочник ГОСТ и IPC. Отвечай строго по делу, без выдумок."},
                    {"role": "user", "content": prompt},
                ],
                "temperature": 0.1,
                "max_tokens": 300,
                "stateless": True,
                "session_id": "standards_autofetch",
                "enable_thinking": False,
            }
            req = urllib.request.Request(
                url,
                data=json.dumps(body, ensure_ascii=False).encode("utf-8"),
                headers={"Content-Type": "application/json"},
            )
            with urllib.request.urlopen(req, timeout=25) as resp:
                data = json.loads(resp.read().decode("utf-8"))
            txt = (data.get("choices") or [{}])[0].get("message", {}).get("content", "")
            txt = re.sub(r"<think>.*?</think>", "", txt, flags=re.DOTALL)
            txt = re.sub(r"<think>.*$", "", txt, flags=re.DOTALL)
            return re.sub(r"\[SKILL:[^\]]+\]", "", txt).strip()

        omni_base = (os.getenv("OMNIROUTE_URL") or "http://127.0.0.1:20128").strip().rstrip("/")
        txt = ""
        for ep_url, m_id in [
            (f"{gateway_url.rstrip('/')}/v1/chat/completions", "lfm2.5-8b-a1b-q4_0"),
            (f"{omni_base}/v1/chat/completions", "gemini/gemini-4-argon"),
        ]:
            try:
                cand = _query_endpoint(ep_url, m_id)
                if cand and "НЕИЗВЕСТНО" not in cand.upper() and len(cand) >= 20 and num_token in cand.lower():
                    txt = cand
                    break
            except Exception:
                continue

        if not txt:
            continue

        try:
            title_m = re.search(r"Название:\s*(.+)", txt)
            status_m = re.search(r"Статус:\s*(.+)", txt)
            scope_m = re.search(r"Область:\s*(.+)", txt)

            std_title = (title_m.group(1).strip() if title_m else f"Нормативный документ {code}")[:180]
            std_ver = (status_m.group(1).strip() if status_m else "авто-подгрузка (требует сверки)")[:140]
            std_scope = (scope_m.group(1).strip() if scope_m else "пайка, охрана труда и электроника")[:160]

            saved = add_standard_to_registry(
                code=code,
                title=std_title,
                version=f"{std_ver} [auto]",
                scope=std_scope,
            )
            ingest_standard_document(saved["id"], raw_text=f"{code}\n\n{txt}")
            added.append(saved)
        except Exception:
            continue
    return added
