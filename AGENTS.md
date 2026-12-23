# Agent Guidelines & Rules — ТОЧКА ПЛАВЛЕНИЯ

## UI/UX Tool Policy
Use the UI/UX Pro Max skill as the primary design and implementation workflow.
Use MCP tools in this sequence:
1. `ui-ux-pro`: research suitable interface patterns, typography, layout and components.
2. `design-systems`: validate decisions against accessibility, W3C, WCAG and reusable design-system principles.
3. `ux-audit`: audit the completed page against Nielsen heuristics, readability, responsive layout, SEO and usability.
4. `Playwright`: inspect the actual local page at 375, 768, 1024 and 1440 px.

The visual authority is `/DESIGN.md`, not generic MCP preferences.

Never:
- Replace the project’s sketch/paper visual identity with generic SaaS UI.
- Add glowing neon halos, fluorescent text-shadow/box-shadow, translucent rgba/AI box backgrounds, glassmorphism, emojis as UI icons, or purple AI palettes. (Subtle solid 2-stop paper-wash gradients `.wash-rose`, `.wash-sage`, `.wash-cyan`, `.wash-amber` on summary/callout blocks are explicitly approved.)
- Apply negative-margin breakout to opaque previews (SVG schematics, photos, covers) — only transparent mascot cutouts may break out, moderately (max 2 per 6 Bento cards, never adjacent, max 1 in article body).
- Use inverted `--color-ink` as background for hardware LCD displays (`.te-display` must stay dark `#14161a` / `#0c0c0e` with amber digits in both themes).
- Replace approved mascot assets (`theme4/assets/img/mascot/1..10.webp`, `1-anim..4-anim.webp`) with unapproved crops without visual contact-sheet confirmation.
- Hardcode alloy temperatures outside the SSOT (`theme4/data/materials-registry.php`) or use delta arithmetic (`liquidus + N °C`).
- Modify source code, commit, push, create branches or PRs until the user explicitly approves the implementation plan.
- Treat an automated accessibility pass as a substitute for visual and keyboard-navigation checks.

## Local Environment, Palette & Verification
- Always bypass `HTTP_PROXY` for LAN smartphone calls (`192.168.31.*`) in Python via `urllib.request.build_opener(urllib.request.ProxyHandler({}))`.
- Keep the **Rick & Morty matte print palette** IDENTICAL on pills, badges, bars, and `.wash-*` accent strips in BOTH Light Mode and Dark Mode (`html.dark`) — solid hex inks with `#0c0c0c` dark text on colored badges/washes, zero muddy dark-brown/plum/olive halftones, zero neon glow, and zero translucent AI boxes:
  - Portal green: `#6fc81f` / `#78d624` (wash `#e9f8da → #cef0b0`)
  - Rick lab cyan: `#2fb7be` / `#42cad1` (wash `#e0f6f7 → #bcebee`)
  - Portal pink: `#e85492` / `#f57ab0` (wash `#fce6f0 → #f6c4da`, pink bar `#f6c4da`, `7.73:1` AAA с `#0c0c0c`)
  - Morty amber: `#ffc700` (wash `#fff4cc → #f8df88`)
- Always inspect live pages in BOTH Light Mode and Dark Mode (`html.dark`) plus mobile `375 px`, checking `.otk-stamp` vs `.speech-bubble`, `.te-display` contrast, and interactive calculators.

## Git workflow

- `main` — защищённая ветка. Не коммитить и не пушить в `main` напрямую.
- Любая правка — отдельная ветка `fix/*`, `feat/*`, `docs/*` + PR.
- Перед коммитом: `python tests/run-all-tests.py` должен быть зелёным.
- Не переписывать опубликованную историю (`force-push`) без явного разрешения.

## Editorial routing
Для исследования, статей, редактуры и подготовки публикации сначала прочитай:
1. [MASTER_EDITORIAL_BOOK.md](gem-knowledge/MASTER_EDITORIAL_BOOK.md) — единая редакционная книга (стратегия, голос Practico, терминология, факты, типы статей, SEO, таблицы, приёмка).
2. Инструкции профильных агентов в `gem-knowledge/`:
   - [AGENT_01_RESEARCH_AND_SEO.md](gem-knowledge/AGENT_01_RESEARCH_AND_SEO.md) — исследование, доказательства и бриф.
   - [AGENT_02_AUTHOR.md](gem-knowledge/AGENT_02_AUTHOR.md) — написание и расширение статьи голосом Practico.
   - [AGENT_03_REVIEW_AND_PUBLISH.md](gem-knowledge/AGENT_03_REVIEW_AND_PUBLISH.md) — рецензирование, технический паспорт статьи, валидация по схеме v1.1 и контролируемая доставка.
Эти документы имеют приоритет над любыми устаревшими правилами. Они не меняют схемы, PHP и правила Git. Не подтверждай тесты, ОТК и публикацию без фактической проверки.
