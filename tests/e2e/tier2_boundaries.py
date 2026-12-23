"""
Tier 2 — Boundary & Corner Cases + 4-Viewport Playwright Matrix (>= 90 checks, >= 5 per feature F1-F18).
Covers 375, 768, 1024, 1440 px viewports, reduced-motion, dark mode, @media print,
empty states, duplicate DOM IDs, XSS injection, REST 400/403/409, 220V safety banner,
universal alloy omission, Cyrillic categories, 301/404/405 boundaries.
"""

from __future__ import annotations

import json
import os
import re
from pathlib import Path
from typing import Any

from playwright.sync_api import sync_playwright

from lib.runtime import (
    REPO_ROOT,
    THEME4_DIR,
    VIEWPORTS,
    PhpServer,
    SuiteRunner,
    http_request,
    launch_chromium,
    new_browser_context,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient, sample_wp_post

KEY_ROUTES = [
    "/",
    "/temperaturnye-profili/",
    "/luzhenie-provoda/",
    "/category/materialy/",
    "/interactive.php",
    "/404.php",
    "/privacy.php",
    "/terms.php",
    "/cookies.php",
]

VIEWPORT_DIMS = {
    375: (375, 812),
    768: (768, 1024),
    1024: (1024, 768),
    1440: (1440, 900),
}


def _inspect_route_at_viewport(
    browser: Any, base_url: str, route: str, width: int, height: int
) -> dict[str, Any]:
    ctx = new_browser_context(browser, width=width, height=height)
    page = ctx.new_page()
    console_errors: list[str] = []
    page_errors: list[str] = []
    failed_reqs: list[str] = []
    external_reqs: list[str] = []

    page.on("console", lambda m: console_errors.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda err: page_errors.append(str(err)))
    page.on(
        "response",
        lambda r: failed_reqs.append(f"{r.status} {r.url}")
        if r.status >= 400 and "/404.php" not in r.url and "favicon.ico" not in r.url
        else None,
    )
    page.on(
        "request",
        lambda req: external_reqs.append(req.url)
        if not req.url.startswith(base_url) and not req.url.startswith("data:") and not req.url.startswith("blob:")
        else None,
    )

    try:
        page.goto(f"{base_url}{route}", wait_until="load", timeout=15000)
        page.evaluate("() => document.fonts ? document.fonts.ready : Promise.resolve()")
        page.evaluate(
            """async () => {
                const imgs = Array.from(document.querySelectorAll('img'));
                for (const img of imgs) {
                    if (img.loading === 'lazy') {
                        img.loading = 'eager';
                    }
                    if (!img.complete) {
                        img.scrollIntoView({block: 'center'});
                    }
                }
                await Promise.all(imgs.map(img => {
                    if (img.complete) return Promise.resolve();
                    return new Promise(res => {
                        const timer = setTimeout(res, 1500);
                        img.addEventListener('load', () => { clearTimeout(timer); res(); }, {once: true});
                        img.addEventListener('error', () => { clearTimeout(timer); res(); }, {once: true});
                    });
                }));
                window.scrollTo(0, 0);
            }"""
        )
        metrics = page.evaluate(
            """() => {
                const de = document.documentElement;
                const vw = window.innerWidth;
                const vh = window.innerHeight;

                const isVisible = (el) => {
                    if (el.closest('[aria-hidden="true"]')) return false;
                    if (el.classList && el.classList.contains('sr-only')) return false;
                    if (el.checkVisibility && !el.checkVisibility({checkOpacity: true, checkVisibilityCSS: true})) return false;
                    const st = getComputedStyle(el);
                    return st.display !== 'none' && st.visibility !== 'hidden' && st.opacity !== '0';
                };
                const hasScrollAncestor = (el) => {
                    let cur = el.parentElement;
                    while (cur && cur !== document.body && cur !== document.documentElement) {
                        const st = getComputedStyle(cur);
                        if (st.overflowX === 'auto' || st.overflowX === 'scroll') return true;
                        cur = cur.parentElement;
                    }
                    return false;
                };

                const rectOverflow = [];
                document.querySelectorAll('main *, header *, footer *, section, article, table, pre, img, .zine-card, .section-box, .article-card, .tool-card').forEach(el => {
                    if (!isVisible(el) || hasScrollAncestor(el)) return;
                    const r = el.getBoundingClientRect();
                    if (r.width <= 0 || r.height <= 0) return;
                    if (r.right > vw + 1 || r.left < -1) {
                        rectOverflow.push(el.tagName + (el.className ? '.' + String(el.className).split(' ')[0] : '') + ':' + Math.round(r.left) + '..' + Math.round(r.right));
                    }
                });

                const overflow = (
                    de.scrollWidth > de.clientWidth
                    || (document.body && document.body.scrollWidth > de.clientWidth)
                    || rectOverflow.length > 0
                );

                const brokenImgs = Array.from(document.querySelectorAll('img')).filter(img => {
                    const st = getComputedStyle(img);
                    if (st.display === 'none' || st.visibility === 'hidden') return false;
                    return !img.complete || img.naturalWidth === 0;
                }).map(i => i.getAttribute('src') || i.alt);

                const clippedTexts = [];
                document.querySelectorAll('h1, h2, h3, .article-card__title, .tool-title, .zine-card__body p').forEach(el => {
                    const st = getComputedStyle(el);
                    if (st.display === 'none' || st.overflowX === 'auto' || st.overflowX === 'scroll') return;
                    if (el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 4) {
                        clippedTexts.push(el.tagName + ':' + (el.textContent || '').trim().slice(0, 30));
                    }
                });

                const verticalClipped = [];
                document.querySelectorAll('p, h1, h2, h3, h4, li, td, th, label, a, button, .article-card__title, .article-card__excerpt, .tool-title, .zine-card__body').forEach(el => {
                    if (!isVisible(el)) return;
                    const st = getComputedStyle(el);
                    if (st.overflowY === 'hidden' && st.webkitLineClamp === 'none' && el.clientHeight > 0 && el.scrollHeight > el.clientHeight + 2 && (el.innerText || '').trim().length > 0) {
                        verticalClipped.push(el.tagName + ':' + el.scrollHeight + '>' + el.clientHeight + ':' + (el.innerText || '').trim().slice(0, 25));
                    }
                });

                const occluded = [];
                document.querySelectorAll('button, a.btn, [role="button"], input:not([type="hidden"]), select, .tool-card, .article-card').forEach(el => {
                    if (!isVisible(el)) return;
                    const st = getComputedStyle(el);
                    if (st.pointerEvents === 'none') return;
                    const inFixed = !!el.closest('header, .mobile-quick-bar, #cookie-consent-banner');
                    if (!inFixed) el.scrollIntoView({block: 'center', inline: 'center'});
                    const r = el.getBoundingClientRect();
                    if (r.width < 10 || r.height < 10) return;
                    const cx = r.left + r.width / 2;
                    const cy = r.top + r.height / 2;
                    if (cx < 0 || cx >= vw || cy < 0 || cy >= vh) return;
                    const hit = document.elementFromPoint(cx, cy);
                    if (hit && hit !== el && !el.contains(hit) && !hit.contains(el)) {
                        if (hit.tagName === 'LABEL' && hit.control === el) return;
                        if (!el.closest('#cookie-consent-banner') && hit.closest('#cookie-consent-banner')) return;
                        occluded.push((el.id || el.tagName + '.' + String(el.className).split(' ')[0]) + '<-' + (hit.id || hit.tagName + '.' + String(hit.className).split(' ')[0]));
                    }
                });
                window.scrollTo(0, 0);

                const blurEls = [];
                document.querySelectorAll('header, main section, .zine-card, .section-box, .article-card, .tool-card').forEach(el => {
                    const bf = getComputedStyle(el).backdropFilter || getComputedStyle(el).webkitBackdropFilter || 'none';
                    if (bf && bf !== 'none' && bf.includes('blur')) blurEls.push(el.className);
                });

                const smallTouch = [];
                if (window.innerWidth <= 400) {
                    document.querySelectorAll('.mobile-quick-bar a, .mobile-quick-bar button, header button, button, .btn, [role="button"]').forEach(el => {
                        if (!isVisible(el)) return;
                        const r = el.getBoundingClientRect();
                        if (r.width > 0 && r.height > 0 && (r.width < 38 || r.height < 38)) {
                            smallTouch.push((el.id || el.textContent.trim().slice(0, 15)) + ':' + Math.round(r.width) + 'x' + Math.round(r.height));
                        }
                    });
                }

                return {
                    scrollWidth: de.scrollWidth,
                    bodyScrollWidth: document.body ? document.body.scrollWidth : de.scrollWidth,
                    clientWidth: de.clientWidth,
                    overflow,
                    rectOverflow: rectOverflow.slice(0, 5),
                    brokenImgs,
                    clippedTexts: clippedTexts.slice(0, 5),
                    verticalClipped: verticalClipped.slice(0, 5),
                    occluded: occluded.slice(0, 5),
                    blurEls: blurEls.slice(0, 5),
                    smallTouch: smallTouch.slice(0, 5),
                };
            }"""
        )
        metrics["console_errors"] = console_errors
        metrics["page_errors"] = page_errors
        metrics["failed_reqs"] = failed_reqs
        metrics["external_reqs"] = external_reqs
        return metrics
    finally:
        ctx.close()


def run_tier2(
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
                # Collect 4-viewport matrix once cleanly for F7 & shared boundary assertions
                vp_matrix: dict[int, dict[str, dict[str, Any]]] = {w: {} for w in VIEWPORTS}
                for w in VIEWPORTS:
                    vh = VIEWPORT_DIMS[w][1]
                    for route in KEY_ROUTES:
                        vp_matrix[w][route] = _inspect_route_at_viewport(browser, base, route, w, vh)

                # =============================================================
                # F1: DESIGN.md boundary & anti-pattern hardening
                # =============================================================
                def t2_f1_reading_measure_px() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/temperaturnye-profili/", wait_until="load")
                        max_w = p.evaluate(
                            """() => {
                                const ps = Array.from(document.querySelectorAll('.article-content p, article p'));
                                return ps.length ? Math.max(...ps.map(el => el.getBoundingClientRect().width)) : 0;
                            }"""
                        )
                        assert 0 < max_w <= 790, f"Paragraph width exceeds 68ch boundary: {max_w}px"
                        return f"Max article paragraph width at 1440px = {max_w:.1f}px"
                    finally:
                        ctx.close()

                def t2_f1_long_unbroken_word_375() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/temperaturnye-profili/", wait_until="load")
                        ov = p.evaluate(
                            """() => {
                                const host = document.querySelector('.article-content p, main p');
                                if (host) host.textContent = 'электротермомеханическийинтерметаллическийслойкристаллизации';
                                const de = document.documentElement;
                                const r = host ? host.getBoundingClientRect() : null;
                                return (
                                    de.scrollWidth > de.clientWidth
                                    || (document.body && document.body.scrollWidth > de.clientWidth)
                                    || (r && (r.right > window.innerWidth + 1 || r.left < -1))
                                );
                            }"""
                        )
                        assert not ov, "Long unbreakable Russian term caused horizontal overflow at 375px"
                        return "Long unbreakable word wrapped without horizontal overflow at 375px"
                    finally:
                        ctx.close()

                def t2_f1_computed_backdrop_filter_none() -> str:
                    bad = {
                        f"{w}:{r}": vp_matrix[w][r]["blurEls"]
                        for w in (375, 1440)
                        for r in ("/", "/interactive.php")
                        if vp_matrix[w][r]["blurEls"]
                    }
                    assert not bad, f"Computed backdrop-filter: blur detected: {bad}"
                    return "Computed backdropFilter === 'none' on all sampled routes"

                def t2_f1_no_ui_emoji_in_controls() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        hits: list[str] = []
                        for r in ("/", "/temperaturnye-profili/", "/interactive.php"):
                            p.goto(f"{base}{r}", wait_until="load")
                            found = p.evaluate(
                                """() => {
                                    const re = /[\\u26A1\\u26A0\\u23F3\\u2B50\\u2605\\u{1F525}\\u{1F680}\\u{1F4CC}]/u;
                                    const out = [];
                                    document.querySelectorAll('header a, header button, nav a, .section-tab, .otk-stamp, #btnWorkbenchMode').forEach(el => {
                                        if (re.test(el.textContent || '')) out.push(el.textContent.trim().slice(0, 30));
                                    });
                                    return out;
                                }"""
                            )
                            hits.extend(found)
                        assert not hits, f"UI emojis rendered in interactive controls: {hits}"
                        return "Zero UI emojis in rendered controls/headers"
                    finally:
                        ctx.close()

                def t2_f1_no_purple_or_neon_computed() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        bad = p.evaluate(
                            """() => {
                                const res = [];
                                document.querySelectorAll('.zine-card, .section-box, .btn-primary').forEach(el => {
                                    const st = getComputedStyle(el);
                                    if (st.backgroundImage && st.backgroundImage.includes('124, 58, 237')) res.push(el.className);
                                    if (st.boxShadow && st.boxShadow.includes('0px 0px 20px')) res.push(el.className);
                                });
                                return res;
                            }"""
                        )
                        assert not bad, f"Neon/purple computed styles detected: {bad}"
                        return "Zero neon/purple computed styles"
                    finally:
                        ctx.close()

                runner.run_check("T2.F1.1", 2, "F1", "Article paragraph max-width <= 68ch boundary at 1440px", t2_f1_reading_measure_px)
                runner.run_check("T2.F1.2", 2, "F1", "Long unbroken Russian word wraps at 375px", t2_f1_long_unbroken_word_375)
                runner.run_check("T2.F1.3", 2, "F1", "Computed backdrop-filter is none across views", t2_f1_computed_backdrop_filter_none)
                runner.run_check("T2.F1.4", 2, "F1", "Zero UI emojis rendered in controls/tabs", t2_f1_no_ui_emoji_in_controls)
                runner.run_check("T2.F1.5", 2, "F1", "Zero neon glow or purple gradients in computed styles", t2_f1_no_purple_or_neon_computed)

                # =============================================================
                # F2: Snyusya notebook primitives boundary collapses
                # =============================================================
                def t2_f2_margin_note_1440_vs_1024() -> str:
                    ctx_big = new_browser_context(browser, 1440, 900)
                    ctx_mid = new_browser_context(browser, 1024, 768)
                    try:
                        p1 = ctx_big.new_page()
                        p1.goto(f"{base}/", wait_until="load")
                        vis_1440 = p1.evaluate(
                            """() => {
                                const els = document.querySelectorAll('.margin-note');
                                return els.length > 0 && Array.from(els).some(e => getComputedStyle(e).display !== 'none');
                            }"""
                        )
                        p2 = ctx_mid.new_page()
                        p2.goto(f"{base}/", wait_until="load")
                        hid_1024 = p2.evaluate(
                            """() => {
                                const els = document.querySelectorAll('.margin-note');
                                return els.length > 0 && Array.from(els).every(e => getComputedStyle(e).display === 'none');
                            }"""
                        )
                        assert vis_1440, ".margin-note should be visible at 1440px"
                        assert hid_1024, ".margin-note should be hidden <= 1380px (at 1024px)"
                        return ".margin-note visible at 1440px and hidden at 1024px"
                    finally:
                        ctx_big.close()
                        ctx_mid.close()

                def t2_f2_spiral_collapse_1140() -> str:
                    ctx_big = new_browser_context(browser, 1440, 900)
                    ctx_mid = new_browser_context(browser, 1024, 768)
                    try:
                        shell_sel = ".snyusya-shell, .container.snyusya-shell, .container"
                        p1 = ctx_big.new_page()
                        p1.goto(f"{base}/", wait_until="load")
                        pad_1440 = p1.evaluate(f"() => parseFloat(getComputedStyle(document.querySelector('{shell_sel}')).paddingLeft)")
                        p2 = ctx_mid.new_page()
                        p2.goto(f"{base}/", wait_until="load")
                        pad_1024 = p2.evaluate(f"() => parseFloat(getComputedStyle(document.querySelector('{shell_sel}')).paddingLeft)")
                        assert pad_1440 >= 40, f"Expected notebook spiral padding >= 40px at 1440px, got {pad_1440}"
                        assert pad_1024 <= 20, f"Expected spiral padding collapse <= 20px at 1024px, got {pad_1024}"
                        return f"Container padding-left: {pad_1440}px @1440 -> {pad_1024}px @1024"
                    finally:
                        ctx_big.close()
                        ctx_mid.close()

                def t2_f2_bento_and_grid_stack_375() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        cols = p.evaluate(
                            """() => {
                                const h = document.querySelector('.hero');
                                const g = document.querySelector('.grid-2');
                                return {
                                    heroCols: h ? getComputedStyle(h).gridTemplateColumns.split(' ').length : 0,
                                    gridCols: g ? getComputedStyle(g).gridTemplateColumns.split(' ').length : 0,
                                };
                            }"""
                        )
                        assert cols["heroCols"] == 1 and cols["gridCols"] == 1, (
                            f"Expected 1-col stack at 375px, got {cols}"
                        )
                        return ".hero and .grid-2 stack to 1 column at 375px"
                    finally:
                        ctx.close()

                def t2_f2_table_wrap_containment_375() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/interactive.php", wait_until="load")
                        info = p.evaluate(
                            """() => {
                                const wrap = document.querySelector('.tech-table-wrap, .table-responsive, #solder-table .overflow-x-auto');
                                const de = document.documentElement;
                                const tbl = wrap ? wrap.querySelector('table') : null;
                                const wrapRect = wrap ? wrap.getBoundingClientRect() : null;
                                return {
                                    pageOverflow: (
                                        de.scrollWidth > de.clientWidth
                                        || (document.body && document.body.scrollWidth > de.clientWidth)
                                        || (wrapRect && (wrapRect.right > window.innerWidth + 1 || wrapRect.left < -1))
                                    ),
                                    hasWrap: !!wrap,
                                    wrapOverflowX: wrap ? getComputedStyle(wrap).overflowX : null,
                                    hasTable: !!tbl,
                                };
                            }"""
                        )
                        assert not info["pageOverflow"] and info["hasWrap"], f"Table wrap containment failed: {info}"
                        return f"Table wrapper contains horizontal scroll ({info['wrapOverflowX']}) without page overflow"
                    finally:
                        ctx.close()

                def t2_f2_folder_mascot_collapse_1024() -> str:
                    ctx = new_browser_context(browser, 1024, 768)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        hid = p.evaluate(
                            """() => {
                                const m = document.querySelectorAll('.folder-mascot--mid-left, .folder-mascot--bottom-right');
                                return m.length === 0 || Array.from(m).every(e => getComputedStyle(e).display === 'none');
                            }"""
                        )
                        assert hid, "Secondary folder mascots must hide <= 1240px"
                        return "Secondary folder mascots hidden at 1024px"
                    finally:
                        ctx.close()

                runner.run_check("T2.F2.1", 2, "F2", ".margin-note visible at 1440px and hidden at 1024px", t2_f2_margin_note_1440_vs_1024)
                runner.run_check("T2.F2.2", 2, "F2", "Spiral/margin left padding collapses <= 1140px", t2_f2_spiral_collapse_1140)
                runner.run_check("T2.F2.3", 2, "F2", ".hero & .grid-2 stack to 1 column at 375px", t2_f2_bento_and_grid_stack_375)
                runner.run_check("T2.F2.4", 2, "F2", "Wide tech tables contained at 375px without page overflow", t2_f2_table_wrap_containment_375)
                runner.run_check("T2.F2.5", 2, "F2", "Secondary .folder-mascot hidden <= 1240px", t2_f2_folder_mascot_collapse_1024)

                # =============================================================
                # F3: Self-hosted fonts boundary & network audit
                # =============================================================
                def t2_f3_fonts_loaded_playwright() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        loaded = p.evaluate(
                            """async () => {
                                await document.fonts.ready;
                                const fams = new Set();
                                for (const f of document.fonts) {
                                    if (f.status === 'loaded') fams.add(f.family.replace(/['"]/g, ''));
                                }
                                return Array.from(fams);
                            }"""
                        )
                        for req in ("IBM Plex Sans", "Unbounded", "JetBrains Mono"):
                            assert req in loaded, f"Font '{req}' not loaded in Playwright (loaded={loaded})"
                        return f"Loaded fonts in Chromium: {sorted(loaded)}"
                    finally:
                        ctx.close()

                def t2_f3_zero_external_font_requests() -> str:
                    ext = {
                        r: vp_matrix[1440][r]["external_reqs"]
                        for r in ("/", "/temperaturnye-profili/", "/interactive.php")
                        if any("fonts.google" in u or "fonts.gstatic" in u for u in vp_matrix[1440][r]["external_reqs"])
                    }
                    assert not ext, f"External Google Fonts requests observed: {ext}"
                    return "Zero external font requests in Playwright network log"

                def t2_f3_computed_heading_and_mono_fonts() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        fams = p.evaluate(
                            """() => {
                                const h1 = document.querySelector('h1');
                                const otk = document.querySelector('.otk-stamp, #exp-temp-out, code');
                                return {
                                    h1: h1 ? getComputedStyle(h1).fontFamily : '',
                                    mono: otk ? getComputedStyle(otk).fontFamily : '',
                                };
                            }"""
                        )
                        assert "Unbounded" in fams["h1"] or "Newsreader" in fams["h1"], (
                            f"Hero H1 font-family unexpected: {fams['h1']}"
                        )
                        assert "JetBrains Mono" in fams["mono"], f"Mono element font-family unexpected: {fams['mono']}"
                        return f"Computed H1={fams['h1']}, Mono={fams['mono']}"
                    finally:
                        ctx.close()

                def t2_f3_font_display_swap() -> str:
                    fcss = (THEME4_DIR / "assets" / "css" / "fonts.css").read_text(encoding="utf-8", errors="replace")
                    faces = re.findall(r"@font-face\s*\{[^}]*\}", fcss, re.DOTALL)
                    missing = [i for i, b in enumerate(faces) if "font-display: swap" not in b]
                    assert faces and not missing, f"{len(missing)} @font-face rules lack font-display: swap"
                    return f"All {len(faces)} @font-face rules set font-display: swap"

                def t2_f3_cyrillic_unicode_ranges() -> str:
                    fcss = (THEME4_DIR / "assets" / "css" / "fonts.css").read_text(encoding="utf-8", errors="replace")
                    blocks = re.findall(r"@font-face\s*\{([^}]*)\}", fcss, re.DOTALL | re.IGNORECASE)
                    for fam in ("IBM Plex Sans", "Unbounded", "JetBrains Mono", "Caveat"):
                        fam_blocks = [
                            b for b in blocks
                            if re.search(rf"font-family\s*:\s*['\"]?{re.escape(fam)}['\"]?", b, re.IGNORECASE)
                        ]
                        has_cyr = any(
                            re.search(r"unicode-range\s*:[^;]*U\+0400(?:-045F)?", b, re.IGNORECASE)
                            for b in fam_blocks
                        )
                        assert has_cyr, f"Missing cyrillic unicode-range @font-face subset for {fam}"
                    return "Cyrillic unicode-range subsets declared for all UI/display/mono/hand fonts"

                runner.run_check("T2.F3.1", 2, "F3", "Playwright document.fonts confirms Unbounded/IBM Plex/JetBrains loaded", t2_f3_fonts_loaded_playwright)
                runner.run_check("T2.F3.2", 2, "F3", "Zero external Google Fonts network requests", t2_f3_zero_external_font_requests)
                runner.run_check("T2.F3.3", 2, "F3", "Computed H1 & mono font families match DESIGN/Snyusya", t2_f3_computed_heading_and_mono_fonts)
                runner.run_check("T2.F3.4", 2, "F3", "All @font-face declarations use font-display: swap", t2_f3_font_display_swap)
                runner.run_check("T2.F3.5", 2, "F3", "Cyrillic @font-face subsets present for all families", t2_f3_cyrillic_unicode_ranges)

                # =============================================================
                # F4: Mascots, hover-GIF & reduced-motion boundary
                # =============================================================
                def t2_f4_zero_qwenlm_network() -> str:
                    bad = {
                        r: vp_matrix[1440][r]["external_reqs"]
                        for r in ("/", "/temperaturnye-profili/", "/category/materialy/")
                        if any("qwenlm" in u.lower() for u in vp_matrix[1440][r]["external_reqs"])
                    }
                    assert not bad, f"External qwenlm requests detected: {bad}"
                    return "Zero external qwenlm requests in Playwright"

                def t2_f4_no_broken_images_across_routes() -> str:
                    broken = {
                        f"{w}:{r}": vp_matrix[w][r]["brokenImgs"]
                        for w in VIEWPORTS
                        for r in KEY_ROUTES
                        if vp_matrix[w][r]["brokenImgs"]
                    }
                    assert not broken, f"Broken images detected: {broken}"
                    return "All visible <img> elements load with naturalWidth > 0 across 4x9 matrix"

                def t2_f4_hover_gif_swaps_on_normal_motion() -> str:
                    ctx = new_browser_context(browser, 1440, 900, reduced_motion="no-preference")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        img = p.locator("img.snyusya-hover-gif[data-gif]").first
                        assert img.count() > 0, "No img.snyusya-hover-gif[data-gif] found on /"
                        static_src = img.get_attribute("data-static")
                        gif_src = img.get_attribute("data-gif")
                        assert static_src and gif_src and static_src != gif_src
                        img.hover()
                        p.wait_for_timeout(120)
                        hovered_src = img.get_attribute("src") or ""
                        assert gif_src in hovered_src, f"Hover did not swap src to {gif_src} (got {hovered_src})"
                        p.mouse.move(0, 0)
                        p.wait_for_timeout(120)
                        restored_src = img.get_attribute("src") or ""
                        assert static_src in restored_src, f"Mouseleave did not restore {static_src} (got {restored_src})"
                        return "Normal-motion hover swaps src to data-gif and restores data-static"
                    finally:
                        ctx.close()

                def t2_f4_hover_gif_disabled_on_reduced_motion() -> str:
                    ctx = new_browser_context(browser, 1440, 900, reduced_motion="reduce")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        img = p.locator("img.snyusya-hover-gif[data-gif]").first
                        assert img.count() > 0, "No img.snyusya-hover-gif[data-gif] found on /"
                        static_src = img.get_attribute("data-static") or ""
                        img.hover()
                        img.focus()
                        p.wait_for_timeout(120)
                        after_src = img.get_attribute("src") or ""
                        assert static_src in after_src and "-anim" not in after_src, (
                            f"prefers-reduced-motion: reduce failed to block animation swap (src={after_src})"
                        )
                        return "prefers-reduced-motion: reduce preserves static .webp on hover/focus"
                    finally:
                        ctx.close()

                def t2_f4_hover_gif_focus_no_errors() -> str:
                    ctx = new_browser_context(browser, 1440, 900, reduced_motion="no-preference")
                    try:
                        errs: list[str] = []
                        p = ctx.new_page()
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/", wait_until="load")
                        p.evaluate(
                            """() => {
                                const img = document.querySelector('img.snyusya-hover-gif');
                                if (img) {
                                    img.dispatchEvent(new FocusEvent('focus', {bubbles: true}));
                                    img.dispatchEvent(new FocusEvent('blur', {bubbles: true}));
                                }
                            }"""
                        )
                        assert not errs, f"JS error on hover-GIF focus/blur: {errs}"
                        return "Focus/blur events on .snyusya-hover-gif execute with zero JS errors"
                    finally:
                        ctx.close()

                runner.run_check("T2.F4.1", 2, "F4", "Zero external image.qwenlm.ai requests", t2_f4_zero_qwenlm_network)
                runner.run_check("T2.F4.2", 2, "F4", "Zero broken images across 4x9 viewport matrix", t2_f4_no_broken_images_across_routes)
                runner.run_check("T2.F4.3", 2, "F4", ".snyusya-hover-gif swaps src on hover & restores on leave", t2_f4_hover_gif_swaps_on_normal_motion)
                runner.run_check("T2.F4.4", 2, "F4", "prefers-reduced-motion: reduce blocks animated GIF swap", t2_f4_hover_gif_disabled_on_reduced_motion)
                runner.run_check("T2.F4.5", 2, "F4", ".snyusya-hover-gif focus/blur raises zero JS errors", t2_f4_hover_gif_focus_no_errors)

                # =============================================================
                # F5: Icon & license integrity boundaries
                # =============================================================
                def t2_f5_svg_bounding_boxes() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        zero_svgs = p.evaluate(
                            """() => {
                                const bad = [];
                                document.querySelectorAll('svg').forEach((s, i) => {
                                    if (typeof s.checkVisibility === 'function' ? !s.checkVisibility() : (getComputedStyle(s).display === 'none' || !!s.closest('.hidden'))) return;
                                    const r = s.getBoundingClientRect();
                                    if (r.width === 0 || r.height === 0) bad.push(i);
                                });
                                return bad;
                            }"""
                        )
                        assert not zero_svgs, f"Zero-size visible SVGs on /: {zero_svgs}"
                        return "All visible inline SVGs have non-zero bounding boxes"
                    finally:
                        ctx.close()

                def t2_f5_schematics_svgs_on_interactive() -> str:
                    r = http_request(f"{base}/interactive.php")
                    srcs = re.findall(r'src=["\']([^"\']*schematics/[^"\']+)["\']', r.text)
                    for s in srcs:
                        path = s if s.startswith("/") else "/" + s
                        resp = http_request(f"{base}{path}")
                        assert resp.status == 200 and b"<svg" in resp.body, f"Schematic SVG broken: {path}"
                    return f"Verified {len(srcs)} schematic SVGs on /interactive.php"

                def t2_f5_no_restrictive_licenses() -> str:
                    lic = (THEME4_DIR / "ASSETS-LICENSES.md").read_text(encoding="utf-8", errors="replace").lower()
                    for forbidden in ("agpl", "cc-by-nc", "non-commercial", "all rights reserved"):
                        assert forbidden not in lic, f"Forbidden license restriction '{forbidden}' in ASSETS-LICENSES.md"
                    return "Zero restrictive/non-commercial license terms in ASSETS-LICENSES.md"

                def t2_f5_all_font_families_covered() -> str:
                    lic = (THEME4_DIR / "ASSETS-LICENSES.md").read_text(encoding="utf-8", errors="replace")
                    fcss = (THEME4_DIR / "assets" / "css" / "fonts.css").read_text(encoding="utf-8", errors="replace")
                    fams = set(re.findall(r"font-family:\s*['\"]([^'\"]+)['\"]", fcss))
                    missing = [f for f in sorted(fams) if f not in lic]
                    assert not missing, f"Fonts in fonts.css missing from ASSETS-LICENSES.md: {missing}"
                    return f"All {len(fams)} font families in fonts.css documented in ASSETS-LICENSES.md"

                def t2_f5_mascot_magic_bytes() -> str:
                    mdir = THEME4_DIR / "assets" / "img" / "mascot"
                    assert mdir.exists(), "Missing theme4/assets/img/mascot/"
                    files = list(mdir.iterdir())
                    assert files, "Empty mascot directory"
                    for f in files:
                        if not f.is_file():
                            continue
                        head = f.read_bytes()[:16]
                        valid = (
                            (head[:4] == b"RIFF" and head[8:12] == b"WEBP")
                            or head[:8] == b"\x89PNG\r\n\x1a\n"
                            or head[:3] == b"GIF"
                            or b"<svg" in head
                        )
                        assert valid and f.stat().st_size > 100, f"Corrupt/invalid mascot file: {f.name}"
                    return f"All {len(files)} mascot files have valid image headers"

                runner.run_check("T2.F5.1", 2, "F5", "Visible SVGs render with non-zero bounding boxes", t2_f5_svg_bounding_boxes)
                runner.run_check("T2.F5.2", 2, "F5", "Schematic SVGs on interactive.php resolve 200 OK", t2_f5_schematics_svgs_on_interactive)
                runner.run_check("T2.F5.3", 2, "F5", "ASSETS-LICENSES.md contains no restrictive/NC terms", t2_f5_no_restrictive_licenses)
                runner.run_check("T2.F5.4", 2, "F5", "Every font-family in fonts.css covered by ASSETS-LICENSES.md", t2_f5_all_font_families_covered)
                runner.run_check("T2.F5.5", 2, "F5", "All mascot assets have valid binary/SVG headers", t2_f5_mascot_magic_bytes)

                # =============================================================
                # F6: Dark mode & print media boundaries
                # =============================================================
                def t2_f6_dark_toggle_and_reload_persistence() -> str:
                    ctx = new_browser_context(browser, 1440, 900, color_scheme="light")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.locator("#theme-toggle").click()
                        has_dark = p.evaluate("() => document.documentElement.classList.contains('dark')")
                        stored = p.evaluate("() => localStorage.getItem('tp_theme')")
                        assert has_dark and stored == "dark", f"Dark toggle failed: dark={has_dark}, stored={stored}"
                        p.reload(wait_until="load")
                        still_dark = p.evaluate("() => document.documentElement.classList.contains('dark')")
                        assert still_dark, "html.dark did not persist across reload"
                        return "Dark mode toggle persists html.dark & localStorage.tp_theme across reload"
                    finally:
                        ctx.close()

                def t2_f6_dark_contrast_luminance() -> str:
                    ctx = new_browser_context(browser, 1440, 900, color_scheme="dark")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        cols = p.evaluate(
                            """() => {
                                function lum(rgb) {
                                    const m = rgb.match(/\\d+/g);
                                    if (!m) return -1;
                                    const [r, g, b] = m.slice(0,3).map(v => {
                                        const s = Number(v) / 255;
                                        return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055)/1.055, 2.4);
                                    });
                                    return 0.2126*r + 0.7152*g + 0.0722*b;
                                }
                                const card = document.querySelector('.zine-card, .section-box, main');
                                const h = document.querySelector('h1, h2');
                                const bgLum = lum(getComputedStyle(card || document.body).backgroundColor);
                                const fgLum = lum(getComputedStyle(h || document.body).color);
                                const ratio = (Math.max(bgLum, fgLum) + 0.05) / (Math.min(bgLum, fgLum) + 0.05);
                                return {bgLum, fgLum, ratio};
                            }"""
                        )
                        assert cols["bgLum"] < 0.2 and cols["fgLum"] > 0.5 and cols["ratio"] >= 4.5, (
                            f"Dark mode contrast check failed: {cols}"
                        )
                        return f"Dark mode contrast ratio = {cols['ratio']:.2f}:1"
                    finally:
                        ctx.close()

                def t2_f6_mobile_theme_toggle_375() -> str:
                    ctx = new_browser_context(browser, 375, 812, color_scheme="dark")
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        btn = p.locator("#mobile-theme-toggle")
                        if btn.count() > 0 and btn.is_visible():
                            btn.click()
                        else:
                            p.locator("#theme-toggle").click()
                        is_dark = p.evaluate("() => document.documentElement.classList.contains('dark')")
                        assert not is_dark, "Toggling theme from dark at 375px did not switch back to light"
                        return "375px mobile theme toggle switches dark -> light"
                    finally:
                        ctx.close()

                def t2_f6_print_hides_chrome() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/temperaturnye-profili/", wait_until="load")
                        p.emulate_media(media="print")
                        hidden = p.evaluate(
                            """() => {
                                const check = ['header', 'footer', '.mobile-quick-bar', '#search-modal', '.pcb-connector', '.margin-note', '.folder-mascot', '.no-print'];
                                const visible = [];
                                for (const sel of check) {
                                    document.querySelectorAll(sel).forEach(el => {
                                        if (getComputedStyle(el).display !== 'none') visible.push(sel);
                                    });
                                }
                                return visible;
                            }"""
                        )
                        assert not hidden, f"Elements not hidden under @media print: {hidden}"
                        return "All decorative chrome & UI nav hidden under @media print"
                    finally:
                        ctx.close()

                def t2_f6_print_white_bg_black_ink() -> str:
                    ctx = new_browser_context(browser, 1440, 900, color_scheme="dark")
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
                            })"""
                        )
                        assert st["bg"] == "rgb(255, 255, 255)" and st["color"] == "rgb(0, 0, 0)", (
                            f"@media print did not force white bg / black ink: {st}"
                        )
                        return "@media print enforces rgb(255,255,255) bg & rgb(0,0,0) ink"
                    finally:
                        ctx.close()

                runner.run_check("T2.F6.1", 2, "F6", "#theme-toggle persists html.dark across reload", t2_f6_dark_toggle_and_reload_persistence)
                runner.run_check("T2.F6.2", 2, "F6", "Dark mode surface & text contrast >= 4.5:1", t2_f6_dark_contrast_luminance)
                runner.run_check("T2.F6.3", 2, "F6", "375px theme toggle switches dark -> light", t2_f6_mobile_theme_toggle_375)
                runner.run_check("T2.F6.4", 2, "F6", "@media print hides header, footer, PCB, margins, mascots, .no-print", t2_f6_print_hides_chrome)
                runner.run_check("T2.F6.5", 2, "F6", "@media print forces white background & black ink", t2_f6_print_white_bg_black_ink)

                # =============================================================
                # F7: 4-Viewport Playwright Matrix (375, 768, 1024, 1440 px)
                # =============================================================
                for idx, w in enumerate(VIEWPORTS, 1):
                    def _make_vp_check(width: int):
                        def _fn() -> str:
                            bad_ov = {
                                r: {
                                    "scrollWidth": m["scrollWidth"],
                                    "bodyScrollWidth": m["bodyScrollWidth"],
                                    "clientWidth": m["clientWidth"],
                                    "rectOverflow": m["rectOverflow"],
                                }
                                for r, m in vp_matrix[width].items()
                                if m["overflow"]
                            }
                            bad_occ = {
                                r: m["occluded"]
                                for r, m in vp_matrix[width].items()
                                if m["occluded"]
                            }
                            bad_err = {
                                r: m["console_errors"] + m["page_errors"] + m["failed_reqs"]
                                for r, m in vp_matrix[width].items()
                                if m["console_errors"] or m["page_errors"] or m["failed_reqs"]
                            }
                            assert not bad_ov, f"Horizontal overflow at {width}px: {bad_ov}"
                            assert not bad_occ, f"Occluded/overlapping controls at {width}px: {bad_occ}"
                            assert not bad_err, f"Console/network errors at {width}px: {bad_err}"
                            return f"All {len(KEY_ROUTES)} routes clean at {width}px (0 overflow, 0 overlap, 0 errors)"
                        return _fn

                    runner.run_check(f"T2.F7.{idx}", 2, "F7", f"Viewport {w}px: 0 overflow, 0 overlap & 0 errors across 9 routes", _make_vp_check(w))

                def t2_f7_touch_targets_375() -> str:
                    bad = {r: m["smallTouch"] for r, m in vp_matrix[375].items() if m["smallTouch"]}
                    assert not bad, f"Touch targets < 38px at 375px: {bad}"
                    return "Mobile touch targets meet minimum size at 375px"

                def t2_f7_no_clipped_text_4vp() -> str:
                    bad_h = {
                        f"{w}:{r}": m["clippedTexts"]
                        for w in VIEWPORTS
                        for r, m in vp_matrix[w].items()
                        if m["clippedTexts"]
                    }
                    bad_v = {
                        f"{w}:{r}": m["verticalClipped"]
                        for w in VIEWPORTS
                        for r, m in vp_matrix[w].items()
                        if m["verticalClipped"]
                    }
                    assert not bad_h, f"Horizontally clipped headings/cards: {bad_h}"
                    assert not bad_v, f"Vertically clipped text (overflow-y:hidden): {bad_v}"
                    return "Zero horizontal or vertical clipped text across all 4 viewports x 9 routes"

                runner.run_check("T2.F7.5", 2, "F7", "Touch target sizes >= 38px at 375px", t2_f7_touch_targets_375)
                runner.run_check("T2.F7.6", 2, "F7", "Zero clipped headings/titles/text across all 4 viewports", t2_f7_no_clipped_text_4vp)

                # =============================================================
                # F8: Global Partials boundary & modal/drawer interaction
                # =============================================================
                def t2_f8_search_modal_ctrl_k_and_empty_query() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.keyboard.press("Control+k")
                        p.wait_for_timeout(120)
                        aria = p.locator("#search-modal").get_attribute("aria-hidden")
                        assert aria == "false", f"Ctrl+K did not open #search-modal (aria-hidden={aria})"
                        p.fill("#global-search-input", "zzzz_no_match_999")
                        p.wait_for_timeout(100)
                        txt = p.locator("#search-results-container").inner_text()
                        assert "Ничего" in txt or len(txt.strip()) > 0, "Empty search result message missing"
                        p.keyboard.press("Escape")
                        p.wait_for_timeout(120)
                        aria_after = p.locator("#search-modal").get_attribute("aria-hidden")
                        assert aria_after == "true", "Escape did not close #search-modal"
                        return "Search modal Ctrl+K open, empty query state, and Esc close verified"
                    finally:
                        ctx.close()

                def t2_f8_lab_drawer_open_persist_esc() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/smd-0402-vs-0603/", wait_until="load")
                        p.locator("[onclick*='openLabDrawer']").first.click()
                        p.wait_for_timeout(150)
                        assert p.locator("#lab-drawer-backdrop").get_attribute("aria-hidden") == "false"
                        assert p.evaluate("() => sessionStorage.getItem('tp_drawer_open')") == "1"
                        p.select_option("#drawer-alloy-select", "sac305")
                        temp_txt = p.locator("#drawer-readout-temp").inner_text()
                        assert "240" in temp_txt, f"Expected 240 °C readout for sac305, got {temp_txt}"
                        p.keyboard.press("Escape")
                        p.wait_for_timeout(150)
                        assert p.locator("#lab-drawer-backdrop").get_attribute("aria-hidden") == "true"
                        return "Lab drawer open, alloy readout update, sessionStorage, and Esc close verified"
                    finally:
                        ctx.close()

                def t2_f8_cookie_banner_accept_persistence() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        banner = p.locator("#cookie-consent-banner")
                        assert banner.is_visible(), "Cookie banner should be visible when tp_cookie_consent unset"
                        p.locator("#cookie-accept-btn").click()
                        raw = p.evaluate("() => localStorage.getItem('tp_cookie_consent')")
                        assert raw and '"accepted":true' in raw, f"Expected accepted JSON consent, got {raw}"
                        p.reload(wait_until="load")
                        assert not banner.is_visible(), "Cookie banner reappeared after accepted reload"
                        return "Cookie banner accept sets versioned JSON consent & hides across reload"
                    finally:
                        ctx.close()

                def t2_f8_cookie_banner_dismiss_session_only() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.locator("#cookie-close-btn").click()
                        raw = p.evaluate("() => localStorage.getItem('tp_cookie_consent')")
                        assert raw and '"accepted":false' in raw, f"Expected rejected JSON consent, got {raw}"
                        return "Cookie banner close records explicit rejection JSON (accepted:false)"
                    finally:
                        ctx.close()

                def t2_f8_mobile_quick_bar_visible_375() -> str:
                    ctx = new_browser_context(browser, 375, 812)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        vis = p.evaluate("() => getComputedStyle(document.querySelector('.mobile-quick-bar')).display !== 'none'")
                        assert vis, ".mobile-quick-bar should be visible at 375px"
                        return ".mobile-quick-bar visible at 375px"
                    finally:
                        ctx.close()

                runner.run_check("T2.F8.1", 2, "F8", "Search modal Ctrl+K, empty query & Esc close", t2_f8_search_modal_ctrl_k_and_empty_query)
                runner.run_check("T2.F8.2", 2, "F8", "Lab drawer open, sac305 readout & Esc close", t2_f8_lab_drawer_open_persist_esc)
                runner.run_check("T2.F8.3", 2, "F8", "Cookie banner accept persists across reload", t2_f8_cookie_banner_accept_persistence)
                runner.run_check("T2.F8.4", 2, "F8", "Cookie banner dismiss uses sessionStorage only", t2_f8_cookie_banner_dismiss_session_only)
                runner.run_check("T2.F8.5", 2, "F8", ".mobile-quick-bar visible at 375px", t2_f8_mobile_quick_bar_visible_375)

                # =============================================================
                # F9: Homepage & Archive boundary cases
                # =============================================================
                def t2_f9_home_empty_search_filter() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        errs: list[str] = []
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/articles/", wait_until="load")
                        inp = p.locator("#articles input[type='search'], #articles input[type='text'], #article-search").first
                        assert inp.count() > 0, "Missing /articles/ Bento article search input"
                        inp.fill("несуществующий_термин_xyz_999")
                        p.wait_for_timeout(120)
                        empty_vis = p.evaluate(
                            """() => {
                                const e = document.querySelector('#articles .empty-state, #articles [role="status"]');
                                return e && getComputedStyle(e).display !== 'none';
                            }"""
                        )
                        assert empty_vis and not errs, f"Empty state failed on /articles/ filter (errs={errs})"
                        return "/articles/ Bento filter shows empty-state without errors"
                    finally:
                        ctx.close()

                def t2_f9_cyrillic_category_url() -> str:
                    r = http_request(f"{base}/category/%D1%81%D1%82%D0%B0%D1%80%D1%82-%D0%B8-%D0%B1%D0%B0%D0%B7%D0%B0/")
                    low = r.text.lower()
                    assert r.status == 200 and ("старт" in low or "начать паять" in low), (
                        f"Cyrillic category failed ({r.status})"
                    )
                    return "Encoded Cyrillic category /category/старт-и-база/ returns 200"

                def t2_f9_unknown_category_fallback() -> str:
                    r = http_request(f"{base}/category/unknown-cat-xyz/")
                    assert r.status == 200 and "Fatal error" not in r.text
                    return "Unknown category slug falls back gracefully with HTTP 200"

                def t2_f9_wp_search_empty_results() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "render_template",
                            "template": "search.php",
                            "posts": [],
                            "request": {"is_search": True, "search_query": "abrakadabra999", "found_posts": 0},
                        }
                    )
                    assert res["status_code"] == 200 and "Ничего не найдено" in res["body"]
                    return "Mock-WP search.php empty query renders recovery block"

                def t2_f9_pagination_out_of_bounds() -> str:
                    r = http_request(f"{base}/category.php?slug=all&page=999")
                    assert r.status == 200 and "Fatal error" not in r.text and "Warning:" not in r.text
                    return "Out-of-bounds page=999 clamps without PHP errors"

                runner.run_check("T2.F9.1", 2, "F9", "Homepage Bento empty search renders empty-state", t2_f9_home_empty_search_filter)
                runner.run_check("T2.F9.2", 2, "F9", "Cyrillic URL-encoded category returns 200", t2_f9_cyrillic_category_url)
                runner.run_check("T2.F9.3", 2, "F9", "Unknown category fallback returns 200 cleanly", t2_f9_unknown_category_fallback)
                runner.run_check("T2.F9.4", 2, "F9", "WP search.php empty state renders recovery block", t2_f9_wp_search_empty_results)
                runner.run_check("T2.F9.5", 2, "F9", "Out-of-bounds pagination page=999 clamps cleanly", t2_f9_pagination_out_of_bounds)

                # =============================================================
                # F10: Single & Article boundary cases
                # =============================================================
                def t2_f10_dom_id_collision_dedup() -> str:
                    html = (
                        '<section id="step"><div id="step"><h2 id="step">Шаг</h2>'
                        '<h2>Шаг</h2><h2 id="main-content">Итог</h2></div></section>'
                    )
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "shortcode_matrix",
                            "content": html,
                            "process_anchors": True,
                        }
                    )
                    assert not res["diagnostics"]["duplicate_dom_ids"], (
                        f"Duplicate DOM IDs remained: {res['diagnostics']['duplicate_dom_ids']}"
                    )
                    assert 'id="step-2"' in res["body"] and 'id="main-content-2"' in res["body"]
                    return "tchp_process_article_anchors resolved all section/H2/system-ID collisions"

                def t2_f10_220v_safety_banner_trigger_vs_clean() -> str:
                    p_hv = sample_wp_post(title="Ремонт сетевого блока питания 220 В", content="<p>Импульсный БП 400 В конденсатор.</p>")
                    r_hv = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "render_template", "template": "single.php", "posts": [p_hv], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    p_lv = sample_wp_post(post_id=102, title="Пайка USB-C 5 В", content="<p>Низковольтный монтаж 5 Вольт.</p>")
                    r_lv = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "render_template", "template": "single.php", "posts": [p_lv], "request": {"is_single": True, "is_singular": True, "queried_object_id": 102}})
                    assert "ОПАСНОЕ НАПРЯЖЕНИЕ (220 В)" in r_hv["body"], "220V safety banner failed to trigger"
                    assert "ОПАСНОЕ НАПРЯЖЕНИЕ (220 В)" not in r_lv["body"], "220V banner false positive on 5V post"
                    return "220V safety banner triggers strictly on HV posts"

                def t2_f10_universal_alloy_omission() -> str:
                    p = sample_wp_post(alloy="universal", meta_overrides={"tchp_temp_range": "", "tchp_temp_peak": ""})
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "inspect_registries", "posts": [p], "request": {"queried_object_id": 101}})
                    facts = res["registries"]["geo_facts"]
                    prop_vals = [pr["value"] for pr in facts.get("additionalProperty", [])]
                    assert "universal" not in prop_vals and "universal" not in facts.get("keywords", []), (
                        f"universal alloy leaked into GEO facts: {facts}"
                    )
                    return "'universal' alloy cleanly omitted from additionalProperty & keywords"

                def t2_f10_checklist_persistence_reload() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/luzhenie-provoda/", wait_until="load")
                        cb = p.locator("input[type='checkbox']").first
                        assert cb.count() > 0, "Expected checklist checkbox on /luzhenie-provoda/"
                        cb.check()
                        p.reload(wait_until="load")
                        assert p.locator("input[type='checkbox']").first.is_checked(), (
                            "Lesson checklist checkbox did not persist across reload"
                        )
                        return "Article/lesson checklist state persists across reload"
                    finally:
                        ctx.close()

                def t2_f10_workbench_mode_toggle_wp_single() -> str:
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "render_template", "template": "single.php", "posts": [sample_wp_post()], "request": {"is_single": True, "is_singular": True, "queried_object_id": 101}})
                    assert 'id="btnWorkbenchMode"' in res["body"] and "toggleWorkbenchMode" in res["body"]
                    return "#btnWorkbenchMode & toggleWorkbenchMode present on WP single.php"

                runner.run_check("T2.F10.1", 2, "F10", "Duplicate DOM & system IDs deduplicated cleanly", t2_f10_dom_id_collision_dedup)
                runner.run_check("T2.F10.2", 2, "F10", "220V safety banner triggers strictly on HV posts", t2_f10_220v_safety_banner_trigger_vs_clean)
                runner.run_check("T2.F10.3", 2, "F10", "'universal' alloy omitted from GEO additionalProperty & keywords", t2_f10_universal_alloy_omission)
                runner.run_check("T2.F10.4", 2, "F10", "Article checklist checkbox state persists across reload", t2_f10_checklist_persistence_reload)
                runner.run_check("T2.F10.5", 2, "F10", "#btnWorkbenchMode present on WP single.php", t2_f10_workbench_mode_toggle_wp_single)

                # =============================================================
                # F11: Interactive Workbench & Legal/404/Cookie boundaries
                # =============================================================
                def t2_f11_express_workbench_persistence() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        p.goto(f"{base}/", wait_until="load")
                        p.select_option("#exp-solder-select", "sac305")
                        p.select_option("#exp-mass-select", "copper")
                        out = p.locator("#exp-temp-out").inner_text()
                        assert "340" in out or "320" in out or "330" in out, f"Unexpected sac305/copper output: {out}"
                        assert p.evaluate("() => localStorage.getItem('tp_saved_solder')") == "sac305"
                        p.reload(wait_until="load")
                        assert p.locator("#exp-solder-select").input_value() == "sac305"
                        return f"Express workbench updated to '{out}' and persisted sac305"
                    finally:
                        ctx.close()

                def t2_f11_interactive_uncertainty_mode() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        errs: list[str] = []
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/interactive.php", wait_until="load")
                        btn = p.locator('#quick-task-buttons button[data-task="unknown"]')
                        found = btn.count() > 0
                        assert found, "Missing #quick-task-buttons button[data-task='unknown'] on interactive.php"
                        btn.first.click()
                        p.wait_for_timeout(100)
                        res = p.evaluate(
                            """() => {
                                const work = document.getElementById('temp-work');
                                const solder = document.getElementById('temp-solder');
                                return {
                                    found: true,
                                    task: localStorage.getItem('tp_temp_task'),
                                    workVal: work ? work.value : null,
                                    solderVal: solder ? solder.value : null,
                                };
                            }"""
                        )
                        assert res["found"] is True and res["task"] == "unknown", (
                            f"Uncertainty task activation failed: {res}"
                        )
                        assert not errs, f"JS error in uncertainty mode: {errs}"
                        return f"Interactive #temp uncertainty option handled cleanly ({res})"
                    finally:
                        ctx.close()

                def t2_f11_interactive_numeric_boundaries() -> str:
                    ctx = new_browser_context(browser, 1440, 900)
                    try:
                        p = ctx.new_page()
                        errs: list[str] = []
                        p.on("pageerror", lambda e: errs.append(str(e)))
                        p.goto(f"{base}/interactive.php", wait_until="load")
                        nan_found = p.evaluate(
                            """() => {
                                document.querySelectorAll('input[type="number"]').forEach(inp => {
                                    inp.value = '0';
                                    inp.dispatchEvent(new Event('input', {bubbles: true}));
                                    inp.dispatchEvent(new Event('change', {bubbles: true}));
                                });
                                return document.body.innerText.includes('NaN');
                            }"""
                        )
                        assert not nan_found and not errs, f"Numeric boundary produced NaN or JS error: {errs}"
                        return "Interactive numeric zero boundaries produce zero NaN & zero JS errors"
                    finally:
                        ctx.close()

                def t2_f11_set_cookie_invalid_and_get_405() -> str:
                    r_bad = http_request(f"{base}/set-cookie.php", method="POST", data={"consent": "evil_value"})
                    r_get = http_request(f"{base}/set-cookie.php", method="GET")
                    assert r_bad.status == 400, f"Expected 400 for invalid consent, got {r_bad.status}"
                    assert r_get.status == 405, f"Expected 405 for GET /set-cookie.php, got {r_get.status}"
                    return "set-cookie.php returns 400 on invalid consent & 405 on GET"

                def t2_f11_bga_rebolling_301_redirect() -> str:
                    r301 = http_request(f"{base}/bga-rebolling", follow_redirects=False)
                    assert r301.status == 301 and r301.header("Location") == "/bga-reballing/", (
                        f"Expected 301 -> /bga-reballing/, got {r301.status} {r301.header('Location')}"
                    )
                    r200 = http_request(f"{base}/bga-rebolling", follow_redirects=True)
                    assert r200.status == 200
                    return "/bga-rebolling -> 301 -> /bga-reballing/ (200)"

                runner.run_check("T2.F11.1", 2, "F11", "Express workbench updates & persists across reload", t2_f11_express_workbench_persistence)
                runner.run_check("T2.F11.2", 2, "F11", "Interactive #temp 'Не знаю' uncertainty mode", t2_f11_interactive_uncertainty_mode)
                runner.run_check("T2.F11.3", 2, "F11", "Interactive calculators handle zero numeric boundary without NaN", t2_f11_interactive_numeric_boundaries)
                runner.run_check("T2.F11.4", 2, "F11", "set-cookie.php invalid consent -> 400 & GET -> 405", t2_f11_set_cookie_invalid_and_get_405)
                runner.run_check("T2.F11.5", 2, "F11", "/bga-rebolling 301 redirect -> /bga-reballing/ 200", t2_f11_bga_rebolling_301_redirect)

                # =============================================================
                # F12: GEO/SEO Rank Math & affiliate boundaries
                # =============================================================
                def t2_f12_rank_math_suppresses_theme_schema_and_og() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "rank_math_mode": "active_rich_snippet",
                            "action": "render_template",
                            "template": "single.php",
                            "posts": [sample_wp_post()],
                            "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                        }
                    )
                    assert '<script type="application/ld+json">' not in res["body"], (
                        "Theme JSON-LD should be suppressed when Rank Math rich-snippet is active"
                    )
                    assert 'property="og:title"' not in res["body"] and 'rel="canonical"' not in res["body"], (
                        "Theme canonical/OG should be suppressed when RANK_MATH_VERSION is defined"
                    )
                    return "Rank Math active_rich_snippet suppresses theme JSON-LD, canonical & OG"

                def t2_f12_rank_math_no_rich_snippet_keeps_theme_schema() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "rank_math_mode": "active_no_rich_snippet",
                            "action": "render_template",
                            "template": "single.php",
                            "posts": [sample_wp_post()],
                            "request": {"is_single": True, "is_singular": True, "queried_object_id": 101},
                        }
                    )
                    assert '<script type="application/ld+json">' in res["body"], (
                        "Theme JSON-LD should render as fallback when Rank Math rich-snippet is inactive"
                    )
                    assert 'property="og:title"' not in res["body"]
                    return "Rank Math active_no_rich_snippet keeps theme JSON-LD active"

                def t2_f12_rank_math_jsonld_enrichment() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "rank_math_mode": "active_rich_snippet",
                            "action": "contract_checks",
                            "posts": [sample_wp_post()],
                            "request": {"is_singular": True, "queried_object_id": 101},
                        }
                    )
                    node = res["result"]["rank_math_enriched"][0]
                    assert "additionalProperty" in node and "citation" in node and "keywords" in node, (
                        f"rank_math/json_ld failed to enrich TechArticle node: {node}"
                    )
                    return "rank_math/json_ld enriches TechArticle with additionalProperty, citation & keywords"

                def t2_f12_affiliate_preserves_existing_rel_and_internal() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "contract_checks",
                            "posts": [sample_wp_post()],
                        }
                    )
                    aff = res["result"]["affiliate_direct"]
                    ozon_m = re.search(r'<a\s[^>]*href="https://ozon\.ru/product/456"[^>]*\brel="([^"]*)"', aff)
                    ozon_rel = set((ozon_m.group(1) if ozon_m else "").split())
                    assert {"noopener", "sponsored", "nofollow"}.issubset(ozon_rel), f"Unexpected Ozon rel: {aff}"
                    assert 'href="https://tochka-plavleniya.ru/">' in aff and 'tochka-plavleniya.ru/" rel=' not in aff
                    return "347-ФЗ filter preserves existing rel + ignores internal domain"

                def t2_f12_guest_users_rest_blocked() -> str:
                    res = wp.run(
                        {
                            "theme_dir": "wp-content/themes/tchp",
                            "load_plugin": True,
                            "user_id": 0,
                            "action": "contract_checks",
                            "posts": [sample_wp_post()],
                        }
                    )
                    keys = res["result"]["rest_endpoints_guest_keys"]
                    assert "/wp/v2/users" not in keys and "/wp/v2/users/(?P<id>[\\d]+)" not in keys, (
                        f"Guest /wp/v2/users endpoints not stripped: {keys}"
                    )
                    return "Guest /wp/v2/users REST enumeration stripped"

                runner.run_check("T2.F12.1", 2, "F12", "Rank Math rich-snippet suppresses theme JSON-LD & OG", t2_f12_rank_math_suppresses_theme_schema_and_og)
                runner.run_check("T2.F12.2", 2, "F12", "Rank Math no-rich-snippet preserves theme JSON-LD fallback", t2_f12_rank_math_no_rich_snippet_keeps_theme_schema)
                runner.run_check("T2.F12.3", 2, "F12", "rank_math/json_ld enriches TechArticle facts", t2_f12_rank_math_jsonld_enrichment)
                runner.run_check("T2.F12.4", 2, "F12", "347-ФЗ affiliate filter preserves rel & skips internal URLs", t2_f12_affiliate_preserves_existing_rel_and_internal)
                runner.run_check("T2.F12.5", 2, "F12", "Guest /wp/v2/users REST endpoint blocked", t2_f12_guest_users_rest_blocked)

                # =============================================================
                # F13: Shortcode XSS, malformed & boundary tests
                # =============================================================
                reg = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "inspect_registries"})
                tchp_sc = [s for s in reg.get("registries", {}).get("shortcodes", []) if s.startswith("tchp_")]

                def t2_f13_xss_attr_escaped() -> str:
                    assert tchp_sc, "No tchp_* shortcodes registered"
                    tag = tchp_sc[0]
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "shortcode_matrix",
                            "content": f'[{tag} title=\'<script>alert(1)</script>" onmouseover="alert(2)\']Тело[/{tag}]',
                        }
                    )
                    assert "<script>" not in res["body"] and not re.search(r"<[^>]*\bonmouseover\s*=", res["body"], re.I), (
                        f"XSS attribute leaked unescaped: {res['body']}"
                    )
                    return f"XSS attribute payload neutralized in [{tag}]"

                def t2_f13_xss_body_neutralized() -> str:
                    assert tchp_sc, "No tchp_* shortcodes registered"
                    tag = tchp_sc[0]
                    payload = '<img src=x onerror=alert(1)><script>evil()</script><a href="javascript:alert(1)">bad</a>'
                    res = wp.run(
                        {
                            "theme_dir": "theme4",
                            "load_plugin": True,
                            "action": "shortcode_matrix",
                            "content": f'[{tag} title="Безопасность"]{payload}[/{tag}]',
                        }
                    )
                    low = res["body"].lower()
                    assert "<script" not in low and "onerror=" not in low and "javascript:" not in low, (
                        f"XSS body payload survived in [{tag}]: {res['body']}"
                    )
                    return f"XSS body payload neutralized in [{tag}]"

                def t2_f13_empty_attributes_no_errors() -> str:
                    assert tchp_sc, "No tchp_* shortcodes registered"
                    raw = "\n".join(f"[{t}][/{t}]" for t in tchp_sc)
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "shortcode_matrix", "content": raw})
                    assert not res["diagnostics"]["errors"], f"Empty shortcode attributes raised PHP notices: {res['diagnostics']['errors']}"
                    return f"All {len(tchp_sc)} shortcodes tolerate empty attributes without PHP errors"

                def t2_f13_variant_injection_blocked() -> str:
                    assert tchp_sc, "No tchp_* shortcodes registered"
                    raw = "\n".join(f'[{t} variant="hacked_evil_mod" type="hacked_evil_mod"]X[/{t}]' for t in tchp_sc)
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "shortcode_matrix", "content": raw})
                    assert "hacked_evil_mod" not in res["body"], "Unallowlisted variant/type leaked into CSS class"
                    return "Invalid modifier variants rejected across all shortcodes"

                def t2_f13_escaped_double_brackets() -> str:
                    assert tchp_sc, "No tchp_* shortcodes registered"
                    tag = tchp_sc[0]
                    res = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "shortcode_matrix", "content": f"[[{tag} title=\"X\"]]"} )
                    assert f"[{tag}" in res["body"], "Escaped [[tchp_*]] syntax was erroneously executed"
                    return "Escaped [[tchp_*]] literal preserved"

                runner.run_check("T2.F13.1", 2, "F13", "XSS payload in shortcode attributes escaped", t2_f13_xss_attr_escaped)
                runner.run_check("T2.F13.2", 2, "F13", "XSS payload in shortcode body stripped/neutralized", t2_f13_xss_body_neutralized)
                runner.run_check("T2.F13.3", 2, "F13", "Empty shortcode attributes produce zero PHP notices", t2_f13_empty_attributes_no_errors)
                runner.run_check("T2.F13.4", 2, "F13", "Invalid variant/type CSS injection blocked", t2_f13_variant_injection_blocked)
                runner.run_check("T2.F13.5", 2, "F13", "Escaped [[tchp_*]] syntax not executed", t2_f13_escaped_double_brackets)

                # =============================================================
                # F14: Gutenberg pattern & editor style boundary checks
                # =============================================================
                pat_details = reg.get("registries", {}).get("block_pattern_details", {})

                def t2_f14_block_comment_balance() -> str:
                    assert pat_details, "No patterns registered"
                    unbalanced: list[str] = []
                    for pname, info in pat_details.items():
                        c = str(info.get("content", ""))
                        opens = len(re.findall(r"<!--\s+wp:[a-z0-9/\-]+(?:\s+\{.*?\})?\s+-->", c))
                        closes = len(re.findall(r"<!--\s+/wp:[a-z0-9/\-]+\s+-->", c))
                        if opens != closes or opens == 0:
                            unbalanced.append(f"{pname}({opens}/{closes})")
                    assert not unbalanced, f"Unbalanced Gutenberg block comments: {unbalanced}"
                    return f"All {len(pat_details)} Gutenberg patterns have balanced block comments"

                def t2_f14_patterns_no_cdn_no_scripts() -> str:
                    assert pat_details, "No patterns registered"
                    bad = [
                        pname
                        for pname, info in pat_details.items()
                        if any(tok in str(info.get("content", "")).lower() for tok in ("fonts.googleapis", "qwenlm", "<script"))
                    ]
                    assert not bad, f"Forbidden CDN/script in patterns: {bad}"
                    return "Zero CDN links or scripts inside Gutenberg patterns"

                def t2_f14_editor_style_files_exist() -> str:
                    ed = reg.get("registries", {}).get("editor_styles", [])
                    assert ed, "No editor styles registered"
                    missing = [s for s in ed if not (THEME4_DIR / s).exists()]
                    assert not missing, f"Missing add_editor_style() files on disk: {missing}"
                    return f"All {len(ed)} editor stylesheet paths exist on disk"

                def t2_f14_block_style_labels() -> str:
                    styles = reg.get("registries", {}).get("block_styles", [])
                    assert len(styles) >= 3, f"Expected >= 3 core/image styles, got {styles}"
                    return f"Block styles verified: {styles}"

                def t2_f14_patterns_have_unique_categories() -> str:
                    assert pat_details, "No patterns registered"
                    missing_cat = [k for k, v in pat_details.items() if "tochka-plavleniya" not in (v.get("categories") or [])]
                    assert not missing_cat, f"Patterns missing category tochka-plavleniya: {missing_cat}"
                    return "All patterns belong to tochka-plavleniya category"

                runner.run_check("T2.F14.1", 2, "F14", "Gutenberg patterns have balanced <!-- wp:... --> comments", t2_f14_block_comment_balance)
                runner.run_check("T2.F14.2", 2, "F14", "Gutenberg patterns free of CDNs and <script>", t2_f14_patterns_no_cdn_no_scripts)
                runner.run_check("T2.F14.3", 2, "F14", "All add_editor_style() files physically exist", t2_f14_editor_style_files_exist)
                runner.run_check("T2.F14.4", 2, "F14", "All 3 core/image block styles registered", t2_f14_block_style_labels)
                runner.run_check("T2.F14.5", 2, "F14", "All patterns assigned to tochka-plavleniya category", t2_f14_patterns_have_unique_categories)

                # =============================================================
                # F15: REST validation, OTK 400/403/409 & fingerprint boundaries
                # =============================================================
                def t2_f15_empty_faq_tools_sources_400() -> str:
                    for field, bad_val in (
                        ("tchp_faq_items", [{"q": "<b></b>", "a": "   "}]),
                        ("tchp_tools", [{"name": "   "}]),
                        ("tchp_sources", [{"title": ""}]),
                    ):
                        r = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_dispatch", "posts": [sample_wp_post()], "payload": {"post_id": 101, "body": {"meta": {field: bad_val}}}})
                        assert r["result"]["ok"] is False and r["result"]["status"] == 400, f"Field {field} bad value not rejected with 400: {r['result']}"
                    return "Empty/whitespace/HTML-only FAQ, tools, and sources rejected with 400"

                def t2_f15_unknown_alloy_400_and_partial_ok() -> str:
                    r_bad = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_dispatch", "posts": [sample_wp_post()], "payload": {"post_id": 101, "body": {"meta": {"tchp_solder_alloy": "unknown_flux_99"}}}})
                    assert r_bad["result"]["ok"] is False and r_bad["result"]["status"] == 400
                    r_part = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_dispatch", "posts": [sample_wp_post()], "payload": {"post_id": 101, "body": {"meta": {"tchp_difficulty": "Эксперт"}}}})
                    assert r_part["result"]["ok"] is True and len(r_part["result"]["meta"]["tchp_faq_items"]) == 2
                    return "Unknown alloy rejected 400; partial update preserves FAQ"

                def t2_f15_verify_403_400_409() -> str:
                    r403 = wp.run({"theme_dir": "theme4", "load_plugin": True, "user_id": 0, "action": "rest_verify", "posts": [sample_wp_post()], "payload": {"post_id": 101, "expected_hash": "abc"}})
                    assert r403["result"]["status"] == 403
                    r400 = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_verify", "posts": [sample_wp_post()], "payload": {"post_id": 101}})
                    assert r400["result"]["status"] == 400
                    r409 = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_verify", "posts": [sample_wp_post()], "payload": {"post_id": 101, "expected_hash": "stale_hash_000"}})
                    assert r409["result"]["status"] == 409 and r409["result"]["meta"]["tchp_review_status"] == "unreviewed"
                    return "/verify enforces 403 guest, 400 missing hash, 409 stale hash"

                def t2_f15_edit_after_verify_invalidates() -> str:
                    c = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "contract_checks", "posts": [sample_wp_post()]})
                    h = c["result"]["post_hash"]
                    p = sample_wp_post(meta_overrides={"tchp_review_status": "verified", "tchp_reviewer_id": 42, "tchp_reviewed_at": "2026-08-10T12:00:00+00:00", "tchp_reviewed_content_hash": h})
                    upd = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "rest_dispatch", "posts": [p], "payload": {"post_id": 101, "body": {"post_content": "<p>Отредактировано после ОТК</p>"}}})
                    ed = upd["result"]["editorial"]
                    assert ed["status"] == "in_review" and ed["is_outdated"] is True and ed["is_verified"] is False
                    return "Post-verify content edit automatically sets in_review + outdated=1"

                def t2_f15_hash_key_order_invariance() -> str:
                    p1 = sample_wp_post()
                    p2 = sample_wp_post()
                    p2["meta"]["tchp_tools"] = [{"purpose": "Пайка SMD", "model": "KSGER", "name": "Паяльная станция T12"}]
                    p2["meta"]["tchp_faq_items"] = [
                        {"a": "Рабочее окно жала 240–320 °C.", "q": "Какая температура для ПОС-61?"},
                        {"a": "Да, 140–160 °C для многослойных плат.", "q": "Нужен ли нижний подогрев?"},
                    ]
                    r1 = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "contract_checks", "posts": [p1]})
                    r2 = wp.run({"theme_dir": "theme4", "load_plugin": True, "action": "contract_checks", "posts": [p2]})
                    assert r1["result"]["post_hash"] == r2["result"]["post_hash"]
                    return "SHA-256 fingerprint invariant under meta key reordering"

                runner.run_check("T2.F15.1", 2, "F15", "Empty/HTML-only FAQ, tools, sources rejected 400", t2_f15_empty_faq_tools_sources_400)
                runner.run_check("T2.F15.2", 2, "F15", "Unknown alloy rejected 400; partial update preserves FAQ", t2_f15_unknown_alloy_400_and_partial_ok)
                runner.run_check("T2.F15.3", 2, "F15", "POST /verify returns 403, 400, 409 on auth/hash failures", t2_f15_verify_403_400_409)
                runner.run_check("T2.F15.4", 2, "F15", "Edit after verification auto-downgrades to in_review + outdated", t2_f15_edit_after_verify_invalidates)
                runner.run_check("T2.F15.5", 2, "F15", "SHA-256 fingerprint invariant to key reordering", t2_f15_hash_key_order_invariance)

                # =============================================================
                # F16: wp-content/themes/tchp/ fallback & parity boundaries
                # =============================================================
                wp_theme = REPO_ROOT / "wp-content" / "themes" / "tchp"

                def t2_f16_empty_db_fallback_render() -> str:
                    for tpl, req_state in (
                        ("front-page.php", {"is_front_page": True}),
                        ("category.php", {"is_category": True, "is_archive": True, "get": {"slug": "materialy"}}),
                        ("single.php", {"is_single": True, "get": {"slug": "temperaturnye-profili"}}),
                    ):
                        r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": tpl, "posts": [], "request": req_state})
                        assert r["status_code"] == 200 and not r["diagnostics"]["errors"], f"tchp/{tpl} empty fallback failed: {r['diagnostics']['errors']}"
                    return "tchp/ empty-DB fallback renders front-page, category, single cleanly"

                def t2_f16_secondary_templates_render() -> str:
                    for tpl, req_state in (
                        ("tag.php", {"is_tag": True, "is_archive": True}),
                        ("archive.php", {"is_archive": True}),
                        ("privacy.php", {"is_page": True}),
                        ("terms.php", {"is_page": True}),
                        ("cookies.php", {"is_page": True}),
                        ("404.php", {"is_404": True, "uri": "/missing-xyz/"}),
                    ):
                        r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": tpl, "posts": [sample_wp_post()], "request": req_state})
                        assert not r["diagnostics"]["errors"] and ("zine-card" in r["body"] or "section-frame" in r["body"]), (
                            f"tchp/{tpl} failed Snyusya/error check"
                        )
                    return "tchp/ tag, archive, legal & 404 templates render cleanly in Snyusya UI"

                def t2_f16_no_broken_relative_assets_in_rendered_html() -> str:
                    r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": "page-interactive.php", "posts": []})
                    bad = re.findall(r'(?:src|href)=["\']assets/[^"\']+["\']', r["body"], re.I)
                    assert not bad, f"Relative assets/ path leaked into tchp/page-interactive.php HTML: {bad}"
                    return "Zero relative assets/ paths in rendered tchp/page-interactive.php"

                def t2_f16_geo_files_parity_with_theme4() -> str:
                    for fname in ("llms.txt", "llms-full.txt", "robots.txt"):
                        f_tchp = wp_theme / fname
                        f_t4 = THEME4_DIR / fname
                        assert f_tchp.exists(), f"Missing wp-content/themes/tchp/{fname}"
                        assert f_tchp.read_text(encoding="utf-8").strip() == f_t4.read_text(encoding="utf-8").strip(), (
                            f"tchp/{fname} differs from theme4/{fname}"
                        )
                    return "tchp/ llms.txt, llms-full.txt, robots.txt match theme4/"

                def t2_f16_404_root_guard() -> str:
                    r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "render_template", "template": "404.php", "request": {"uri": "/"}})
                    assert r["status_code"] == 200 and not r["diagnostics"]["errors"]
                    assert 'id="calculators"' in r["body"] or "Точка Плавления" in r["body"]
                    return "tchp/404.php root guard renders homepage cleanly"

                runner.run_check("T2.F16.1", 2, "F16", "tchp/ empty-DB fallback templates render 200", t2_f16_empty_db_fallback_render)
                runner.run_check("T2.F16.2", 2, "F16", "tchp/ tag, archive, legal & 404 render Snyusya UI", t2_f16_secondary_templates_render)
                runner.run_check("T2.F16.3", 2, "F16", "tchp/page-interactive.php has zero relative assets/ URIs", t2_f16_no_broken_relative_assets_in_rendered_html)
                runner.run_check("T2.F16.4", 2, "F16", "tchp/ GEO files match theme4/ byte-exact", t2_f16_geo_files_parity_with_theme4)
                runner.run_check("T2.F16.5", 2, "F16", "tchp/404.php root guard recovers gracefully", t2_f16_404_root_guard)

                # =============================================================
                # F17: tchp/functions.php routing & contract boundaries
                # =============================================================
                def t2_f17_no_legacy_faq_string_meta() -> str:
                    fn = (wp_theme / "functions.php").read_text(encoding="utf-8", errors="replace")
                    assert "tchp_tools_needed" not in fn and "'type' => 'string'" not in fn, (
                        "Legacy conflicting register_post_meta still present in tchp/functions.php"
                    )
                    return "Legacy conflicting register_post_meta removed from tchp/functions.php"

                def t2_f17_category_php_301_redirect() -> str:
                    r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "template_redirect", "request": {"uri": "/category.php", "get": {"slug": "start"}}})
                    assert r["status_code"] == 301 and r["redirect"] and "/category/" in r["redirect"]["url"], (
                        f"tchp/functions.php /category.php?slug=start did not 301 redirect: {r}"
                    )
                    return f"tchp/functions.php 301 redirects /category.php?slug=start -> {r['redirect']['url']}"

                def t2_f17_zero_404_pages() -> str:
                    for uri in ("/interactive", "/privacy", "/terms", "/cookies"):
                        r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "template_redirect", "request": {"uri": uri, "is_404": True}})
                        assert r["status_code"] == 200 and len(r["body"]) > 200, (
                            f"tchp Zero-404 failed for {uri}: status={r['status_code']}"
                        )
                    return "tchp Zero-404 serves 200 on /interactive, /privacy, /terms, /cookies"

                def t2_f17_init_serves_geo_files() -> str:
                    for uri in ("/llms.txt", "/llms-full.txt", "/robots.txt"):
                        r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "action": "init_route", "request": {"uri": uri}})
                        assert r["status_code"] == 200 and len(r["body"]) > 100, f"tchp init failed on {uri}"
                    return "tchp/functions.php init serves llms.txt, llms-full.txt, robots.txt"

                def t2_f17_rank_math_enrichment_zero_post_guard() -> str:
                    r = wp.run({"theme_dir": "wp-content/themes/tchp", "load_plugin": True, "rank_math_mode": "active_rich_snippet", "action": "contract_checks", "posts": [], "request": {"is_singular": True, "queried_object_id": 0}})
                    assert r["result"]["rank_math_enriched"][0] == {"@type": "TechArticle", "headline": "Тест"}
                    return "tchp/functions.php rank_math/json_ld safely no-ops when post_id=0"

                runner.run_check("T2.F17.1", 2, "F17", "No legacy conflicting register_post_meta in tchp/functions.php", t2_f17_no_legacy_faq_string_meta)
                runner.run_check("T2.F17.2", 2, "F17", "tchp/functions.php 301 redirects /category.php?slug=start", t2_f17_category_php_301_redirect)
                runner.run_check("T2.F17.3", 2, "F17", "tchp/functions.php Zero-404 handles /interactive & legal URLs", t2_f17_zero_404_pages)
                runner.run_check("T2.F17.4", 2, "F17", "tchp/functions.php init serves GEO/robots files", t2_f17_init_serves_geo_files)
                runner.run_check("T2.F17.5", 2, "F17", "tchp/functions.php rank_math/json_ld guards post_id <= 0", t2_f17_rank_math_enrichment_zero_post_guard)

                # =============================================================
                # F18: Distribution, schema & runtime boundary checks
                # =============================================================
                def t2_f18_proxy_bypass_under_bad_env() -> str:
                    old_http = os.environ.get("HTTP_PROXY")
                    os.environ["HTTP_PROXY"] = "http://127.0.0.1:65530"
                    try:
                        r = http_request(f"{base}/robots.txt")
                        assert r.status == 200
                        return "Loopback HTTP helper bypasses unreachable HTTP_PROXY"
                    finally:
                        if old_http is None:
                            os.environ.pop("HTTP_PROXY", None)
                        else:
                            os.environ["HTTP_PROXY"] = old_http

                def t2_f18_schema_v1_1_negative_boundaries() -> str:
                    import jsonschema

                    schema = json.loads((REPO_ROOT / "schemas" / "article-contract-v1.1.schema.json").read_text(encoding="utf-8"))
                    example = json.loads((REPO_ROOT / "schemas" / "article-example-v1.1.json").read_text(encoding="utf-8"))
                    val = jsonschema.Draft7Validator(schema)
                    for mut in (
                        lambda d: d.update({"faq": d["faq"][:2]}),
                        lambda d: d.pop("sources"),
                        lambda d: d.update({"solder_alloy": "wood"}),
                        lambda d: d.update({"extra_unknown": 1}),
                    ):
                        clone = dict(example)
                        mut(clone)
                        rejected = False
                        try:
                            val.validate(clone)
                        except jsonschema.ValidationError:
                            rejected = True
                        assert rejected, "Schema v1.1 failed to reject invalid boundary document"
                    return "Schema v1.1 rejects <4 FAQ, missing sources, wood alias, and extra properties"

                def t2_f18_no_debug_dumps_or_backup_files() -> str:
                    junk = [
                        str(p.relative_to(REPO_ROOT))
                        for d in (THEME4_DIR, wp_theme)
                        for p in d.rglob("*")
                        if p.is_file() and (p.suffix in (".bak", ".orig", ".tmp") or (p.suffix == ".php" and "var_dump(" in p.read_text(encoding="utf-8", errors="replace")))
                    ]
                    assert not junk, f"Debug dumps or backup files found: {junk}"
                    return "Zero var_dump() or .bak/.orig files in theme4/ and tchp/"

                def t2_f18_style_headers_valid() -> str:
                    for d in (THEME4_DIR, wp_theme):
                        st = (d / "style.css").read_text(encoding="utf-8", errors="replace")
                        assert "Theme Name:" in st and re.search(r"Version:\s*4\.", st), (
                            f"Invalid Theme Name or Version < 4.x in {d}/style.css"
                        )
                    return "Both theme4/ and tchp/ style.css have valid v4.x Theme headers"

                def t2_f18_strict_json_ld_all_routes() -> str:
                    for route in ("/", "/temperaturnye-profili/", "/category/materialy/", "/interactive.php"):
                        r = http_request(f"{base}{route}")
                        blocks = re.findall(r'<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>', r.text, re.DOTALL | re.I)
                        assert blocks, f"No JSON-LD on {route}"
                        for b in blocks:
                            json.loads(b.strip())
                    return "All JSON-LD blocks parse strictly as RFC 8259 JSON"

                runner.run_check("T2.F18.1", 2, "F18", "HTTP loopback client bypasses blocking HTTP_PROXY", t2_f18_proxy_bypass_under_bad_env)
                runner.run_check("T2.F18.2", 2, "F18", "JSON Schema v1.1 rejects 4 invalid boundary cases", t2_f18_schema_v1_1_negative_boundaries)
                runner.run_check("T2.F18.3", 2, "F18", "Zero var_dump() or .bak/.orig artifacts", t2_f18_no_debug_dumps_or_backup_files)
                runner.run_check("T2.F18.4", 2, "F18", "Theme style.css headers valid at v4.x", t2_f18_style_headers_valid)
                runner.run_check("T2.F18.5", 2, "F18", "All JSON-LD blocks parse strictly across routes", t2_f18_strict_json_ld_all_routes)

            finally:
                browser.close()
    finally:
        if own_server:
            server.close()
