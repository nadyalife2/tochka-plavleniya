---
name: ТОЧКА ПЛАВЛЕНИЯ
description: Открытый инженерный медиа-портал, база технологических регламентов и интерактивный верстак инженера пайки
colors:
  primary: "#FFC700"
  primary-hover: "#E6B300"
  portal-green: "#6FC81F"
  portal-green-dark: "#78D624"
  rick-cyan: "#2FB7BE"
  rick-cyan-dark: "#42CAD1"
  portal-pink: "#E85492"
  portal-pink-vivid: "#F57AB0"
  neutral-bg: "#FFFFFF"
  paper: "#FFFFFF"
  paper-subtle: "#F7F6F2"
  border: "#111111"
  ink: "#0C0C0C"
  ink-muted: "#4A4A4A"
  dark-bg: "#121212"
  dark-paper: "#1C1C1E"
  dark-ink: "#F5F5F7"
  dark-muted: "#B8B8BE"
typography:
  display:
    fontFamily: "'Unbounded', 'IBM Plex Sans', sans-serif"
    fontSize: "clamp(1.5rem, 3.1vw, 2.15rem)"
    fontWeight: 800
    lineHeight: 1.12
    letterSpacing: "-0.025em"
  editorial:
    fontFamily: "'Newsreader', Georgia, serif"
    fontSize: "clamp(1.75rem, 3.2vw, 2.25rem)"
    fontWeight: 700
    lineHeight: 1.18
    letterSpacing: "-0.02em"
  body:
    fontFamily: "'IBM Plex Sans', system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.7
  label:
    fontFamily: "'JetBrains Mono', monospace"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: 1.55
  hand:
    fontFamily: "'Caveat', cursive"
    fontSize: "1.2rem"
    fontWeight: 700
rounded:
  sm: "4px"
  md: "6px"
  card: "10px"
  full: "999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.ink}"
    rounded: "{rounded.md}"
    border: "1.5px solid #111111"
  card-default:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    rounded: "{rounded.card}"
    border: "1.5px solid #111111"
---

# DESIGN.md — Дизайн-манифест «ТОЧКА ПЛАВЛЕНИЯ»

> **Визуальный авторитет проекта.** Этот документ фиксирует актуальную дизайн-систему проекта «Точка Плавления · Снюся» (Light Mode + Dark Mode), архитектуру страниц и правила доступности. Любые предложения MCP-серверов или AI-скиллов должны следовать этому документу.

---

## 1. Overview

- **Концепция:** **«Скетч-блокнот лаборатории электроники»** (*Snyusya Notebook / Technical Blueprint / Editorial Lab*).
- **Ощущение:** Инженерная тетрадь на спирали с фоновой SVG-разводкой дорожек печатной платы (`PCB traces`) поверх миллиметровки (`20px / 100px`), красная линия полей справа, технические штампы `[ОТК-2026]`, рукописные заметки на полях (`Caveat`), персонаж Снюся (прозрачные вырезки с hover/tap-анимацией).
- **Главный принцип вёрстки:** **Дискретные карточки-модули** с чёткой границей `1.5px solid #111111` и короткой твёрдой тенью `0 2px–3px 0 #111111`. **Никаких сплошных простыней, блюра и глассморфизма.**
- **Длина строки чтения:** Строго `max-width: 68ch` в редакционных материалах.
- **Источники правды:** `theme4/assets/css/tokens.css`, `theme4/assets/css/snyusya.css` и сплавы `theme4/data/materials-registry.php`.

---

## 2. Colors — Матовая принт-палитра «Рик и Морти» (Light = Dark)

> **Ключевое правило:** цветные плашки, бейджи, полосы заголовков и `.wash-*` градиенты используют **ОДИНАКОВЫЕ яркие матовые solid-hex цвета** и тёмный текст `#0c0c0c` в **обеих** темах (Light Mode и `html.dark`). Запрещены грязные коричневые/сливовые/оливковые полутона, `rgba()`-фоны и неоновое свечение.

### 2.1. Акцентная палитра (Light = Dark)

| Роль | Hex / Градиент | Контраст с `#0c0c0c` | Применение |
|---|---|---|---|
| **Portal green** | `#6fc81f` / `#78d624` | `9.28–10.66:1` (AAA) | Статус «Норма», RoHS-бейджи, активные маркеры |
| **Rick lab cyan** | `#2fb7be` / `#42cad1` | `8.05–9.87:1` (AAA) | Бейджи стандартов, `ΔU`, тренажёр, `.wash-cyan` |
| **Portal pink** | `#e85492` / `#f57ab0` | `7.73:1` (AAA для `#f57ab0`) | Дефекты, `Pb`-теги, кнопка «Брак и IPC», `.pill-pink` |
| **Morty amber** | `#ffc700` / `#f5c11a` | `11.67–12.50:1` (AAA) | Основные CTA, активный пункт TOC, предупреждения, LCD-цифры |

### 2.2. Бумажные градиенты (`.wash-*`, строго непрозрачные)

- `.wash-rose`: `linear-gradient(180deg, #fce6f0 0%, #f6c4da 100%)`
- `.wash-sage`: `linear-gradient(180deg, #e9f8da 0%, #cef0b0 100%)`
- `.wash-cyan`: `linear-gradient(180deg, #e0f6f7 0%, #bcebee 100%)`
- `.wash-amber`: `linear-gradient(180deg, #fff4cc 0%, #f8df88 100%)`

