<?php
/**
 * Theme Setup & Functions for ТОЧКА ПЛАВЛЕНИЯ
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 * @version 4.0.0
 */

defined('ABSPATH') || exit;

// 1. Load helper functions if available
if (file_exists(__DIR__ . '/includes/functions.php')) {
    require_once __DIR__ . '/includes/functions.php';
}

// 2. Theme Setup
add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    set_post_thumbnail_size(800, 450, true);
    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'style',
        'script',
        'navigation-widgets'
    ]);
    add_theme_support('responsive-embeds');
    add_theme_support('align-wide');
    add_theme_support('editor-styles');
    // Стили темы для редактора блоков: без tokens/build/base/snyusya паттерны и
    // типографика статьи выглядели в редакторе «бесцветными» (301 var(--…)).
    if (function_exists('add_editor_style')) {
        add_editor_style([
            'assets/css/tokens.css',
            'assets/css/fonts.css',
            'assets/css/build.css',
            'assets/css/base.css',
            'assets/css/article.css',
            'assets/css/snyusya.css',
        ]);
    }

    register_nav_menus([
        'primary' => __('Основное меню', 'site2'),
        'footer'  => __('Меню в подвале', 'site2'),
    ]);
});

// 3. Register Block Styles & 27 Snyusya Gutenberg Patterns
add_action('init', function () {
    $theme_uri  = function_exists('get_template_directory_uri') ? rtrim((string) get_template_directory_uri(), '/') : '';
    $mascot_raw = ($theme_uri !== '' ? $theme_uri : '') . '/assets/img/mascot';
    $mascot_dir = function_exists('esc_url') ? esc_url($mascot_raw) : htmlspecialchars($mascot_raw, ENT_QUOTES, 'UTF-8');

    // 3.1. Block Styles for Images
    if (function_exists('register_block_style')) {
        register_block_style('core/image', [
            'name'  => 'blueprint',
            'label' => __('Инженерный чертёж', 'site2'),
        ]);
        register_block_style('core/image', [
            'name'  => 'polaroid',
            'label' => __('Лабораторный полароид', 'site2'),
        ]);
        register_block_style('core/image', [
            'name'  => 'washi',
            'label' => __('Со скотчем (Washi)', 'site2'),
        ]);
    }

    // 3.2. Block Patterns Category
    if (function_exists('register_block_pattern_category')) {
        register_block_pattern_category('tochka-plavleniya', [
            'label' => __('ТОЧКА ПЛАВЛЕНИЯ', 'site2'),
        ]);
    }

    // 3.3. Block Patterns (21 upgraded + 6 new Snyusya modular patterns)
    if (function_exists('register_block_pattern')) {

        // 1. Стикер: Главный принцип (TL;DR по центру)
        register_block_pattern('tochka-plavleniya/tldr-center', [
            'title'       => __('1. Стикер: Главный принцип (TL;DR по центру)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Крафтовый стикер Снюси с ключевым выводом за 10 секунд', 'site2'),
            'content'     => '<!-- wp:group {"className":"postit-note"} -->
<div class="wp-block-group postit-note"><!-- wp:paragraph {"className":"postit-note__title"} -->
<p class="postit-note__title">Главный принцип // Регламент 10 секунд</p>
<!-- /wp:paragraph --><!-- wp:paragraph {"className":"font-semibold leading-relaxed m-0"} -->
<p class="font-semibold leading-relaxed m-0">[Сформулируйте ключевой практический вывод операции: проверяемое условие, режим и результат по техническому регламенту конкретной задачи].</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->',
        ]);

        // 2. Стикер: Заметка на полях
        register_block_pattern('tochka-plavleniya/tldr-aside', [
            'title'       => __('2. Стикер: Заметка на полях (сбоку от текста)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Компактный стикер-памятка, видимый на всех экранах от 375 до 1440 px', 'site2'),
            'content'     => '<!-- wp:group {"className":"postit-note"} -->
<div class="wp-block-group postit-note"><!-- wp:paragraph {"className":"postit-note__title"} -->
<p class="postit-note__title">Заметка на полях</p>
<!-- /wp:paragraph --><!-- wp:paragraph {"className":"text-sm leading-relaxed m-0"} -->
<p class="text-sm leading-relaxed m-0">[Компактная пометка: важный нюанс подготовки, граничные условия применимости или практический совет со ссылкой на документацию].</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->',
        ]);

        // 3. Техника безопасности (Safety First)
        register_block_pattern('tochka-plavleniya/safety-warning', [
            'title'       => __('3. Врезка: Техника безопасности (Safety First)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция предостережения от термоудара и повреждения чипов', 'site2'),
            'content'     => '<!-- wp:group {"className":"section-frame"} -->
<div class="wp-block-group section-frame"><!-- wp:html -->
<div class="section-tab section-tab--defect">Техника безопасности (Safety First)</div>
<!-- /wp:html --><!-- wp:group {"className":"section-box section-box--defect"} -->
<div class="wp-block-group section-box section-box--defect"><!-- wp:paragraph {"className":"m-0"} -->
<p class="m-0"><strong>Внимание (Техника безопасности):</strong> [Проверенное предупреждение по безопасности или предел термоудара для конкретного компонента с указанием граничных условий и источника из документации].</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->',
        ]);

        // 4. Совет мастера (Pro Tip)
        register_block_pattern('tochka-plavleniya/pro-tip', [
            'title'       => __('4. Врезка: Совет мастера (Pro Tip)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция «Норма» с тонким практическим лайфхаком', 'site2'),
            'content'     => '<!-- wp:group {"className":"section-frame"} -->
<div class="wp-block-group section-frame"><!-- wp:html -->
<div class="section-tab section-tab--norm">Инженерная рекомендация (Pro Tip)</div>
<!-- /wp:html --><!-- wp:group {"className":"section-box section-box--norm"} -->
<div class="wp-block-group section-box section-box--norm"><!-- wp:paragraph {"className":"m-0"} -->
<p class="m-0"><strong>Инженерная рекомендация:</strong> [Практическая рекомендация мастера с указанием граничных условий применимости под конкретную технологию или тип платы].</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->',
        ]);

        // 5. Стандарт IPC / ГОСТ
        register_block_pattern('tochka-plavleniya/ipc-note', [
            'title'       => __('5. Врезка: Стандарт IPC-A-610 / ГОСТ', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина со ссылкой на отраслевой регламент', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Стандарт IPC-A-610 / ГОСТ</span><span>КЛАСС 2</span></div><div class="zine-card__body"><p class="m-0"><strong>Нормативное требование:</strong> [Требование стандарта к проверяемому соединению со ссылкой на класс приёмки Class 1/2/3 и пункт спецификации].</p></div></section>
<!-- /wp:html -->',
        ]);

        // 6. Картинка слева + Текст справа
        register_block_pattern('tochka-plavleniya/media-text-left', [
            'title'       => __('6. Иллюстрация слева + Текст справа', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Двухколоночная карточка step-split с иллюстрацией слева и разбором справа', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Иллюстрация и разбор</span><span>ЭТАП 01</span></div><div class="zine-card__body step-split"><div class="hero-visual hero-visual--compact"><div class="speech-bubble">Смотрим галтель и угол смачивания!</div><img src="' . $mascot_dir . '/1.webp" alt="Контроль паяного соединения" class="snyusya-blend" /></div><div><h3>[Контроль паяного соединения под микроскопом]</h3><p>[Критерии визуального контроля галтели по IPC-A-610G для конкретного сплава: вогнутый мениск, угол смачивания и допустимый вид поверхности (глянцевый для ПОС-61 / полуматовый сатиновый для бессвинцовых сплавов)].</p></div></div></section>
<!-- /wp:html -->',
        ]);

        // 7. Текст слева + Картинка справа
        register_block_pattern('tochka-plavleniya/media-text-right', [
            'title'       => __('7. Текст слева + Иллюстрация справа', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Зеркальная карточка step-split для чередования ритма в лонгриде', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Позиционирование и контроль</span><span>ЭТАП 02</span></div><div class="zine-card__body step-split"><div><h3>[Позиционирование и контроль монтажа]</h3><p>[Технологические указания по монтажу конкретного компонента: позиционирование, высота сопла инструмента и интенсивность воздушного потока].</p></div><div class="hero-visual hero-visual--compact"><div class="speech-bubble">Сопло держим строго вертикально!</div><img src="' . $mascot_dir . '/4.webp" alt="Позиционирование и монтаж" class="snyusya-blend" /></div></div></section>
<!-- /wp:html -->',
        ]);

        // 8. Сравнение «БРАК vs НОРМА (ДО / ПОСЛЕ)»
        register_block_pattern('tochka-plavleniya/compare-defect-norm', [
            'title'       => __('8. Сравнение: БРАК vs НОРМА (ДО / ПОСЛЕ)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Две папки-секции «Ошибки (Брак)» и «Приёмка (Норма)» для наглядного контроля', 'site2'),
            'content'     => '<!-- wp:html -->
<div class="grid-2"><section class="section-frame"><h2 class="section-tab section-tab--defect">ДЕФЕКТ (БРАК)</h2><div class="section-box section-box--defect"><div class="hero-visual hero-visual--compact"><img src="' . $mascot_dir . '/2.webp" alt="Дефект пайки" class="snyusya-blend" /></div><p><strong>[Признаки брака соединения]:</strong> [Описание недопустимых дефектов по IPC-A-610: холодная пайка, каверны, мостики припоя].</p></div></section><section class="section-frame"><h2 class="section-tab section-tab--norm">НОРМА (ГОСТ / IPC-A-610)</h2><div class="section-box section-box--norm"><div class="hero-visual hero-visual--compact"><img src="' . $mascot_dir . '/1.webp" alt="Норма пайки" class="snyusya-blend" /></div><p><strong>[Критерии нормы Class 2/3]:</strong> [Описание признаков качественного соединения: вогнутый мениск, угол контакта менее 30 градусов, полное смачивание площадок].</p></div></section></div>
<!-- /wp:html -->',
        ]);

        // 9. Векторная схема термопрофиля
        register_block_pattern('tochka-plavleniya/thermal-profile-svg', [
            'title'       => __('9. График: Инженерная кривая термопрофиля (SVG)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина с инженерной кривой 4 фаз нагрева Preheat, Soak, Reflow и Cooling', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Термопрофиль оплавления (SAC305)</span><span>IPC/JEDEC J-STD-020D</span></div><div class="zine-card__body"><div class="tech-table-wrap"><svg viewBox="0 0 540 220" width="100%" height="auto" fill="none" class="max-w-full" role="img" aria-label="Схема термопрофиля оплавления SAC305"><rect width="540" height="220" rx="8" class="fill-paper-subtle stroke-paper-border" stroke-width="1.5"/><line x1="40" y1="180" x2="500" y2="180" stroke="currentColor" stroke-opacity="0.2" stroke-width="1.5" stroke-dasharray="4 4"/><line x1="40" y1="110" x2="500" y2="110" stroke="currentColor" stroke-opacity="0.2" stroke-width="1" stroke-dasharray="3 4"/><line x1="40" y1="50" x2="500" y2="50" stroke="currentColor" stroke-opacity="0.2" stroke-width="1" stroke-dasharray="2 4"/><path d="M40 180 Q120 160 180 110 T320 50 T440 80 T500 180" stroke="var(--snyusya-ink,#1c1917)" stroke-width="3" stroke-linecap="round" fill="none"/><circle cx="180" cy="110" r="6" fill="#ffc700" stroke="var(--snyusya-ink,#1c1917)" stroke-width="2"/><circle cx="320" cy="50" r="6" fill="#ff66a3" stroke="var(--snyusya-ink,#1c1917)" stroke-width="2"/><circle cx="440" cy="80" r="6" fill="#5ce1e6" stroke="var(--snyusya-ink,#1c1917)" stroke-width="2"/><text x="110" y="96" font-family="Caveat,cursive" font-size="18" font-weight="700" fill="var(--snyusya-ink,#1c1917)">Preheat (150°C)</text><text x="270" y="36" font-family="Caveat,cursive" font-size="19" font-weight="700" fill="#9e2a2b">Peak Reflow (242°C)</text><text x="430" y="115" font-family="Caveat,cursive" font-size="18" font-weight="700" fill="var(--snyusya-ink,#1c1917)">Cooling (6°C/s)</text><text x="40" y="202" font-family="JetBrains Mono,monospace" font-size="11" fill="currentColor" fill-opacity="0.7">0s</text><text x="165" y="202" font-family="JetBrains Mono,monospace" font-size="11" fill="currentColor" fill-opacity="0.7">90s (Soak)</text><text x="305" y="202" font-family="JetBrains Mono,monospace" font-size="11" fill="currentColor" fill-opacity="0.7">210s (TAL)</text><text x="470" y="202" font-family="JetBrains Mono,monospace" font-size="11" fill="currentColor" fill-opacity="0.7">300s</text></svg></div><p class="text-xs font-mono m-0">Рис. Учебный пример термопрофиля оплавления SAC305 (Liquidus 217°C) при толщине платы более 1.6 мм.</p></div></section>
<!-- /wp:html -->',
        ]);

        // 10. Пошаговый регламент операции
        register_block_pattern('tochka-plavleniya/step-procedure', [
            'title'       => __('10. Пошаговый регламент операции (Шаги 1–4)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина step-split с пошаговым технологическим процессом и Снюсей', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>Пошаговый регламент операции</h2><span>3 ШАГА</span></div><div class="zine-card__body step-split"><ol class="bullet-list"><li><strong>Шаг 01 — Подготовка и фиксация:</strong> [очистка контактных площадок, фиксация платы и предварительный подогрев по техкарте].</li><li><strong>Шаг 02 — Нанесение флюса и нагрев:</strong> [тип флюса, дозирование припоя, уставка термоинструмента и время контакта].</li><li><strong>Шаг 03 — Охлаждение и контроль:</strong> [кристаллизация без вибраций и визуальный контроль мениска смачивания].</li></ol><div class="hero-visual hero-visual--compact"><div class="speech-bubble">Держим время контакта 2–3 секунды!</div><img src="' . $mascot_dir . '/3.webp" alt="Снюся в защитных очках" class="snyusya-blend" /></div></div></section>
<!-- /wp:html -->',
        ]);

        // 11. Что понадобится (Оснастка и инструмент)
        register_block_pattern('tochka-plavleniya/tools-needed', [
            'title'       => __('11. Карточка: Оснастка и материалы (Что понадобится)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция со списком оборудования и расходников', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><div class="section-tab section-tab--calc">Оснастка и материалы // Спецификация</div><div class="section-box section-box--calc"><ul class="bullet-list"><li><strong>[Оборудование 1]:</strong> [Модель термоинструмента и рабочее сопло/жало]</li><li><strong>[Оснастка 2]:</strong> [Нижний подогрев / термостол с датчиком обратной связи]</li><li><strong>[Флюс / Паста]:</strong> [Тип флюса по J-STD-004 и марка под задачу]</li><li><strong>[Расходный материал]:</strong> [Марка припоя по ГОСТ/ISO и вспомогательные средства]</li></ul></div></section>
<!-- /wp:html -->',
        ]);

        // 12. Чек-лист готовности перед пайкой
        register_block_pattern('tochka-plavleniya/checklist-preflight', [
            'title'       => __('12. Чек-лист: Инженерный контроль перед операцией', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина с фирменным чек-листом и индикаторами готовности', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Контрольный чек-лист перед включением</span><span>PREFLIGHT</span></div><div class="zine-card__body"><ul class="checklist"><li><strong>Влагосодержание чипов:</strong> проверка чувствительности к влаге MSL по J-STD-020, сушка при необходимости.</li><li><strong>Антистатическая защита ESD:</strong> заземление рабочего места, антистатический браслет и инструмент.</li><li><strong>Термоконтроль:</strong> калибровка термодатчика в зоне пайки по технологической карте.</li><li><strong>Срок годности материалов:</strong> проверка флюса и пасты на отсутствие расслоения и осадка.</li></ul></div></section>
<!-- /wp:html -->',
        ]);

        // 13. BOM-таблица параметров
        register_block_pattern('tochka-plavleniya/bom-table', [
            'title'       => __('13. Таблица: Параметры режимов (BOM-table)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина со скролл-таблицей режимов, температур и допусков', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>Спецификация режимов (BOM)</span><span>ДОПУСКИ</span></div><div class="zine-card__body"><div class="tech-table-wrap"><table class="tech-table"><caption>Контрольные параметры технологического процесса</caption><thead><tr><th scope="col">Параметр / Инструмент</th><th scope="col">Режим техпроцесса</th><th scope="col">Допуск / Спецификация</th></tr></thead><tbody><tr><td>[Название термоинструмента]</td><td class="mono">[Рабочая уставка]</td><td>[Допустимый коридор по ТУ]</td></tr><tr><td>[Подогрев платы / термостол]</td><td class="mono">[T подогрева]</td><td>[Датчик контроля / термопара]</td></tr><tr><td>[Флюс / паяльная паста]</td><td class="mono">[J-STD-004]</td><td>[Метод удаления остатков]</td></tr><tr><td>[Время контакта / выдержка]</td><td class="mono">[2–3 сек]</td><td>[Стандарт IPC / ГОСТ]</td></tr></tbody></table></div></div></section>
<!-- /wp:html -->',
        ]);

        // 14. FAQ / Блок частых вопросов
        register_block_pattern('tochka-plavleniya/faq-accordion', [
            'title'       => __('14. Блок: Частые вопросы и ошибки (FAQ)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция с карточками вопросов и ответов для читателей', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><div class="section-tab section-tab--articles">Частые вопросы и ошибки (FAQ)</div><div class="section-box section-box--articles"><div class="grid-2"><div class="zine-card"><div class="zine-card__body"><h3>[Вопрос 1: Допустимый температурный предел компонента]</h3><p>[Ответ: Укажите проверенный пиковый предел и максимальное время воздействия со ссылкой на datasheet или стандарт J-STD-020].</p></div></div><div class="zine-card"><div class="zine-card__body"><h3>[Вопрос 2: Время нахождения припоя над ликвидусом (TAL)]</h3><p>[Ответ: Укажите расчётный диапазон времени над ликвидусом для используемого сплава и паяльной пасты с учётом теплоёмкости платы].</p></div></div></div></div></section>
<!-- /wp:html -->',
        ]);

        // 15. Заметка на полях (Стикер)
        register_block_pattern('tochka-plavleniya/marginalia-note', [
            'title'       => __('15. Заметка на полях (Marginalia со стрелкой)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Фирменная рукописная пометка на стикере, доступная на всех ширинах экрана', 'site2'),
            'content'     => '<!-- wp:group {"className":"postit-note"} -->
<div class="wp-block-group postit-note"><!-- wp:paragraph {"className":"postit-note__title"} -->
<p class="postit-note__title">Пометка на полях</p>
<!-- /wp:paragraph --><!-- wp:paragraph {"className":"handwriting text-xl m-0"} -->
<p class="handwriting text-xl m-0">[Важная инженерная деталь: практический нюанс операции с обоснованием физического механизма процесса под конкретный компонент].</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->',
        ]);

        // 16. Секция: где ошибаются
        register_block_pattern('tochka-plavleniya/section-mistakes', [
            'title'       => __('16. Секция: Где ошибаются и почему это важно', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция дефектов с таблицей типичных ошибок и их цены', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><h2 class="section-tab section-tab--defect wp-block-heading">Где ошибаются и почему это важно</h2><div class="section-box section-box--defect"><p>[Одно предложение: какое заблуждение встречается чаще всего и почему оно возникает].</p><div class="tech-table-wrap"><table class="tech-table"><thead><tr><th scope="col">Ошибка</th><th scope="col">Что происходит</th><th scope="col">Цена ошибки</th></tr></thead><tbody><tr><td>[Типичная ошибка 1]</td><td>[Наблюдаемое последствие]</td><td class="mono">[Время, деньги, риск]</td></tr><tr><td>[Типичная ошибка 2]</td><td>[Наблюдаемое последствие]</td><td class="mono">[Время, деньги, риск]</td></tr><tr><td>[Типичная ошибка 3]</td><td>[Наблюдаемое последствие]</td><td class="mono">[Время, деньги, риск]</td></tr></tbody></table></div></div></section>
<!-- /wp:html -->',
        ]);

        // 17. Секция: признаки результата
        register_block_pattern('tochka-plavleniya/section-result-signs', [
            'title'       => __('17. Секция: Признаки результата по шагам', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция «Норма» с чек-листом проверок после каждого шага', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><h2 class="section-tab section-tab--norm wp-block-heading">Признаки результата по шагам</h2><div class="section-box section-box--norm"><p>[Одно предложение: зачем проверять результат после каждого шага, а не только в конце].</p><ul class="checklist"><li><strong>Шаг 1 — [название]:</strong> [что должно быть видно, слышно или измеримо].</li><li><strong>Шаг 2 — [название]:</strong> [признак правильного результата].</li><li><strong>Шаг 3 — [название]:</strong> [признак правильного результата].</li><li><strong>Шаг 4 — [название]:</strong> [признак правильного результата].</li></ul></div></section>
<!-- /wp:html -->',
        ]);

        // 18. Секция: нюансы
        register_block_pattern('tochka-plavleniya/section-nuances', [
            'title'       => __('18. Секция: Нюансы, которых не ждут', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина с четырьмя заметками-стикерами про неочевидные ситуации', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>Нюансы, которых не ждут</h2><span>4 СИТУАЦИИ</span></div><div class="zine-card__body"><div class="grid-2"><aside class="postit-note"><div class="postit-note__title">[Нюанс 1]</div><p class="m-0">[Почему это неочевидно и как меняет действие].</p></aside><aside class="postit-note"><div class="postit-note__title">[Нюанс 2]</div><p class="m-0">[Почему это неочевидно и как меняет действие].</p></aside><aside class="postit-note"><div class="postit-note__title">[Нюанс 3]</div><p class="m-0">[Почему это неочевидно и как меняет действие].</p></aside><aside class="postit-note"><div class="postit-note__title">[Нюанс 4]</div><p class="m-0">[Почему это неочевидно и как меняет действие].</p></aside></div></div></section>
<!-- /wp:html -->',
        ]);

        // 19. Секция: диагностика
        register_block_pattern('tochka-plavleniya/section-diagnostics', [
            'title'       => __('19. Секция: Диагностика «симптом → причина → решение»', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция с таблицей диагностики: что видно, почему и что делать', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><h2 class="section-tab section-tab--defect wp-block-heading">Диагностика: симптом → причина → решение</h2><div class="section-box section-box--defect"><div class="tech-table-wrap"><table class="tech-table"><thead><tr><th scope="col">Симптом</th><th scope="col">Вероятная причина</th><th scope="col">Что сделать</th></tr></thead><tbody><tr><td>[Что видно]</td><td>[Почему так]</td><td>[Действие]</td></tr><tr><td>[Что видно]</td><td>[Почему так]</td><td>[Действие]</td></tr><tr><td>[Что видно]</td><td>[Почему так]</td><td>[Действие]</td></tr><tr><td>[Что видно]</td><td>[Почему так]</td><td>[Действие]</td></tr></tbody></table></div></div></section>
<!-- /wp:html -->',
        ]);

        // 20. Секция: сравнение
        register_block_pattern('tochka-plavleniya/section-comparison', [
            'title'       => __('20. Секция: Сравнение вариантов', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Папка-секция со скролл-таблицей вариантов по понятным параметрам', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="section-frame"><h2 class="section-tab section-tab--calc wp-block-heading">Сравнение вариантов</h2><div class="section-box section-box--calc"><div class="tech-table-wrap"><table class="tech-table"><thead><tr><th scope="col">Вариант</th><th scope="col">Плюсы</th><th scope="col">Минусы</th><th scope="col">Когда выбирать</th></tr></thead><tbody><tr><td class="mono">[Вариант 1]</td><td>[Плюсы]</td><td>[Минусы]</td><td>[Условие]</td></tr><tr><td class="mono">[Вариант 2]</td><td>[Плюсы]</td><td>[Минусы]</td><td>[Условие]</td></tr><tr><td class="mono">[Вариант 3]</td><td>[Плюсы]</td><td>[Минусы]</td><td>[Условие]</td></tr></tbody></table></div></div></section>
<!-- /wp:html -->',
        ]);

        // 21. Секция: если не получилось
        register_block_pattern('tochka-plavleniya/section-if-failed', [
            'title'       => __('21. Секция: Что делать, если не получилось', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Карточка зина с коротким планом отката и повторной попытки без паники', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>Что делать, если не получилось</h2><span>ОТКАТ · 5 ШАГОВ</span></div><div class="zine-card__body"><p>[Одно предложение: одна неудача не означает, что режим или инструмент не подходят].</p><ol class="bullet-list"><li>[Остановиться и не греть повторно]</li><li>[Проверить контакт и флюс]</li><li>[Вернуться на шаг назад]</li><li>[Повторить с меньшим теплом]</li><li>[Зафиксировать, что изменилось]</li></ol></div></section>
<!-- /wp:html -->',
        ]);

        // 22. Снюся: Карточка зина с заметкой на полях и чек-листом
        register_block_pattern('tochka-plavleniya/snyusya-zine-section', [
            'title'       => __('22. Снюся: Карточка зина с заметкой на полях и чек-листом', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Фирменная тетрадная карточка зина с маскотом Снюсей, заметкой на полях и чек-листом', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="margin-note margin-note--tilt-left">ПОС-61 и SAC305 не путай!</div><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>01. ПОДГОТОВКА И БЕЗОПАСНОСТЬ</h2><span>CHECKLIST · 320 °C</span></div><div class="zine-card__body step-split"><div class="hero-visual"><div class="speech-bubble">Очки и вытяжка — закон!</div><img src="' . $mascot_dir . '/3.webp" alt="Снюся в защитных очках и респираторе" class="snyusya-blend" /></div><ul class="checklist"><li><strong>Очистить площадки:</strong> изопропиловый спирт и безворсовая салфетка.</li><li><strong>Прогреть паяльник:</strong> 280–300 °C для ПОС-61 или 330–350 °C для бессвинца.</li><li><strong>Нанести флюс:</strong> тонкий слой безотмывочного или канифольного геля.</li><li><strong>Зафиксировать плату:</strong> держатель «третья рука» без перекоса.</li></ul></div></section>
<!-- /wp:html -->',
        ]);

        // 23. Снюся: Таблица температур + стикер шпаргалки
        register_block_pattern('tochka-plavleniya/snyusya-temp-postit', [
            'title'       => __('23. Снюся: Таблица температур + стикер шпаргалки', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Сетка temp-grid: скролл-таблица режимов сплавов и стикер со скотчем', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="margin-note margin-note--low">Пик не дольше 3 сек!</div><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>Температурные коридоры припоев</h2><span>TEMP-GRID</span></div><div class="zine-card__body temp-grid"><div class="tech-table-wrap"><table class="tech-table"><caption>Рабочие уставки жала для типичных сплавов</caption><thead><tr><th scope="col">Сплав</th><th scope="col">Ликвидус</th><th scope="col">Уставка жала</th></tr></thead><tbody><tr><td class="mono">ПОС-61</td><td class="mono">183–190 °C</td><td class="mono">260–295 °C</td></tr><tr><td class="mono">SAC305</td><td class="mono">217–220 °C</td><td class="mono">310–350 °C</td></tr><tr><td class="mono">Sn42Bi58</td><td class="mono">138 °C</td><td class="mono">200–230 °C</td></tr></tbody></table></div><aside class="postit-note" aria-label="Шпаргалка по температуре"><div class="postit-note__title">Шпаргалка</div><ul class="checklist checklist--compact"><li>Контакт жала: 2–3 сек</li><li>Не давить на площадку</li><li>Отмыть активный флюс</li></ul></aside></div></section>
<!-- /wp:html -->',
        ]);

        // 24. Снюся: Итоговая полоса результата (Breakout + Hover-GIF)
        register_block_pattern('tochka-plavleniya/snyusya-result-strip', [
            'title'       => __('24. Снюся: Итоговая полоса результата (Breakout + Hover-GIF)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Итоговый баннер с кнопкой перехода к калькулятору и анимированной Снюсей', 'site2'),
            'content'     => '<!-- wp:html -->
<div class="result-strip result-strip--breakout"><div><div>Итог: блестящая вогнутая галтель без мостиков и перегрева текстолита.</div><div class="result-strip__cta"><a href="/interactive.php" class="btn btn-primary snyusya-btn">Подобрать режим в калькуляторе</a></div></div><img src="' . $mascot_dir . '/1.webp" data-static="' . $mascot_dir . '/1.webp" data-gif="' . $mascot_dir . '/1-anim.webp" tabindex="0" alt="Снюся одобряет результат пайки" class="result-strip__mascot snyusya-hover-gif" /></div>
<!-- /wp:html -->',
        ]);

        // 25. Снюся: Разделитель PCB-шина
        register_block_pattern('tochka-plavleniya/snyusya-pcb-connector', [
            'title'       => __('25. Снюся: Разделитель PCB-шина (PCB Connector)', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Декоративная печатная шина между модульными карточками статьи', 'site2'),
            'content'     => '<!-- wp:html -->
<div class="pcb-connector" aria-hidden="true"><div class="pcb-bus"><span></span><span></span><span></span></div><div class="pcb-bus"><span></span><span></span><span></span></div></div>
<!-- /wp:html -->',
        ]);

        // 26. Снюся: Папки «Ошибки vs Норма» с маскотом
        register_block_pattern('tochka-plavleniya/snyusya-defect-norm-folders', [
            'title'       => __('26. Снюся: Папки «Ошибки vs Норма» с маскотом', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Две папки-вкладки со списками признаков брака и нормы и подсказками Снюси', 'site2'),
            'content'     => '<!-- wp:html -->
<div class="grid-2"><section class="section-frame"><h2 class="section-tab section-tab--defect wp-block-heading">Ошибки (Брак)</h2><div class="section-box section-box--defect"><ul class="bullet-list"><li>Матовая бугристая капля (холодная пайка)</li><li>Перегрев и отслоение дорожки от текстолита</li><li>Перемычка припоя между соседними выводами</li></ul><div class="hero-visual hero-visual--spaced hero-visual--compact"><div class="speech-bubble">Держишь дольше 5 сек — перегрев!</div><img src="' . $mascot_dir . '/2.webp" alt="Снюся предупреждает об ошибке" class="snyusya-blend" /></div></div></section><section class="section-frame"><h2 class="section-tab section-tab--norm wp-block-heading">Приёмка (Норма)</h2><div class="section-box section-box--norm"><ul class="bullet-list"><li>Вогнутый мениск с плавным переходом на площадку</li><li>Угол смачивания менее 30° по IPC-A-610G</li><li>Чистая зона вокруг вывода без обуглившегося флюса</li></ul><div class="hero-visual hero-visual--spaced hero-visual--compact"><div class="speech-bubble">Чистая галтель — принимаем!</div><img src="' . $mascot_dir . '/1.webp" alt="Снюся принимает качественную пайку" class="snyusya-blend" /></div></div></section></div>
<!-- /wp:html -->',
        ]);

        // 27. Снюся: Вводная карточка регламента со штампом ОТК
        register_block_pattern('tochka-plavleniya/snyusya-otk-zine-header', [
            'title'       => __('27. Снюся: Вводная карточка регламента со штампом ОТК', 'site2'),
            'categories'  => ['tochka-plavleniya'],
            'description' => __('Вводная карточка зина со штампом ОТК, мета-тегами и маскотом Снюсей', 'site2'),
            'content'     => '<!-- wp:html -->
<section class="zine-card"><div class="zine-card__bar"><h2 class="wp-block-heading"><span class="portal-dot" aria-hidden="true"></span>РЕГЛАМЕНТ ЛАБОРАТОРИИ</h2><span>ГОСТ / IPC-A-610G</span></div><div class="zine-card__body hero"><span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span><div><div class="article-meta-row"><span>ПОС-61 / SAC305</span><span>Практик</span><span>8 мин</span></div><div class="article-title">[Название технологического регламента]</div><p class="hero-lead">[Короткий инженерный лид: какая операция разбирается, для каких сплавов и плат она применима и какой результат проверяется].</p></div><div class="hero-visual"><div class="speech-bubble">Сверяй температуру по паспорту!</div><img src="' . $mascot_dir . '/1.webp" alt="Снюся — маскот лаборатории Точка Плавления" class="snyusya-blend" /></div></div></section>
<!-- /wp:html -->',
        ]);
    }
});

// 4. Fail-safe Routing & Fallbacks (Zero-404 Architecture)
add_action('template_redirect', function () {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $path = trim((string)($uri ?? ''), '/');

    // 4.0. Legacy / Direct category.php requests -> 301 Permanent Redirect to canonical WP category
    if ($path === 'category.php' || $path === 'category') {
        $slug = $_GET['slug'] ?? '';
        if (!empty($slug)) {
            $cat_map = [
                'start'         => 'старт-и-база',
                'старт-и-база' => 'старт-и-база',
                'start-i-baza'  => 'старт-и-база',
                'praktika'      => 'praktika',
                'oshibki'       => 'oshibki',
                'materialy'     => 'materialy'
            ];
            $target_slug = $cat_map[$slug] ?? $slug;
            $cat = function_exists('get_category_by_slug') ? get_category_by_slug($target_slug) : null;
            if (!$cat && function_exists('get_category_by_slug')) {
                $cat = get_category_by_slug($slug);
            }
            if ($cat && !is_wp_error($cat) && function_exists('get_category_link')) {
                wp_safe_redirect(get_category_link($cat->term_id), 301);
                exit;
            }
            if (function_exists('home_url')) {
                wp_safe_redirect(home_url('/category/' . urlencode($target_slug) . '/'), 301);
                exit;
            }
        }
    }

    if (is_404()) {
        // 4.1. Root URL
        if ($path === '' || empty($path)) {
            status_header(200);
            require __DIR__ . '/index.php';
            exit;
        }

        // 4.2. Interactive Workbench
        if ($path === 'interactive' || $path === 'interactive.php') {
            status_header(200);
            require __DIR__ . '/page-interactive.php';
            exit;
        }

        // 4.2.1. Articles Catalog
        if ($path === 'articles' || $path === 'articles.php' || $path === 'stati') {
            status_header(200);
            require __DIR__ . '/page-articles.php';
            exit;
        }

        // 4.3. Legal Pages
        if ($path === 'privacy' || $path === 'privacy.php') {
            status_header(200);
            require __DIR__ . '/privacy.php';
            exit;
        }
        if ($path === 'terms' || $path === 'terms.php') {
            status_header(200);
            require __DIR__ . '/terms.php';
            exit;
        }
        if ($path === 'cookies' || $path === 'cookies.php') {
            status_header(200);
            require __DIR__ . '/cookies.php';
            exit;
        }
    }
});

// 4.4. Clean Typography: Disable WP Emoji to SVG conversion to avoid duplicated icons & preserve clean text
add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_styles', 'print_emoji_styles');
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
    remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
});

// 5. Disable WordPress comments (Zero-PII / 152-ФЗ compliance)
add_filter('comments_open', '__return_false', 20, 2);
add_filter('pings_open', '__return_false', 20, 2);
add_filter('comments_array', '__return_empty_array', 10, 2);

// 5.1. Block guest user enumeration via REST API (/wp-json/wp/v2/users) — 152-ФЗ Zero-PII
add_filter('rest_endpoints', function ($endpoints) {
    if (!is_user_logged_in()) {
        if (isset($endpoints['/wp/v2/users'])) {
            unset($endpoints['/wp/v2/users']);
        }
        if (isset($endpoints['/wp/v2/users/(?P<id>[\d]+)'])) {
            unset($endpoints['/wp/v2/users/(?P<id>[\d]+)']);
        }
    }
    return $endpoints;
});

// 6. Подключение модуля импорта базы знаний и регламентов ТЧП
require_once __DIR__ . '/includes/demo-importer.php';

// 8. Резервная отдача GEO и LLM файлов (llms.txt, llms-full.txt, robots.txt) через WordPress
add_action('init', function () {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $req = trim((string)($uri ?? ''), '/');
    if ($req === 'llms.txt' || $req === 'llms-full.txt' || $req === 'robots.txt') {
        $theme_file = function_exists('get_template_directory') ? get_template_directory() . '/' . $req : __DIR__ . '/' . $req;
        $root_file  = defined('ABSPATH') ? ABSPATH . $req : null;
        $target     = ($root_file && file_exists($root_file)) ? $root_file : (file_exists($theme_file) ? $theme_file : null);
        if ($target) {
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Robots-Tag: all');
            readfile($target);
            exit;
        }
    }
});

/**
 * GEO: если rich-snippet Rank Math активен (тема свою схему не выводит),
 * добавляем факты из полей tchp-content прямо в его JSON-LD:
 * припой/температуры/стандарт (additionalProperty), источники (citation),
 * редакционную проверку (reviewedBy).
 */
add_filter('rank_math/json_ld', function ($data, $jsonld = null) {
    if (!is_array($data) || !function_exists('is_singular') || !is_singular()) {
        return $data;
    }
    if (!function_exists('tchp_get_geo_facts')) {
        return $data;
    }
    $post_id = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
    if ($post_id <= 0) {
        return $data;
    }
    $facts = tchp_get_geo_facts($post_id);
    if (empty($facts['additionalProperty']) && empty($facts['citation']) && empty($facts['reviewedBy'])) {
        return $data;
    }
    $enrich = static function (array &$node) use ($facts) {
        $type  = $node['@type'] ?? '';
        $types = is_array($type) ? $type : [$type];
        if (!array_intersect($types, ['Article', 'TechArticle', 'BlogPosting', 'NewsArticle'])) {
            return false;
        }
        if (!empty($facts['additionalProperty'])) {
            $existing = isset($node['additionalProperty']) && is_array($node['additionalProperty']) ? $node['additionalProperty'] : [];
            $node['additionalProperty'] = array_merge($existing, $facts['additionalProperty']);
        }
        if (!empty($facts['citation']) && empty($node['citation'])) {
            $node['citation'] = $facts['citation'];
        }
        if (!empty($facts['reviewedBy'])) {
            $node['reviewedBy'] = $facts['reviewedBy'];
        }
        if (!empty($facts['keywords']) && empty($node['keywords'])) {
            $node['keywords'] = implode(', ', $facts['keywords']);
        }
        return true;
    };
    foreach ($data as $key => $node) {
        if (!is_array($node)) {
            continue;
        }
        if ($enrich($data[$key])) {
            return $data;
        }
        if (!empty($node['@graph']) && is_array($node['@graph'])) {
            foreach ($node['@graph'] as $gkey => $gnode) {
                if (is_array($gnode) && $enrich($data[$key]['@graph'][$gkey])) {
                    return $data;
                }
            }
        }
    }
    return $data;
}, 99, 2);

