<?php
/**
 * mobile-bar.php — Нижняя закреплённая панель быстрого доступа (Mobile Quick Bar)
 * 4 цели >= 44px: Главная / Поиск / Верстак / Статьи + янтарный маркер активного раздела.
 */
$site_root = function_exists('home_url') ? home_url('/') : '/';
$current_page = $current_page ?? '';
$articles_url = function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/');
$is_home = ($current_page === 'index');
$is_calc = ($current_page === 'interactive');
$is_art  = in_array($current_page, ['articles', 'article', 'category', 'tag', 'archive'], true);
?>
<nav class="mobile-quick-bar select-none" aria-label="Быстрая мобильная навигация" style="background: var(--snyusya-paper, #ffffff); border-top: 1.5px solid var(--snyusya-border, #111111);">

  <a href="<?= esc_url($site_root) ?>" class="mobile-tab-item<?= $is_home ? ' is-active' : '' ?>" <?= $is_home ? 'aria-current="page"' : '' ?>>
    <span class="mobile-tab-icon"><?= tp_icon('home', 'w-5 h-5') ?></span>
    <span class="mobile-tab-label">Главная</span>
  </a>

  <button id="mobile-search-trigger" type="button" class="open-search-trigger mobile-tab-item cursor-pointer" aria-label="Открыть поиск">
    <span class="mobile-tab-icon"><?= tp_icon('search', 'w-5 h-5') ?></span>
    <span class="mobile-tab-label">Поиск</span>
  </button>

  <a href="<?= esc_url($site_root) ?>interactive.php" class="mobile-tab-item<?= $is_calc ? ' is-active' : '' ?>" <?= $is_calc ? 'aria-current="page"' : '' ?>>
    <span class="mobile-tab-icon"><?= tp_icon('sliders', 'w-5 h-5') ?></span>
    <span class="mobile-tab-label">Верстак</span>
  </a>

  <a href="<?= esc_url($articles_url) ?>" class="mobile-tab-item<?= $is_art ? ' is-active' : '' ?>" <?= $is_art ? 'aria-current="page"' : '' ?>>
    <span class="mobile-tab-icon"><?= tp_icon('book-open', 'w-5 h-5') ?></span>
    <span class="mobile-tab-label">Статьи</span>
  </a>

</nav>

<script>
  (function() {
    document.addEventListener('click', function(e) {
      if (e.target.closest('#mobile-theme-toggle')) {
        e.preventDefault();
        const isDark = document.documentElement.classList.toggle('dark');
        localStorage.setItem('tp_theme', isDark ? 'dark' : 'light');
      }
    });
  })();
</script>
