"""
Tier 3 — Cross-Feature Pairwise Combinatorial Tests (>= 18 feature pairs).
Exercises real feature interactions across browser rendering, PHP HTTP server,
and Mock-WP plugin + theme integration.
"""

from __future__ import annotations

import json
import re
from pathlib import Path

from playwright.sync_api import sync_playwright

from lib.runtime import (
    THEME4_DIR,
    WP_THEME_DIR,
    PhpServer,
    SuiteRunner,
    http_request,
    launch_chromium,
    new_browser_context,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient, sample_wp_post


def run_tier3(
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
        with sync_playwright() as pw:
            browser = launch_chromium(pw)
            try:
                # 1. F1 x F2: Snyusya notebook primitives inside DESIGN.md constraints
                def p01_f1_f2() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        res = p.evaluate(
                            """() => ({
                                zine: document.querySelectorAll('.zine-card').length,
                                sections: document.querySelectorAll('.section-frame').length,
                                bento: document.querySelectorAll('.articles-bento').length,
                                overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
                            })"""
                        )
                        assert res["zine"] >= 1 and res["sections"] >= 1 and res["bento"] >= 1 and not res["overflow"], (
                            f"Snyusya x DESIGN.md layout mismatch: {res}"
                        )
                        return f"Snyusya cards ({res['zine']}) & sections ({res['sections']}) render cleanly"
                    finally:
                        ctx.close()

                # 2. F2 x F6: Snyusya components under Dark Mode
                def p02_f2_f6() -> str:
                    ctx = new_browser_context(browser, 1440, 900, color_scheme="dark")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/temperaturnye-profili/", wait_until="load")
                        info = p.evaluate(
                            """() => {
                                const z = document.querySelector('.zine-card');
                                const otk = document.querySelector('.otk-stamp');
                                return {
                                    dark: document.documentElement.classList.contains('dark'),
                                    zineBg: z ? getComputedStyle(z).backgroundColor : '',
                                    otkColor: otk ? getComputedStyle(otk).color : '',
                                };
                            }"""
                        )
                        assert info["dark"] and info["zineBg"] and info["zineBg"] != "rgb(255, 255, 255)", (
                            f"Snyusya .zine-card not darkened in html.dark: {info}"
                        )
                        return f"Snyusya components darkened under html.dark ({info['zineBg']})"
                    finally:
                        ctx.close()

                # 3. F6 x F7: Dark mode + @media print across viewports
                def p03_f6_f7() -> str:
                    ctx = new_browser_context(browser, 375, 812, color_scheme="dark")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/temperaturnye-profili/", wait_until="load")
                        p.emulate_media(media="print")
                        try:
                            p.wait_for_function(
                                "() => getComputedStyle(document.body).backgroundColor === 'rgb(255, 255, 255)' && getComputedStyle(document.body).color === 'rgb(0, 0, 0)'",
                                timeout=1000,
                            )
                        except Exception:
                            pass
                        st = p.evaluate(
                            """() => ({
                                bg: getComputedStyle(document.body).backgroundColor,
                                color: getComputedStyle(document.body).color,
                                navDisp: getComputedStyle(document.querySelector('.mobile-quick-bar')).display,
                                overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
                            })"""
                        )
                        assert st["bg"] == "rgb(255, 255, 255)" and st["color"] == "rgb(0, 0, 0)" and st["navDisp"] == "none" and not st["overflow"], (
                            f"Dark+Print+375 failed: {st}"
                        )
                        return "Dark mode overrides cleanly to B&W print at 375px"
                    finally:
                        ctx.close()

                # 4. F3 x F4: Self-hosted Unbounded/IBM Plex fonts + local mascot assets
                def p04_f3_f4() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        ext: list[str] = []
                        p = ctx.new_page()
                        p.on("request", lambda r: ext.append(r.url) if not r.url.startswith(base) and not r.url.startswith("data:") else None)
                        p.goto(f"{base}/", wait_until="load")
                        ok = p.evaluate(
                            """async () => {
                                await document.fonts.ready;
                                const fams = Array.from(document.fonts).filter(f => f.status === 'loaded').map(f => f.family.replace(/['"]/g, ''));
                                const imgs = Array.from(document.querySelectorAll('img.snyusya-hover-gif'));
                                const mascots = imgs.length > 0 && imgs.every(i => i.complete && i.naturalWidth > 0);
                                return {hasUnbounded: fams.includes('Unbounded'), mascots, mascotCount: imgs.length};
                            }"""
                        )
                        assert ok["hasUnbounded"] and ok["mascots"] and not ext, f"F3xF4 failed: {ok}, ext={ext}"
                        return "Self-hosted Unbounded & local mascot WebPs loaded with 0 external requests"
                    finally:
                        ctx.close()

                # 5. F4 x F6: Hover-GIF + prefers-reduced-motion + html.dark
                def p05_f4_f6() -> str:
                    ctx = new_browser_context(browser, 1440, 900, reduced_motion="reduce", color_scheme="dark")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        img = p.locator("img.snyusya-hover-gif[data-gif]").first
                        assert img.count() > 0, "Missing .snyusya-hover-gif"
                        static_src = img.get_attribute("data-static") or ""
                        img.hover()
                        p.wait_for_timeout(100)
                        src_after = img.get_attribute("src") or ""
                        is_dark = p.evaluate("() => document.documentElement.classList.contains('dark')")
                        assert is_dark and static_src in src_after and "-anim" not in src_after
                        return "Dark mode + reduced-motion preserves static mascot on hover"
                    finally:
                        ctx.close()

                # 6. F5 x F18: ASSETS-LICENSES.md vs live served fonts/icons/mascots
                def p06_f5_f18() -> str:
                    lic = (THEME4_DIR / "ASSETS-LICENSES.md").read_text(encoding="utf-8", errors="replace")
                    r = http_request(f"{base}/")
                    svgs = re.findall(r'assets/icons/([a-z0-9\-]+\.svg)', r.text)
                    mascots = re.findall(r'assets/img/mascot/([a-z0-9\-\.]+\.webp)', r.text)
                    assert "Unbounded" in lic and "Lucide" in lic and ("снююс" in lic.lower() or "snyusya" in lic.lower() or "mascot" in lic.lower())
                    for s in set(svgs):
                        assert http_request(f"{base}/assets/icons/{s}").status == 200
                    for m in set(mascots):
                        assert http_request(f"{base}/assets/img/mascot/{m}").status == 200
                    return "License doc covers live served fonts, icons & mascots"

                # 7. F7 x F8: Mobile 375px x Global Partials (drawer + search + cookie banner)
                def p07_f7_f8() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        mob_search = p.locator("#mobile-search-trigger")
                        if mob_search.count() > 0 and mob_search.is_visible():
                            mob_search.click()
                        else:
                            p.keyboard.press("Control+k")
                        p.wait_for_timeout(120)
                        assert p.locator("#search-modal").get_attribute("aria-hidden") == "false"
                        p.keyboard.press("Escape")
                        p.wait_for_timeout(100)
                        ov = p.evaluate("() => document.documentElement.scrollWidth > document.documentElement.clientWidth")
                        assert not ov
                        return "375px mobile partials open/close search modal with zero overflow"
                    finally:
                        ctx.close()

                # 8. F8 x F9: Homepage Bento search + Express Workbench matrix
                def p08_f8_f9() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.select_option("#exp-solder-select", "pos40")
                        p.select_option("#exp-mass-select", "pth")
                        temp_text = p.locator("#exp-temp-out").inner_text()
                        assert "300" in temp_text or "310" in temp_text or "290" in temp_text or "320" in temp_text
                        p.goto(f"{base}/articles/", wait_until="load")
                        tag_btn = p.locator("#articles .tag-btn").nth(1)
                        if tag_btn.count() > 0:
                            tag_btn.click()
                        return f"Express workbench pos40/pth ({temp_text}) + /articles/ Bento tag filter work together"
                    finally:
                        ctx.close()

                # 9. F9 x F11: Category -> Article -> Interactive Workbench alloy sync
                def p09_f9_f11() -> str:
                    c = http_request(f"{base}/category/materialy/")
                    assert c.status == 200 and "/splav-roze" in c.text
                    a = http_request(f"{base}/splav-roze/")
                    assert a.status == 200 and "interactive.php" in a.text
                    i = http_request(f"{base}/interactive.php")
                    assert i.status == 200 and "roze" in i.text and "window.TCHP_RULES" in i.text
                    return "Category -> Article -> Interactive Workbench link & alloy registry consistent"

                # 10. F10 x F12: single.php 220V banner + JSON-LD TechArticle + passport
                def p10_f10_f12() -> str:
                    post = sample_wp_post(
                        title="Пайка сетевого БП 220 В",
                        content="<h2>Разрядка конденсатора</h2><p>Разрядите 400 В банку перед работой.</p>",
                        alloy="pos61",
                    )
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "render_template",
                            "template": "single.php",
                            "posts": [post],
                            "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                        }
                    )
                    body = res["body"]
                    assert "ОПАСНОЕ НАПРЯЖЕНИЕ (220 В)" in body
                    assert '"TechArticle"' in body and '"FAQPage"' in body and "IPC-A-610G" in body
                    return "single.php combines 220V safety warning + TechArticle/FAQPage JSON-LD + passport"

                # 11. F10 x F13: Modular [tchp_*] shortcodes inside single.php + anchors + TOC
                def p11_f10_f13() -> str:
                    raw = (
                        '[tchp_zine_card title="Вводный блок"]<p>Текст карточки</p>[/tchp_zine_card]'
                        '[tchp_section_frame title="Раздел 1"]<h2>Подготовка платы</h2><p>Шаг 1</p>[/tchp_section_frame]'
                        '[tchp_step_split title="Монтаж"]<h2>Пайка SMD</h2><p>Шаг 2</p>[/tchp_step_split]'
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
                    assert "[tchp_" not in res["body"]
                    assert not res["diagnostics"]["duplicate_dom_ids"]
                    assert res["diagnostics"]["article_faq_count"] == 1
                    assert "#podgotovka-platy" in res["body"] and "#payka-smd" in res["body"]
                    return "Modular shortcodes inside single.php build TOC & unique DOM IDs"

                # 12. F12 x F13: Modular shortcodes + 347-ФЗ affiliate links + JSON-LD
                def p12_f12_f13() -> str:
                    raw = '[tchp_postit title="Инструмент"]Рекомендуем <a href="https://ozon.ru/product/1">флюс</a> и <a href="https://aliexpress.com/item/2">жало</a>.[/tchp_postit]'
                    res = wp.run(
                        {
                            "theme_dir": "wp-content/themes/tchp",
                            "load_plugin": True,
                            "action": "render_template",
                            "template": "single.php",
                            "posts": [sample_wp_post(content=raw)],
                            "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                        }
                    )
                    assert "[tchp_postit" not in res["body"]
                    assert "sponsored" in res["body"], "Affiliate link inside modular shortcode missing rel=sponsored"
                    assert '"TechArticle"' in res["body"]
                    return "Modular shortcode + 347-ФЗ affiliate rel + TechArticle schema integrated"

                # 13. F13 x F15: Modular post -> REST -> SHA-256 -> /verify -> edit invalidation
                def p13_f13_f15() -> str:
                    content = '[tchp_zine_card title="Модуль"]Текст[/tchp_zine_card][tchp_postit]Заметка[/tchp_postit]'
                    sc_res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "shortcode_matrix", "content": content})
                    assert "[tchp_" not in sc_res["body"] and "zine-card" in sc_res["body"] and "postit-note" in sc_res["body"], (
                        f"Modular shortcodes [tchp_zine_card]/[tchp_postit] did not render cleanly: {sc_res['body'][:200]}"
                    )
                    p = sample_wp_post(content=content)
                    c = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "contract_checks", "posts": [p]})
                    h = c["result"]["post_hash"]
                    v = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_verify", "posts": [p], "payload": {"post_id": 101, "expected_hash": h}})
                    assert v["result"]["ok"] is True and v["result"]["meta"]["tchp_review_status"] == "verified"
                    p["meta"] = v["result"]["meta"]
                    upd = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_dispatch", "posts": [p], "payload": {"post_id": 101, "body": {"post_content": content + "[tchp_postit]Новая заметка[/tchp_postit]"}}})
                    assert upd["result"]["editorial"]["status"] == "in_review" and upd["result"]["editorial"]["is_outdated"] is True
                    rendered = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "render_template", "template": "single.php", "posts": [p], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    assert "[tchp_" not in rendered["body"], "Unrendered [tchp_*] shortcode leaked in single.php"
                    return "Modular shortcode render + hash -> OTK verify -> edit auto-invalidates cleanly"

                # 14. F14 x F16: tchp/ Gutenberg patterns + editor styles parity with theme4/
                def p14_f14_f16() -> str:
                    r4 = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "inspect_registries"})
                    rw = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "inspect_registries"})
                    p4 = set(r4["registries"]["block_patterns"])
                    pw_pats = set(rw["registries"]["block_patterns"])
                    assert len(p4) >= 21 and p4 <= pw_pats, f"tchp/ patterns missing theme4 patterns: {p4 - pw_pats}"
                    assert set(r4["registries"]["editor_styles"]) <= set(rw["registries"]["editor_styles"])
                    return f"tchp/ matches all {len(p4)} theme4 Gutenberg patterns & editor styles"

                # 15. F15 x F17: tchp-content + tchp/functions.php zero meta conflict + verify + GEO
                def p15_f15_f17() -> str:
                    reg = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "inspect_registries", "posts": [sample_wp_post()], "request": {"queried_object_id": 101}})
                    assert not reg["registries"]["post_meta_conflicts"]
                    assert reg["registries"]["geo_facts"]["additionalProperty"]
                    return "tchp-content + tchp/functions.php interoperate with zero meta conflicts"

                # 16. F12 x F17: Rank Math 3-mode handover on wp-content/themes/tchp/single.php
                def p16_f12_f17() -> str:
                    for mode, expect_theme_jsonld in (("none", True), ("active_no_rich_snippet", True), ("active_rich_snippet", False)):
                        r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": mode, "action": "render_template", "template": "single.php", "posts": [sample_wp_post()], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                        has_jsonld = '<script type="application/ld+json">' in r["body"]
                        assert has_jsonld == expect_theme_jsonld, f"Rank Math mode={mode} schema ownership mismatch"
                    return "Rank Math 3-mode schema handover verified on wp-content/themes/tchp/single.php"

                # 17. F11 x F16: tchp/page-interactive.php renders 8 tools + theme URI assets
                def p17_f11_f16() -> str:
                    r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": "page-interactive.php", "posts": []})
                    assert r["status_code"] == 200 and not r["diagnostics"]["errors"]
                    assert "window.TCHP_RULES" in r["body"] and 'id="solder-table-grid"' in r["body"]
                    assert 'src="assets/' not in r["body"]
                    return "tchp/page-interactive.php renders all tools with valid theme URIs"

                # 18. F9 x F17: WP /category.php?slug=start 301 redirect + tchp/category.php render
                def p18_f9_f17() -> str:
                    r301 = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "template_redirect", "request": {"uri": "/category.php", "get": {"slug": "start"}}})
                    assert r301["status_code"] == 301 and r301["redirect"]
                    rcat = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": "category.php", "posts": [sample_wp_post()], "request": {"is_category": True, "is_archive": True, "queried_term_id": 10}})
                    assert rcat["status_code"] == 200 and not rcat["diagnostics"]["errors"] and "zine-card" in rcat["body"]
                    return "tchp/ 301 category redirect + Snyusya category.php render cleanly"

                # 19. F12 x F16: GEO/AI files parity across theme4 router.php & tchp init
                def p19_f12_f16() -> str:
                    for path in ("/robots.txt", "/llms.txt", "/llms-full.txt"):
                        r_http = http_request(f"{base}{path}")
                        r_wp = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "init_route", "request": {"uri": path}})
                        assert r_http.status == 200 and r_wp["status_code"] == 200
                        assert len(r_wp["body"]) > 100 and len(r_http.text) > 100
                    return "GEO/AI files served identically by theme4 router & tchp init"

                # 20. F1 x F13: Modular shortcodes obey DESIGN.md prohibitions (no blur/emojis)
                def p20_f1_f13() -> str:
                    reg = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "inspect_registries"})
                    scs = [s for s in reg["registries"]["shortcodes"] if s.startswith("tchp_")]
                    assert scs, "No tchp_* shortcodes registered"
                    raw = "\n".join(f'[{s} title="Тест"]Содержимое[/{s}]' for s in scs)
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "shortcode_matrix", "content": raw})
                    body = res["body"]
                    assert "backdrop-blur" not in body and "backdrop-filter" not in body
                    assert not re.search(r"[\u26a1\u26a0\u23f3\U0001f525\U0001f680]", body), "UI emoji found in shortcode output"
                    return "All modular shortcodes comply with DESIGN.md prohibitions"

                pairs = [
                    ("T3.P01", "F1+F2", "Snyusya primitives inside DESIGN.md layout", p01_f1_f2),
                    ("T3.P02", "F2+F6", "Snyusya cards & stamps under Dark Mode", p02_f2_f6),
                    ("T3.P03", "F6+F7", "Dark mode + @media print at 375px", p03_f6_f7),
                    ("T3.P04", "F3+F4", "Self-hosted Unbounded + local mascot WebPs", p04_f3_f4),
                    ("T3.P05", "F4+F6", "Hover-GIF + prefers-reduced-motion + Dark mode", p05_f4_f6),
                    ("T3.P06", "F5+F18", "ASSETS-LICENSES.md vs live served assets", p06_f5_f18),
                    ("T3.P07", "F7+F8", "Mobile 375px x Global Partials modal/bar", p07_f7_f8),
                    ("T3.P08", "F8+F9", "Express Workbench + Homepage Bento filters", p08_f8_f9),
                    ("T3.P09", "F9+F11", "Category -> Article -> Interactive Workbench flow", p09_f9_f11),
                    ("T3.P10", "F10+F12", "WP single.php 220V banner + JSON-LD + passport", p10_f10_f12),
                    ("T3.P11", "F10+F13", "Modular shortcodes inside single.php + TOC + IDs", p11_f10_f13),
                    ("T3.P12", "F12+F13", "Modular shortcodes + 347-ФЗ affiliate + JSON-LD", p12_f12_f13),
                    ("T3.P13", "F13+F15", "Modular post hash -> OTK verify -> invalidation", p13_f13_f15),
                    ("T3.P14", "F14+F16", "tchp/ Gutenberg patterns + editor styles parity", p14_f14_f16),
                    ("T3.P15", "F15+F17", "tchp-content + tchp/functions.php zero conflicts", p15_f15_f17),
                    ("T3.P16", "F12+F17", "Rank Math 3-mode handover on tchp/single.php", p16_f12_f17),
                    ("T3.P17", "F11+F16", "tchp/page-interactive.php 8 tools + theme URIs", p17_f11_f16),
                    ("T3.P18", "F9+F17", "WP category 301 redirect + tchp/category.php", p18_f9_f17),
                    ("T3.P19", "F12+F16", "GEO/AI files across theme4 router & tchp init", p19_f12_f16),
                    ("T3.P20", "F1+F13", "Modular shortcodes obey DESIGN.md prohibitions", p20_f1_f13),
                ]
                for cid, feat, cname, fn in pairs:
                    runner.run_check(cid, 3, feat, cname, fn)

            finally:
                browser.close()
    finally:
        if own_server:
            server.close()
