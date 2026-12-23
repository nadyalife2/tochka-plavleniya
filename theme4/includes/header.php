<?php
/**
 * Shared header. WordPress owns the document title; Rank Math owns standard SEO meta when active.
 */
$page_title = $page_title ?? 'Точка Плавления // ТЧП';
$page_desc = $page_desc ?? 'Инженерный медиа-портал, открытые регламенты монтажа и интерактивный верстак инженера-электронщика.';
$current_page = $current_page ?? '';
$site_root = function_exists('home_url') ? home_url('/') : '/';
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$tchp_rank_math_active = defined('RANK_MATH_VERSION');
$tchp_wp_owns_title = function_exists('wp_head') && function_exists('current_theme_supports') && current_theme_supports('title-tag');
$tchp_head_escape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<!DOCTYPE html>
<html <?php if (function_exists('language_attributes')) { language_attributes(); } else { echo 'lang="ru"'; } ?>>
<head>
  <meta charset="<?php echo $tchp_head_escape(function_exists('get_bloginfo') ? get_bloginfo('charset') : 'UTF-8'); ?>">
  <meta content="width=device-width, initial-scale=1.0, viewport-fit=cover" name="viewport">
  <?php if (!$tchp_wp_owns_title): ?>
  <title><?= $tchp_head_escape($page_title) ?></title>
  <?php endif; ?>
  <?php if (!$tchp_rank_math_active): ?>
  <meta name="description" content="<?= $tchp_head_escape($page_desc) ?>">
  <?php if (!empty($canonical_url)): ?>
  <link rel="canonical" href="<?= $tchp_head_escape($canonical_url) ?>">
  <meta property="og:url" content="<?= $tchp_head_escape($canonical_url) ?>"/>
  <?php endif; ?>
  <meta property="og:type" content="<?= function_exists('is_singular') && is_singular('post') ? 'article' : 'website' ?>"/>
  <meta property="og:title" content="<?= $tchp_head_escape($page_title) ?>"/>
  <meta property="og:description" content="<?= $tchp_head_escape($page_desc) ?>"/>
  <meta property="og:site_name" content="<?= $tchp_head_escape(function_exists('get_bloginfo') ? get_bloginfo('name') : 'ТОЧКА ПЛАВЛЕНИЯ') ?>"/>
  <meta property="og:locale" content="ru_RU"/>
  <meta property="og:image" content="<?= $tchp_head_escape($page_og_image ?? ($assets_base . '/assets/img/og-cover.png')) ?>"/>
  <meta name="twitter:card" content="summary_large_image"/>
  <meta name="twitter:title" content="<?= $tchp_head_escape($page_title) ?>"/>
  <meta name="twitter:description" content="<?= $tchp_head_escape($page_desc) ?>"/>
  <meta name="twitter:image" content="<?= $tchp_head_escape($page_og_image ?? ($assets_base . '/assets/img/og-cover.png')) ?>"/>
  <?php endif; ?>

  <!-- Immediate Theme Init Script (Zero FOUC, Default Light like headphones_site) -->
  <script>
    (function() {
      const saved = localStorage.getItem('tp_theme');
      const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      if (saved === 'dark' || (!saved && prefersDark)) {
        document.documentElement.classList.add('dark');
      } else {
        document.documentElement.classList.remove('dark');
      }
    })();
  </script>
  <?php
    $tchp_tokens_path = dirname(__DIR__) . '/assets/css/tokens.css';
    $tchp_tokens_ver  = file_exists($tchp_tokens_path) ? filemtime($tchp_tokens_path) : '1.0.0';
    $tchp_fonts_ver   = file_exists(dirname(__DIR__) . '/assets/css/fonts.css') ? filemtime(dirname(__DIR__) . '/assets/css/fonts.css') : '1.0.0';
    $tchp_build_ver   = file_exists(dirname(__DIR__) . '/assets/css/build.css') ? filemtime(dirname(__DIR__) . '/assets/css/build.css') : '1.0.0';
    $tchp_base_ver    = file_exists(dirname(__DIR__) . '/assets/css/base.css') ? filemtime(dirname(__DIR__) . '/assets/css/base.css') : '1.0.0';
    $tchp_snyusya_ver = file_exists(dirname(__DIR__) . '/assets/css/snyusya.css') ? filemtime(dirname(__DIR__) . '/assets/css/snyusya.css') : '1.0.0';
    $tchp_ui_ver      = file_exists(dirname(__DIR__) . '/assets/js/ui-helpers.js') ? filemtime(dirname(__DIR__) . '/assets/js/ui-helpers.js') : '1.0.0';
  ?>
  <link rel="icon" type="image/svg+xml" href="<?= $assets_base ?>/assets/img/favicon.svg">
  <link rel="preload" href="<?= $assets_base ?>/assets/fonts/zYXzKVElMYYaJe8bpLHnCwDKr932-G7dytD-Dmu1syxaKYbABA.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= $assets_base ?>/assets/css/tokens.css?v=<?= $tchp_tokens_ver ?>">
  <link rel="stylesheet" href="<?= $assets_base ?>/assets/css/fonts.css?v=<?= $tchp_fonts_ver ?>">
  <link rel="stylesheet" href="<?= $assets_base ?>/assets/css/build.css?v=<?= $tchp_build_ver ?>">
  <link rel="stylesheet" href="<?= $assets_base ?>/assets/css/base.css?v=<?= $tchp_base_ver ?>">
  <link rel="stylesheet" href="<?= $assets_base ?>/assets/css/snyusya.css?v=<?= $tchp_snyusya_ver ?>">
  <?php if (!empty($extra_head)) echo $extra_head; ?>
  <?php if (function_exists('wp_head')) wp_head(); ?>
  <script>
    window.TCHP_MATERIALS = <?= json_encode(function_exists('tchp_get_materials_registry') ? (tchp_get_materials_registry()['solders'] ?? []) : [], JSON_UNESCAPED_UNICODE) ?>;
    window.TCHP_BASE = <?= json_encode(function_exists('home_url') ? home_url('/') : '/', JSON_UNESCAPED_SLASHES) ?>;
    window.TCHP_EXPRESS_MATRIX = <?= json_encode(function_exists('tchp_get_express_workbench_matrix') ? tchp_get_express_workbench_matrix() : [], JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="<?= $assets_base ?>/assets/js/ui-helpers.js?v=<?= $tchp_ui_ver ?>" defer></script>
</head>
<body class="snyusya-theme font-sans min-h-screen flex flex-col justify-between text-base leading-relaxed">
  <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:top-3 focus:left-3 focus:bg-accent focus:text-ink focus:px-4 focus:py-2 focus:rounded focus:font-mono focus:text-xs focus:shadow-md focus:outline-none">
    Перейти к основному содержимому
  </a>
  <div class="snyusya-shell flex-grow flex flex-col">
    <header class="site-header">
      <div class="brand-wrap">
        <a class="logo" href="<?= $tchp_head_escape($site_root) ?>">
          ТОЧКА<span class="sr-only"> </span><span class="logo-squircle" aria-hidden="true"><span class="logo-dot"></span></span><span class="sr-only"> </span>ПЛАВЛЕНИЯ
        </a>
        <span class="brand-sub">// БЛОГ ВЕДЁТ СНЮСЯ</span>
      </div>
      <?php include __DIR__ . '/header-nav.php'; ?>
      <div class="site-header-actions">
        <button id="search-modal-trigger" type="button" class="inline-flex w-10 h-10 min-w-[40px] min-h-[40px] bg-paper text-ink font-mono text-xs rounded transition-all cursor-pointer items-center justify-center shrink-0" style="border:1.5px solid var(--snyusya-border,#111111); box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);" title="Поиск по базе знаний (Ctrl+K)" aria-label="Поиск по базе знаний">
          <?= tp_icon('search', 'w-4 h-4') ?>
        </button>
        <button id="header-drawer-trigger" type="button" onclick="if(window.openLabDrawer)window.openLabDrawer();" class="inline-flex w-10 h-10 min-w-[40px] min-h-[40px] bg-paper text-ink font-mono text-xs rounded transition-all cursor-pointer group items-center justify-center shrink-0" style="border:1.5px solid var(--snyusya-border,#111111); box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);" title="Выдвижной микро-верстак (Сплавы, токи, флюсы)" aria-label="Открыть выдвижной верстак" aria-haspopup="dialog" aria-expanded="false" aria-controls="lab-drawer-backdrop">
          <?= tp_icon('sliders', 'w-4 h-4') ?>
        </button>
        <button id="theme-toggle" type="button" class="inline-flex bg-paper text-ink font-mono text-xs rounded h-10 px-2.5 sm:px-3 items-center gap-1.5 transition-all cursor-pointer shrink-0" style="min-height:40px; border:1.5px solid var(--snyusya-border,#111111); box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);" title="Сменить тему (Светлая / Тёмная)" aria-label="Тема: переключить светлую и тёмную">
          <?= tp_icon('moon', 'w-4 h-4 dark:hidden') ?>
          <?= tp_icon('sun', 'w-4 h-4 hidden dark:inline') ?>
          <span class="text-xs text-ink-muted dark:text-ink font-mono">Тема</span>
        </button>
        <?php if ($current_page === 'interactive'): ?>
          <a class="hidden sm:flex btn btn-secondary" href="<?= $tchp_head_escape(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/')) ?>" aria-label="Открыть каталог статей журнала">
            <span>База знаний</span>
            <?= tp_icon('book-open', 'w-4 h-4') ?>
          </a>
        <?php else: ?>
          <a class="hidden sm:flex btn btn-primary" href="<?= $tchp_head_escape($site_root) ?>interactive.php" aria-label="Открыть интерактивный верстак инженера">
            <span>Верстак</span>
            <?= tp_icon('wrench', 'w-4 h-4') ?>
          </a>
        <?php endif; ?>
      </div>
    </header>
