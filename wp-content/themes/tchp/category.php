<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/articles-data.php';
require_once __DIR__ . '/includes/rubrics-data.php';

// Determine active slug or tag
$slug = $_GET['slug'] ?? null;
$tag_param = $_GET['tag'] ?? null;
$sub_param = $_GET['sub'] ?? 'all';
$sort_param = $_GET['sort'] ?? 'default';

// Detect WordPress queried taxonomy term if inside WP
$queried_cat = null;
$queried_tag = null;
$is_tag_view = false;

if (function_exists('is_category') && is_category()) {
    $queried_cat = get_queried_object();
    if ($queried_cat && !empty($queried_cat->slug)) {
        $raw_slug = $queried_cat->slug;
        $decoded_slug = urldecode($raw_slug);
        if (isset($RUBRICS[$raw_slug])) {
            $slug = $raw_slug;
        } elseif (isset($RUBRICS[$decoded_slug])) {
            $slug = $decoded_slug;
        } elseif (!empty($queried_cat->name)) {
            $cat_name = trim($queried_cat->name);
            if ($cat_name === 'Старт и база' || $cat_name === 'С чего начать') {
                $slug = 'start';
            } elseif ($cat_name === 'Практика и монтаж' || $cat_name === 'Практика') {
                $slug = 'praktika';
            } elseif (strpos($cat_name, 'Дефект') !== false || strpos($cat_name, 'Ошибк') !== false) {
                $slug = 'oshibki';
            } elseif (strpos($cat_name, 'Материал') !== false || strpos($cat_name, 'Сплав') !== false) {
                $slug = 'materialy';
            } else {
                $slug = $raw_slug;
            }
        } else {
            $slug = $raw_slug;
        }
    }
} elseif (function_exists('is_tag') && is_tag()) {
    $queried_tag = get_queried_object();
    if ($queried_tag && !empty($queried_tag->slug)) {
        $slug = $queried_tag->slug;
        $is_tag_view = true;
    }
}

if ($is_tag_view && $queried_tag) {
    $current_rubric = [
        'title'       => 'Метка: #' . $queried_tag->name,
        'tag'         => '#' . $queried_tag->name,
        'lead'        => $queried_tag->description ?: ('Все статьи, регламенты и материалы с меткой #' . $queried_tag->name . '.'),
        'badge'       => 'МЕТКА // БАЗА ЗНАНИЙ',
        'subbadge'    => '#' . $queried_tag->name,
        'article_ids' => [],
        'filter_tags' => [],
        'sub_tags'    => []
    ];
    $current_slug = $slug;
    $current_page = 'tag';
} elseif ($slug && isset($RUBRICS[$slug])) {
    $current_rubric = $RUBRICS[$slug];
    $current_slug   = $current_rubric['slug'] ?? $slug;
    $current_page   = $current_slug;
} elseif ($slug && isset($RUBRICS[urldecode($slug)])) {
    $current_rubric = $RUBRICS[urldecode($slug)];
    $current_slug   = $current_rubric['slug'] ?? 'start';
    $current_page   = $current_slug;
} elseif ($slug && $queried_cat) {
    $current_rubric = [
        'title'       => $queried_cat->name,
        'tag'         => $queried_cat->name,
        'lead'        => $queried_cat->description ?: ('Статьи и материалы рубрики «' . $queried_cat->name . '».'),
        'badge'       => 'РУБРИКА // ЖУРНАЛ',
        'subbadge'    => $queried_cat->name,
        'article_ids' => [],
        'filter_tags' => [$slug],
        'sub_tags'    => []
    ];
    $current_slug   = $slug;
    $current_page   = $slug;
} elseif ($tag_param) {
    $current_slug   = $TAG_TO_SLUG[$tag_param] ?? 'materialy';
    $current_rubric = $RUBRICS[$current_slug] ?? $RUBRICS['materialy'];
    $current_page   = $current_slug;
} else {
    // Полноценный общий архив всех публикаций и регламентов базы знаний
    $all_ids = [];
    foreach ($RUBRICS as $r) {
        if (!empty($r['article_ids'])) {
            $all_ids = array_merge($all_ids, $r['article_ids']);
        }
    }
    $all_ids = array_values(array_unique($all_ids));

    $current_rubric = [
        'slug'        => 'all',
        'title'       => 'Все публикации // База знаний',
        'tag'         => 'ВСЕ РЕГЛАМЕНТЫ',
        'lead'        => 'Полный систематизированный архив инженерных статей, руководств по монтажу РЭА, температурных профилей и стандартов IPC/ГОСТ.',
        'badge'       => 'АРХИВ // БАЗА ЗНАНИЙ',
        'subbadge'    => 'Все статьи',
        'article_ids' => $all_ids,
        'filter_tags' => ['Все', 'Сплавы', 'Флюсы', 'Монтаж', 'BGA', 'T12', 'IPC'],
        'sub_tags'    => [
            ['id' => 'all',        'label' => 'Все форматы',         'count' => count($articles ?? [])],
            ['id' => 'standards',  'label' => 'Техрегламенты',       'keywords' => ['регламент', 'стандарт', 'гост', 'ipc', 'техпроцесс', 'правил'], 'count' => 7],
            ['id' => 'tables',     'label' => 'Таблицы и ГОСТ',      'keywords' => ['таблиц', 'гост', 'сплав', 'температур', 'ликвидус', 'состав'], 'count' => 5],
            ['id' => 'defects',    'label' => 'Диагностика брака',   'keywords' => ['дефект', 'брак', 'перегрев', 'мостик', 'пустот', 'трещин'], 'count' => 6],
            ['id' => 'tools',      'label' => 'Оснастка и жала',     'keywords' => ['жало', 'паяльник', 'картридж', 'флюс', 'оснастк', 't12', 'c245'], 'count' => 6],
        ]
    ];
    $current_slug   = 'all';
    $current_page   = 'archive';
}

