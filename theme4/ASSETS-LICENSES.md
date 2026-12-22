# Лицензии используемых ассетов (Assets & Fonts Licenses) — «ТОЧКА ПЛАВЛЕНИЯ» (theme4)

В теме `theme4` используются открытые шрифты, иконки и оригинальные иллюстрации, соответствующие принципам автономности, юридической чистоты и полной независимости от сторонних CDN.

---

## 1. Иконки

### 1.1. Lucide Icons (SVG `24×24`, ISC License)
- **Расположение:** `theme4/assets/icons/` (25 системных UI-иконок `24×24`: `alert-triangle.svg`, `arrow-right.svg`, `book-open.svg`, `chart-line.svg`, `check.svg`, `clock.svg`, `copy.svg`, `filter.svg`, `flame.svg`, `graduation-cap.svg`, `help-circle.svg`, `link.svg`, `menu.svg`, `moon.svg`, `pin.svg`, `printer.svg`, `search.svg`, `shield-check.svg`, `shield.svg`, `sliders.svg`, `sun.svg`, `thermometer.svg`, `wrench.svg`, `x.svg`, `zap.svg`)
- **Лицензия:** [ISC License](https://github.com/lucide-icons/lucide/blob/main/LICENSE)
- **Авторское право:** Copyright (c) Lucide Contributors (fork of Feather Icons by Cole Bemis)
- **Условия:** Разрешается свободное коммерческое и некоммерческое использование, изменение и распространение при условии сохранения уведомления об авторских правах.

```text
ISC License

Copyright (c) for portions of Lucide are held by Cole Bemis 2013-2022 as part of Feather (MIT).
All other copyright (c) 2022-present Lucide Contributors.

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.
```

### 1.2. Оригинальные скетч-иконки инструментов проекта (SVG `32×32`)
- **Расположение:** `theme4/assets/icons/tool-thermometer.svg`, `theme4/assets/icons/tool-solder.svg`, `theme4/assets/icons/tool-led.svg`, `theme4/assets/icons/tool-chip.svg`
- **Происхождение и права:** Оригинальные векторные иконки (`32×32`, `stroke="currentColor"`, `stroke-width="2.6"`, `fill="var(--snyusya-paper, #ffffff)"`), созданные с нуля специально для карточек инструментов проекта «ТОЧКА ПЛАВЛЕНИЯ» без заимствования контуров из сторонних библиотек и макетов. Все права принадлежат проекту «ТОЧКА ПЛАВЛЕНИЯ».

---

## 2. Шрифты (Typography)
Локальные `.woff2`-файлы в `theme4/assets/fonts/` (подключаются через `theme4/assets/css/fonts.css`) распространяются по открытой лицензии **SIL Open Font License, Version 1.1 (OFL-1.1)**. В теме не используются внешние шрифтовые CDN (Google Fonts и аналогичные сервисы).

### 2.1. IBM Plex Sans (локально в `assets/fonts/`)
- **Автор:** Mike Abbink, Bold Monday (IBM Corp.)
- **Лицензия:** [SIL Open Font License 1.1](https://github.com/IBM/plex/blob/master/LICENSE.txt)
- **Начертания в теме:** 400 italic, 400, 500, 600, 700 (`cyrillic-ext`, `cyrillic`, `greek`, `vietnamese`, `latin-ext`, `latin`).
- **Применение:** Основной наборный текст, интерфейс, таблицы и резервный шрифт для `--font-display`.

### 2.2. JetBrains Mono (локально в `assets/fonts/`)
- **Автор:** JetBrains s.r.o.
- **Лицензия:** [SIL Open Font License 1.1](https://www.jetbrains.com/lp/mono/)
- **Начертания в теме:** 400 italic, 400, 500, 600, 700 (`cyrillic-ext`, `cyrillic`, `greek`, `vietnamese`, `latin-ext`, `latin`).
- **Применение:** Технические характеристики, калькуляторы, моноширинные табло, штампы и код.

### 2.3. Newsreader (локально в `assets/fonts/`)
- **Автор:** Production Type
- **Лицензия:** [SIL Open Font License 1.1](https://scripts.sil.org/OFL)
- **Начертания в теме:** 400 italic, 400, 500, 600 (`vietnamese`, `latin-ext`, `latin`).
- **Применение:** Редакционные акценты, цитаты и латинские фрагменты в лонгридах.

### 2.4. Caveat (локально в `assets/fonts/`)
- **Автор:** Impallari Type
- **Лицензия:** [SIL Open Font License 1.1](https://scripts.sil.org/OFL)
- **Начертания в теме:** 600, 700 (`cyrillic-ext`, `cyrillic`, `latin-ext`, `latin`).
- **Применение:** Рукописные заметки на полях (`.margin-note`, стикеры `.postit-note`, речевые пузыри маскота).

### 2.5. Unbounded (локально в `assets/fonts/`)
- **Автор:** Studio Koto, NaN, Parity Technologies, Web3 Foundation (`googlefonts/unbounded`, пакет `@fontsource/unbounded@5.3.1`)
- **Лицензия:** [SIL Open Font License 1.1](https://github.com/googlefonts/unbounded/blob/main/OFL.txt)
- **Начертания в теме:** 700, 800 (`cyrillic-ext`, `cyrillic`, `latin-ext`, `latin` — все 8 файлов `.woff2` размещены локально в `theme4/assets/fonts/` и подключены через `@font-face` в `theme4/assets/css/fonts.css`).
- **Применение:** Акцентные заголовки (`--font-display`), логотип и карточки зина.

---

## 3. Оригинальная графика, схемы и маскот «Снюся»
- **Иллюстрации маскота Снюси:** `theme4/assets/img/mascot/1.webp`–`10.webp` и `theme4/assets/img/mascot/1-anim.webp`–`4-anim.webp` (14 файлов) — оригинальные иллюстрации персонажа проекта «ТОЧКА ПЛАВЛЕНИЯ».
- **Инженерные схемы и диаграммы:** `theme4/assets/schematics/*.svg` (9 файлов) — оригинальные технические чертежи и термопрофили проекта «ТОЧКА ПЛАВЛЕНИЯ».
- **Декоративные SVG и обложки:** `theme4/assets/img/*.svg` (25 файлов), `theme4/assets/img/og-cover.png` — оригинальные графические материалы проекта «ТОЧКА ПЛАВЛЕНИЯ».
- **Ограничение:** Все указанные файлы являются оригинальной собственностью проекта; сторонние стоки и внешние CDN для изображений не используются.

---

## 4. Политика автономности
1. Все шрифты (`.woff2`), SVG-иконки, технические схемы и иллюстрации маскота хранятся локально в `theme4/assets/` и отдаются сервером без внешних CDN-запросов (без Google Fonts CDN и сторонних хостингов изображений).
2. Сторонние шрифтовые иконки исключены для ускорения отрисовки (FCP < 0.8s) и надёжности без интернета.
3. Лицензии (`SIL OFL-1.1`, `ISC`) и права на оригинальную графику разрешают использование в производственных средах как на standalone PHP-сервере, так и в WordPress.