> Вложенные тёмные карточки/инпуты (`.bg-paper`, `.input-base`, `.metrology-row`) внутри `.wash-*` в Dark Mode сохраняют фон `#1c1c1e` и читаемый светлый текст `#f5f5f7` (`15.63:1`).

### 2.3. Нейтральные поверхности (меняются по теме)

| Поверхность | Light Mode | Dark Mode (`html.dark`) |
|---|---|---|
| Холст (PCB-сетка) | `#ffffff` | `#121212` |
| Карточки / модули | `#ffffff` | `#1c1c1e` |
| Суб-поверхности | `#f7f6f2` | `#232327` |
| Основной текст | `#0c0c0c` | `#f5f5f7` |
| Вторичный текст | `#4a4a4a` | `#b8b8be` (`8.62:1` AAA) |
| LCD-табло `.te-display` | `#14161a` + `#ffc700` | `#0c0c0e` + `#ffc700` |

---

## 3. Typography

| Роль | Семейство | Применение |
|---|---|---|
| **Display** | `Unbounded`, `IBM Plex Sans`, sans-serif | Крупные заголовки (`hero-title`) |
| **Sans** | `IBM Plex Sans`, system-ui, sans-serif | Интерфейс, карточки, основной текст (`16–17px`, `line-height: 1.7`) |
| **Serif** | `Newsreader`, Georgia, serif | Заголовки секций в верстаке и лонгридах |
| **Mono** | `JetBrains Mono`, monospace | Сплавы, температуры, штампы `[ОТК-2026]`, ГОСТ/IPC, таблицы (`tabular-nums`) |
| **Hand** | `Caveat`, cursive | Рукописные заметки на полях (`.margin-note`) |

### Минимальная шкала размеров

- `Display / H1`: `clamp(1.5rem, 3.1vw, 2.25rem)`
- `H2`: `1.25rem–1.5rem` (`20–24px`)
- `H3`: `1rem–1.25rem` (`16–20px`)
- `Body`: `1rem` (`16px`, в статьях `17px`)
- `Mono Small`: `0.75rem–0.875rem` (`12–14px`)
- `Stamp / Micro`: строго **`>= 0.6875rem` (`11px`)** — текст мельче `11px` запрещён.

---

## 4. Layout & Architecture

- **Брейкпоинты тестирования:** `375px`, `768px`, `1024px`, `1440px` (`0 px` горизонтального переполнения).
- **Карта ключевых страниц:**
  - `/` (`index.php`) — Hero, 4 модуля верстака + Экспресс-подбор температуры, **компактное превью 4 свежих статей** (ссылка в каталог `/articles/`), флагман, 4 рубрики, 10 микроуроков, FAQ, sticky-справочник, финальный блок со Снюсей.
  - **`/articles/` (`articles.php` / `page-articles.php`)** — выделенный каталог всех статей и уроков: поиск, фильтры по тегам, сортировка по времени чтения, Bento-сетка с правилами вкуса (`tchp_assign_bento_breakouts`), пагинация, `CollectionPage` + `BreadcrumbList`.
  - `/category/{slug}/` (`category.php`) — рубрики `start`, `materialy`, `praktika`, `oshibki` и `all`.
  - `/interactive.php` (`page-interactive.php`) — **8 инструментов верстака**:
    1. `#temp` — Терморежим + полноширинный (`940px`) 2D Canvas тренажёр прогрева площадки (`Форма жала`, `Подогрев 100 °C`, пресеты).
    2. `#iron` — Подбор паяльника (T12 / C245 / C210 / MAPP).
    3. `#checklist` — Чек-лист безопасности с сохранением в `localStorage` и кнопкой сброса.
    4. `#defect` — Дерево диагностики дефектов.
    5. `#calculator` — Дозировка пасты и флюса (IPC-7525B / Indium Corp).
    6. `#flux-selector` (алиас `#flux`) — Селектор класса флюса (J-STD-004B).
    7. `#solder-consumption` — Расход проволочного припоя (выбор сплава и `%` флюса).
    8. `#table` — Реестр 9 сплавов ГОСТ/IPC + сравнение 2 сплавов бок о бок (`Bi+Pb ~95 °C` предупреждение).
  - `/{slug}/` (`article.php` / `single.php`) — техрегламент с паспортом ОТК, тёмным LCD `.te-display`, содержанием, печатью `@media print`.
  - **Cookie-баннер (152-ФЗ Zero-PII):** компактная однострочная нижняя полоса (`~50px`) с `body.cookie-banner-open { padding-bottom }`, не перекрывает CTA, поля ввода и таблицы.

---

## 5. Touch Targets, Accessibility & Anti-Patterns

- **Мобильные тап-таргеты (`375px`):** кнопки тренажёра (`.sim-btn`), ссылки футера, поиск и хлебные крошки — минимум `36–44px` высоты.
- **Формы и скринридеры:** у всех полей есть `<label>` или `aria-label`; декоративный `.te-ghost` (`888 °C`) помечен `aria-hidden="true"`.
- **Маскоты и превью:** за контур карточки выходят **только** прозрачные вырезки Снюси (`tchp_classify_preview_image()`), не более `2` на экран из 6 Bento-карточек и никогда в соседних карточках. Непрозрачные фото/схемы всегда внутри рамки.
- **Категорически запрещено:** `backdrop-filter: blur()`, неоновые `box-shadow`/`text-shadow`, `rgba()`-плашки для статусов и бейджей, UI-эмодзи, `border-left > 1.5px`, хардкод температур вне `theme4/data/materials-registry.php`.