$site_root = function_exists('home_url') ? home_url('/') : '/';
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$page_num = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$page_title = $current_rubric['title'] . " — Журнал ТОЧКА ПЛАВЛЕНИЯ";
$page_desc  = $current_rubric['lead'];

if ($is_tag_view && $queried_tag) {
    $canonical_url = get_tag_link($queried_tag->term_id);
} elseif ($queried_cat) {
    $canonical_url = get_category_link($queried_cat->term_id);
} elseif ($current_slug === 'all') {
    $canonical_url = $site_root . 'category/all/';
} else {
    $canonical_url = $site_root . 'category/' . urlencode($current_slug) . '/';
}

if ($page_num > 1 && !empty($canonical_url)) {
    $canonical_url .= (strpos($canonical_url, '?') !== false ? '&' : '?') . 'page=' . $page_num;
}

// Collect articles for this rubric
$matched_articles = [];

// 1. Fetch real published WordPress posts for this category / tag
if (function_exists('get_posts')) {
    $wp_args = [
        'numberposts' => 50,
        'post_status' => 'publish',
        'post_type'   => 'post',
        'orderby'     => 'date',
        'order'       => 'DESC'
    ];
    if ($is_tag_view && $queried_tag && !empty($queried_tag->term_id)) {
        $wp_args['tag_id'] = $queried_tag->term_id;
    } elseif ($queried_cat && !empty($queried_cat->term_id)) {
        $wp_args['cat'] = $queried_cat->term_id;
    } elseif ($current_slug !== 'all' && $slug && !$is_tag_view) {
        $wp_args['category_name'] = $slug;
    }
    $wp_posts = get_posts($wp_args);
    foreach ($wp_posts as $p) {
        $cats = get_the_category($p->ID);
        $primary_cat = !empty($cats) ? $cats[0]->name : $current_rubric['title'];
        $cat_slug = !empty($cats) ? $cats[0]->slug : $current_slug;
        $content_text = strip_tags($p->post_content);
        $read_min = max(2, min(15, (int)round(mb_strlen($content_text) / 1100)));
        if ($read_min < 2) $read_min = 3;
        $excerpt = !empty($p->post_excerpt) 
            ? $p->post_excerpt 
            : (function_exists('wp_trim_words') ? wp_trim_words($content_text, 24, '...') : mb_substr($content_text, 0, 150) . '...');
        $author = get_the_author_meta('display_name', $p->post_author) ?: 'Инженер ОТК';
        $thumb = get_the_post_thumbnail_url($p->ID, 'large');

        $matched_articles[] = [
            'id'       => $p->ID,
            'slug'     => $p->post_name,
            'title'    => get_the_title($p->ID),
            'url'      => get_permalink($p->ID),
            'tag'      => $primary_cat,
            'tag_key'  => $cat_slug,
            'read_min' => $read_min,
            'excerpt'  => $excerpt,
            'author'   => $author,
            'date'     => get_the_date('j F Y', $p->ID),
            'image'    => $thumb ?: null,
            'is_wp'    => true
        ];
    }
}

