<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/articles-data.php';
require_once __DIR__ . '/includes/rubrics-data.php';

$page_title = "Точка Плавления — Инженерный справочник по пайке и монтажу";
$page_desc  = "Открытые технологические регламенты пайки, карты температур жала станции по ГОСТ и IPC, химическая классификация флюсов и интерактивный верстак инженера.";
$current_page = 'index';

$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$site_root = function_exists('home_url') ? home_url('/') : '/';
$tchp_home = $site_root;

// Динамическая выборка опубликованных статей из WordPress с fallback на справочник
$recent_articles = [];

if (function_exists('get_posts')) {
    $wp_recent = get_posts([
        'numberposts' => 4,
        'post_status' => 'publish',
        'post_type'   => 'post',
        'orderby'     => 'date',
        'order'       => 'DESC',
    ]);

    if (!empty($wp_recent)) {
        foreach ($wp_recent as $p) {
            $cats = get_the_category($p->ID);
            $primary_cat = !empty($cats) ? $cats[0]->name : 'Инженерия';
            $cat_slug = !empty($cats) ? $cats[0]->slug : 'materialy';
            
            $content_text = strip_tags($p->post_content);
            $char_count = function_exists('mb_strlen') ? mb_strlen($content_text, 'UTF-8') : strlen($content_text);
            $read_min = max(2, min(15, (int)round($char_count / 1100)));
            if ($read_min < 2) $read_min = 3;

            $excerpt = !empty($p->post_excerpt) 
                ? $p->post_excerpt 
                : (function_exists('wp_trim_words') ? wp_trim_words($content_text, 22, '...') : mb_substr($content_text, 0, 140) . '...');

            $author = get_the_author_meta('display_name', $p->post_author) ?: 'Инженер ОТК';

            $recent_articles[] = [
                'id'       => $p->ID,
                'slug'     => $p->post_name,
                'title'    => get_the_title($p->ID),
                'url'      => get_permalink($p->ID),
                'tag'      => $primary_cat,
                'tag_key'  => $cat_slug,
                'read_min' => $read_min,
                'excerpt'  => $excerpt,
                'author'   => $author,
                'image'    => (function_exists('get_the_post_thumbnail_url') ? get_the_post_thumbnail_url($p->ID, 'large') : '') ?: ($assets_base . '/assets/img/og-cover.png'),
                'is_wp'    => true
            ];
        }
    }
}

// Если в WP меньше 4 статей или запуск автономный — добираем из базы знаний articles-data.php
if (count($recent_articles) < 4) {
    $needed = 4 - count($recent_articles);
    $static_candidates = array_slice($articles, 0, $needed);
    foreach ($static_candidates as $sa) {
        $link = tchp_get_article_url($sa['slug'], $sa['id'] ?? 0);
        $sa_img = $sa['image'] ?? ($assets_base . '/assets/img/og-cover.png');
        if (str_starts_with($sa_img, '/') && !empty($assets_base)) {
            $sa_img = rtrim($assets_base, '/') . $sa_img;
        }
        $recent_articles[] = [
            'id'       => $sa['id'] ?? 0,
            'slug'     => $sa['slug'],
            'title'    => $sa['title'],
            'url'      => $link,
            'tag'      => $sa['tag'],
            'tag_key'  => $sa['tag_key'] ?? '',
            'read_min' => $sa['read_min'] ?? 4,
            'excerpt'  => $sa['excerpt'] ?? '',
            'author'   => $sa['author'] ?? 'Инженер ОТК',
            'image'    => $sa_img,
            'is_wp'    => false
        ];
    }
}

// Флагманский материал для главной страницы
$featured_article = $articles[3] ?? $articles[0]; // Жало T12 vs C245 на верстаке
$f_url = tchp_get_article_url($featured_article['slug'], $featured_article['id'] ?? 0);
$f_tag_pill = get_semantic_tag_pill($featured_article['tag_key'] ?? 'tools');

// Полный каталог опубликованных статей + микроуроков для интерактивной Bento-сетки
$bento_articles = [];
$seen_bento_slugs = [];
foreach ($recent_articles as $ra) {
    $rslug = $ra['slug'] ?? '';
    if ($rslug && !isset($seen_bento_slugs[$rslug])) {
        $seen_bento_slugs[$rslug] = true;
        $ra_img = $ra['image'] ?? ($assets_base . '/assets/img/mascot/1.webp');
        $ra_meta = tchp_classify_preview_image($ra_img);
        $bento_articles[] = [
            'id'             => $ra['id'] ?? 0,
            'title'          => $ra['title'] ?? '',
            'tag'            => $ra['tag_key'] ?? 'basics',
            'badge'          => '[' . safe_strtoupper($ra['tag'] ?? 'Статья') . ']',
            'time'           => ($ra['read_min'] ?? 4) . ' мин',
            'img'            => $ra_img,
            'img_kind'       => $ra_meta['kind'],
            'allow_breakout' => $ra_meta['allow_breakout'],
            'gif'            => '',
            'excerpt'        => $ra['excerpt'] ?? '',
            'href'           => $ra['url'] ?? tchp_get_article_url($rslug, $ra['id'] ?? 0),
        ];
    }
}
$mascot_cycle = ['1', '4', '2', '3'];
$m_idx = 0;
foreach ($articles as $sa) {
    if (!empty($sa['draft'])) continue;
    $sslug = $sa['slug'] ?? '';
    if (!$sslug || isset($seen_bento_slugs[$sslug])) continue;
    $seen_bento_slugs[$sslug] = true;
    $raw_img = $sa['image'] ?? '';
    $gif_img = '';
    if (empty($raw_img)) {
        $m_num = $mascot_cycle[$m_idx % count($mascot_cycle)];
        $m_idx++;
        $raw_img = $assets_base . '/assets/img/mascot/' . $m_num . '.webp';
        $gif_img = $assets_base . '/assets/img/mascot/' . $m_num . '-anim.webp';
    } else {
        if (str_starts_with($raw_img, '/') && !empty($assets_base)) {
            $raw_img = rtrim($assets_base, '/') . $raw_img;
        }
        if (preg_match('#/assets/img/mascot/([1-4])\.webp$#', $raw_img, $mm)) {
            $gif_img = $assets_base . '/assets/img/mascot/' . $mm[1] . '-anim.webp';
        }
    }
    $sa_meta = tchp_classify_preview_image($raw_img);
    $bento_articles[] = [
        'id'             => $sa['id'] ?? 0,
        'title'          => $sa['title'] ?? '',
        'tag'            => $sa['tag_key'] ?? 'basics',
        'badge'          => '[' . safe_strtoupper($sa['tag'] ?? 'Регламент') . ']',
        'time'           => ($sa['read_min'] ?? 3) . ' мин',
        'img'            => $raw_img,
        'img_kind'       => $sa_meta['kind'],
        'allow_breakout' => $sa_meta['allow_breakout'],
        'gif'            => $gif_img,
        'excerpt'        => $sa['excerpt'] ?? '',
        'href'           => tchp_get_article_url($sslug, $sa['id'] ?? 0),
    ];
}
$bento_articles = tchp_assign_bento_breakouts($bento_articles, 2);

