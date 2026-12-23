<?php $site_root = function_exists('home_url') ? home_url('/') : '/'; ?>
<!-- Snyusya Editorial Footer (Unified across all pages) -->
<footer class="site-footer">
  <span>ТОЧКА.ПЛАВЛЕНИЯ · Блог ведёт Снюся · © <?= date('Y') ?></span>
  <nav aria-label="Навигация в подвале">
    <a href="<?= htmlspecialchars(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/'), ENT_QUOTES, 'UTF-8') ?>">Статьи</a>
    <a href="<?= htmlspecialchars($site_root, ENT_QUOTES, 'UTF-8') ?>interactive.php">Верстак</a>
    <a href="<?= htmlspecialchars($site_root, ENT_QUOTES, 'UTF-8') ?>privacy.php">Конфиденциальность</a>
    <a href="<?= htmlspecialchars($site_root, ENT_QUOTES, 'UTF-8') ?>terms.php">Соглашение</a>
    <a href="<?= htmlspecialchars($site_root, ENT_QUOTES, 'UTF-8') ?>cookies.php">Cookies</a>
    <span class="scale-badge">1 клетка = 1 мм</span>
  </nav>
</footer>
</div><!-- /.snyusya-shell -->

<!-- Cookie Consent Banner -->
<?php require_once __DIR__ . '/cookie-banner.php'; ?>

<script>
  (function() {
    const toggle = document.getElementById('theme-toggle');
    if (toggle && !toggle.dataset.themeBound) {
      toggle.dataset.themeBound = '1';
      toggle.addEventListener('click', function() {
        const isDark = document.documentElement.classList.toggle('dark');
        localStorage.setItem('tp_theme', isDark ? 'dark' : 'light');
      });
    }
  })();
</script>

<?php if (function_exists('wp_footer')) wp_footer(); ?>