// 2. Append matching static articles if not already present from WP
if (!$is_tag_view) {
    $existing_slugs = array_filter(array_column($matched_articles, 'slug'));
    if (isset($current_rubric['article_ids'])) {
        foreach ($current_rubric['article_ids'] as $aid) {
            foreach ($articles as $art) {
                if ($art['id'] === $aid && empty($art['draft']) && !in_array($art['slug'], $existing_slugs)) {
                    $matched_articles[] = $art;
                    $existing_slugs[] = $art['slug'];
                    break;
                }
            }
        }
    }

    if (!empty($current_rubric['filter_tags'])) {
        foreach ($articles as $art) {
            if (!in_array($art['slug'], $existing_slugs) && empty($art['draft']) && in_array($art['tag_key'], $current_rubric['filter_tags'])) {
                $matched_articles[] = $art;
                $existing_slugs[] = $art['slug'];
            }
        }
    }
}

// Sub-tag filtering logic (if selected)
$active_sub = 'all';
if (!empty($current_rubric['sub_tags']) && $sub_param !== 'all') {
    foreach ($current_rubric['sub_tags'] as $st) {
        if ($st['id'] === $sub_param) {
            $active_sub = $st['id'];
            if (!empty($st['keywords'])) {
                $filtered = array_filter($matched_articles, function($art) use ($st) {
                    $haystack = mb_strtolower(($art['title'] ?? '') . ' ' . ($art['excerpt'] ?? '') . ' ' . ($art['tag'] ?? ''));
                    foreach ($st['keywords'] as $kw) {
                        if (mb_strpos($haystack, mb_strtolower($kw)) !== false) {
                            return true;
                        }
                    }
                    return false;
                });
                $matched_articles = array_values($filtered);
            }
            break;
        }
    }
}

// Sorting logic (if selected)
if ($sort_param === 'time_desc') {
    usort($matched_articles, fn($a, $b) => ($b['read_min'] ?? 0) <=> ($a['read_min'] ?? 0));
} elseif ($sort_param === 'time_asc') {
    usort($matched_articles, fn($a, $b) => ($a['read_min'] ?? 0) <=> ($b['read_min'] ?? 0));
}

// Separate featured article
$featured_id = $current_rubric['featured_id'] ?? ($matched_articles[0]['id'] ?? null);
$featured_article = null;
$grid_articles = [];

foreach ($matched_articles as $art) {
    if ($art['id'] === $featured_id && !$featured_article) {
        $featured_article = $art;
    } else {
        $grid_articles[] = $art;
    }
}
if (!$featured_article && !empty($grid_articles)) {
    $featured_article = array_shift($grid_articles);
}

// Paginate grid articles (4 items per page)
$paginated = paginate($grid_articles, 4, $page_num);

// Prepare extra head elements: schema.org only (canonical is owned by header.php / Rank Math)
ob_start();
?>
  <?= render_rubric_schema($current_rubric, $matched_articles) ?>
<?php
$extra_head = ob_get_clean();
include __DIR__ . '/includes/header.php';

