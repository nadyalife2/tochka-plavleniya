<?php
/**
 * 404.php — Страница ошибки 404
 * Точка Плавления
 */

// Fail-safe: If WordPress mistakenly sends root requests to 404, load home page
if ((function_exists('is_front_page') && is_front_page()) || (isset($_SERVER['REQUEST_URI']) && trim($_SERVER['REQUEST_URI'], '/') === '')) {
    require __DIR__ . '/index.php';
    exit;
}

require_once __DIR__ . '/includes/functions.php';

$page_title   = '404 — Плата не найдена | Точка Плавления';
$page_desc    = 'Запрошенная страница не существует или была перемещена.';
$current_page = '404';
$site_root    = function_exists('home_url') ? home_url('/') : '/';

require_once __DIR__ . '/includes/header.php';
?>

<main class="w-full flex-grow py-6 sm:py-10 flex flex-col justify-center" id="main-content">
  <section class="zine-card max-w-[760px] mx-auto w-full">
    <div class="zine-card__bar">
      <span>[ЧЕРТЁЖ // FIG. 404]</span>
      <span><span class="portal-dot" aria-hidden="true"></span>ОШИБКА 404 // ОБРЫВ ЦЕПИ</span>
    </div>
    <div class="zine-card__body space-y-5 text-center">
      <div class="rounded bg-paper-subtle p-4 mx-auto" style="max-width: 420px; border: 1.5px solid var(--snyusya-border, #111111);">
        <svg viewBox="0 0 320 200" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="mx-auto text-danger" style="max-width: 250px; width: 100%; height: auto; display: block; margin: 0 auto;" aria-label="Схема повреждённой печатной платы">
          <rect x="30" y="20" width="260" height="160" rx="8" fill="var(--color-card, #ffffff)" stroke="currentColor" stroke-dasharray="6 4"/>
          <rect x="110" y="60" width="100" height="80" rx="4" fill="currentColor" fill-opacity="0.1" stroke="currentColor" stroke-width="2"/>
          <text x="125" y="105" font-family="var(--font-mono, monospace)" font-size="13" fill="currentColor" stroke="none" font-weight="700">404 // OPEN</text>
          <path d="M140 50 Q130 30 145 15 T135 0" stroke="var(--color-ink-muted, #706d64)" opacity="0.6" stroke-width="1.4"/>
          <path d="M180 50 Q190 30 175 15 T185 0" stroke="var(--color-ink-muted, #706d64)" opacity="0.6" stroke-width="1.4"/>
          <polyline points="50,100 80,100 95,85 110,85" stroke="currentColor"/>
          <circle cx="80" cy="100" r="3" fill="currentColor"/>
          <circle cx="245" cy="65" r="8" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.5"/>
          <path d="M245 60v6m0 3v1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
        </svg>
        <div class="pt-3 text-xs font-mono text-ink-muted border-t border-paper-border mt-3">
          РЕВИЗИЯ СХЕМЫ: ТП-404-ERR // СМАЧИВАНИЕ НЕ ДОСТИГНУТО
        </div>
      </div>

      <div class="space-y-2">
        <h1 class="article-title mx-auto">Плата не найдена</h1>
        <p class="hero-lead mx-auto">
          Запрошенный регламент не существует, был перемещён в архив или повреждён при термическом демонтаже. Воспользуйтесь навигацией верстака.
        </p>
      </div>

      <div class="flex flex-wrap items-center justify-center gap-3 pt-1">
        <a href="<?= esc_url($site_root) ?>" class="btn btn-primary">
          <span>Вернуться на главную →</span>
        </a>
        <button type="button" onclick="window.openSearchModal &amp;&amp; window.openSearchModal()" class="btn btn-secondary">
          <?= tp_icon('search', 'w-4 h-4') ?>
          <span>Поиск по базе знаний</span>
          <kbd class="hidden lg:inline-block px-1.5 py-0.5 text-xs bg-paper border border-paper-border rounded">Ctrl+K</kbd>
        </button>
      </div>

      <div class="text-xs font-mono text-ink-muted flex items-center justify-center gap-2 flex-wrap">
        <span>Или перейти:</span>
        <a href="<?= esc_url($site_root) ?>interactive.php" class="text-ink underline">Интерактивный верстак</a>
        <span class="text-ink-faint">·</span>
        <a href="<?= esc_url($site_root) ?>interactive.php#defect" class="text-ink underline">База дефектов</a>
      </div>
    </div>
  </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