// Инженерный FAQ главной страницы (источник правды для видимого блока и JSON-LD)
$index_faq = [
    [
        'q' => 'Какую температуру выставить для припоя ПОС-61?',
        'a' => 'Припой ПОС-61 плавится в интервале 183–190 °C (ГОСТ 21931-76). На паяльной станции выставляйте 260–290 °C как стартовый ориентир для мелкой пайки (SMD, тонкие провода). Полное технологическое окно жала для разных теплоёмкостей узлов составляет 240–320 °C (см. Калькулятор верстака). Запас в 75–100 °C необходим, чтобы компенсировать отвод тепла в медные дорожки платы.'
    ],
    [
        'q' => 'Нужен ли новичку дорогой паяльник вроде JBC?',
        'a' => 'Нет. Для уверенного старта достаточно паяльной станции на картриджах Hakko T12 или портативного USB-PD паяльника (Pinecil, TS101). Они прогреваются за 8–10 секунд и стабильно держат температуру благодаря встроенной в картридж термопаре.'
    ],
    [
        'q' => 'Как не отслоить медную дорожку от текстолита?',
        'a' => 'Главное правило: время контакта жала с контактной площадкой не должно превышать 2.5–3 секунд. Если припой не плавится за это время — увеличьте площадь пятна контакта жала (клин вместо иглы) или используйте подогрев платы, но не давите на медь силой.'
    ],
    [
        'q' => 'Какой флюс выбрать для первого раза и надо ли его смывать?',
        'a' => 'Выбирайте гелевый флюс класса No-Clean (ROL0 / REL0). Канифоль безопасна, но твердеет; активные кислотные флюсы для электроники категорически запрещены — их остатки разъедают медь и вызывают микротоки утечки.'
    ]
];

$tchp_canonical_home = function_exists('home_url') ? home_url('/') : 'https://tochka-plavleniya.ru/';
ob_start();
?>
  <?php if (!defined('RANK_MATH_VERSION') && !function_exists('rank_math')): ?>
  <link rel="canonical" href="<?= esc_url($tchp_canonical_home) ?>">
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "WebSite",
        "@id": "<?= esc_url($tchp_canonical_home) ?>#website",
        "url": "<?= esc_url($tchp_canonical_home) ?>",
        "name": "ТОЧКА ПЛАВЛЕНИЯ",
        "description": "Инженерный справочник по пайке, температурные режимы жала и интерактивный верстак.",
        "inLanguage": "ru-RU",
        "potentialAction": {
          "@type": "SearchAction",
          "target": "<?= esc_url($tchp_canonical_home) ?>?s={search_term_string}",
          "query-input": "required name=search_term_string"
        }
      },
      {
        "@type": "FAQPage",
        "@id": "<?= esc_url($tchp_canonical_home) ?>#faq",
        "inLanguage": "ru-RU",
        "mainEntity": [
          <?php foreach ($index_faq as $i => $item): ?>
          {
            "@type": "Question",
            "name": <?= json_encode($item['q'], JSON_UNESCAPED_UNICODE) ?>,
            "acceptedAnswer": {
              "@type": "Answer",
              "text": <?= json_encode($item['a'], JSON_UNESCAPED_UNICODE) ?>
            }
          }<?= $i < count($index_faq) - 1 ? ',' : '' ?>
          <?php endforeach; ?>
        ]
      }
    ]
  }
  </script>
  <?php endif; ?>
