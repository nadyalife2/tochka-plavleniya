<?php
/**
 * search.php — Результаты поиска WordPress
 *
 * Без этого файла запрос /?s=... отдавался через index.php, то есть показывал
 * главную вместо результатов. Шаблон использует те же карточки-модули.
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 * @version 4.0.0
 */

require_once __DIR__ . '/includes/functions.php';

$site_root   = function_exists('home_url') ? home_url('/') : '/';
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$tchp_query  = function_exists('get_search_query') ? get_search_query() : '';

$page_title   = 'Поиск: ' . $tchp_query . ' — ТОЧКА ПЛАВЛЕНИЯ';
$page_desc    = 'Результаты поиска по базе знаний «Точка Плавления»: регламенты пайки, сплавы, флюсы, дефекты и стандарты.';
$current_page = 'search';

$extra_head = '<link rel="stylesheet" href="' . esc_url($assets_base) . '/assets/css/article.css">';

require_once __DIR__ . '/includes/header.php';

$tchp_found = function_exists('have_posts') ? (int) $GLOBALS['wp_query']->found_posts : 0;
?>

<main id="main-content" class="w-full flex-grow pb-10 space-y-6">

  <section class="zine-card">
    <div class="zine-card__bar">
      <span>ПОИСК ПО БАЗЕ ЗНАНИЙ</span>
      <span><span class="portal-dot" aria-hidden="true"></span><?= (int) $tchp_found ?> РЕЗУЛЬТАТ(ОВ)</span>
    </div>
    <div class="zine-card__body space-y-4">
      <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap" aria-label="Хлебные крошки">
        <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
        <span aria-hidden="true">→</span>
        <span class="text-ink font-bold">Поиск</span>
      </nav>

      <h1 class="article-title">
        <?php if ($tchp_query !== '') : ?>
          Результаты по запросу «<?= esc_html($tchp_query) ?>»
        <?php else : ?>
          Поиск по базе знаний
        <?php endif; ?>
      </h1>

      <form role="search" method="get" action="<?= esc_url($site_root) ?>" class="flex flex-col sm:flex-row gap-2 max-w-xl">
        <label class="sr-only" for="tchp-search-input">Поисковый запрос</label>
        <div class="search-box flex-1" style="max-width:none;">
          <?= tp_icon('search', 'w-4 h-4 shrink-0') ?>
          <input id="tchp-search-input" type="search" name="s" value="<?= esc_attr($tchp_query) ?>"
                 placeholder="ПОС-61, RMA-218, T12, BGA, перегрев…">
        </div>
        <button type="submit" class="btn btn-primary">
          Искать
        </button>
      </form>
    </div>
  </section>

  <section class="section-frame" aria-labelledby="search-results-heading">
    <h2 id="search-results-heading" class="section-tab section-tab--articles">
      Найденные материалы (<?= (int) $tchp_found ?>)
    </h2>
    <div class="section-box section-box--articles">
      <?php if (function_exists('have_posts') && have_posts()) : ?>
        <div class="articles-bento">
          <?php $s_idx = 0; while (have_posts()) : the_post();
            $layout_cls = ($s_idx === 0) ? 'article-card--wide article-card--img-left' : 'article-card--half article-card--img-right';
            $m_num = (string) (($s_idx % 4) + 1);
            $s_img = $assets_base . '/assets/img/mascot/' . $m_num . '.webp';
            $s_idx++;
          ?>
            <a href="<?= esc_url(get_permalink()) ?>" class="article-card <?= $layout_cls ?>">
              <img src="<?= esc_url($s_img) ?>" alt="" class="article-card__img" loading="lazy">
              <div class="article-card__body">
                <div class="article-card__meta">[<?= esc_html(get_post_type()) ?>] · <?= esc_html(get_the_date('d.m.Y')) ?></div>
                <h3 class="article-card__title"><?= esc_html(get_the_title()) ?></h3>
                <p class="article-card__excerpt"><?= esc_html(wp_strip_all_tags(get_the_excerpt())) ?></p>
              </div>
            </a>
          <?php endwhile; ?>
        </div>

        <nav class="pagination" aria-label="Навигация по страницам результатов">
          <div class="pagination__btns">
            <?= function_exists('paginate_links') ? paginate_links(['mid_size' => 1, 'prev_text' => '← Назад', 'next_text' => 'Вперёд →']) : '' ?>
          </div>
        </nav>
      <?php else : ?>
        <div class="empty-state" role="status">
          <div class="font-bold">Ничего не найдено</div>
          <p class="mt-2 text-ink-muted font-sans">
            По запросу «<?= esc_html($tchp_query) ?>» материалов нет. Попробуйте марку припоя (ПОС-61, SAC305),
            флюса (RMA-218, ROL0) или тип дефекта (мостик, непропай, tombstoning).
          </p>
          <div class="empty-state__actions flex flex-wrap justify-center gap-2">
            <a href="<?= esc_url($site_root) ?>interactive.php#table" class="btn btn-secondary">Реестр сплавов</a>
            <a href="<?= esc_url($site_root) ?>interactive.php#defect" class="btn btn-secondary">Дерево дефектов</a>
            <a href="<?= esc_url(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/')) ?>" class="btn btn-primary">Все статьи</a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </section>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
