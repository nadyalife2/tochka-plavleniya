"""
Tier 1 — Category-Partition Feature Coverage (>= 90 checks, >= 5 per feature F1-F18).
Every check is genuine and opaque-box against theme4/, wp-content/, preview-snyusya/,
DESIGN.md, ASSETS-LICENSES.md, and schemas/.
"""

from __future__ import annotations

import json
import re
import subprocess
from pathlib import Path
from typing import Any

from lib.runtime import (
    REPO_ROOT,
    THEME4_DIR,
    WP_PLUGIN_FILE,
    WP_THEME_DIR,
    PhpServer,
    SuiteRunner,
    http_request,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient, sample_wp_post

EMOJI_UI_RE = re.compile(r"[\u26a1\u26a0\u23f3\u2b50\u2605\U0001f525\U0001f680\U0001f4cc\U0001f52c\U0001f4e6\U0001f3af]")
EXPECTED_19_META_KEYS = [
    "tchp_content_id",
    "tchp_schema_version",
    "tchp_reading_time",
    "tchp_difficulty",
    "tchp_solder_alloy",
    "tchp_temp_kind",
    "tchp_temp_range",
    "tchp_temp_peak",
    "tchp_standard",
    "tchp_standard_class",
    "tchp_standard_description",
    "tchp_tools",
    "tchp_faq_items",
    "tchp_sources",
    "tchp_review_status",
    "tchp_reviewer_id",
    "tchp_reviewed_at",
    "tchp_reviewed_content_hash",
    "tchp_review_outdated",
]
CANONICAL_ALLOYS = [
    "pos61",
    "sn63pb37",
    "pos40",
    "sac305",
    "sac405",
    "sn42bi58",
    "snbiago",
    "roze",
    "vuda",
    "universal",
]
EXPECTED_CORE_SHORTCODES = [
    "tchp_zine_card",
    "tchp_section_frame",
    "tchp_step_split",
    "tchp_checklist",
    "tchp_tech_table",
    "tchp_postit",
    "tchp_result_strip",
    "tchp_margin_note",
]


def _read_all_text(directory: Path, suffixes: tuple[str, ...]) -> dict[Path, str]:
    out: dict[Path, str] = {}
    if not directory.exists():
        return out
    for p in directory.rglob("*"):
        if p.is_file() and p.suffix.lower() in suffixes:
            out[p] = p.read_text(encoding="utf-8", errors="replace")
    return out


def _custom_css_texts(theme_dir: Path) -> dict[Path, str]:
    css_dir = theme_dir / "assets" / "css"
    out: dict[Path, str] = {}
    if not css_dir.exists():
        return out
    for p in css_dir.glob("*.css"):
        if p.name == "build.css":
            continue
        out[p] = p.read_text(encoding="utf-8", errors="replace")
    return out


def _all_css_blob(theme_dir: Path) -> str:
    css_dir = theme_dir / "assets" / "css"
    if not css_dir.exists():
        return ""
    return "\n".join(
        p.read_text(encoding="utf-8", errors="replace") for p in sorted(css_dir.glob("*.css"))
    )


def _extract_json_ld_blocks(html: str) -> list[dict[str, Any]]:
    blocks: list[dict[str, Any]] = []
    for m in re.finditer(
        r'<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>',
        html,
        re.DOTALL | re.IGNORECASE,
    ):
        raw = m.group(1).strip()
        if raw:
            blocks.append(json.loads(raw))
    return blocks


def run_tier1(
    runner: SuiteRunner,
    php_bin: str | None = None,
    server: PhpServer | None = None,
    wp: WpHarnessClient | None = None,
) -> None:
    resolved_php = resolve_php_bin(php_bin)
    wp = wp or WpHarnessClient(resolved_php)

    own_server = server is None
    if own_server:
        server = PhpServer(THEME4_DIR, THEME4_DIR / "router.php", php_bin=resolved_php)
        server.start()

    try:
        base = server.base_url
        theme4_css_blob = _all_css_blob(THEME4_DIR)
        theme4_custom_css = _custom_css_texts(THEME4_DIR)
        theme4_php_files = _read_all_text(THEME4_DIR, (".php",))

        home_resp = http_request(f"{base}/")
        art_resp = http_request(f"{base}/temperaturnye-profili/")
        lesson_resp = http_request(f"{base}/luzhenie-provoda/")
        inter_resp = http_request(f"{base}/interactive.php")
        cat_resp = http_request(f"{base}/category/materialy/")

        # Inspect theme4 & tchp-content via Mock-WP
        theme4_reg = wp.run(
            {
                "theme_dir": "theme4",
                "load_plugin": True,
                "load_theme_functions": True,
                "action": "inspect_registries",
                "posts": [sample_wp_post()],
                "request": {"queried_object_id": 101},
            }
        )
        tchp_reg = wp.run(
            {
                "theme_dir": "wp-content/themes/tchp",
                "load_plugin": True,
                "load_theme_functions": True,
                "action": "inspect_registries",
                "posts": [sample_wp_post()],
                "request": {"queried_object_id": 101},
            }
        )

        # =====================================================================
        # F1: Block-modular notebook & card architecture (DESIGN.md)
        # =====================================================================
        def f1_reading_measure() -> str:
            assert "68ch" in theme4_css_blob, "theme4 CSS missing max-width: 68ch reading measure"
            return "Found 68ch reading measure in theme4 CSS"

        def f1_min_width_zero() -> str:
            assert "min-width: 0" in theme4_css_blob or "min-width:0" in theme4_css_blob, (
                "theme4 CSS missing min-width: 0 overflow hardening"
            )
            return "Found min-width: 0 hardening"

        def f1_no_glassmorphism() -> str:
            bad_css = [
                p.name for p, txt in theme4_custom_css.items() if "backdrop-filter" in txt
            ]
            bad_html = [
                p.name
                for p, txt in theme4_php_files.items()
                if "backdrop-blur" in txt or "backdrop-filter" in txt
            ]
            assert not bad_css and not bad_html, (
                f"Glassmorphism/backdrop-filter forbidden: css={bad_css}, html={bad_html}"
            )
            return "Zero backdrop-filter/backdrop-blur in custom CSS & templates"

        def f1_no_ui_emojis() -> str:
            hits: list[str] = []
            for p, txt in theme4_php_files.items():
                if p.name in ("articles-data.php", "lessons-data.php", "rubrics-data.php"):
                    continue
                for line_no, line in enumerate(txt.splitlines(), 1):
                    if EMOJI_UI_RE.search(line):
                        hits.append(f"{p.relative_to(THEME4_DIR)}:{line_no}")
            assert not hits, f"UI emojis found in theme4 templates/functions: {hits[:8]}"
            return "Zero UI emojis in theme4 templates"

        def f1_no_neon_purple_gradients() -> str:
            purple_re = re.compile(r"#(?:7c3aed|8b5cf6|a855f7|9333ea)|purple-500|violet-600", re.I)
            hits = [p.name for p, txt in theme4_custom_css.items() if purple_re.search(txt)]
            assert not hits, f"Forbidden purple AI palette found in CSS: {hits}"
            return "No purple AI gradients or neon glow in custom CSS"

        def f1_discrete_modular_cards() -> str:
            assert home_resp.status == 200
            html = home_resp.text
            assert 'class="zine-card' in html or "zine-card" in html, (
                "Homepage lacks Snyusya .zine-card modular notebook cards"
            )
            assert "section-frame" in html, "Homepage lacks .section-frame discrete modules"
            return "Discrete .zine-card & .section-frame modules rendered on /"

        runner.run_check("T1.F1.1", 1, "F1", "DESIGN.md 68ch reading measure in theme4 CSS", f1_reading_measure)
        runner.run_check("T1.F1.2", 1, "F1", "DESIGN.md min-width: 0 overflow hardening", f1_min_width_zero)
        runner.run_check("T1.F1.3", 1, "F1", "Zero backdrop-filter / glassmorphism", f1_no_glassmorphism)
        runner.run_check("T1.F1.4", 1, "F1", "Zero UI emojis in theme4 templates & functions", f1_no_ui_emojis)
        runner.run_check("T1.F1.5", 1, "F1", "Zero purple AI palettes or neon glow", f1_no_neon_purple_gradients)
        runner.run_check("T1.F1.6", 1, "F1", "Homepage uses discrete modular .zine-card & .section-frame", f1_discrete_modular_cards)

        # =====================================================================
        # F2: Snyusya notebook CSS primitives
        # =====================================================================
        def f2_notebook_chrome() -> str:
            assert ".container::before" in theme4_css_blob or ".snyusya-shell::before" in theme4_css_blob, (
                "Missing Snyusya notebook chrome selector: .container::before or .snyusya-shell::before"
            )
            assert ".container::after" in theme4_css_blob or ".snyusya-shell::after" in theme4_css_blob, (
                "Missing Snyusya notebook chrome selector: .container::after or .snyusya-shell::after"
            )
            assert any(
                sel in theme4_css_blob
                for sel in ("body::after", "body:has(.snyusya-shell)::after", "body.snyusya-theme::after")
            ), "Missing Snyusya notebook chrome selector: body::after or body:has(.snyusya-shell)::after"
            assert ".margin-note" in theme4_css_blob, "Missing Snyusya notebook chrome selector: .margin-note"
            return "Spiral, tear line, red margin, and .margin-note present"

        def f2_zine_and_otk() -> str:
            for sel in (".zine-card", ".zine-card__bar", ".zine-card__body", ".portal-dot", ".otk-stamp", ".speech-bubble"):
                assert sel in theme4_css_blob, f"Missing Snyusya card selector: {sel}"
            return "All .zine-card / .otk-stamp / .speech-bubble selectors present"

        def f2_pcb_and_sections() -> str:
            for sel in (".pcb-connector", ".pcb-bus", ".section-frame", ".section-tab", ".section-box"):
                assert sel in theme4_css_blob, f"Missing Snyusya PCB/section selector: {sel}"
            return "All .pcb-connector / .section-frame / .section-tab selectors present"

        def f2_bento_grid() -> str:
            for sel in (".articles-bento", ".article-card--wide", ".article-card--half", ".article-card--img-left", ".article-card--img-right"):
                assert sel in theme4_css_blob, f"Missing Snyusya Bento selector: {sel}"
            return "All .articles-bento & modifier selectors present"

        def f2_article_primitives() -> str:
            for sel in (".step-split", ".checklist", ".bullet-list", ".tech-table-wrap", ".tech-table", ".postit-note", ".result-strip--breakout", ".scale-badge"):
                assert sel in theme4_css_blob, f"Missing Snyusya article primitive selector: {sel}"
            return "All Snyusya article/table/postit/breakout primitives present"

        def f2_css_served_200() -> str:
            links = re.findall(r'<link[^>]+rel=["\']stylesheet["\'][^>]+href=["\']([^"\']+)["\']', home_resp.text)
            local_css = [u for u in links if u.startswith("/") or "127.0.0.1" in u]
            assert local_css, "No local stylesheets found in / HTML"
            for href in local_css:
                path = href.split("?")[0]
                r = http_request(f"{base}{path}")
                assert r.status == 200, f"Stylesheet {path} returned HTTP {r.status}"
            return f"Verified {len(local_css)} stylesheet(s) return 200 OK"

        runner.run_check("T1.F2.1", 1, "F2", "Snyusya notebook spiral/tear/margin selectors", f2_notebook_chrome)
        runner.run_check("T1.F2.2", 1, "F2", "Snyusya .zine-card, .otk-stamp & .speech-bubble selectors", f2_zine_and_otk)
        runner.run_check("T1.F2.3", 1, "F2", "Snyusya .pcb-connector & .section-frame/.section-tab selectors", f2_pcb_and_sections)
        runner.run_check("T1.F2.4", 1, "F2", "Snyusya .articles-bento grid selectors", f2_bento_grid)
        runner.run_check("T1.F2.5", 1, "F2", "Snyusya .step-split, .tech-table-wrap, .postit-note, .scale-badge", f2_article_primitives)
        runner.run_check("T1.F2.6", 1, "F2", "All linked theme4 stylesheets return HTTP 200", f2_css_served_200)

        # =====================================================================
        # F3: Self-hosted typography & font licenses
        # =====================================================================
        fonts_css_path = THEME4_DIR / "assets" / "css" / "fonts.css"
        fonts_css = fonts_css_path.read_text(encoding="utf-8", errors="replace") if fonts_css_path.exists() else ""

        def f3_all_5_font_families() -> str:
            for fam in ("IBM Plex Sans", "Unbounded", "JetBrains Mono", "Newsreader", "Caveat"):
                assert fam in fonts_css, f"Missing @font-face family '{fam}' in theme4/assets/css/fonts.css"
            return "All 5 required font families declared in fonts.css"

        def f3_unbounded_700_800_woff2() -> str:
            unbounded_blocks = re.findall(r"@font-face\s*\{[^}]*Unbounded[^}]*\}", fonts_css, re.DOTALL | re.IGNORECASE)
            assert unbounded_blocks, "No @font-face rule for Unbounded"
            weights_found = set()
            for blk in unbounded_blocks:
                wm = re.search(r"font-weight:\s*(\d+)", blk)
                um = re.search(r"url\(([^)]+\.woff2)\)", blk)
                if wm and um:
                    weights_found.add(wm.group(1))
                    rel_url = um.group(1).strip("'\" ").lstrip("./")
                    rel_clean = rel_url.replace("../", "")
                    font_file = THEME4_DIR / "assets" / rel_clean
                    assert font_file.exists(), f"Missing Unbounded font file: {font_file}"
                    r = http_request(f"{base}/assets/{rel_clean}")
                    assert r.status == 200 and len(r.body) > 1000, f"Unbounded font HTTP error: {r.status}"
            assert "700" in weights_found and "800" in weights_found, (
                f"Expected Unbounded weights 700 & 800, got {sorted(weights_found)}"
            )
            return "Unbounded 700 & 800 .woff2 files present & served 200 OK"

        def f3_all_font_urls_local_200() -> str:
            urls = re.findall(r"url\(([^)]+)\)", fonts_css)
            assert urls, "No font url() entries in fonts.css"
            checked = 0
            for raw in urls:
                u = raw.strip("'\" ")
                assert not u.startswith("http"), f"External font URL in fonts.css: {u}"
                rel_clean = u.replace("../", "").lstrip("/")
                r = http_request(f"{base}/assets/{rel_clean}")
                assert r.status == 200 and len(r.body) > 500, f"Font asset /assets/{rel_clean} failed ({r.status})"
                checked += 1
            return f"All {checked} @font-face local assets served 200 OK"

        def f3_zero_google_fonts_theme4() -> str:
            for p, txt in {**theme4_php_files, **theme4_custom_css}.items():
                assert "fonts.googleapis.com" not in txt and "fonts.gstatic.com" not in txt, (
                    f"Google Fonts CDN found in {p.relative_to(THEME4_DIR)}"
                )
            for resp in (home_resp, art_resp, inter_resp):
                assert "fonts.googleapis.com" not in resp.text and "fonts.gstatic.com" not in resp.text, (
                    f"Google Fonts CDN found in HTTP response for {resp.url}"
                )
            return "Zero Google Fonts CDN links in theme4/"

        def f3_zero_google_fonts_wp() -> str:
            wp_files = _read_all_text(WP_THEME_DIR, (".php", ".css"))
            bad = [
                str(p.relative_to(WP_THEME_DIR))
                for p, txt in wp_files.items()
                if "fonts.googleapis.com" in txt or "fonts.gstatic.com" in txt
            ]
            assert not bad, f"Google Fonts CDN still present in wp-content/themes/tchp/: {bad}"
            styles = tchp_reg.get("registries", {}).get("enqueued_styles", {})
            style_vals = styles.values() if isinstance(styles, dict) else styles
            bad_styles = [v for v in style_vals if isinstance(v, dict) and "fonts.googleapis.com" in str(v.get("src", ""))]
            assert not bad_styles, f"wp_enqueue_style still enqueues Google Fonts: {bad_styles}"
            return "Zero Google Fonts CDN in wp-content/themes/tchp/"

        runner.run_check("T1.F3.1", 1, "F3", "fonts.css declares all 5 self-hosted families", f3_all_5_font_families)
        runner.run_check("T1.F3.2", 1, "F3", "Unbounded 700 & 800 .woff2 bundled and served 200", f3_unbounded_700_800_woff2)
        runner.run_check("T1.F3.3", 1, "F3", "All @font-face urls in fonts.css resolve 200 OK", f3_all_font_urls_local_200)
        runner.run_check("T1.F3.4", 1, "F3", "Zero Google Fonts CDN in theme4/", f3_zero_google_fonts_theme4)
        runner.run_check("T1.F3.5", 1, "F3", "Zero Google Fonts CDN in wp-content/themes/tchp/", f3_zero_google_fonts_wp)

        # =====================================================================
        # F4: Local Snyusya mascot assets & hover-GIF JS
        # =====================================================================
        def f4_mascot_dir_present() -> str:
            mdir = THEME4_DIR / "assets" / "img" / "mascot"
            assert mdir.exists() and mdir.is_dir(), "Missing theme4/assets/img/mascot/ directory"
            webps = list(mdir.glob("*.webp"))
            anims = [p for p in webps if p.name.endswith("-anim.webp")]
            assert len(webps) >= 6 and len(anims) >= 2, (
                f"Expected local mascot .webp + *-anim.webp files, got {len(webps)} webp / {len(anims)} anim"
            )
            return f"Found {len(webps)} .webp ({len(anims)} -anim.webp) in theme4/assets/img/mascot/"

        def f4_zero_qwenlm_urls() -> str:
            for root_dir in (THEME4_DIR, WP_THEME_DIR):
                for p, txt in _read_all_text(root_dir, (".php", ".css", ".js", ".html")).items():
                    assert "qwenlm" not in txt.lower(), f"External qwenlm URL found in {p}"
            for resp in (home_resp, art_resp, cat_resp):
                assert "qwenlm" not in resp.text.lower(), f"External qwenlm URL in rendered {resp.url}"
            return "Zero image.qwenlm.ai URLs in theme4/, wp-content/themes/tchp/, and HTTP HTML"

        def f4_hover_gif_dom_and_assets() -> str:
            assert "snyusya-hover-gif" in home_resp.text, "Homepage HTML missing .snyusya-hover-gif mascot elements"
            static_urls = re.findall(r'data-static=["\']([^"\']+)["\']', home_resp.text)
            gif_urls = re.findall(r'data-gif=["\']([^"\']+)["\']', home_resp.text)
            assert static_urls and gif_urls, "Missing data-static / data-gif attributes on .snyusya-hover-gif"
            for u in set(static_urls + gif_urls):
                assert not u.startswith("http"), f"Mascot asset must be local: {u}"
                path = u if u.startswith("/") else "/" + u
                r = http_request(f"{base}{path}")
                assert r.status == 200 and len(r.body) > 100, f"Mascot asset {path} returned {r.status}"
            return f"Verified {len(set(static_urls + gif_urls))} local mascot hover assets"

        def f4_hover_gif_js_reduced_motion() -> str:
            js_texts = "\n".join(_read_all_text(THEME4_DIR / "assets" / "js", (".js",)).values())
            combined = js_texts + "\n" + home_resp.text
            assert "snyusya-hover-gif" in combined and ("data-gif" in combined or "dataset.gif" in combined), (
                "Missing hover-GIF JS handler"
            )
            assert "prefers-reduced-motion" in combined, "Hover-GIF JS missing prefers-reduced-motion guard"
            return "Hover-GIF JS & prefers-reduced-motion guard present"

        def f4_articles_data_images_resolve() -> str:
            data_php = (THEME4_DIR / "includes" / "articles-data.php").read_text(encoding="utf-8", errors="replace")
            imgs = re.findall(r"['\"]image['\"]\s*=>\s*['\"]([^'\"]+)['\"]", data_php)
            assert imgs, "No image paths found in articles-data.php"
            for u in imgs:
                assert not u.startswith("http"), f"External image URL in articles-data.php: {u}"
                path = u if u.startswith("/") else "/" + u
                r = http_request(f"{base}{path}")
                assert r.status == 200 and len(r.body) > 50, f"Article image {path} returned {r.status}"
            return f"All {len(imgs)} article images resolve 200 OK locally"

        runner.run_check("T1.F4.1", 1, "F4", "Local Snyusya mascot .webp & *-anim.webp assets exist", f4_mascot_dir_present)
        runner.run_check("T1.F4.2", 1, "F4", "Zero external image.qwenlm.ai URLs", f4_zero_qwenlm_urls)
        runner.run_check("T1.F4.3", 1, "F4", ".snyusya-hover-gif DOM & local assets return 200", f4_hover_gif_dom_and_assets)
        runner.run_check("T1.F4.4", 1, "F4", "Hover-GIF JS includes prefers-reduced-motion guard", f4_hover_gif_js_reduced_motion)
        runner.run_check("T1.F4.5", 1, "F4", "All articles-data.php images resolve locally", f4_articles_data_images_resolve)

        # =====================================================================
        # F5: Third-party icon & license audit
        # =====================================================================
        licenses_md = (THEME4_DIR / "ASSETS-LICENSES.md").read_text(encoding="utf-8", errors="replace")

        def f5_lucide_and_svgs_valid() -> str:
            icons_dir = THEME4_DIR / "assets" / "icons"
            svgs = list(icons_dir.glob("*.svg"))
            assert len(svgs) >= 20, f"Expected >= 20 Lucide SVGs, found {len(svgs)}"
            for s in svgs:
                raw = s.read_text(encoding="utf-8", errors="replace")
                assert "<svg" in raw and "</svg>" in raw, f"Invalid SVG file: {s.name}"
            assert "Lucide" in licenses_md and "ISC" in licenses_md, "ASSETS-LICENSES.md missing Lucide ISC entry"
            return f"Verified {len(svgs)} Lucide SVGs + ISC license entry"

        def f5_fonts_documented_in_licenses() -> str:
            for fam in ("IBM Plex Sans", "Unbounded", "JetBrains Mono", "Newsreader", "Caveat"):
                assert fam in licenses_md, f"ASSETS-LICENSES.md missing font entry: {fam}"
            assert "OFL" in licenses_md, "ASSETS-LICENSES.md missing OFL-1.1 license text/reference"
            return "All 5 font families documented with OFL-1.1 in ASSETS-LICENSES.md"

        def f5_mascots_and_icons_in_licenses() -> str:
            low = licenses_md.lower()
            assert ("снююс" in low or "snyusya" in low or "маскот" in low or "mascot" in low), (
                "ASSETS-LICENSES.md missing documentation for Snyusya mascot assets"
            )
            return "Mascot assets documented in ASSETS-LICENSES.md"

        def f5_no_external_unlicensed_cdns() -> str:
            cdn_re = re.compile(r"https?://(?:cdn\.|unpkg\.com|cdnjs\.|fonts\.googleapis|image\.qwenlm)", re.I)
            for root_dir in (THEME4_DIR, WP_THEME_DIR):
                for p, txt in _read_all_text(root_dir, (".php", ".css", ".js")).items():
                    if p.name == "build.css":
                        continue
                    assert not cdn_re.search(txt), f"External CDN URL found in {p}"
            return "Zero external asset/font/icon CDNs in theme4 & tchp"

        def f5_tp_icon_resolution() -> str:
            fn_txt = (THEME4_DIR / "includes" / "functions.php").read_text(encoding="utf-8", errors="replace")
            assert "function tp_icon" in fn_txt, "Missing tp_icon() helper"
            icons_used = set(re.findall(r"tp_icon\(\s*['\"]([a-z0-9\-]+)['\"]", "\n".join(theme4_php_files.values())))
            missing = [ic for ic in sorted(icons_used) if not (THEME4_DIR / "assets" / "icons" / f"{ic}.svg").exists()]
            assert not missing, f"Missing SVG icon files referenced by tp_icon(): {missing}"
            return f"All {len(icons_used)} tp_icon() SVG names exist in assets/icons/"

        runner.run_check("T1.F5.1", 1, "F5", "Lucide SVGs valid & ISC documented", f5_lucide_and_svgs_valid)
        runner.run_check("T1.F5.2", 1, "F5", "All 5 font families documented in ASSETS-LICENSES.md", f5_fonts_documented_in_licenses)
        runner.run_check("T1.F5.3", 1, "F5", "Mascot assets documented in ASSETS-LICENSES.md", f5_mascots_and_icons_in_licenses)
        runner.run_check("T1.F5.4", 1, "F5", "Zero external unlicensed asset CDNs", f5_no_external_unlicensed_cdns)
        runner.run_check("T1.F5.5", 1, "F5", "All tp_icon() icon files exist in assets/icons/", f5_tp_icon_resolution)

        # =====================================================================
        # F6: Dark mode (html.dark) & @media print for Snyusya
        # =====================================================================
        def f6_dark_overrides_for_snyusya() -> str:
            dark_blocks = "\n".join(re.findall(r"html\.dark\s*\{([^}]*)\}", theme4_css_blob, re.DOTALL))
            dark_vars = set(re.findall(r"(--(?:snyusya|color)-[a-z0-9\-]+)\s*:", dark_blocks, re.I))
            for cls in (".zine-card", ".section-box", ".tool-card", ".article-card", ".postit-note", ".otk-stamp", ".tech-table"):
                pat = re.compile(r"html\.dark[^\{]*" + re.escape(cls), re.I)
                if pat.search(theme4_css_blob):
                    continue
                cls_blocks = re.findall(
                    re.escape(cls) + r"(?:\s*,\s*[^\{]+)?\s*\{([^}]*)\}",
                    theme4_css_blob,
                    re.DOTALL,
                )
                used_vars = set(re.findall(r"var\(\s*(--(?:snyusya|color)-[a-z0-9\-]+)", "\n".join(cls_blocks), re.I))
                assert used_vars & dark_vars, f"Missing html.dark override or dark CSS variable binding for Snyusya class {cls}"
            return "html.dark overrides / dark token bindings present for Snyusya components"

        def f6_theme_toggle_and_bootstrap() -> str:
            assert "localStorage.getItem('tp_theme')" in home_resp.text, "Missing zero-FOUC tp_theme init script"
            assert 'id="theme-toggle"' in home_resp.text, "Missing #theme-toggle button"
            return "Zero-FOUC tp_theme script & #theme-toggle present"

        def f6_print_hides_notebook_chrome() -> str:
            print_blocks = re.findall(r"@media\s+print\s*\{(.*?)\n\}", theme4_css_blob, re.DOTALL)
            joined = "\n".join(print_blocks)
            assert joined, "No @media print blocks found in theme4 CSS"
            for sel in (".pcb-connector", ".margin-note", ".folder-mascot", ".no-print"):
                assert sel in joined, f"@media print does not hide Snyusya chrome selector {sel}"
            assert any(
                s in joined
                for s in (".container::before", ".container::after", ".snyusya-shell::before", ".snyusya-shell::after")
            ), "@media print does not hide notebook spiral/tear pseudo-elements"
            return "@media print hides Snyusya decorative chrome & .no-print"

        def f6_print_bw_ink() -> str:
            print_blocks = "\n".join(re.findall(r"@media\s+print\s*\{(.*?)\n\}", theme4_css_blob, re.DOTALL))
            assert "#fff" in print_blocks.lower() and "#000" in print_blocks.lower(), (
                "@media print missing explicit B&W background/ink rules"
            )
            return "@media print enforces #fff/#000 print palette"

        def f6_tokens_dark_variables() -> str:
            tokens = (THEME4_DIR / "assets" / "css" / "tokens.css").read_text(encoding="utf-8", errors="replace")
            assert ":root" in tokens and "html.dark" in tokens, "tokens.css missing :root or html.dark"
            for var in ("--color-bg", "--color-paper", "--color-ink", "--color-accent"):
                assert var in tokens, f"tokens.css missing {var}"
            return "tokens.css defines :root and html.dark token sets"

        runner.run_check("T1.F6.1", 1, "F6", "Snyusya components have html.dark CSS overrides", f6_dark_overrides_for_snyusya)
        runner.run_check("T1.F6.2", 1, "F6", "Zero-FOUC tp_theme bootstrap & #theme-toggle", f6_theme_toggle_and_bootstrap)
        runner.run_check("T1.F6.3", 1, "F6", "@media print hides Snyusya spiral/margins/PCB/mascots", f6_print_hides_notebook_chrome)
        runner.run_check("T1.F6.4", 1, "F6", "@media print enforces white paper & black ink", f6_print_bw_ink)
        runner.run_check("T1.F6.5", 1, "F6", "tokens.css defines light & dark CSS variables", f6_tokens_dark_variables)

        # =====================================================================
        # F7: Responsive 4-viewport CSS hardening
        # =====================================================================
        def f7_breakpoints_present() -> str:
            for bp in ("1380px", "1140px", "860px", "680px"):
                assert bp in theme4_css_blob, f"Missing Snyusya responsive breakpoint {bp}"
            return "All Snyusya responsive breakpoints (1380/1140/860/680) defined"

        def f7_table_wrap_overflow() -> str:
            assert ".tech-table-wrap" in theme4_css_blob and "overflow-x: auto" in theme4_css_blob, (
                "Missing .tech-table-wrap overflow-x: auto rule"
            )
            return ".tech-table-wrap horizontal containment rule present"

        def f7_mobile_bar_breakpoint() -> str:
            assert ".mobile-quick-bar" in theme4_css_blob and "639px" in theme4_css_blob, (
                "Missing .mobile-quick-bar <= 639px responsive rule"
            )
            return ".mobile-quick-bar responsive breakpoint defined"

        def f7_sticky_solder_col() -> str:
            assert "#solder-table-grid" in theme4_css_blob and "position: sticky" in theme4_css_blob, (
                "Missing sticky first column on #solder-table-grid"
            )
            return "Sticky first column CSS present for #solder-table-grid"

        def f7_reduced_motion_css() -> str:
            assert "prefers-reduced-motion: reduce" in theme4_css_blob, (
                "Missing @media (prefers-reduced-motion: reduce) CSS rule"
            )
            return "@media (prefers-reduced-motion: reduce) rule defined"

        runner.run_check("T1.F7.1", 1, "F7", "Snyusya breakpoints 1380/1140/860/680 defined", f7_breakpoints_present)
        runner.run_check("T1.F7.2", 1, "F7", ".tech-table-wrap overflow-x: auto defined", f7_table_wrap_overflow)
        runner.run_check("T1.F7.3", 1, "F7", ".mobile-quick-bar responsive breakpoint defined", f7_mobile_bar_breakpoint)
        runner.run_check("T1.F7.4", 1, "F7", "#solder-table-grid sticky first column CSS", f7_sticky_solder_col)
        runner.run_check("T1.F7.5", 1, "F7", "prefers-reduced-motion CSS rule defined", f7_reduced_motion_css)

        # =====================================================================
        # F8: theme4/ Global Partials adaptation
        # =====================================================================
        def f8_dom_ids_preserved() -> str:
            required = [
                'id="main-content"',
                'id="search-modal-trigger"',
                'id="header-drawer-trigger"',
                'id="theme-toggle"',
                'id="search-modal"',
                'id="lab-drawer-backdrop"',
                'id="cookie-consent-banner"',
                "mobile-quick-bar",
            ]
            missing = [r for r in required if r not in home_resp.text]
            assert not missing, f"Missing global partial DOM markers on /: {missing}"
            return "All global partial DOM IDs preserved on /"

        def f8_window_globals() -> str:
            for g in ("window.TCHP_MATERIALS", "window.TCHP_BASE", "window.TCHP_EXPRESS_MATRIX"):
                assert g in home_resp.text, f"Missing JS global {g} on /"
            m = re.search(r"window\.TCHP_MATERIALS\s*=\s*(\{.*?\});", home_resp.text, re.DOTALL)
            assert m, "Could not parse window.TCHP_MATERIALS JSON"
            mats = json.loads(m.group(1))
            assert len(mats) >= 9, f"Expected >= 9 solder alloys in TCHP_MATERIALS, got {len(mats)}"
            return f"TCHP_MATERIALS ({len(mats)} alloys), TCHP_BASE, TCHP_EXPRESS_MATRIX injected"

        def f8_header_footer_nav_links() -> str:
            html = home_resp.text
            for href in ("interactive.php", "privacy.php", "terms.php", "cookies.php"):
                assert href in html, f"Missing header/footer nav link: {href}"
            assert "site-header" in html and "site-footer" in html, (
                "Header/footer not adapted to Snyusya .site-header / .site-footer"
            )
            return "Header & footer adapted to Snyusya with valid navigation links"

        def f8_lab_drawer_controls() -> str:
            for id_str in ("drawer-alloy-select", "drawer-readout-temp", "drawer-current", "drawer-section", "drawer-wire-drop", "lab-drawer-close"):
                assert id_str in home_resp.text, f"Missing lab-drawer control #{id_str}"
            return "All lab-drawer interactive controls present"

        def f8_search_modal_controls() -> str:
            for tok in ("global-search-input", "search-category-pill", "search-quick-chip", "search-results-container", "search-modal-close"):
                assert tok in home_resp.text, f"Missing search-modal element {tok}"
            return "All search-modal controls & live KB elements present"

        runner.run_check("T1.F8.1", 1, "F8", "Global partial DOM IDs preserved on /", f8_dom_ids_preserved)
        runner.run_check("T1.F8.2", 1, "F8", "window.TCHP_MATERIALS, TCHP_BASE, TCHP_EXPRESS_MATRIX defined", f8_window_globals)
        runner.run_check("T1.F8.3", 1, "F8", "Snyusya .site-header & .site-footer with all nav links", f8_header_footer_nav_links)
        runner.run_check("T1.F8.4", 1, "F8", "Lab drawer controls preserved", f8_lab_drawer_controls)
        runner.run_check("T1.F8.5", 1, "F8", "Search modal controls & filters preserved", f8_search_modal_controls)

        # =====================================================================
        # F9: theme4/ Homepage & Archive templates
        # =====================================================================
        def f9_home_and_index() -> str:
            for p in ("/", "/index.php"):
                r = http_request(f"{base}{p}")
                assert r.status == 200, f"{p} returned {r.status}"
                for marker in ('id="calculators"', 'id="express-workbench-card"', 'id="articles"', "articles-bento"):
                    assert marker in r.text, f"{p} missing {marker}"
            return "/ & /index.php return 200 with Snyusya Bento & Express Workbench"

        def f9_category_routes() -> str:
            for slug in ("start", "materialy", "praktika", "oshibki", "all"):
                r = http_request(f"{base}/category/{slug}/")
                assert r.status == 200, f"/category/{slug}/ returned {r.status}"
                assert "zine-card" in r.text or "section-frame" in r.text, (
                    f"/category/{slug}/ not adapted to Snyusya UI"
                )
            return "All 5 rubric routes return 200 with Snyusya UI"

        def f9_archive_and_short_routes() -> str:
            for path in ("/archive.php", "/tag.php", "/start/", "/materialy/", "/praktika/", "/oshibki/", "/archive/"):
                r = http_request(f"{base}{path}")
                assert r.status == 200, f"{path} returned {r.status}"
            return "archive.php, tag.php, and short rubric URLs return 200 OK"

        def f9_wp_search_template() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "search.php",
                    "posts": [sample_wp_post()],
                    "request": {"is_search": True, "search_query": "ПОС-61", "found_posts": 1},
                }
            )
            assert res["status_code"] == 200 and not res["diagnostics"]["errors"], (
                f"search.php WP render failed: {res['diagnostics']['errors']}"
            )
            assert 'id="tchp-search-input"' in res["body"] and "Температурные профили" in res["body"]
            assert "zine-card" in res["body"] or "section-frame" in res["body"], (
                "theme4/search.php not adapted to Snyusya UI"
            )
            return "theme4/search.php renders WP search results in Snyusya UI"

        def f9_wp_page_template() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "page.php",
                    "posts": [sample_wp_post(post_id=201, slug="o-proekte", title="О проекте", content="<p>Текст о лаборатории.</p>")],
                    "request": {"is_page": True, "is_singular": True, "queried_object_id": 201},
                }
            )
            assert res["status_code"] == 200 and not res["diagnostics"]["errors"], (
                f"page.php WP render failed: {res['diagnostics']['errors']}"
            )
            assert "О проекте" in res["body"] and "article-content" in res["body"]
            assert "zine-card" in res["body"] or "section-frame" in res["body"], (
                "theme4/page.php not adapted to Snyusya UI"
            )
            return "theme4/page.php renders static page in Snyusya UI"

        runner.run_check("T1.F9.1", 1, "F9", "Homepage / & /index.php render Snyusya hero, workbench & Bento", f9_home_and_index)
        runner.run_check("T1.F9.2", 1, "F9", "All 5 /category/{slug}/ routes return 200 with Snyusya UI", f9_category_routes)
        runner.run_check("T1.F9.3", 1, "F9", "archive.php, tag.php, and short rubric URLs return 200", f9_archive_and_short_routes)
        runner.run_check("T1.F9.4", 1, "F9", "WP search.php renders search loop in Snyusya UI", f9_wp_search_template)
        runner.run_check("T1.F9.5", 1, "F9", "WP page.php renders static page in Snyusya UI", f9_wp_page_template)

        # =====================================================================
        # F10: theme4/ Single & Article templates
        # =====================================================================
        def f10_all_22_static_slugs_200() -> str:
            art_txt = (THEME4_DIR / "includes" / "articles-data.php").read_text(encoding="utf-8", errors="replace")
            les_txt = (THEME4_DIR / "data" / "lessons-data.php").read_text(encoding="utf-8", errors="replace")
            slugs = re.findall(r"['\"]slug['\"]\s*=>\s*['\"]([a-z0-9\-]+)['\"]", art_txt + "\n" + les_txt)
            assert len(slugs) >= 20, f"Expected >= 20 article/lesson slugs, found {len(slugs)}"
            for s in slugs:
                r = http_request(f"{base}/{s}/")
                assert r.status == 200, f"Slug /{s}/ returned {r.status}"
            return f"All {len(slugs)} article & lesson slugs return 200 OK"

        def f10_article_php_snyusya_dom() -> str:
            for resp in (art_resp, lesson_resp):
                assert resp.status == 200
                for tok in ("zine-card", "otk-stamp", 'id="reading-progress"', 'id="copy-article-link-btn"', "article-content"):
                    assert tok in resp.text, f"{resp.url} missing {tok}"
            return "article.php renders Snyusya .zine-card, .otk-stamp & preserved IDs"

        def f10_single_php_wp_render() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "single.php",
                    "posts": [sample_wp_post()],
                    "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                }
            )
            assert res["status_code"] == 200 and not res["diagnostics"]["errors"], (
                f"single.php errors: {res['diagnostics']['errors']}"
            )
            body = res["body"]
            for tok in ("zine-card", "otk-stamp", 'id="reading-progress"', 'id="btnWorkbenchMode"', 'id="article-faq"', 'id="sec-sources"', 'id="copy-article-link-btn"'):
                assert tok in body, f"theme4/single.php missing {tok}"
            return "theme4/single.php renders Snyusya single layout + all preserved IDs"

        def f10_single_php_passport_meta() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "single.php",
                    "posts": [sample_wp_post()],
                    "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                }
            )
            body = res["body"]
            assert "IPC-A-610G" in body and "КЛАСС 2" in body and "8" in body, (
                "single.php missing tchp_standard / tchp_standard_class / tchp_reading_time metadata"
            )
            assert "quick-spec-passport" in body or "article-meta-row" in body
            return "single.php renders technical passport metadata"

        def f10_single_php_toc_and_unique_ids() -> str:
            p = sample_wp_post(
                content="<h2>Подготовка жала</h2><p>Шаг 1.</p><h2>Пайка вывода</h2><p>Шаг 2.</p>"
            )
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "single.php",
                    "posts": [p],
                    "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                }
            )
            assert not res["diagnostics"]["duplicate_dom_ids"], (
                f"Duplicate DOM IDs in single.php: {res['diagnostics']['duplicate_dom_ids']}"
            )
            assert "Подготовка жала" in res["body"] and "Пайка вывода" in res["body"]
            assert "#podgotovka-zhala" in res["body"] and "#payka-vyvoda" in res["body"], (
                "TOC sidebar missing generated H2 anchor links"
            )
            return "single.php TOC captures H2 anchors with 100% unique DOM IDs"

        runner.run_check("T1.F10.1", 1, "F10", "All 22 article & lesson slugs return HTTP 200", f10_all_22_static_slugs_200)
        runner.run_check("T1.F10.2", 1, "F10", "article.php renders Snyusya .zine-card & .otk-stamp", f10_article_php_snyusya_dom)
        runner.run_check("T1.F10.3", 1, "F10", "WP single.php renders Snyusya UI & all preserved DOM IDs", f10_single_php_wp_render)
        runner.run_check("T1.F10.4", 1, "F10", "WP single.php renders passport metadata from tchp_*", f10_single_php_passport_meta)
        runner.run_check("T1.F10.5", 1, "F10", "WP single.php builds TOC with 100% unique DOM IDs", f10_single_php_toc_and_unique_ids)

        # =====================================================================
        # F11: theme4/ Interactive Workbench & Legal/404 pages
        # =====================================================================
        def f11_interactive_8_tools() -> str:
            assert inter_resp.status == 200
            for anchor in ('id="temp"', 'id="iron"', 'id="checklist"', 'id="defect"', 'id="calculator"', 'id="flux-selector"', 'id="solder-consumption"', 'id="table"', 'id="solder-table"'):
                assert anchor in inter_resp.text, f"interactive.php missing {anchor}"
            assert "workbench-toc-rail" in inter_resp.text, "interactive.php missing .workbench-toc-rail"
            assert "zine-card" in inter_resp.text or "section-frame" in inter_resp.text, (
                "interactive.php not adapted to Snyusya UI"
            )
            return "interactive.php renders all 8 tool sections in Snyusya UI"

        def f11_interactive_rules_and_table() -> str:
            assert "window.TCHP_RULES" in inter_resp.text, "interactive.php missing window.TCHP_RULES"
            assert 'id="solder-table-grid"' in inter_resp.text, "interactive.php missing #solder-table-grid"
            return "window.TCHP_RULES & #solder-table-grid present on interactive.php"

        def f11_legal_pages_200() -> str:
            for p in ("/privacy.php", "/terms.php", "/cookies.php"):
                r = http_request(f"{base}{p}")
                assert r.status == 200, f"{p} returned {r.status}"
                assert "zine-card" in r.text or "section-frame" in r.text, f"{p} not adapted to Snyusya UI"
            return "privacy.php, terms.php, cookies.php return 200 in Snyusya UI"

        def f11_404_page_and_unknown() -> str:
            r404 = http_request(f"{base}/404.php")
            assert r404.status == 200 and "ОШИБКА 404" in r404.text
            assert "zine-card" in r404.text or "section-frame" in r404.text, "404.php not adapted to Snyusya UI"
            runk = http_request(f"{base}/non-existent-solder-slug-999/")
            assert runk.status == 404 and "ОШИБКА 404" in runk.text, f"Unknown slug returned {runk.status}"
            return "404.php adapted to Snyusya UI & unknown slug returns 404"

        def f11_set_cookie_valid_post() -> str:
            r = http_request(
                f"{base}/set-cookie.php",
                method="POST",
                data={"consent": "accepted"},
            )
            assert r.status == 200, f"POST /set-cookie.php returned {r.status}"
            payload = json.loads(r.text)
            assert payload.get("status") == "ok" and payload.get("consent") == "accepted"
            assert "tp_cookie_consent=accepted" in r.header("Set-Cookie"), "Missing Set-Cookie header"
            return "POST /set-cookie.php returns 200 JSON + Set-Cookie"

        runner.run_check("T1.F11.1", 1, "F11", "interactive.php renders all 8 tools in Snyusya UI", f11_interactive_8_tools)
        runner.run_check("T1.F11.2", 1, "F11", "window.TCHP_RULES & #solder-table-grid defined", f11_interactive_rules_and_table)
        runner.run_check("T1.F11.3", 1, "F11", "privacy.php, terms.php, cookies.php return 200 in Snyusya UI", f11_legal_pages_200)
        runner.run_check("T1.F11.4", 1, "F11", "404.php adapted & unknown slug returns HTTP 404", f11_404_page_and_unknown)
        runner.run_check("T1.F11.5", 1, "F11", "POST /set-cookie.php accepted sets cookie", f11_set_cookie_valid_post)

        # =====================================================================
        # F12: theme4/ GEO, AI & SEO contract preservation
        # =====================================================================
        def f12_geo_files_http_headers() -> str:
            for path in ("/robots.txt", "/llms.txt", "/llms-full.txt"):
                r = http_request(f"{base}{path}")
                assert r.status == 200, f"{path} returned {r.status}"
                assert "text/plain" in r.header("Content-Type").lower(), f"{path} bad Content-Type"
                assert r.header("X-Robots-Tag").lower() == "all", f"{path} missing X-Robots-Tag: all"
            return "/robots.txt, /llms.txt, /llms-full.txt served 200 text/plain + X-Robots-Tag: all"

        def f12_llms_and_robots_parity() -> str:
            root_robots = (REPO_ROOT / "robots.txt").read_text(encoding="utf-8")
            t4_robots = (THEME4_DIR / "robots.txt").read_text(encoding="utf-8")
            assert root_robots.strip() == t4_robots.strip(), "theme4/robots.txt drifted from root robots.txt"
            for bot in ("OAI-SearchBot", "PerplexityBot", "Claude-SearchBot", "GPTBot", "ClaudeBot", "Google-Extended", "CCBot"):
                assert bot in t4_robots, f"robots.txt missing bot directive {bot}"
            t4_llms = (THEME4_DIR / "llms.txt").read_text(encoding="utf-8")
            root_llms = (REPO_ROOT / "llms.txt").read_text(encoding="utf-8")
            assert "interactive.php" in t4_llms or "interactive#" in t4_llms
            assert len(root_llms) > 200 and len(t4_llms) > 200
            return "robots.txt & llms.txt crawler policies valid"

        def f12_json_ld_schemas() -> str:
            for label, resp, expected_types in (
                ("/", home_resp, {"WebSite", "FAQPage"}),
                ("/category/materialy/", cat_resp, {"CollectionPage", "ItemList", "BreadcrumbList"}),
                ("/interactive.php", inter_resp, {"WebApplication"}),
                ("/temperaturnye-profili/", art_resp, {"TechArticle", "BreadcrumbList"}),
            ):
                blocks = _extract_json_ld_blocks(resp.text)
                assert blocks, f"No JSON-LD found on {label}"
                found_types: set[str] = set()
                for b in blocks:
                    if "@type" in b:
                        found_types.add(str(b["@type"]))
                    for g in b.get("@graph", []):
                        if isinstance(g, dict) and "@type" in g:
                            found_types.add(str(g["@type"]))
                missing = expected_types - found_types
                assert not missing, f"{label} JSON-LD missing types {missing} (got {found_types})"
            return "All 4 key routes emit valid parseable JSON-LD schemas"

        def f12_canonical_and_og() -> str:
            assert 'rel="canonical"' in art_resp.text and 'property="og:title"' in art_resp.text and 'name="twitter:card"' in art_resp.text
            return "Canonical, OG, and Twitter meta tags emitted on standalone pages"

        def f12_152fz_and_347fz() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "contract_checks",
                    "posts": [sample_wp_post()],
                    "request": {"queried_object_id": 101},
                }
            )
            r = res["result"]
            assert r["comments_open"] is False and r["pings_open"] is False and r["comments_array"] == [], (
                "152-ФЗ comments/pings must be disabled"
            )
            aff = r["affiliate_direct"]
            ozon_m = re.search(r'<a\s[^>]*href="https://ozon\.ru/product/456"[^>]*\brel="([^"]*)"', aff)
            ozon_rel = set((ozon_m.group(1) if ozon_m else "").split())
            assert 'rel="sponsored nofollow noopener"' in aff and {"noopener", "sponsored", "nofollow"}.issubset(ozon_rel), (
                f"347-ФЗ affiliate rel attribution failed: {aff}"
            )
            return "152-ФЗ Zero-PII comments disabled & 347-ФЗ affiliate rels applied"

        runner.run_check("T1.F12.1", 1, "F12", "GEO/AI files served 200 text/plain + X-Robots-Tag", f12_geo_files_http_headers)
        runner.run_check("T1.F12.2", 1, "F12", "robots.txt & llms.txt bot policies verified", f12_llms_and_robots_parity)
        runner.run_check("T1.F12.3", 1, "F12", "Valid JSON-LD schemas on Home, Category, Interactive, Article", f12_json_ld_schemas)
        runner.run_check("T1.F12.4", 1, "F12", "Canonical, OG, and Twitter meta tags present", f12_canonical_and_og)
        runner.run_check("T1.F12.5", 1, "F12", "152-ФЗ Zero-PII & 347-ФЗ affiliate link rel contracts", f12_152fz_and_347fz)

        # =====================================================================
        # F13: Modular article shortcodes & components (tchp-content)
        # =====================================================================
        registered_sc = tchp_reg.get("registries", {}).get("shortcodes", [])
        tchp_sc = [s for s in registered_sc if s.startswith("tchp_")]

        def f13_shortcodes_registered() -> str:
            assert len(tchp_sc) >= 8, (
                f"Expected >= 8 modular [tchp_*] shortcodes in tchp-content.php, found {len(tchp_sc)}: {tchp_sc}"
            )
            missing = [s for s in EXPECTED_CORE_SHORTCODES if s not in tchp_sc]
            assert not missing, f"Missing expected Snyusya shortcodes: {missing} (registered: {tchp_sc})"
            return f"Registered {len(tchp_sc)} modular shortcodes: {', '.join(tchp_sc[:10])}"

        def f13_shortcodes_render_html() -> str:
            assert tchp_sc, "No tchp_* shortcodes registered to render"
            sample_markup = "\n".join(
                f'[{tag} title="Тест {tag}" label="Шаг" alloy="pos61"]Содержимое модуля {tag}[/{tag}]'
                for tag in tchp_sc
            )
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "shortcode_matrix",
                    "content": sample_markup,
                }
            )
            body = res["body"]
            assert not res["diagnostics"]["errors"], f"Shortcode PHP errors: {res['diagnostics']['errors']}"
            for tag in tchp_sc:
                assert f"[{tag}" not in body, f"Unrendered shortcode tag [{tag}] leaked into output"
            assert "<div" in body or "<section" in body or "<table" in body or "<ul" in body
            return f"All {len(tchp_sc)} shortcodes rendered clean HTML"

        def f13_nested_shortcodes_work() -> str:
            assert "tchp_section_frame" in tchp_sc and "tchp_checklist" in tchp_sc, (
                "Required enclosing/nested shortcodes tchp_section_frame & tchp_checklist not registered"
            )
            raw = '[tchp_section_frame title="Раздел 1"][tchp_checklist items="Пункт А|Пункт Б"][/tchp_section_frame]'
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "shortcode_matrix",
                    "content": raw,
                }
            )
            assert "[tchp_" not in res["body"] and "Раздел 1" in res["body"] and "Пункт А" in res["body"], (
                f"Nested shortcode failed to render: {res['body'][:200]}"
            )
            return "Nested [tchp_section_frame][tchp_checklist] renders cleanly"

        def f13_modifier_allowlist() -> str:
            assert tchp_sc, "No tchp_* shortcodes registered"
            tag = "tchp_section_frame" if "tchp_section_frame" in tchp_sc else tchp_sc[0]
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "shortcode_matrix",
                    "content": f'[{tag} variant="evil_class_999" title="Заголовок"]Текст[/{tag}]',
                }
            )
            assert "evil_class_999" not in res["body"], "Arbitrary unallowlisted CSS variant leaked into HTML class"
            return "Shortcode CSS variant allowlist rejects arbitrary class names"

        def f13_no_duplicate_article_faq() -> str:
            assert tchp_sc, "No tchp_* shortcodes registered"
            raw = (
                '[tchp_zine_card title="Заголовок"]Лид[/tchp_zine_card]'
                '[tchp_step_split title="Шаг 1"]<h2>Подготовка</h2><p>Текст</p>[/tchp_step_split]'
                '[tchp_postit title="Заметка"]Совет[/tchp_postit]'
            )
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "render_template",
                    "template": "single.php",
                    "posts": [sample_wp_post(content=raw)],
                    "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                }
            )
            assert res["diagnostics"]["article_faq_count"] <= 1, (
                f"Duplicate #article-faq sections: {res['diagnostics']['article_faq_count']}"
            )
            assert not res["diagnostics"]["duplicate_dom_ids"], (
                f"Duplicate DOM IDs in modular article: {res['diagnostics']['duplicate_dom_ids']}"
            )
            return "Modular article renders unique DOM IDs and single #article-faq"

        runner.run_check("T1.F13.1", 1, "F13", "tchp-content registers >= 8 modular [tchp_*] shortcodes", f13_shortcodes_registered)
        runner.run_check("T1.F13.2", 1, "F13", "All modular shortcodes render clean HTML", f13_shortcodes_render_html)
        runner.run_check("T1.F13.3", 1, "F13", "Nested enclosing shortcodes render cleanly", f13_nested_shortcodes_work)
        runner.run_check("T1.F13.4", 1, "F13", "Shortcode CSS modifier allowlist blocks arbitrary variants", f13_modifier_allowlist)
        runner.run_check("T1.F13.5", 1, "F13", "Modular article preserves unique DOM IDs & single #article-faq", f13_no_duplicate_article_faq)

        # =====================================================================
        # F14: Snyusya Gutenberg block patterns & editor styles
        # =====================================================================
        t4_regs = theme4_reg.get("registries", {})

        def f14_pattern_count_and_category() -> str:
            cats = t4_regs.get("block_pattern_categories", [])
            pats = [p for p in t4_regs.get("block_patterns", []) if p.startswith("tochka-plavleniya/")]
            assert "tochka-plavleniya" in cats, "Missing block pattern category tochka-plavleniya"
            assert len(pats) >= 21, f"Expected >= 21 block patterns, found {len(pats)}"
            return f"Registered {len(pats)} tochka-plavleniya/* Gutenberg patterns"

        def f14_patterns_use_snyusya_classes() -> str:
            details = t4_regs.get("block_pattern_details", {})
            joined = "\n".join(str(v.get("content", "")) for v in details.values())
            snyusya_hits = [
                cls for cls in ("zine-card", "step-split", "postit-note", "tech-table-wrap", "otk-stamp", "checklist")
                if cls in joined
            ]
            assert len(snyusya_hits) >= 4, (
                f"Gutenberg patterns not adapted to Snyusya classes (only found: {snyusya_hits})"
            )
            return f"Gutenberg patterns use Snyusya classes: {snyusya_hits}"

        def f14_core_image_block_styles() -> str:
            styles = t4_regs.get("block_styles", [])
            for req in ("core/image:blueprint", "core/image:polaroid", "core/image:washi"):
                assert req in styles, f"Missing block style {req}"
            return "All 3 core/image block styles registered"

        def f14_editor_styles_include_snyusya() -> str:
            ed = t4_regs.get("editor_styles", [])
            for base_css in ("assets/css/tokens.css", "assets/css/fonts.css", "assets/css/base.css", "assets/css/article.css"):
                assert base_css in ed, f"add_editor_style missing {base_css}"
            article_css = (THEME4_DIR / "assets" / "css" / "article.css").read_text(encoding="utf-8", errors="replace")
            has_snyusya = "assets/css/snyusya.css" in ed or bool(re.search(r"\.zine-card\s*\{", article_css))
            assert has_snyusya, "add_editor_style does not load assets/css/snyusya.css or define .zine-card rules"
            return f"add_editor_style loads {len(ed)} stylesheets including Snyusya styles"

        def f14_pattern_block_balance() -> str:
            details = t4_regs.get("block_pattern_details", {})
            assert details, "No block patterns registered"
            for pname, pinfo in details.items():
                assert pinfo.get("title") and pinfo.get("content"), f"Pattern {pname} missing title/content"
            return f"All {len(details)} patterns have valid title & content"

        runner.run_check("T1.F14.1", 1, "F14", "Gutenberg registers >= 21 tochka-plavleniya/* patterns", f14_pattern_count_and_category)
        runner.run_check("T1.F14.2", 1, "F14", "Gutenberg patterns adapted to Snyusya classes", f14_patterns_use_snyusya_classes)
        runner.run_check("T1.F14.3", 1, "F14", "core/image block styles (blueprint/polaroid/washi)", f14_core_image_block_styles)
        runner.run_check("T1.F14.4", 1, "F14", "add_editor_style loads Snyusya & core CSS", f14_editor_styles_include_snyusya)
        runner.run_check("T1.F14.5", 1, "F14", "All registered Gutenberg patterns have valid metadata", f14_pattern_block_balance)

        # =====================================================================
        # F15: tchp-content REST, fingerprint & OTK preservation
        # =====================================================================
        def f15_19_meta_keys_registered() -> str:
            pm = t4_regs.get("post_meta_calls", {}).get("post", {})
            missing = [k for k in EXPECTED_19_META_KEYS if k not in pm]
            assert not missing, f"Missing tchp_* post meta keys: {missing}"
            assert pm["tchp_faq_items"][0]["type"] == "array", "tchp_faq_items must be type=array"
            return "All 19 tchp_* post meta keys registered cleanly"

        def f15_alloy_alias_normalization() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "rest_dispatch",
                    "posts": [sample_wp_post()],
                    "payload": {"post_id": 101, "body": {"meta": {"tchp_solder_alloy": "wood"}}},
                }
            )
            assert res["result"]["ok"] is True
            assert res["result"]["meta"]["tchp_solder_alloy"] == "vuda", "Alias wood -> vuda failed"
            res2 = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "rest_dispatch",
                    "posts": [sample_wp_post()],
                    "payload": {"post_id": 101, "body": {"meta": {"tchp_solder_alloy": "rose"}}},
                }
            )
            assert res2["result"]["meta"]["tchp_solder_alloy"] == "roze", "Alias rose -> roze failed"
            return "REST rest_pre_dispatch normalizes wood->vuda and rose->roze"

        def f15_sha256_parity_vector() -> str:
            res = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "contract_checks",
                    "posts": [sample_wp_post()],
                }
            )
            expected = "da915292ff91fd3c61973ce5e6e9012bc0d1e1f80770b677663f63cdee4977b0"
            actual = res["result"]["parity_hash"]
            assert actual == expected, f"SHA-256 parity mismatch: {actual} != {expected}"
            return f"SHA-256 canonical vector parity verified ({expected[:12]}...)"

        def f15_otk_verify_200() -> str:
            c = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "contract_checks",
                    "posts": [sample_wp_post()],
                }
            )
            h = c["result"]["post_hash"]
            v = wp.run(
                {
                    "theme_dir": "theme4",
                    "load_plugin": True,
                    "action": "rest_verify",
                    "posts": [sample_wp_post()],
                    "payload": {"post_id": 101, "expected_hash": h},
                }
            )
            assert v["result"]["ok"] is True and v["result"]["status"] == 200
            assert v["result"]["meta"]["tchp_review_status"] == "verified"
            assert v["result"]["meta"]["tchp_reviewed_content_hash"] == h
            return "POST /verify with matching expected_hash succeeds (200) and stamps OTK"

        def f15_rank_math_schema_ownership() -> str:
            r_none = wp.run({"theme_dir": "theme4", "load_plugin": True, "rank_math_mode": "none", "action": "inspect_registries", "posts": [sample_wp_post()], "request": {"queried_object_id": 101}})
            r_no_rs = wp.run({"theme_dir": "theme4", "load_plugin": True, "rank_math_mode": "active_no_rich_snippet", "action": "inspect_registries", "posts": [sample_wp_post()], "request": {"queried_object_id": 101}})
            r_rs = wp.run({"theme_dir": "theme4", "load_plugin": True, "rank_math_mode": "active_rich_snippet", "action": "inspect_registries", "posts": [sample_wp_post()], "request": {"queried_object_id": 101}})
            assert r_none["registries"]["schema_owner"] == "theme"
            assert r_no_rs["registries"]["schema_owner"] == "theme"
            assert r_rs["registries"]["schema_owner"] == "rank_math"
            return "tchp_should_render_theme_schema handles all 3 Rank Math modes"

        runner.run_check("T1.F15.1", 1, "F15", "All 19 tchp_* post meta keys registered", f15_19_meta_keys_registered)
        runner.run_check("T1.F15.2", 1, "F15", "REST normalizes canonical alloy aliases (wood/rose)", f15_alloy_alias_normalization)
        runner.run_check("T1.F15.3", 1, "F15", "tchp_calculate_article_hash SHA-256 reference parity", f15_sha256_parity_vector)
        runner.run_check("T1.F15.4", 1, "F15", "POST /verify 200 OK stamps verified status & hash", f15_otk_verify_200)
        runner.run_check("T1.F15.5", 1, "F15", "tchp_should_render_theme_schema 3-mode ownership", f15_rank_math_schema_ownership)

        # =====================================================================
        # F16: wp-content/themes/tchp/ full v4.0.0 + Snyusya sync
        # =====================================================================
        def f16_templates_and_version() -> str:
            req_files = [
                "style.css", "functions.php", "index.php", "front-page.php", "home.php",
                "single.php", "article.php", "category.php", "archive.php", "tag.php",
                "search.php", "page.php", "interactive.php", "page-interactive.php",
                "privacy.php", "terms.php", "cookies.php", "404.php",
                "llms.txt", "llms-full.txt", "robots.txt",
            ]
            missing = [f for f in req_files if not (WP_THEME_DIR / f).exists()]
            assert not missing, f"wp-content/themes/tchp/ missing files: {missing}"
            style_txt = (WP_THEME_DIR / "style.css").read_text(encoding="utf-8", errors="replace")
            m = re.search(r"Version:\s*(\d+)\.", style_txt)
            assert m and int(m.group(1)) >= 4, f"tchp/style.css Version < 4.0.0: {style_txt[:200]}"
            return "All 21 templates/GEO files present in tchp/ at Version >= 4.x"

        def f16_zero_mojibake() -> str:
            bad: list[str] = []
            mojibake_re = re.compile(
                r"(?:Р[ЂЃ‚ѓ„…†‡€‰Љ‹ЊЌЋЏђ‘’“”•–—™љ›њќћџЎўЈ¤¦§Ё©Є«¬®Ї°±Ііґµ¶·ё№є»јЅѕї]"
                r"|С[ЂЃ‚ѓ„…†‡€‰Љ‹ЊЌЋЏђ‘’“”•–—™љ›њќћџ]"
                r"|\ufffd)"
            )
            for p, txt in _read_all_text(WP_THEME_DIR, (".php", ".css", ".txt")).items():
                if p.name == "build.css":
                    continue
                cleaned = txt.replace("ВРЁТ", "")
                if mojibake_re.search(cleaned):
                    bad.append(str(p.relative_to(WP_THEME_DIR)))
            assert not bad, f"Mojibake detected in wp-content/themes/tchp/: {bad}"
            return "Zero mojibake across wp-content/themes/tchp/"

        def f16_asset_uri_parity() -> str:
            bad: list[str] = []
            rel_re = re.compile(r'(?:src|href)=["\']assets/', re.I)
            for p, txt in _read_all_text(WP_THEME_DIR, (".php",)).items():
                if rel_re.search(txt):
                    bad.append(str(p.relative_to(WP_THEME_DIR)))
            assert not bad, f"Broken relative src/href='assets/...' in wp-content/themes/tchp/: {bad}"
            return "All asset URIs in wp-content/themes/tchp/ use theme URI prefix"

        def f16_snyusya_assets_synced() -> str:
            assert (WP_THEME_DIR / "assets" / "img" / "mascot").exists(), "tchp/ missing assets/img/mascot/"
            fonts_txt = (WP_THEME_DIR / "assets" / "css" / "fonts.css").read_text(encoding="utf-8", errors="replace")
            assert "Unbounded" in fonts_txt, "tchp/assets/css/fonts.css missing Unbounded font"
            css_blob = _all_css_blob(WP_THEME_DIR)
            assert ".zine-card" in css_blob and ".pcb-connector" in css_blob, "tchp/ CSS missing Snyusya primitives"
            return "Snyusya fonts, mascots & CSS synced into wp-content/themes/tchp/"

        def f16_php_lint_and_loop_render() -> str:
            php_files = sorted(WP_THEME_DIR.rglob("*.php"))
            for pf in php_files:
                res = subprocess.run([resolved_php, "-l", str(pf)], capture_output=True, text=True)
                assert res.returncode == 0, f"PHP lint error in {pf.name}: {res.stderr}"
            for tpl, req_state in (
                ("front-page.php", {"is_front_page": True}),
                ("single.php", {"is_single": True, "is_singular": True, "queried_object_id": 101}),
                ("category.php", {"is_category": True, "is_archive": True, "queried_term_id": 10}),
                ("search.php", {"is_search": True, "search_query": "ПОС-61", "found_posts": 1}),
                ("page-interactive.php", {"is_page": True}),
                ("terms.php", {"is_page": True}),
            ):
                r = wp.run(
                    {
                        "theme_dir": "wp-content/themes/tchp",
                        "load_plugin": True,
                        "action": "render_template",
                        "template": tpl,
                        "posts": [sample_wp_post()],
                        "request": req_state,
                    }
                )
                assert r["status_code"] == 200 and not r["diagnostics"]["errors"], (
                    f"tchp/{tpl} render error: {r['diagnostics']['errors']}"
                )
                assert "zine-card" in r["body"] or "section-frame" in r["body"], (
                    f"tchp/{tpl} missing Snyusya UI"
                )
            return f"All {len(php_files)} PHP files lint-clean & key WP templates render Snyusya UI"

        runner.run_check("T1.F16.1", 1, "F16", "wp-content/themes/tchp/ has all v4.0.0 templates & GEO files", f16_templates_and_version)
        runner.run_check("T1.F16.2", 1, "F16", "wp-content/themes/tchp/ has zero mojibake", f16_zero_mojibake)
        runner.run_check("T1.F16.3", 1, "F16", "wp-content/themes/tchp/ has zero broken relative asset URIs", f16_asset_uri_parity)
        runner.run_check("T1.F16.4", 1, "F16", "Snyusya fonts, mascots & CSS synced in tchp/", f16_snyusya_assets_synced)
        runner.run_check("T1.F16.5", 1, "F16", "All tchp/ PHP files pass php -l & render cleanly", f16_php_lint_and_loop_render)

        # =====================================================================
        # F17: wp-content/themes/tchp/functions.php contract cleanup
        # =====================================================================
        tchp_regs = tchp_reg.get("registries", {})

        def f17_zero_meta_conflicts() -> str:
            conflicts = tchp_regs.get("post_meta_conflicts", [])
            assert not conflicts, f"Duplicate/conflicting register_post_meta detected: {conflicts}"
            pm = tchp_regs.get("post_meta_calls", {}).get("post", {})
            assert pm.get("tchp_faq_items", [{}])[0].get("type") == "array", (
                "tchp_faq_items schema type corrupted"
            )
            assert "tchp_tools_needed" not in pm, "Legacy conflicting meta tchp_tools_needed still registered"
            return "Zero register_post_meta conflicts between tchp-content & tchp/functions.php"

        def f17_no_google_fonts_enqueue() -> str:
            styles = tchp_regs.get("enqueued_styles", {})
            style_vals = styles.values() if isinstance(styles, dict) else styles
            bad = [v for v in style_vals if isinstance(v, dict) and "fonts.googleapis" in str(v.get("src", ""))]
            assert not bad, f"tchp/functions.php enqueues Google Fonts: {bad}"
            return "Zero Google Fonts styles enqueued by tchp/functions.php"

        def f17_patterns_and_editor_styles() -> str:
            pats = [p for p in tchp_regs.get("block_patterns", []) if p.startswith("tochka-plavleniya/")]
            ed = tchp_regs.get("editor_styles", [])
            assert len(pats) >= 21, f"tchp/functions.php registered only {len(pats)} patterns"
            assert ed, "tchp/functions.php missing add_editor_style()"
            return f"tchp/functions.php registers {len(pats)} patterns + {len(ed)} editor styles"

        def f17_geo_anchor_affiliate_hooks() -> str:
            res = wp.run(
                {
                    "theme_dir": "wp-content/themes/tchp",
                    "load_plugin": True,
                    "action": "contract_checks",
                    "posts": [sample_wp_post()],
                    "request": {"queried_object_id": 101},
                }
            )
            assert res["result"]["theme_schema_html"] and "TechArticle" in res["result"]["theme_schema_html"]
            assert 'sponsored' in res["result"]["affiliate_the_content"], (
                "tchp/functions.php missing 347-ФЗ the_content affiliate rel filter"
            )
            return "tchp/functions.php provides schema, GEO facts, anchors & 347-ФЗ filter"

        def f17_zero404_and_geo_init() -> str:
            r_llms = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "init_route", "request": {"uri": "/llms.txt"}})
            assert r_llms["status_code"] == 200 and "ТОЧКА ПЛАВЛЕНИЯ" in r_llms["body"]
            r_inter = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "template_redirect", "request": {"uri": "/interactive", "is_404": True}})
            assert r_inter["status_code"] == 200, f"tchp Zero-404 /interactive returned {r_inter['status_code']}"
            return "tchp/functions.php serves llms.txt init route & Zero-404 template_redirect"

        runner.run_check("T1.F17.1", 1, "F17", "Zero conflicting register_post_meta in tchp/functions.php", f17_zero_meta_conflicts)
        runner.run_check("T1.F17.2", 1, "F17", "Zero Google Fonts enqueue in tchp/functions.php", f17_no_google_fonts_enqueue)
        runner.run_check("T1.F17.3", 1, "F17", "tchp/functions.php registers >= 21 patterns & editor styles", f17_patterns_and_editor_styles)
        runner.run_check("T1.F17.4", 1, "F17", "tchp/functions.php provides schema, anchors & 347-ФЗ filter", f17_geo_anchor_affiliate_hooks)
        runner.run_check("T1.F17.5", 1, "F17", "tchp/functions.php provides llms.txt & Zero-404 redirect", f17_zero404_and_geo_init)

        # =====================================================================
        # F18: Distribution readiness & E2E quality gate
        # =====================================================================
        def f18_php_lint_theme4_and_plugin() -> str:
            targets = list(THEME4_DIR.rglob("*.php")) + [WP_PLUGIN_FILE]
            for pf in targets:
                res = subprocess.run([resolved_php, "-l", str(pf)], capture_output=True, text=True)
                assert res.returncode == 0, f"PHP lint error in {pf}: {res.stderr}"
            return f"All {len(targets)} PHP files in theme4/ & tchp-content/ pass php -l"

        def f18_json_schema_v1_1() -> str:
            import jsonschema

            schema = json.loads((REPO_ROOT / "schemas" / "article-contract-v1.1.schema.json").read_text(encoding="utf-8"))
            example = json.loads((REPO_ROOT / "schemas" / "article-example-v1.1.json").read_text(encoding="utf-8"))
            jsonschema.Draft7Validator.check_schema(schema)
            jsonschema.Draft7Validator(schema).validate(example)
            assert schema["properties"]["solder_alloy"]["enum"] == CANONICAL_ALLOYS
            return "article-contract-v1.1.schema.json & example validate cleanly"

        def f18_package_structure() -> str:
            for req in (THEME4_DIR / "style.css", THEME4_DIR / "index.php", WP_PLUGIN_FILE):
                assert req.exists(), f"Missing distribution entry file {req}"
            forbidden = [p for p in THEME4_DIR.rglob("*") if p.name in (".DS_Store", "Thumbs.db", "node_modules")]
            assert not forbidden, f"Forbidden junk files in theme4/: {forbidden}"
            return "Distribution entry files intact & clean of junk artifacts"

        def f18_git_branch_not_main() -> str:
            res = subprocess.run(["git", "rev-parse", "--abbrev-ref", "HEAD"], cwd=str(REPO_ROOT), capture_output=True, text=True)
            branch = (res.stdout or "").strip()
            assert branch and branch != "main", f"Current Git branch must not be 'main' (got '{branch}')"
            return f"Git HEAD is on non-main branch: {branch}"

        def f18_js_assets_exist_and_serve() -> str:
            scripts = re.findall(r'<script[^>]+src=["\']([^"\']+)["\']', home_resp.text + "\n" + inter_resp.text)
            local_js = sorted({s.split("?")[0] for s in scripts if s.startswith("/")})
            assert local_js, "No local JS scripts found"
            for js_path in local_js:
                r = http_request(f"{base}{js_path}")
                assert r.status == 200 and len(r.body) > 100, f"JS asset {js_path} failed ({r.status})"
            return f"All {len(local_js)} JS assets served 200 OK"

        runner.run_check("T1.F18.1", 1, "F18", "All theme4/ & tchp-content/ PHP files pass php -l", f18_php_lint_theme4_and_plugin)
        runner.run_check("T1.F18.2", 1, "F18", "article-contract-v1.1 schema & example valid", f18_json_schema_v1_1)
        runner.run_check("T1.F18.3", 1, "F18", "Distribution theme4/ & plugin structure clean", f18_package_structure)
        runner.run_check("T1.F18.4", 1, "F18", "Git active branch is not main", f18_git_branch_not_main)
        runner.run_check("T1.F18.5", 1, "F18", "All referenced local JS files return 200 OK", f18_js_assets_exist_and_serve)

    finally:
        if own_server:
            server.close()
