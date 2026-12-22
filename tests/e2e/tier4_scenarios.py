"""
Tier 4 — Real-World Application Scenarios (9 comprehensive E2E workflows).
Directly implements TEST_INFRA.md § Real-World Application Scenarios.
"""

from __future__ import annotations

import json
import re
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

from lib.runtime import (
    THEME4_DIR,
    PhpServer,
    SuiteRunner,
    http_request,
    launch_chromium,
    new_browser_context,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient, sample_wp_post


def run_tier4(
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
                # 1. Beginner desktop journey
                def s01_beginner_desktop_journey() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        errs: list[str] = []
                        p = ctx.new_page()
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/", wait_until="load")
                        assert p.locator(".zine-card").count() >= 1, "Hero missing .zine-card"

                        # Search modal Ctrl+K -> search SAC305 -> navigate
                        p.keyboard.press("Control+k")
                        p.wait_for_timeout(100)
                        p.fill("#global-search-input", "SAC305")
                        p.wait_for_timeout(100)
                        assert "SAC305" in p.locator("#search-results-container").inner_text()
                        p.keyboard.press("Escape")

                        # Interactive Workbench tools
                        p.goto(f"{base}/interactive.php", wait_until="load")
                        for anchor in ("#temp", "#iron", "#flux-selector", "#solder-consumption"):
                            assert p.locator(anchor).count() == 1, f"Missing tool {anchor}"

                        # Article reading + checklist persistence + print media
                        p.goto(f"{base}/luzhenie-provoda/", wait_until="load")
                        cb = p.locator("input[type='checkbox']").first
                        assert cb.count() > 0, "Expected checklist checkbox on /luzhenie-provoda/"
                        cb.check()
                        p.reload(wait_until="load")
                        assert p.locator("input[type='checkbox']").first.is_checked()
                        p.emulate_media(media="print")
                        assert p.evaluate("() => getComputedStyle(document.querySelector('header')).display === 'none'")
                        assert not errs, f"Desktop journey JS errors: {errs}"
                        return "Desktop beginner journey completed end-to-end"
                    finally:
                        ctx.close()

                # 2. Mobile 375px user journey
                def s02_mobile_375_journey() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        errs: list[str] = []
                        p = ctx.new_page()
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/", wait_until="load")

                        # Express Workbench -> localStorage
                        p.select_option("#exp-solder-select", "sac305")
                        p.select_option("#exp-mass-select", "smd")
                        assert p.evaluate("() => localStorage.getItem('tp_saved_solder')") == "sac305"

                        # Cookie consent banner
                        if p.locator("#cookie-accept-btn").is_visible():
                            p.locator("#cookie-accept-btn").click()
                        assert p.evaluate("() => localStorage.getItem('tp_cookie_consent')") == "accepted"

                        # Mobile quick bar & category navigation
                        assert p.evaluate("() => getComputedStyle(document.querySelector('.mobile-quick-bar')).display !== 'none'")
                        p.goto(f"{base}/category/materialy/", wait_until="load")
                        assert p.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth")

                        # Article scroll & horizontal table containment
                        p.goto(f"{base}/interactive.php", wait_until="load")
                        assert p.evaluate("() => document.documentElement.scrollWidth <= document.documentElement.clientWidth")
                        assert not errs, f"Mobile journey JS errors: {errs}"
                        return "Mobile 375px journey completed with 0 overflow & 0 JS errors"
                    finally:
                        ctx.close()

                # 3. Author modular article assembly in WordPress
                def s03_author_modular_article_wp() -> str:
                    reg = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "inspect_registries"})
                    scs = [s for s in reg["registries"]["shortcodes"] if s.startswith("tchp_")]
                    assert len(scs) >= 8, f"Expected >= 8 modular shortcodes, got {scs}"
                    assert len([p for p in reg["registries"]["block_patterns"] if p.startswith("tochka-plavleniya/")]) >= 21

                    modular_content = (
                        '[tchp_zine_card title="Введение"]<p>Краткий вводный модуль.</p>[/tchp_zine_card]'
                        '[tchp_section_frame title="Подготовка"]<h2>Оборудование и флюс</h2>'
                        '[tchp_checklist items="Паяльник T12|Флюс NC-559"][/tchp_section_frame]'
                        '[tchp_step_split title="Пайка"]<h2>Температурный режим</h2><p>280 °C.</p>[/tchp_step_split]'
                        '[tchp_postit title="Важно"]Не перегревайте полигон.[/tchp_postit]'
                    )
                    post = sample_wp_post(content=modular_content)
                    # REST dispatch -> hash -> OTK verify -> render single.php
                    rest_res = wp.run({
                        "theme_dir": "wp-content/themes/tchp",
                        "load_plugin": True,
                        "action": "rest_dispatch",
                        "posts": [post],
                        "payload": {"post_id": 101, "body": {"post_content": modular_content, "meta": {"tchp_solder_alloy": "pos61"}}},
                    })
                    assert rest_res["result"]["ok"] is True
                    h = rest_res["result"]["hash"]
                    ver = wp.run({
                        "theme_dir": "wp-content/themes/tchp",
                        "load_plugin": True,
                        "action": "rest_verify",
                        "posts": [post],
                        "payload": {"post_id": 101, "expected_hash": h},
                    })
                    assert ver["result"]["ok"] is True and ver["result"]["status"] == 200
                    post["meta"] = ver["result"]["meta"]

                    rendered = wp.run({
                        "theme_dir": "wp-content/themes/tchp",
                        "load_plugin": True,
                        "action": "render_template",
                        "template": "single.php",
                        "posts": [post],
                        "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                    })
                    body = rendered["body"]
                    assert not rendered["diagnostics"]["errors"]
                    assert not rendered["diagnostics"]["duplicate_dom_ids"]
                    assert rendered["diagnostics"]["article_faq_count"] == 1
                    assert "[tchp_" not in body and '"TechArticle"' in body
                    assert "#oborudovanie-i-flyus" in body and "#temperaturnyy-rezhim" in body
                    return "Author modular assembly -> REST -> OTK -> WP single.php end-to-end verified"

                # 4. High-voltage 220V/400V safety article publication & rendering
                def s04_high_voltage_220v_workflow() -> str:
                    hv_content = (
                        '<h2>Первичная цепь 220 В</h2>'
                        '<p>Перед пайкой импульсного блока питания разрядите 400 В конденсатор. '
                        'Рекомендуемый <a href="https://ozon.ru/product/resistor-2w">разрядный резистор</a>.</p>'
                    )
                    post = sample_wp_post(title="Ремонт сетевого блока питания 220 В", content=hv_content)
                    c = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "contract_checks", "posts": [post]})
                    ver = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "rest_verify", "posts": [post], "payload": {"post_id": 101, "expected_hash": c["result"]["post_hash"]}})
                    assert ver["result"]["ok"] is True
                    post["meta"] = ver["result"]["meta"]
                    rendered = wp.run({
                        "theme_dir": "wp-content/themes/tchp",
                        "load_plugin": True,
                        "action": "render_template",
                        "template": "single.php",
                        "posts": [post],
                        "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                    })
                    body = rendered["body"]
                    assert "ОПАСНОЕ НАПРЯЖЕНИЕ (220 В)" in body
                    assert '"TechArticle"' in body
                    assert 'rel="sponsored nofollow noopener"' in body
                    return "220V HV workflow: OTK verify + HV banner + TechArticle + 347-ФЗ rel verified"

                # 5. Rank Math SEO handover lifecycle
                def s05_rank_math_handover_lifecycle() -> str:
                    post = sample_wp_post()
                    r_none = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": "none", "action": "render_template", "template": "single.php", "posts": [post], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    r_no_rs = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": "active_no_rich_snippet", "action": "render_template", "template": "single.php", "posts": [post], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    r_rs = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": "active_rich_snippet", "action": "render_template", "template": "single.php", "posts": [post], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    assert '<script type="application/ld+json">' in r_none["body"] and 'rel="canonical"' in r_none["body"]
                    assert '<script type="application/ld+json">' in r_no_rs["body"] and 'rel="canonical"' not in r_no_rs["body"]
                    assert '<script type="application/ld+json">' not in r_rs["body"] and 'rel="canonical"' not in r_rs["body"]

                    enr = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": "active_rich_snippet", "action": "contract_checks", "posts": [post], "request": {"is_singular": True, "queried_object_id": 101}})
                    node = enr["result"]["rank_math_enriched"][0]
                    assert "additionalProperty" in node and "citation" in node
                    return "Rank Math 3-mode handover & JSON-LD enrichment verified"

                # 6. AI/GEO crawler & LLM discovery flow
                def s06_geo_ai_discovery_flow() -> str:
                    for path in ("/robots.txt", "/llms.txt", "/llms-full.txt"):
                        r_http = http_request(f"{base}{path}")
                        r_wp = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "init_route", "request": {"uri": path}})
                        assert r_http.status == 200 and r_wp["status_code"] == 200
                        assert r_http.header("X-Robots-Tag").lower() == "all"

                    llms_txt = http_request(f"{base}/llms.txt").text
                    urls = re.findall(r"https://tochka-plavleniya\.ru([^\s\)]+)", llms_txt)
                    assert urls, "No routes found in llms.txt"
                    for u in urls:
                        parsed = urlparse("https://tochka-plavleniya.ru" + u)
                        path_only = parsed.path or "/"
                        if path_only == "/llms-full.txt":
                            continue
                        resp = http_request(f"{base}{path_only}")
                        assert resp.status == 200, f"Route {path_only} listed in llms.txt returned {resp.status}"
                        if parsed.fragment:
                            frag = parsed.fragment
                            assert f'id="{frag}"' in resp.text or f"id='{frag}'" in resp.text, (
                                f"Anchor #{frag} listed in llms.txt ({u}) missing in {path_only} HTML"
                            )
                    return f"All {len(urls)} routes & fragment anchors listed in llms.txt resolve 200 OK"

                # 7. Dark mode & reduced-motion accessibility journey
                def s07_dark_reduced_motion_journey() -> str:
                    ctx = new_browser_context(browser, 1024, 768, reduced_motion="reduce", color_scheme="light")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.locator("#theme-toggle").click()
                        for route in ("/", "/category/materialy/", "/temperaturnye-profili/", "/interactive.php"):
                            p.goto(f"{base}{route}", wait_until="load")
                            assert p.evaluate("() => document.documentElement.classList.contains('dark')"), (
                                f"html.dark lost on {route}"
                            )
                        p.goto(f"{base}/", wait_until="load")
                        img = p.locator("img.snyusya-hover-gif[data-gif]").first
                        assert img.count() > 0, "Missing .snyusya-hover-gif"
                        img.hover()
                        p.wait_for_timeout(100)
                        assert "-anim" not in (img.get_attribute("src") or "")
                        return "Dark mode & reduced-motion persisted across 4 routes"
                    finally:
                        ctx.close()

                # 8. Security & REST integrity rejection workflow
                def s08_security_rest_integrity() -> str:
                    post = sample_wp_post()
                    # Unauthenticated /verify -> 403
                    r403 = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "user_id": 0, "action": "rest_verify", "posts": [post], "payload": {"post_id": 101, "expected_hash": "x"}})
                    assert r403["result"]["status"] == 403
                    # Stale hash -> 409
                    r409 = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "rest_verify", "posts": [post], "payload": {"post_id": 101, "expected_hash": "stale"}})
                    assert r409["result"]["status"] == 409
                    # Invalid alloy & empty FAQ -> 400
                    r400 = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "rest_dispatch", "posts": [post], "payload": {"post_id": 101, "body": {"meta": {"tchp_solder_alloy": "bad", "tchp_faq_items": [{"q": "", "a": ""}]}}}})
                    assert r400["result"]["status"] == 400
                    # Unauthenticated server-only meta forge -> 403
                    r_forge = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "user_id": 0, "action": "rest_dispatch", "posts": [post], "payload": {"post_id": 101, "body": {"meta": {"tchp_reviewed_content_hash": "forged"}}}})
                    assert r_forge["result"]["ok"] is False and r_forge["result"]["status"] == 403
                    # Post-verify edit auto-invalidation -> in_review + outdated=1
                    c_hash = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "contract_checks", "posts": [post]})
                    ver = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "rest_verify", "posts": [post], "payload": {"post_id": 101, "expected_hash": c_hash["result"]["post_hash"]}})
                    assert ver["result"]["ok"] is True and ver["result"]["status"] == 200
                    post_verified = sample_wp_post()
                    post_verified["meta"] = ver["result"]["meta"]
                    upd = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "rest_dispatch", "posts": [post_verified], "payload": {"post_id": 101, "body": {"post_content": "<p>Изменено после ОТК проверки</p>"}}})
                    assert upd["result"]["ok"] is True
                    assert upd["result"]["meta"]["tchp_review_status"] == "in_review"
                    assert upd["result"]["meta"]["tchp_review_outdated"] == "1"
                    # Guest /wp/v2/users blocked
                    rg = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "user_id": 0, "action": "contract_checks", "posts": [post]})
                    assert "/wp/v2/users" not in rg["result"]["rest_endpoints_guest_keys"]
                    # Shortcode XSS neutralized across ALL registered tchp_* shortcodes
                    reg = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "inspect_registries"})
                    scs = [s for s in reg["registries"]["shortcodes"] if s.startswith("tchp_")]
                    assert scs, "No tchp_* shortcodes registered"
                    for sc in scs:
                        rxss = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "shortcode_matrix", "content": f'[{sc} title="x" onclick="alert(1)"]<script>evil()</script>[/{sc}]'})
                        assert "<script>" not in rxss["body"] and "onclick=" not in rxss["body"], (
                            f"XSS leaked in shortcode [{sc}]: {rxss['body']}"
                        )
                    return "Security & REST integrity checks (403/409/400/invalidation/users/all-shortcode-XSS) enforced"

                # 9. Compliance & multi-route resilience audit
                def s09_compliance_multi_route_resilience() -> str:
                    lic = (THEME4_DIR / "ASSETS-LICENSES.md").read_text(encoding="utf-8", errors="replace")
                    assert "Unbounded" in lic and "Lucide" in lic
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        ext: list[str] = []
                        p = ctx.new_page()
                        p.on("request", lambda r: ext.append(r.url) if not r.url.startswith(base) and not r.url.startswith("data:") else None)
                        p.goto(f"{base}/", wait_until="load")
                        assert not ext, f"External network requests detected: {ext}"
                    finally:
                        ctx.close()
                    r301 = http_request(f"{base}/bga-rebolling", follow_redirects=False)
                    assert r301.status == 301 and r301.header("Location") == "/bga-reballing/"
                    rcyr = http_request(f"{base}/category/%D1%81%D1%82%D0%B0%D1%80%D1%82-%D0%B8-%D0%B1%D0%B0%D0%B7%D0%B0/")
                    assert rcyr.status == 200
                    rcookie = http_request(f"{base}/set-cookie.php", method="POST", data={"consent": "necessary_only"})
                    assert rcookie.status == 200 and json.loads(rcookie.text)["consent"] == "necessary_only"
                    r404 = http_request(f"{base}/does-not-exist-404/")
                    assert r404.status == 404 and "ОШИБКА 404" in r404.text
                    return "License, zero-CDN, 301, Cyrillic category, set-cookie & 404 recovery verified"

                scenarios = [
                    ("T4.S01", "F1+F2+F6+F7+F8+F9+F10+F11", "Beginner desktop journey", s01_beginner_desktop_journey),
                    ("T4.S02", "F1+F2+F7+F8+F9+F10+F11", "Mobile 375px user journey", s02_mobile_375_journey),
                    ("T4.S03", "F10+F12+F13+F14+F15+F16+F17", "Author modular WP assembly & OTK", s03_author_modular_article_wp),
                    ("T4.S04", "F10+F12+F15+F16+F17", "High-voltage 220V safety workflow", s04_high_voltage_220v_workflow),
                    ("T4.S05", "F12+F15+F16+F17", "Rank Math SEO handover lifecycle", s05_rank_math_handover_lifecycle),
                    ("T4.S06", "F9+F11+F12+F16+F17", "AI/GEO crawler & LLM discovery flow", s06_geo_ai_discovery_flow),
                    ("T4.S07", "F3+F4+F6+F7+F8", "Dark mode & reduced-motion journey", s07_dark_reduced_motion_journey),
                    ("T4.S08", "F12+F13+F15+F17", "Security & REST integrity rejection", s08_security_rest_integrity),
                    ("T4.S09", "F3+F4+F5+F9+F11+F18", "Compliance & multi-route resilience", s09_compliance_multi_route_resilience),
                ]
                for sid, feat, sname, fn in scenarios:
                    runner.run_check(sid, 4, feat, sname, fn)

            finally:
                browser.close()
    finally:
        if own_server:
            server.close()