<?php
$extra_head = ob_get_clean();
include __DIR__ . '/includes/header.php';
?>

  <!-- Main Content in Snyusya Notebook Layout -->
  <main id="main-content" class="w-full flex-grow pb-8 space-y-6">

    <!-- 1. HERO ZINE CARD -->
    <section id="top" class="zine-card scroll-mt-24">
      <div class="margin-note margin-note--low">Флюс активен с 150 °C — не грейте всухую</div>
      <div class="zine-card__bar">
        <span>ТОЧКА.ПЛАВЛЕНИЯ // ISSUE #04</span>
        <span><span class="portal-dot" aria-hidden="true"></span>[ОТК-2026]</span>
      </div>
      <div class="zine-card__body hero">
        <span class="otk-stamp font-mono" style="font-family: var(--font-mono, 'JetBrains Mono', monospace);" aria-label="Штамп ОТК">ОТК</span>
        <div>
          <span class="hero-eyebrow">ПРАКТИЧЕСКАЯ ЛАБОРАТОРИЯ · ГОСТ &amp; IPC-A-610G</span>
          <h1 class="hero-title">Точная температура пайки за 10 секунд</h1>
          <p class="hero-lead">
            Режимы жала, стандарты ГОСТ/IPC, физика 9 сплавов и разбор реального брака без воды. Объясняет чихуахуа Снюся.
          </p>
          <div class="article-meta-row" aria-label="Ключевые показатели портала">
            <span>0.1 мм SMD</span>
            <span>9 сплавов ГОСТ/IPC</span>
            <span>8 онлайн-тулзов</span>
            <span class="pill-pink">0 ₽ open-source</span>
          </div>
          <div class="hero-actions">
            <a href="#calculators" class="btn btn-primary">Открыть калькуляторы</a>
            <a href="#articles" class="btn btn-secondary">Читать статьи</a>
          </div>
        </div>
        <div class="hero-visual">
          <div class="speech-bubble">Канифоль в руки,<br />и без косяков!</div>
          <img
            src="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
            data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
            data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/1-anim.webp"
            alt="Снюся — главный герой блога Точка Плавления"
            class="snyusya-blend snyusya-hover-gif"
            width="225"
            height="225"
            fetchpriority="high"
            decoding="async"
            tabindex="0"
          />
        </div>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 2. CALCULATORS FOLDER & EXPRESS WORKBENCH -->
    <section id="calculators" class="section-frame scroll-mt-24" aria-labelledby="calc-heading">
      <div class="margin-note margin-note--tilt-left">GND-полигон забирает до +40 °C тепла</div>
      <h2 id="calc-heading" class="section-tab section-tab--calc">Калькуляторы и верстак</h2>
      <div class="section-box section-box--calc space-y-5">
        <div class="grid-2">
          <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="tool-card">
            <div class="tool-card__left">
              <div class="tool-icon" aria-hidden="true">
                <?= tp_icon('tool-thermometer', 'tool-svg') ?>
              </div>
              <div>
                <div class="tool-title">Температура жала</div>
                <div class="tool-desc">ПОС-61 / SAC305 / масса полигона</div>
              </div>
            </div>
            <span class="arrow" aria-hidden="true">→</span>
          </a>

          <a href="<?= esc_url($site_root) ?>interactive.php#calculator" class="tool-card">
            <div class="tool-card__left">
              <div class="tool-icon" aria-hidden="true">
                <?= tp_icon('tool-solder', 'tool-svg') ?>
              </div>
              <div>
                <div class="tool-title">Припой и флюс</div>
                <div class="tool-desc">Расчёт расхода и дозировки</div>
              </div>
            </div>
            <span class="arrow" aria-hidden="true">→</span>
          </a>

          <a href="<?= esc_url($site_root) ?>interactive.php#iron" class="tool-card">
            <div class="tool-card__left">
              <div class="tool-icon" aria-hidden="true">
                <?= tp_icon('tool-led', 'tool-svg') ?>
              </div>
              <div>
                <div class="tool-title">Паяльник T12 / C245</div>
                <div class="tool-desc">Подбор станции и картриджа</div>
              </div>
            </div>
            <span class="arrow" aria-hidden="true">→</span>
          </a>

          <a href="<?= esc_url($site_root) ?>interactive.php#defect" class="tool-card">
            <div class="tool-card__left">
              <div class="tool-icon" aria-hidden="true">
                <?= tp_icon('tool-chip', 'tool-svg') ?>
              </div>
              <div>
                <div class="tool-title">Дерево дефектов</div>
                <div class="tool-desc">Диагностика брака и теплоотвода</div>
              </div>
            </div>
            <span class="arrow" aria-hidden="true">→</span>
          </a>
        </div>

        <!-- LIVE EXPRESS WORKBENCH WIDGET (Preserved #express-workbench-card & #exp-* IDs) -->
        <div id="express-workbench-card" class="zine-card">
          <div class="zine-card__bar">
            <span>БЫСТРЫЙ РАСЧЁТ // ТЕМПЕРАТУРА ЖАЛА</span>
            <span>ГОСТ 21931 / IPC-A-610</span>
          </div>
          <div class="zine-card__body space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 class="text-lg sm:text-xl font-bold text-ink font-sans">Экспресс-подбор температуры жала</h3>
                <p class="text-xs sm:text-sm text-ink-muted font-sans mt-1">
                  Стартовый ориентир уставки паяльной станции для защиты дорожек и компонентов от перегрева.
                </p>
              </div>
              <button id="drawer-open-trigger" type="button" onclick="if(window.openLabDrawer) window.openLabDrawer();" aria-haspopup="dialog" aria-expanded="false" class="btn btn-secondary text-xs font-mono shrink-0">
                <?= tp_icon('sliders', 'w-4 h-4') ?>
                <span>Выдвижная панель</span>
              </button>
            </div>

            <div class="space-y-2">
              <span class="block text-xs font-mono font-bold text-ink uppercase tracking-wide">Что вы паяете? (быстрый выбор):</span>
              <div class="tag-row" id="exp-task-presets">
                <button type="button" data-mass="pth" data-solder="pos61" class="exp-preset-btn tag-btn">Провод / разъём</button>
                <button type="button" data-mass="smd" data-solder="pos61" class="exp-preset-btn tag-btn active">Плата / SMD</button>
                <button type="button" data-mass="copper" data-solder="pos61" class="exp-preset-btn tag-btn">Массивная медь</button>
                <button type="button" data-mass="pth" data-solder="sac305" class="exp-preset-btn tag-btn">Без свинца (RoHS)</button>
              </div>
            </div>

            <div class="rounded border border-paper-border bg-paper-subtle p-3 sm:p-4 space-y-3 font-mono text-xs" style="border: 1.5px solid var(--snyusya-border, #111111);">
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1 min-w-0">
                  <label for="exp-solder-select" class="block font-bold text-ink text-xs uppercase tracking-wide">
                    Припой / марка сплава:
                  </label>
                  <select id="exp-solder-select" class="w-full bg-paper border border-paper-border rounded px-2.5 py-2 pr-8 text-ink font-mono text-xs" style="min-height:40px; border:1.5px solid var(--snyusya-border,#111111);">
                    <option value="pos61" selected>ПОС-61 (ГОСТ 21931 • 183–190 °C)</option>
                    <option value="sn63pb37">Sn63Pb37 (Эвтектика • 183 °C)</option>
                    <option value="sac305">SAC305 (RoHS • 217–220 °C)</option>
                    <option value="pos40">ПОС-40 (ГОСТ 21931 • 183–238 °C)</option>
                    <option value="sn42bi58">Sn42Bi58 (Низкотемп. • 138 °C)</option>
                    <option value="roze">Сплав Розе (Демонтаж • 94 °C)</option>
                  </select>
                </div>

                <div class="space-y-1 min-w-0">
                  <label for="exp-mass-select" class="block font-bold text-ink text-xs uppercase tracking-wide">
                    Тип паяемого узла:
                  </label>
                  <select id="exp-mass-select" class="w-full bg-paper border border-paper-border rounded px-2.5 py-2 pr-8 text-ink font-mono text-xs" style="min-height:40px; border:1.5px solid var(--snyusya-border,#111111);">
                    <option value="smd" selected>SMD детали (1–2 слоя)</option>
                    <option value="pth">Выводной монтаж (DIP, провода)</option>
                    <option value="copper">Массивная медь / Полигоны GND</option>
                  </select>
                </div>
              </div>

              <div class="rounded bg-paper p-4 space-y-3" style="border:1.5px solid var(--snyusya-border,#111111);" aria-live="polite">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div class="space-y-1">
                    <div class="text-xs font-mono font-bold text-ink-muted uppercase tracking-wider">
                      Температура на станции:
                    </div>
                    <div class="flex items-center gap-3 flex-wrap">
                      <div class="text-3xl sm:text-4xl font-bold font-mono text-ink tracking-tight flex items-baseline">
                        <span id="exp-temp-out">260 – 295</span>
                        <span class="text-accent font-bold ml-1.5 text-2xl sm:text-3xl">°C</span>
                      </div>
                      <button type="button" id="exp-copy-btn" class="btn btn-secondary text-xs font-mono" style="min-height:40px; padding:6px 12px;" title="Скопировать значение">
                        <?= tp_icon('copy', 'w-3.5 h-3.5') ?>
                        <span>Копировать</span>
                      </button>
                    </div>
                    <p class="text-xs text-ink-muted font-sans">Стартовый ориентир для выбранной задачи.</p>
                  </div>
                </div>

                <details class="pt-2 border-t border-paper-border font-mono text-xs text-ink-muted">
                  <summary class="cursor-pointer text-ink font-bold list-none flex items-center justify-between gap-2 flex-wrap select-none">
                    <span>Подробнее о режиме ▾</span>
                    <span id="exp-safety-badge" class="pill-blue text-[11px] font-bold px-2 py-0.5 rounded">РАБОЧЕЕ ОКНО</span>
                  </summary>
                  <div class="pt-2.5 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                      <span>Интервал плавления: <strong id="exp-liq-val" class="text-ink">183–190 °C</strong></span>
                      <span>Градиент теплоотвода: <strong id="exp-delta-val" class="text-accent">+75...105 °C</strong></span>
                    </div>
                    <div class="pt-1 text-stamp text-ink-faint">
                      Стандарты: ГОСТ 21931-76 / IPC-A-610 · Контроль времени контакта: 2.0–3.0 с
                    </div>
                  </div>
                </details>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
              <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="btn btn-primary text-xs font-mono">
                <span>Верстак (полный расчёт) →</span>
              </a>
              <a href="<?= esc_url($site_root) ?>interactive.php#table" class="text-xs font-mono text-ink-muted hover:text-ink underline">
                Реестр 9 сплавов ГОСТ
              </a>
              <span class="text-ink-faint text-xs">·</span>
              <a id="exp-article-link" href="<?= esc_url(tchp_get_article_url('temperaturnye-profili', 1)) ?>" class="text-xs font-mono text-ink font-bold underline">
                Гид по термопрофилям ПОС-61 ↗
              </a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 3. ARTICLES BENTO FOLDER -->
    <section id="articles" class="section-frame scroll-mt-24" aria-labelledby="articles-heading">
      <div class="margin-note">Время контакта жала: до 2–3 сек на площадку</div>
      <img
        src="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp"
        data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp"
        data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/4-anim.webp"
        alt="Снюся осматривает статьи с лупой"
        class="folder-mascot folder-mascot--top-right snyusya-hover-gif"
        width="112"
        height="112"
        loading="lazy"
        decoding="async"
        tabindex="0"
      />
      <h2 id="articles-heading" class="section-tab section-tab--articles">Статьи и уроки (<?= count($bento_articles) ?>)</h2>
      <div class="section-box section-box--articles">
        <div class="folder-toolbar">
          <div class="search-box">
            <?= tp_icon('search', 'w-4 h-4 shrink-0') ?>
            <input id="article-search" type="search" aria-label="Поиск по статьям, сплавам, ГОСТ" placeholder="Поиск по статьям, сплавам, ГОСТ..." />
          </div>
          <div class="tag-row" id="tag-filters" role="group" aria-label="Фильтр по тегам">
            <button type="button" class="tag-btn active" data-tag="all" aria-pressed="true">Все</button>
            <button type="button" class="tag-btn" data-tag="basics" aria-pressed="false">Новичкам</button>
            <button type="button" class="tag-btn" data-tag="smd" aria-pressed="false">SMD</button>
            <button type="button" class="tag-btn" data-tag="materials" aria-pressed="false">Сплавы и флюс</button>
            <button type="button" class="tag-btn" data-tag="tools" aria-pressed="false">Инструмент</button>
            <button type="button" class="tag-btn" data-tag="defect" aria-pressed="false">Брак и IPC</button>
          </div>
        </div>

        <div id="articles-grid" class="articles-bento">
          <?php
          $ssr_items = tchp_assign_bento_breakouts(array_slice($bento_articles, 0, 6), 2);
          foreach ($ssr_items as $idx => $ba):
            $layout_cls = $idx === 0 ? 'article-card--wide article-card--img-left'
              : (($idx === 1 || $idx === 2) ? 'article-card--img-right'
              : ($idx === 3 ? 'article-card--wide article-card--img-right' : 'article-card--half article-card--img-right'));
            $has_gif = !empty($ba['gif']);
            $img_kind = $ba['img_kind'] ?? 'photo';
            $is_breakout = !empty($ba['breakout']) && $img_kind === 'mascot';
            $img_cls = 'article-card__img';
            if ($img_kind === 'mascot') {
              $img_cls .= ' article-card__img--mascot' . ($is_breakout ? ' article-card__img--breakout' : '');
            } elseif ($img_kind === 'schematic') {
              $img_cls .= ' article-card__img--contained article-card__img--schematic';
            } else {
              $img_cls .= ' article-card__img--contained article-card__img--photo';
            }
          ?>
            <a href="<?= esc_url($ba['href']) ?>" class="article-card <?= $layout_cls ?>">
              <img src="<?= esc_url($ba['img']) ?>" data-img-kind="<?= esc_attr($img_kind) ?>" data-breakout="<?= $is_breakout ? '1' : '0' ?>" <?= $has_gif ? 'data-static="' . esc_attr($ba['img']) . '" data-gif="' . esc_attr($ba['gif']) . '"' : '' ?> alt="" class="<?= $img_cls ?><?= $has_gif ? ' snyusya-hover-gif' : '' ?>" />
              <div class="article-card__body">
                <div class="article-card__meta"><?= esc_html($ba['badge']) ?> · <?= esc_html($ba['time']) ?></div>
                <h3 class="article-card__title"><?= esc_html($ba['title']) ?></h3>
                <p class="article-card__excerpt"><?= esc_html($ba['excerpt']) ?></p>
              </div>
              <?php if ($idx === 0): ?><span class="arrow" aria-hidden="true">→</span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>

        <nav class="pagination" aria-label="Пагинация статей">
          <div id="pagination-info" class="pagination__info" aria-live="polite"></div>
          <div id="pagination-btns" class="pagination__btns"></div>
        </nav>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 4. EDITORIAL CONTENT + STICKY REFERENCE SIDEBAR -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

      <!-- LEFT COLUMN (8 cols) -->
      <div class="lg:col-span-8 space-y-6 min-w-0">

        <!-- FEATURED FLAGSHIP ARTICLE -->
        <?php if ($featured_article): ?>
          <article class="zine-card">
            <div class="zine-card__bar">
              <span>ФЛАГМАНСКИЙ ТЕХРЕГЛАМЕНТ // ОТК</span>
              <span>~<?= e($featured_article['read_min'] ?? 8) ?> МИН</span>
            </div>
            <div class="zine-card__body space-y-4 wash-sage">
              <div class="article-meta-row">
                <span><?= e($featured_article['author'] ?? 'Инженер ОТК') ?></span>
                <span><?= e($featured_article['tag']) ?></span>
                <span>2026</span>
              </div>
              <h2 class="text-xl sm:text-2xl font-bold text-ink font-sans leading-snug">
                <a class="hover:underline" href="<?= esc_url($f_url) ?>">
                  <?= e($featured_article['title']) ?>
                </a>
              </h2>
              <p class="text-ink-muted font-sans leading-relaxed">
                <?= e($featured_article['excerpt']) ?>
              </p>
              <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-paper-border">
                <span class="font-mono text-xs text-ink-muted">T12: 70 Вт · C245: 130 Вт · GND: 1.5 с</span>
                <a class="btn btn-primary" href="<?= esc_url($f_url) ?>">
                  <span>Читать флагманский разбор</span>
                  <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </article>
        <?php endif; ?>

        <!-- RUBRICS -->
        <section id="rubrics" class="section-frame scroll-mt-24" aria-labelledby="rubrics-heading">
          <h2 id="rubrics-heading" class="section-tab">Тематические разделы (4)</h2>
          <div class="section-box">
            <div class="grid-2">
              <?php
              $rubric_order = ['start', 'materialy', 'praktika', 'oshibki'];
              foreach ($rubric_order as $rslug):
                if (!isset($RUBRICS[$rslug])) continue;
                $rub = $RUBRICS[$rslug];
              ?>
                <a href="<?= esc_url($site_root) ?>category.php?slug=<?= urlencode($rslug) ?>" class="tool-card">
                  <div class="tool-card__left">
                    <div>
                      <div class="article-card__meta">SEC.0<?= match($rslug) {'start'=>1, 'materialy'=>2, 'praktika'=>3, 'oshibki'=>4} ?> · <?= count($rub['article_ids'] ?? []) ?> регламентов</div>
                      <div class="tool-title"><?= e($rub['title']) ?></div>
                      <div class="tool-desc"><?= e($rub['lead']) ?></div>
                    </div>
                  </div>
                  <span class="arrow" aria-hidden="true">→</span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <!-- 10 MICRO-LESSONS -->
        <section id="lessons" class="section-frame scroll-mt-24" aria-labelledby="lessons-heading">
          <h2 id="lessons-heading" class="section-tab">Прикладные микроуроки (10)</h2>
          <div class="section-box">
            <div class="grid-2">
              <?php
              if (function_exists('get_all_lessons')):
                foreach (get_all_lessons() as $idx => $l):
                  $l_url = tchp_get_article_url($l['slug'] ?? '', 0);
                  $l_idx = str_pad($idx + 1, 2, '0', STR_PAD_LEFT);
              ?>
                <a href="<?= esc_url($l_url) ?>" class="tool-card">
                  <div class="tool-card__left">
                    <div>
                      <div class="article-card__meta">[РЕГЛАМЕНТ-<?= $l_idx ?>] · ~<?= e($l['read_min'] ?? 2) ?> МИН</div>
                      <div class="tool-title"><?= e($l['title']) ?></div>
                      <div class="tool-desc"><?= e($l['subtitle'] ?? '') ?></div>
                    </div>
                  </div>
                  <span class="arrow" aria-hidden="true">→</span>
                </a>
              <?php
                endforeach;
              endif;
              ?>
            </div>
          </div>
        </section>

        <!-- FAQ (Visible answers matching JSON-LD FAQPage) -->
        <section id="faq" class="zine-card scroll-mt-24" aria-labelledby="faq-heading">
          <div class="zine-card__bar zine-card__bar--pink">
            <h2 id="faq-heading"><span class="portal-dot portal-dot--pink" aria-hidden="true"></span>ЧАСТЫЕ ВОПРОСЫ // ИНЖЕНЕРНЫЙ FAQ</h2>
            <span class="pill-pink px-2 py-0.5 rounded font-bold">ПРАКТИКА</span>
          </div>
          <div class="zine-card__body">
            <div class="grid-2">
              <?php foreach ($index_faq as $f): ?>
                <div class="p-3.5 rounded bg-paper-subtle space-y-1.5" style="border:1.5px solid var(--snyusya-border,#111111);">
                  <h3 class="font-bold text-ink text-sm font-mono"><?= e($f['q']) ?></h3>
                  <p class="text-ink-muted leading-relaxed font-sans text-xs"><?= e($f['a']) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

      </div>

      <!-- RIGHT COLUMN: Sticky Reference Sidebar (4 cols) -->
      <aside class="lg:col-span-4 space-y-5 lg:sticky lg:top-6 min-w-0">

        <!-- 1. POST-IT NOTE -->
        <div class="postit-note postit-note--pink">
          <div class="postit-note__title">[ПРАВИЛО ВЕРСТАКА // БАЗА-01]</div>
          <p class="font-sans text-sm leading-relaxed">
            Грейте одновременно площадку и вывод, а не жало в воздухе. Припой сам затянется на горячий металл за 1–2 секунды.
          </p>
        </div>

        <!-- 2. LIQUIDUS INTERACTIVE LIST -->
        <div class="zine-card">
          <div class="zine-card__bar">
            <span>ЛИКВИДУС МЕТАЛЛОВ</span>
            <span>ГОСТ 21931</span>
          </div>
          <div class="zine-card__body space-y-3">
            <p class="text-xs font-mono text-ink-muted">Кликните марку припоя для просмотра состава:</p>
            <div id="liquidus-interactive-list" class="space-y-1.5 font-mono text-xs">
              <details class="group rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
                <summary class="flex items-center justify-between p-2.5 cursor-pointer select-none list-none">
                  <span class="font-bold text-ink">ПОС-61 // ГОСТ 21931</span>
                  <span class="font-bold text-ink tabular-nums">183–190 °C</span>
                </summary>
                <div class="px-2.5 pb-2.5 pt-1.5 border-t border-paper-border text-xs text-ink-muted space-y-1 bg-paper">
                  <div class="flex justify-between"><span>Состав:</span><span class="font-bold text-ink">59–61% Sn, ост. Pb</span></div>
                  <div class="flex justify-between"><span>Окно жала:</span><span class="font-bold text-ink">260–295 °C</span></div>
                  <div class="pt-1 text-right">
                    <button type="button" class="copy-solder-temp tag-btn" data-temp="183–190 °C">Скопировать 183–190 °C</button>
                  </div>
                </div>
              </details>

              <details class="group rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
                <summary class="flex items-center justify-between p-2.5 cursor-pointer select-none list-none">
                  <span class="font-bold text-ink">Sn63Pb37 // Эвтектика</span>
                  <span class="font-bold text-ink tabular-nums">183 °C</span>
                </summary>
                <div class="px-2.5 pb-2.5 pt-1.5 border-t border-paper-border text-xs text-ink-muted space-y-1 bg-paper">
                  <div class="flex justify-between"><span>Состав:</span><span class="font-bold text-ink">63% Sn, 37% Pb</span></div>
                  <div class="flex justify-between"><span>Окно жала:</span><span class="font-bold text-ink">260–290 °C</span></div>
                  <div class="pt-1 text-right">
                    <button type="button" class="copy-solder-temp tag-btn" data-temp="183 °C">Скопировать 183 °C</button>
                  </div>
                </div>
              </details>

              <details class="group rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
                <summary class="flex items-center justify-between p-2.5 cursor-pointer select-none list-none">
                  <span class="font-bold text-ink">SAC305 // Бессвинец</span>
                  <span class="font-bold text-ink tabular-nums">217 °C</span>
                </summary>
                <div class="px-2.5 pb-2.5 pt-1.5 border-t border-paper-border text-xs text-ink-muted space-y-1 bg-paper">
                  <div class="flex justify-between"><span>Состав:</span><span class="font-bold text-ink">96.5% Sn, 3.0% Ag, 0.5% Cu</span></div>
                  <div class="flex justify-between"><span>Окно жала:</span><span class="font-bold text-ink">310–335 °C</span></div>
                  <div class="pt-1 text-right">
                    <button type="button" class="copy-solder-temp tag-btn" data-temp="217 °C">Скопировать 217 °C</button>
                  </div>
                </div>
              </details>

              <details class="group rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
                <summary class="flex items-center justify-between p-2.5 cursor-pointer select-none list-none">
                  <span class="font-bold text-ink">Sn42Bi58 // Низкотемп.</span>
                  <span class="font-bold text-ink tabular-nums">138 °C</span>
                </summary>
                <div class="px-2.5 pb-2.5 pt-1.5 border-t border-paper-border text-xs text-ink-muted space-y-1 bg-paper">
                  <div class="flex justify-between"><span>Состав:</span><span class="font-bold text-ink">42% Sn, 58% Bi</span></div>
                  <div class="flex justify-between"><span>Окно жала:</span><span class="font-bold text-ink">200–230 °C</span></div>
                  <div class="pt-1 text-right">
                    <button type="button" class="copy-solder-temp tag-btn" data-temp="138 °C">Скопировать 138 °C</button>
                  </div>
                </div>
              </details>

              <details class="group rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
                <summary class="flex items-center justify-between p-2.5 cursor-pointer select-none list-none">
                  <span class="font-bold text-ink">Сплав Розе // Демонтаж</span>
                  <span class="font-bold text-ink tabular-nums">94 °C</span>
                </summary>
                <div class="px-2.5 pb-2.5 pt-1.5 border-t border-paper-border text-xs text-ink-muted space-y-1 bg-paper">
                  <div class="flex justify-between"><span>Состав:</span><span class="font-bold text-ink">50% Bi, 32% Pb, 18% Sn</span></div>
                  <div class="flex justify-between"><span>Окно жала:</span><span class="font-bold text-ink">140–180 °C</span></div>
                  <div class="pt-1 text-right">
                    <button type="button" class="copy-solder-temp tag-btn" data-temp="94 °C">Скопировать 94 °C</button>
                  </div>
                </div>
              </details>
            </div>
            <div class="text-right">
              <a href="<?= esc_url($site_root) ?>interactive.php#table" class="font-mono text-xs text-ink underline font-bold">
                Вся таблица припоев (9 марок) →
              </a>
            </div>
          </div>
        </div>

        <!-- 3. TIP CUTAWAY SCHEMATIC -->
        <div class="zine-card">
          <div class="zine-card__bar">
            <span>ЧЕРТЁЖ № 01-Ж // ЖАЛО</span>
            <span>СХЕМА</span>
          </div>
          <div class="zine-card__body space-y-3">
            <div class="rounded bg-paper p-2 flex items-center justify-center" style="border:1.5px solid var(--snyusya-border,#111111);">
              <img
                src="<?= esc_url($assets_base) ?>/assets/schematics/tip-cutaway.svg"
                alt="Разрез паяльного жала: медный сердечник, защитный слой железа и рабочая поверхность"
                width="300"
                height="150"
                class="max-w-full h-auto object-contain"
              />
            </div>
            <p class="text-xs font-mono text-ink-muted leading-relaxed">
              Медный сердечник передаёт тепло, слой железа защищает медь от растворения в расплавленном олове.
            </p>
          </div>
        </div>

        <!-- 4. TRUST / METROLOGY -->
        <div id="trust" class="zine-card">
          <div class="zine-card__bar zine-card__bar--pink">
            <span><span class="portal-dot portal-dot--pink" aria-hidden="true"></span>МЕТРОЛОГИЯ И СТАНДАРТЫ</span>
            <span>ОТК-2026</span>
          </div>
          <div class="zine-card__body font-mono text-xs space-y-2 text-ink-muted wash-cyan">
            <div class="metrology-row"><span class="metrology-row__code">ГОСТ 21931</span><span>ПОС-61 · 183–190 °C</span></div>
            <div class="metrology-row"><span class="metrology-row__code">J-STD-006</span><span>Sn63Pb37 · 183 °C</span></div>
            <div class="metrology-row"><span class="metrology-row__code">ISO 9453</span><span>SAC305 · 217 °C</span></div>
            <div class="metrology-row"><span class="metrology-row__code">IPC-A-610G</span><span>Приёмка РЭА, кл. 2/3</span></div>
            <div class="metrology-row"><span class="metrology-row__code">IEC 61340</span><span>Защита от статики ESD</span></div>
          </div>
        </div>

      </aside>

    </div>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 5. FINAL BREAKOUT STRIP WITH ASYMMETRIC ANIMATED SNYUSYA -->
    <section class="result-strip result-strip--breakout wash-rose" aria-label="Итоговая памятка перед стартом">
      <div class="space-y-2">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="pill-pink font-mono text-[11px] font-bold px-2 py-0.5 rounded uppercase">Контроль перед пайкой</span>
          <span class="font-mono text-xs text-ink-muted">ГОСТ / IPC-A-610G</span>
        </div>
        <div class="text-base sm:text-lg font-sans font-bold text-ink leading-snug" style="max-width: 58ch;">
          Проверьте угол смачивания и время контакта на старой донорской плате перед работой с рабочей электроникой.
        </div>
        <div class="result-strip__cta flex flex-wrap gap-3">
          <a href="<?= esc_url($site_root) ?>interactive.php#checklist" class="btn btn-primary">Открыть чек-лист</a>
          <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="btn btn-secondary">Калькулятор температуры</a>
        </div>
      </div>
      <img
        src="<?= esc_url($assets_base) ?>/assets/img/mascot/3.webp"
        data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/3.webp"
        data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/3-anim.webp"
        alt="Снюся в защитных очках и респираторе проверяет готовность к пайке"
        class="result-strip__mascot snyusya-hover-gif"
        tabindex="0"
      />
    </section>

  </main>

  <script>
    // Интерактивная Bento-сетка статей с поиском, фильтрацией, пагинацией и hover-GIF
    (function initSnyusyaArticlesBento() {
      const ARTICLES = <?= json_encode($bento_articles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const PAGE_SIZE = 6;
      let currentPage = 1;
      let activeTag = 'all';
      let searchQuery = '';

      const gridEl = document.getElementById('articles-grid');
      const infoEl = document.getElementById('pagination-info');
      const btnsEl = document.getElementById('pagination-btns');
      const tabEl = document.getElementById('articles-heading');
      const searchEl = document.getElementById('article-search');
      if (!gridEl || !infoEl || !btnsEl || !tabEl || !searchEl) return;

      function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
      }

      function matchesTag(a, tag) {
        if (tag === 'all') return true;
        if (a.tag === tag) return true;
        if (tag === 'defect') {
          const hay = (a.title + ' ' + a.excerpt + ' ' + a.badge).toLowerCase();
          return a.tag === 'defects' || a.tag === 'oshibki' || /брак|дефект|перегрев|оплёт|ipc|смыв|разруш/.test(hay);
        }
        return false;
      }

      function getFiltered() {
        const q = searchQuery.trim().toLowerCase();
        return ARTICLES.filter((a) => {
          const matchTag = matchesTag(a, activeTag);
          const matchQ = !q ||
            a.title.toLowerCase().includes(q) ||
            a.badge.toLowerCase().includes(q) ||
            a.tag.toLowerCase().includes(q) ||
            a.excerpt.toLowerCase().includes(q);
          return matchTag && matchQ;
        });
      }

      function getCardLayoutClass(idx) {
        if (idx === 0) return 'article-card--wide article-card--img-left';
        if (idx === 1 || idx === 2) return 'article-card--img-right';
        if (idx === 3) return 'article-card--wide article-card--img-right';
        return 'article-card--half article-card--img-right';
      }

      function resetFilters() {
        activeTag = 'all';
        searchQuery = '';
        searchEl.value = '';
        currentPage = 1;
        document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
          const isAll = b.dataset.tag === 'all';
          b.classList.toggle('active', isAll);
          b.setAttribute('aria-pressed', String(isAll));
        });
        render();
        searchEl.focus();
      }

      function render() {
        const list = getFiltered();
        const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
        if (currentPage > totalPages) currentPage = totalPages;
        const start = (currentPage - 1) * PAGE_SIZE;
        const pageItems = list.slice(start, start + PAGE_SIZE);

        tabEl.textContent = list.length === ARTICLES.length
          ? `Статьи и уроки (${ARTICLES.length})`
          : `Статьи и уроки (${list.length} из ${ARTICLES.length})`;

        if (!pageItems.length) {
          gridEl.innerHTML = `
            <div class="empty-state" role="status">
              <div>По запросу ничего не найдено. Снюся проверил всё.</div>
              <div class="empty-state__actions">
                <button type="button" class="btn btn-secondary" id="reset-filters-btn">Сбросить фильтры</button>
              </div>
            </div>`;
          const resetBtn = document.getElementById('reset-filters-btn');
          if (resetBtn) resetBtn.addEventListener('click', resetFilters);
          infoEl.textContent = '0 результатов';
          btnsEl.innerHTML = '';
          return;
        }

        let breakoutCount = 0;
        let prevBreakout = false;
        gridEl.innerHTML = pageItems.map((a, idx) => {
          const gifClass = a.gif ? 'snyusya-hover-gif' : '';
          const kind = a.img_kind || 'photo';
          const canBreakout = Boolean(a.allow_breakout) && kind === 'mascot';
          const isBreakout = canBreakout && breakoutCount < 2 && !prevBreakout;
          if (isBreakout) breakoutCount++;
          prevBreakout = isBreakout;
          let imgCls = 'article-card__img';
          if (kind === 'mascot') {
            imgCls += ' article-card__img--mascot' + (isBreakout ? ' article-card__img--breakout' : '');
          } else if (kind === 'schematic') {
            imgCls += ' article-card__img--contained article-card__img--schematic';
          } else {
            imgCls += ' article-card__img--contained article-card__img--photo';
          }
          return `
            <a href="${escapeHtml(a.href)}" class="article-card ${getCardLayoutClass(idx)}">
              <img src="${escapeHtml(a.img)}" data-idx="${idx}" data-img-kind="${escapeHtml(kind)}" data-breakout="${isBreakout ? '1' : '0'}" alt="" class="${imgCls} ${gifClass}" />
              <div class="article-card__body">
                <div class="article-card__meta">${escapeHtml(a.badge)} · ${escapeHtml(a.time)}</div>
                <h3 class="article-card__title">${escapeHtml(a.title)}</h3>
                <p class="article-card__excerpt">${escapeHtml(a.excerpt)}</p>
              </div>
              ${idx === 0 ? '<span class="arrow" aria-hidden="true">→</span>' : ''}
            </a>
          `;
        }).join('');

        gridEl.querySelectorAll('img.article-card__img[data-idx]').forEach((imgEl) => {
          const item = pageItems[Number(imgEl.dataset.idx)];
          if (item && item.gif) {
            imgEl.dataset.static = item.img;
            imgEl.dataset.gif = item.gif;
          }
          imgEl.removeAttribute('data-idx');
        });

        infoEl.textContent = `Показано ${pageItems.length} из ${list.length} · Страница ${currentPage} из ${totalPages}`;
        if (totalPages <= 1) {
          btnsEl.innerHTML = '';
        } else {
          let html = `<button type="button" class="page-btn" aria-label="Предыдущая страница" ${currentPage <= 1 ? 'disabled' : ''} data-page="${currentPage - 1}">←</button>`;
          for (let p = 1; p <= totalPages; p++) {
            const activeAttr = p === currentPage ? 'aria-current="page"' : '';
            html += `<button type="button" class="page-btn ${p === currentPage ? 'active' : ''}" ${activeAttr} data-page="${p}">${p}</button>`;
          }
          html += `<button type="button" class="page-btn" aria-label="Следующая страница" ${currentPage >= totalPages ? 'disabled' : ''} data-page="${currentPage + 1}">→</button>`;
          btnsEl.innerHTML = html;

          btnsEl.querySelectorAll('.page-btn[data-page]').forEach((btn) => {
            btn.addEventListener('click', () => {
              const p = Number(btn.dataset.page);
              if (p >= 1 && p <= totalPages) {
                currentPage = p;
                render();
              }
            });
          });
        }

        if (window.TCHP_UI && typeof window.TCHP_UI.initSnyusyaHoverGifs === 'function') {
          window.TCHP_UI.initSnyusyaHoverGifs(gridEl);
        }
      }

      searchEl.addEventListener('input', (e) => {
        searchQuery = e.target.value;
        currentPage = 1;
        render();
      });

      document.querySelectorAll('#tag-filters .tag-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
            b.classList.remove('active');
            b.setAttribute('aria-pressed', 'false');
          });
          btn.classList.add('active');
          btn.setAttribute('aria-pressed', 'true');
          activeTag = btn.dataset.tag;
          currentPage = 1;
          render();
        });
      });

      render();
    })();
  </script>

  <script>
    // Живой интерактивный калькулятор ориентировочной температуры жала на главной странице
    (function initExpressWorkbench() {
      const solderEl = document.getElementById('exp-solder-select');
      const massEl = document.getElementById('exp-mass-select');
      const tempOutEl = document.getElementById('exp-temp-out');
      const liqValEl = document.getElementById('exp-liq-val');
      const deltaValEl = document.getElementById('exp-delta-val');
      const safetyEl = document.getElementById('exp-safety-badge');
      const copyBtn = document.getElementById('exp-copy-btn');

      if (!solderEl || !massEl || !tempOutEl) return;

      // Единая матрица диапазонов уставки станции, сформированная на базе $MATERIALS_REGISTRY
      const MATRIX = window.TCHP_EXPRESS_MATRIX || {
        pos61: {
          smd: { range: '260 – 295', liq: '183–190 °C', delta: '+75...105 °C', max: 295 },
          pth: { range: '280 – 320', liq: '183–190 °C', delta: '+95...130 °C', max: 320 },
          copper: { range: '300 – 340', liq: '183–190 °C', delta: '+115...150 °C', max: 340 }
        },
        sn63pb37: {
          smd: { range: '260 – 290', liq: '183 °C', delta: '+75...105 °C', max: 290 },
          pth: { range: '275 – 315', liq: '183 °C', delta: '+90...130 °C', max: 315 },
          copper: { range: '300 – 340', liq: '183 °C', delta: '+115...155 °C', max: 340 }
        },
        sac305: {
          smd: { range: '310 – 335', liq: '217 °C', delta: '+93...118 °C', max: 335 },
          pth: { range: '320 – 350', liq: '217 °C', delta: '+103...133 °C', max: 350 },
          copper: { range: '340 – 370', liq: '217 °C', delta: '+123...153 °C', max: 370 }
        },
        sn42bi58: {
          smd: { range: '200 – 225', liq: '138 °C', delta: '+62...87 °C', max: 225 },
          pth: { range: '210 – 235', liq: '138 °C', delta: '+72...97 °C', max: 235 },
          copper: { range: '220 – 245', liq: '138 °C', delta: '+82...107 °C', max: 245 }
        },
        pos40: {
          smd: { range: '280 – 310', liq: '183–238 °C', delta: '+75...105 °C', max: 310 },
          pth: { range: '300 – 330', liq: '183–238 °C', delta: '+95...125 °C', max: 330 },
          copper: { range: '320 – 350', liq: '183–238 °C', delta: '+115...145 °C', max: 350 }
        },
        roze: {
          smd: { range: '140 – 170', liq: '94 °C', delta: '+46...76 °C', max: 170 },
          pth: { range: '150 – 180', liq: '94 °C', delta: '+56...86 °C', max: 180 },
          copper: { range: '160 – 190', liq: '94 °C', delta: '+66...96 °C', max: 190 }
        },
        rose: {
          smd: { range: '140 – 170', liq: '94 °C', delta: '+46...76 °C', max: 170 },
          pth: { range: '150 – 180', liq: '94 °C', delta: '+56...86 °C', max: 180 },
          copper: { range: '160 – 190', liq: '94 °C', delta: '+66...96 °C', max: 190 }
        }
      };

      function updateCalc() {
        const sKey = solderEl.value || 'pos61';
        const mKey = massEl.value || 'smd';
        const data = MATRIX[sKey]?.[mKey];

        // Сохранение выбора мастера в браузере (LocalStorage Retention Loop)
        try {
          localStorage.setItem('tp_saved_solder', sKey);
          localStorage.setItem('tp_saved_mass', mKey);
        } catch (e) {}

        if (!data) {
          tempOutEl.textContent = '—';
          liqValEl.textContent = '—';
          deltaValEl.textContent = '—';
          safetyEl.className = 'pill-yellow text-[11px] font-bold px-2 py-0.5 rounded';
          safetyEl.textContent = 'НЕТ ДАННЫХ ДЛЯ ВЫБРАННОГО СОЧЕТАНИЯ';
          return;
        }

        tempOutEl.textContent = data.range;
        liqValEl.textContent = data.liq;
        deltaValEl.textContent = data.delta;

        if (data.max > 340) {
          safetyEl.className = 'pill-orange text-[11px] font-bold px-2 py-0.5 rounded';
          safetyEl.textContent = 'ОРАНЖЕВАЯ ЗОНА // РИСК ПЕРЕГРЕВА МЕДИ (КОНТАКТ < 3 С)';
        } else if (data.max < 200) {
          safetyEl.className = 'pill-yellow text-[11px] font-bold px-2 py-0.5 rounded';
          safetyEl.textContent = 'ДЕМОНТАЖНЫЙ РЕЖИМ // НИЗКАЯ ТЕМПЕРАТУРА';
        } else {
          safetyEl.className = 'pill-blue text-[11px] font-bold px-2 py-0.5 rounded';
          safetyEl.textContent = 'СТАРТОВЫЙ ДИАПАЗОН // РАБОЧЕЕ ОКНО';
        }

        // Обновление контекстной ссылки на статью о сплаве
        const artEl = document.getElementById('exp-article-link');
        const SOLDER_ARTICLES = {
          pos61: { slug: 'temperaturnye-profili', title: 'Гид по термопрофилям ПОС-61 ↗' },
          sn63pb37: { slug: 'sac305-vs-sn63pb37', title: 'Сравнение Sn63Pb37 и SAC305 ↗' },
          sac305: { slug: 'sac305-vs-sn63pb37', title: 'Статья о пайке SAC305 (RoHS) ↗' },
          pos40: { slug: 'temperaturnye-profili', title: 'Температурные режимы ПОС-40 ↗' },
          sn42bi58: { slug: 'temperaturnye-profili', title: 'Низкотемпературная пайка Sn42Bi58 ↗' },
          roze: { slug: 'splav-roze', title: 'Статья: Сплав Розе и демонтаж ↗' },
          rose: { slug: 'splav-roze', title: 'Статья: Сплав Розе и демонтаж ↗' }
        };
        if (artEl && SOLDER_ARTICLES[sKey]) {
          const art = SOLDER_ARTICLES[sKey];
          const root = window.TCHP_BASE || '/';
          artEl.href = root + encodeURIComponent(art.slug) + '/';
          artEl.textContent = art.title;
        }
      }

      // Поддержка кнопок быстрого выбора задачи
      const presetButtons = document.querySelectorAll('.exp-preset-btn');
      presetButtons.forEach(btn => {
        btn.addEventListener('click', function() {
          const m = btn.dataset.mass;
          const s = btn.dataset.solder;
          if (m && massEl) massEl.value = m;
          if (s && solderEl) solderEl.value = s;
          presetButtons.forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-pressed', 'false');
          });
          btn.classList.add('active');
          btn.setAttribute('aria-pressed', 'true');
          updateCalc();
        });
      });

      // Восстановление сохранённого профиля мастера (LocalStorage Retention)
      try {
        const savedSolder = localStorage.getItem('tp_saved_solder');
        const savedMass = localStorage.getItem('tp_saved_mass');
        if (savedSolder && solderEl.querySelector(`option[value="${savedSolder}"]`)) {
          solderEl.value = savedSolder;
        }
        if (savedMass && massEl.querySelector(`option[value="${savedMass}"]`)) {
          massEl.value = savedMass;
        }
      } catch (e) {}

      solderEl.addEventListener('change', updateCalc);
      massEl.addEventListener('change', updateCalc);
      updateCalc();

      if (copyBtn) {
        copyBtn.addEventListener('click', function() {
          const val = tempOutEl.textContent + ' °C';
          if (window.TCHP_UI && typeof window.TCHP_UI.copyToClipboard === 'function') {
            window.TCHP_UI.copyToClipboard(val, copyBtn, '✓ Скопировано');
            return;
          }
          navigator.clipboard.writeText(val).then(function() {
            const oldHtml = copyBtn.innerHTML;
            copyBtn.textContent = '✓ Скопировано';
            setTimeout(function() {
              copyBtn.innerHTML = oldHtml;
            }, 1500);
          }).catch(function() {
            prompt('Значение температуры:', val);
          });
        });
      }

      // Кнопки копирования в таблице ликвидуса
      document.querySelectorAll('.copy-solder-temp').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
          e.stopPropagation();
          const t = btn.getAttribute('data-temp');
          navigator.clipboard.writeText(t).then(function() {
            const oldText = btn.textContent;
            btn.textContent = '✓ Скопировано!';
            setTimeout(function() {
              btn.textContent = oldText;
            }, 1500);
          });
        });
      });
    })();
  </script>

<?php include __DIR__ . '/includes/footer.php'; ?>
