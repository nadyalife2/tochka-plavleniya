<?php
/**
 * footer.php — Единый полный подвал ТОЧКА ПЛАВЛЕНИЯ (Editorial Lab)
 * Подключает редакционный подвал, мобильную плашку, поиск Ctrl+K, переключатель темы и закрывает </body></html>
 */

// 1. Editorial Minimal Footer (включает cookie-banner и wp_footer())
require_once __DIR__ . '/footer-editorial.php';

// 2. Mobile Sticky Quick Bar (44px WCAG Touch Targets)
require_once __DIR__ . '/mobile-bar.php';

// 3. Lab Quick Drawer (Teenage Engineering / Emil Kowalski tactile drawer)
require_once __DIR__ . '/lab-drawer.php';

// 4. Global Engineering Search Modal (Ctrl+K)
require_once __DIR__ . '/search-modal.php';
?>

  <!-- Global Theme Toggle Handler (Idempotent) -->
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

  <!-- Floating Accessible "Подняться к меню" Button -->
  <style>
    #scroll-to-menu-btn {
      bottom: 4.5rem;
      border: 1.5px solid var(--snyusya-border, #111111);
      box-shadow: 0 2px 0 var(--snyusya-shadow-color, #111111);
    }
    @media (min-width: 640px) {
      #scroll-to-menu-btn { bottom: 1.5rem; }
    }
  </style>
  <button id="scroll-to-menu-btn" type="button" aria-label="Подняться к главному меню" title="Подняться к главному меню (Home)" class="fixed right-4 sm:right-6 z-40 inline-flex items-center gap-1.5 px-3 py-2 rounded bg-paper dark:bg-card text-ink font-mono text-xs whitespace-nowrap transition-all active:translate-y-0.5 cursor-pointer opacity-0 pointer-events-none group duration-200">
    <svg class="w-4 h-4 text-accent shrink-0 transition-transform group-hover:-translate-y-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>
    <span class="font-bold text-ink whitespace-nowrap">К меню</span>
    <kbd class="hidden sm:inline-block text-[11px] text-ink-muted bg-paper-subtle px-1.5 py-0.2 rounded border border-paper-border select-none">Home</kbd>
  </button>

  <script>
    (function() {
      const scrollBtn = document.getElementById('scroll-to-menu-btn');
      if (!scrollBtn) return;

      function handleScroll() {
        if (window.pageYOffset > 240) {
          scrollBtn.classList.remove('opacity-0', 'pointer-events-none');
          scrollBtn.classList.add('opacity-100');
        } else {
          scrollBtn.classList.add('opacity-0', 'pointer-events-none');
          scrollBtn.classList.remove('opacity-100');
        }
      }

      window.addEventListener('scroll', handleScroll, { passive: true });

      scrollBtn.addEventListener('click', function() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
        const logo = document.querySelector('header .logo');
        if (logo && logo.focus) {
          logo.focus({ preventScroll: true });
        }
      });
    })();
  </script>

</body>
</html>