$tchp_prefix_rel = static function (string $href) use ($site_root): string {
    if ($href === '' || str_starts_with($href, 'http://') || str_starts_with($href, 'https://') || str_starts_with($href, '/')) {
        return $href;
    }
    return rtrim($site_root, '/') . '/' . ltrim($href, '/');
};
?>

  <!-- Main Content in Snyusya Notebook Layout -->
  <main class="w-full flex-grow pb-8 space-y-6" id="main-content">

    <!-- 1. RUBRIC HERO ZINE CARD -->
    <?php
    $sec_codes = [
        'start'     => 'SEC.01',
        'materialy' => 'SEC.02',
        'praktika'  => 'SEC.03',
        'oshibki'   => 'SEC.04',
    ];
    $current_sec_code = $sec_codes[$current_slug] ?? 'SEC.XX';
    ?>
    <section class="zine-card">
      <div class="zine-card__bar">
        <span><?= e($current_rubric['badge']) ?> // [<?= $current_sec_code ?>]</span>
        <span><span class="portal-dot" aria-hidden="true"></span><?= e($current_rubric['subbadge']) ?></span>
      </div>
      <div class="zine-card__body space-y-4">
        <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
        <nav aria-label="Хлебные крошки" class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap pr-16">
          <a class="hover:text-ink underline" href="<?= esc_url($site_root) ?>">Главная</a>
          <span aria-hidden="true">→</span>
          <a class="hover:text-ink underline" href="<?= esc_url(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/')) ?>">Статьи и рубрики</a>
          <span aria-hidden="true">→</span>
          <span class="text-ink font-bold" aria-current="location"><?= e($current_rubric['title']) ?></span>
        </nav>

        <h1 class="article-title"><?= e($current_rubric['title']) ?></h1>

        <p class="hero-lead">
          <?php if ($current_slug === 'materialy'): ?>
            Разбираем металлургию и химию радиомонтажа: свойства припоев (<strong>ПОС-61, SAC305</strong>), классификацию флюсов (<strong>RMA и No-Clean</strong>), риск разрушения шва от сплава Розе и защиту от токов утечки.
          <?php elseif ($current_slug === 'start'): ?>
            Первые шаги в радиомонтаже: выбор паяльной станции, работа с канифолью, смачиваемость меди и защита контактных площадок от перегрева.
          <?php elseif ($current_slug === 'praktika'): ?>
            Техника точного ручного монтажа: работа с компонентами <strong>SMD 0402–1206</strong>, картриджи <strong>T12 и C245</strong>, дозировка пасты и пайка QFN-микросхем.
          <?php elseif ($current_slug === 'oshibki'): ?>
            Диагностика и устранение типового брака: дефекты <strong>tombstoning</strong>, паразитные перемычки припоя, неактивированный флюс и сбои термопрофиля.
          <?php else: ?>
            <?= e($current_rubric['lead']) ?>
          <?php endif; ?>
        </p>

        <nav aria-label="Переключение рубрик журнала" class="tag-row pt-1">
          <?php
          $nav_pills = [
              ['slug' => 'start',     'code' => '01', 'label' => 'Начать паять'],
              ['slug' => 'materialy', 'code' => '02', 'label' => 'Материалы и сплавы'],
              ['slug' => 'praktika',  'code' => '03', 'label' => 'Практика монтажа'],
              ['slug' => 'oshibki',   'code' => '04', 'label' => 'Проблемы и дефекты'],
          ];
          foreach ($nav_pills as $pill):
              $is_curr = ($current_slug === $pill['slug']);
              $pill_url = esc_url($site_root) . "category.php?slug=" . $pill['slug'];
          ?>
            <a href="<?= $pill_url ?>"
               <?= $is_curr ? 'aria-current="page"' : '' ?>
               class="tag-btn <?= $is_curr ? 'active' : '' ?>">
              [SEC.<?= $pill['code'] ?>] <?= $pill['label'] ?>
            </a>
          <?php endforeach; ?>
          <a href="<?= esc_url($site_root) ?>category.php?slug=all"
             <?= $current_slug === 'all' ? 'aria-current="page"' : '' ?>
             class="tag-btn <?= $current_slug === 'all' ? 'active' : '' ?>">
            Все статьи →
          </a>
        </nav>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 2. MAIN EDITORIAL LAYOUT: 8 COLS + 4 COLS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

      <!-- LEFT COLUMN (8 cols) -->
      <div class="lg:col-span-8 space-y-6 min-w-0">

        <?php if (!empty($current_rubric['cta'])): ?>
          <div class="zine-card">
            <div class="zine-card__bar">
              <span>ИНТЕРАКТИВНЫЙ ВЕРСТАК // ИНСТРУМЕНТ-01</span>
              <span>IPC / ГОСТ Р</span>
            </div>
            <div class="zine-card__body space-y-3">
              <h2 class="text-lg sm:text-xl font-bold text-ink font-sans">
                <?= e($current_rubric['cta']['title']) ?>
              </h2>
              <p class="text-xs sm:text-sm text-ink-muted font-mono leading-relaxed">
                <?= e($current_rubric['cta']['desc']) ?>
              </p>
              <div class="flex flex-wrap items-center gap-2.5 pt-1">
                <?php if (!empty($current_rubric['cta']['link1'])): ?>
                  <a href="<?= e($tchp_prefix_rel($current_rubric['cta']['link1'])) ?>" class="btn btn-primary">
                    <span><?= e($current_rubric['cta']['lbl1']) ?></span>
                  </a>
                <?php endif; ?>
                <?php if (!empty($current_rubric['cta']['link2'])): ?>
                  <a href="<?= e($tchp_prefix_rel($current_rubric['cta']['link2'])) ?>" class="btn btn-secondary">
                    <span><?= e($current_rubric['cta']['lbl2']) ?> →</span>
                  </a>
                <?php endif; ?>
                <?php if (!empty($current_rubric['cta']['link3'])): ?>
                  <a href="<?= e($tchp_prefix_rel($current_rubric['cta']['link3'])) ?>" class="btn btn-secondary">
                    <span><?= e($current_rubric['cta']['lbl3']) ?> →</span>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($featured_article):
          $f_url = !empty($featured_article['url']) ? $featured_article['url'] : tchp_get_article_url($featured_article['slug'] ?? '', $featured_article['id'] ?? 0);
          $f_img = $featured_article['image'] ?? ($assets_base . '/assets/img/mascot/1.webp');
          if (str_starts_with($f_img, '/') && !empty($assets_base)) {
              $f_img = rtrim($assets_base, '/') . $f_img;
          }
        ?>
          <article class="zine-card">
            <div class="zine-card__bar">
              <span>ФЛАГМАНСКИЙ ТЕХРЕГЛАМЕНТ // ОТК</span>
              <span>~<?= e($featured_article['read_min'] ?? 8) ?> МИН</span>
            </div>
            <div class="zine-card__body space-y-4">
              <div class="article-meta-row">
                <span><?= e($featured_article['author'] ?? 'Инженер ОТК') ?></span>
                <span><?= e($featured_article['tag']) ?></span>
                <span><?= e($featured_article['date'] ?? '2026') ?></span>
              </div>
              <div class="step-split">
                <div class="hero-visual">
                  <img src="<?= e($f_img) ?>" alt="<?= e($featured_article['title']) ?>" class="snyusya-blend" loading="lazy" />
                </div>
                <div class="space-y-3">
                  <h2 class="text-xl sm:text-2xl font-bold text-ink leading-snug">
                    <a class="hover:underline" href="<?= esc_url($f_url) ?>">
                      <?= e($featured_article['title']) ?>
                    </a>
                  </h2>
                  <p class="text-ink-muted font-sans leading-relaxed">
                    <?= e($featured_article['excerpt']) ?>
                  </p>
                  <div>
                    <a class="btn btn-primary" href="<?= esc_url($f_url) ?>">
                      <span>Читать флагманский разбор →</span>
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </article>
        <?php endif; ?>

        <!-- RUBRIC FOLDER WITH FILTERS, SORTING, BENTO GRID & PAGINATION -->
        <section class="section-frame" aria-labelledby="rubric-articles-heading">
          <h2 id="rubric-articles-heading" class="section-tab section-tab--articles">
            Материалы рубрики (<?= count($grid_articles) ?>)
          </h2>
          <div class="section-box section-box--articles space-y-5">

            <?php if (!empty($current_rubric['sub_tags'])): ?>
              <div class="folder-toolbar">
                <div class="tag-row">
                  <?php foreach ($current_rubric['sub_tags'] as $st):
                    $is_active_st = ($active_sub === $st['id']);
                    $st_url = esc_url($site_root) . "category.php?slug=" . urlencode($current_slug) . ($st['id'] !== 'all' ? "&sub=" . urlencode($st['id']) : '') . ($sort_param !== 'default' ? "&sort=" . urlencode($sort_param) : '');
                  ?>
                    <a href="<?= e($st_url) ?>" class="tag-btn <?= $is_active_st ? 'active' : '' ?>">
                      <?= e($st['label']) ?>
                    </a>
                  <?php endforeach; ?>
                </div>

                <form method="GET" action="<?= esc_url($site_root) ?>category.php" class="flex items-center gap-2 text-xs font-mono text-ink-muted">
                  <input type="hidden" name="slug" value="<?= e($current_slug) ?>">
                  <?php if ($active_sub !== 'all'): ?>
                    <input type="hidden" name="sub" value="<?= e($active_sub) ?>">
                  <?php endif; ?>
                  <label for="sort-select" class="text-xs font-mono text-ink-muted whitespace-nowrap">Сортировка:</label>
                  <select id="sort-select" name="sort" onchange="this.form.submit()" class="bg-paper rounded px-2 py-1 text-ink text-xs font-mono cursor-pointer" style="min-height:38px; border:1.5px solid var(--snyusya-border,#111111);">
                    <option value="default" <?= $sort_param === 'default' ? 'selected' : '' ?>>По умолчанию</option>
                    <option value="time_asc" <?= $sort_param === 'time_asc' ? 'selected' : '' ?>>Сначала быстрые (↑)</option>
                    <option value="time_desc" <?= $sort_param === 'time_desc' ? 'selected' : '' ?>>Сначала лонгриды (↓)</option>
                  </select>
                </form>
              </div>
            <?php endif; ?>

            <?php if (empty($paginated['items']) && !$featured_article): ?>
              <div class="empty-state" role="status">
                <div>В этой выборке пока нет опубликованных материалов.</div>
                <div class="empty-state__actions">
                  <a href="<?= esc_url($site_root) ?>category.php?slug=<?= urlencode($current_slug) ?>" class="btn btn-secondary">
                    Сбросить фильтры ↺
                  </a>
                </div>
              </div>
            <?php else: ?>
              <div class="articles-bento">
                <?php
                $cat_mascot_cycle = ['1', '2', '3', '4'];
                foreach ($paginated['items'] as $idx => $article):
                  $art_url = !empty($article['url']) ? $article['url'] : tchp_get_article_url($article['slug'] ?? '', $article['id'] ?? 0);
                  $art_img = $article['image'] ?? '';
                  $art_gif = '';
                  if (empty($art_img)) {
                      $m_num = $cat_mascot_cycle[$idx % count($cat_mascot_cycle)];
                      $art_img = $assets_base . '/assets/img/mascot/' . $m_num . '.webp';
                      $art_gif = $assets_base . '/assets/img/mascot/' . $m_num . '-anim.webp';
                  } else {
                      if (str_starts_with($art_img, '/') && !empty($assets_base)) {
                          $art_img = rtrim($assets_base, '/') . $art_img;
                      }
                      if (preg_match('#/assets/img/mascot/([1-4])\.webp$#', $art_img, $mm)) {
                          $art_gif = $assets_base . '/assets/img/mascot/' . $mm[1] . '-anim.webp';
                      }
                  }
                  $layout_cls = ($idx === 0) ? 'article-card--wide article-card--img-left' : 'article-card--half article-card--img-right';
                ?>
                  <a href="<?= esc_url($art_url) ?>" class="article-card <?= $layout_cls ?>">
                    <img src="<?= e($art_img) ?>" <?= $art_gif ? 'data-static="' . e($art_img) . '" data-gif="' . e($art_gif) . '"' : '' ?> alt="" class="article-card__img<?= $art_gif ? ' snyusya-hover-gif' : '' ?>" loading="lazy" />
                    <div class="article-card__body">
                      <div class="article-card__meta">[<?= e($article['tag']) ?>] · ~<?= e($article['read_min']) ?> мин</div>
                      <h3 class="article-card__title"><?= e($article['title']) ?></h3>
                      <p class="article-card__excerpt"><?= e($article['excerpt']) ?></p>
                    </div>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php
            $base_pag_url = esc_url($site_root) . "category.php?slug=" . urlencode($current_slug) . ($active_sub !== 'all' ? "&sub=" . urlencode($active_sub) : '') . ($sort_param !== 'default' ? "&sort=" . urlencode($sort_param) : '');
            if ($paginated['total_pages'] > 1):
            ?>
              <nav aria-label="Пагинация рубрики" class="pagination">
                <div class="pagination__info">Страница <?= $page_num ?> из <?= $paginated['total_pages'] ?></div>
                <div class="pagination__btns">
                  <?php if ($page_num > 1): ?>
                    <a href="<?= $base_pag_url ?>&page=<?= $page_num - 1 ?>" class="page-btn" aria-label="Предыдущая страница">←</a>
                  <?php endif; ?>
                  <?php for ($p = 1; $p <= $paginated['total_pages']; $p++): $is_curr_p = ($p === $page_num); ?>
                    <a href="<?= $base_pag_url ?>&page=<?= $p ?>" <?= $is_curr_p ? 'aria-current="page"' : '' ?> class="page-btn <?= $is_curr_p ? 'active' : '' ?>"><?= $p ?></a>
                  <?php endfor; ?>
                  <?php if ($page_num < $paginated['total_pages']): ?>
                    <a href="<?= $base_pag_url ?>&page=<?= $page_num + 1 ?>" class="page-btn" aria-label="Следующая страница">→</a>
                  <?php endif; ?>
                </div>
              </nav>
            <?php endif; ?>

          </div>
        </section>

      </div>

      <!-- RIGHT COLUMN: SIDEBAR (4 cols) -->
      <aside class="lg:col-span-4 space-y-5 lg:sticky lg:top-6 min-w-0">

        <?php if ($current_slug === 'all'): ?>
          <div class="zine-card">
            <div class="zine-card__bar">
              <span>РУБРИКИ БАЗЫ ЗНАНИЙ</span>
              <span>4 РАЗДЕЛА</span>
            </div>
            <div class="zine-card__body space-y-2.5">
              <a href="<?= esc_url($site_root) ?>category.php?slug=start" class="tool-card">
                <div class="tool-card__left"><div><div class="tool-title">[SEC.01] Старт и база</div><div class="tool-desc">Паяльник, термопрофиль, медь</div></div></div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
              <a href="<?= esc_url($site_root) ?>category.php?slug=materialy" class="tool-card">
                <div class="tool-card__left"><div><div class="tool-title">[SEC.02] Материалы и сплавы</div><div class="tool-desc">ПОС-61, SAC305, флюсы</div></div></div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
              <a href="<?= esc_url($site_root) ?>category.php?slug=praktika" class="tool-card">
                <div class="tool-card__left"><div><div class="tool-title">[SEC.03] Практика монтажа</div><div class="tool-desc">SMD 0402, T12/C245, BGA</div></div></div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
              <a href="<?= esc_url($site_root) ?>category.php?slug=oshibki" class="tool-card">
                <div class="tool-card__left"><div><div class="tool-title">[SEC.04] Проблемы и дефекты</div><div class="tool-desc">Холодная пайка, tombstoning</div></div></div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
            </div>
          </div>

          <div class="zine-card">
            <div class="zine-card__bar">
              <span>СТАНДАРТЫ РЕГЛАМЕНТА</span>
              <span>IPC / ГОСТ</span>
            </div>
            <div class="zine-card__body font-mono text-xs space-y-1.5">
              <div class="flex justify-between py-1 border-b border-paper-border"><span>ГОСТ 21930-76</span><span class="text-ink-muted">Припои ПОС</span></div>
              <div class="flex justify-between py-1 border-b border-paper-border"><span>IPC-A-610G</span><span class="text-ink-muted">Критерии пайки</span></div>
              <div class="flex justify-between py-1 border-b border-paper-border"><span>J-STD-004B</span><span class="text-ink-muted">Флюсы</span></div>
              <div class="flex justify-between py-1"><span>J-STD-006C</span><span class="text-ink-muted">Сплавы</span></div>
            </div>
          </div>

        <?php else: ?>
          <?php
          $sb = $current_rubric['sidebar'] ?? [];
          $sb_note = $sb['note'] ?? [
              'label' => 'Заметка верстака // Химия',
              'code' => 'FLUX-QC',
              'text' => '«Канифоль активируется при 150°C, но сгорает в золу при 300°C. Если жало дымит чёрным — убавь нагрев станции!»',
              'footer_l' => 'Норма нагрева флюса',
              'footer_r' => 'IPC-TM-650'
          ];
          ?>
          <div class="postit-note">
            <div class="postit-note__title">[<?= e($sb_note['label']) ?> · <?= e($sb_note['code']) ?>]</div>
            <p class="font-sans text-sm leading-relaxed"><?= e($sb_note['text']) ?></p>
          </div>

          <?php
          $sb_spec = $sb['spec'] ?? [
              'title' => 'Плавление припоев',
              'tag' => 'ГОСТ / IPC',
              'tag_pill' => 'pill-blue',
              'rows' => [
                  ['label' => 'ПОС-61 (ГОСТ 21931)',  'val' => '183–190 °C'],
                  ['label' => 'Sn63Pb37 (Эвтектика)', 'val' => '183 °C'],
                  ['label' => 'SAC305 (RoHS)',        'val' => '217–220 °C'],
              ],
              'more_link' => 'interactive.php#table',
              'more_text' => 'Вся таблица припоев →'
          ];
          ?>
          <div class="zine-card">
            <div class="zine-card__bar">
              <span><?= e($sb_spec['title']) ?></span>
              <span><?= e($sb_spec['tag']) ?></span>
            </div>
            <div class="zine-card__body space-y-2.5 font-mono text-xs">
              <?php foreach ($sb_spec['rows'] as $r): ?>
                <div class="flex items-center justify-between py-1 border-b border-paper-border">
                  <span><?= e($r['label']) ?></span>
                  <span class="font-bold"><?= e($r['val']) ?></span>
                </div>
              <?php endforeach; ?>
              <div class="pt-1 text-right">
                <a href="<?= e($tchp_prefix_rel($sb_spec['more_link'])) ?>" class="font-bold underline"><?= e($sb_spec['more_text']) ?></a>
              </div>
            </div>
          </div>

          <?php
          $sb_warn = $sb['warning'] ?? [
              'title' => 'Риск брака // Сплав Розе',
              'badge' => 'ОСТОРОЖНО',
              'text' => '«Сплав Розе (94°C) — строго для демонтажа! После снятия разъёма остатки сплава нужно насухо вычистить оплёткой.»',
              'footer_l' => 'Хрупкость шва',
              'footer_r' => 'Бинарная эвтектика'
          ];
          ?>
          <div class="zine-card">
            <div class="zine-card__bar">
              <span><?= e($sb_warn['title']) ?></span>
              <span><?= e($sb_warn['badge']) ?></span>
            </div>
            <div class="zine-card__body space-y-2">
              <p class="font-sans text-sm leading-relaxed"><?= e($sb_warn['text']) ?></p>
              <div class="pt-1 flex items-center justify-between font-mono text-xs text-ink-muted border-t border-paper-border">
                <span><?= e($sb_warn['footer_l']) ?></span>
                <span class="font-bold text-ink"><?= e($sb_warn['footer_r']) ?></span>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <div class="zine-card">
          <div class="zine-card__bar">
            <span>ИНСТРУМЕНТЫ ВЕРСТАКА</span>
            <span>03 МОДУЛЯ</span>
          </div>
          <div class="zine-card__body space-y-2.5">
            <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="tool-card">
              <div class="tool-card__left">
                <div class="tool-icon" aria-hidden="true"><?= tp_icon('tool-thermometer', 'tool-svg') ?></div>
                <div><div class="tool-title">Термокалькулятор</div><div class="tool-desc">Подбор °C под провод и припой</div></div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>
            <a href="<?= esc_url($site_root) ?>interactive.php#iron" class="tool-card">
              <div class="tool-card__left">
                <div class="tool-icon" aria-hidden="true"><?= tp_icon('tool-led', 'tool-svg') ?></div>
                <div><div class="tool-title">Подбор паяльника</div><div class="tool-desc">Станции T12 и C245</div></div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>
            <a href="<?= esc_url($site_root) ?>interactive.php#defect" class="tool-card">
              <div class="tool-card__left">
                <div class="tool-icon" aria-hidden="true"><?= tp_icon('tool-chip', 'tool-svg') ?></div>
                <div><div class="tool-title">Дерево дефектов</div><div class="tool-desc">Диагностика причин брака</div></div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>
          </div>
        </div>

      </aside>

    </div>

  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
