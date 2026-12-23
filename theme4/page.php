<?php
/**
 * page.php — Универсальный шаблон статических страниц WordPress
 *
 * Без этого файла WordPress отдаёт любую страницу («О проекте», политика,
 * контакты) через index.php, то есть показывает главную. Шаблон сохраняет
 * редакционную сетку и типографику темы.
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 * @version 4.0.0
 */

require_once __DIR__ . '/includes/functions.php';

$site_root    = function_exists('home_url') ? home_url('/') : '/';
$assets_base  = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$tchp_page_id = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;

$tchp_page_name = $tchp_page_id && function_exists('get_the_title') ? get_the_title($tchp_page_id) : 'Страница';
$tchp_page_excerpt = '';
if ($tchp_page_id && function_exists('get_post_field')) {
    $tchp_page_excerpt = wp_strip_all_tags((string) get_post_field('post_excerpt', $tchp_page_id));
}

$page_title    = $tchp_page_name . ' — ТОЧКА ПЛАВЛЕНИЯ';
$page_desc     = $tchp_page_excerpt ?: 'Страница инженерного портала «Точка Плавления».';
$current_page  = 'page';
$canonical_url = $tchp_page_id && function_exists('get_permalink') ? get_permalink($tchp_page_id) : '';

$extra_head = '<link rel="stylesheet" href="' . esc_url($assets_base) . '/assets/css/article.css">';

require_once __DIR__ . '/includes/header.php';
?>

<main id="main-content" class="w-full flex-grow pb-10 space-y-6">

  <section class="zine-card">
    <div class="zine-card__bar">
      <span>СТРАНИЦА // ЖУРНАЛ ТЧП</span>
      <span><span class="portal-dot" aria-hidden="true"></span>ДОКУМЕНТАЦИЯ</span>
    </div>
    <div class="zine-card__body space-y-3">
      <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap" aria-label="Хлебные крошки">
        <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
        <span aria-hidden="true">→</span>
        <span class="text-ink font-bold"><?= esc_html($tchp_page_name) ?></span>
      </nav>

      <h1 class="article-title"><?= esc_html($tchp_page_name) ?></h1>
    </div>
  </section>

  <section class="section-frame">
    <div class="section-box">
      <div class="article-content text-ink text-base leading-[1.75]">
        <?php if (function_exists('have_posts')) : ?>
          <?php while (have_posts()) : the_post(); ?>
            <?php the_content(); ?>
          <?php endwhile; ?>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <div class="result-strip">
    <span>Полезные разделы портала</span>
    <div class="flex flex-wrap gap-2">
      <a href="<?= esc_url($site_root) ?>interactive.php" class="btn btn-primary">Интерактивный верстак</a>
      <a href="<?= esc_url(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/')) ?>" class="btn btn-secondary">Статьи и регламенты</a>
    </div>
  </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
