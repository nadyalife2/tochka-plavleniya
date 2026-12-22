<!-- Cookie Consent Banner (Snyusya Style / 152-ФЗ Zero-PII) -->
<?php
$cb_site_root = isset($site_root) ? (string) $site_root : (function_exists('home_url') ? home_url('/') : '/');
$cb_privacy_url = function_exists('home_url') ? home_url('/privacy/') : ($cb_site_root . 'privacy.php');
?>
<div id="cookie-consent-banner" class="cookie-banner-container transform transition-all duration-300 translate-y-0 opacity-100 hidden">
  <div class="p-3 sm:p-4 relative" style="background: var(--snyusya-paper, #ffffff); border: 1.5px solid var(--snyusya-border, #111111); border-radius: 10px; box-shadow: 0 3px 0 var(--snyusya-shadow-color, #111111);">
    
    <!-- Mobile Compact Layout (2-row: Header row + Actions row) -->
    <div class="cookie-banner-mobile text-xs font-mono">
      <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-paper-border">
        <div class="flex items-center gap-1.5 min-w-0">
          <span class="portal-dot shrink-0" aria-hidden="true"></span>
          <span class="font-bold text-ink text-[11px] uppercase tracking-wider">Cookies и аналитика (152-ФЗ)</span>
        </div>
        <button id="cookie-close-btn" type="button" class="text-ink hover:text-ink flex items-center justify-center p-1 rounded bg-paper cursor-pointer shrink-0" style="min-width:44px; min-height:44px; border:1.5px solid var(--snyusya-border,#111111);" aria-label="Закрыть без согласия">
          <?= tp_icon('x', 'w-4 h-4') ?>
        </button>
      </div>
      <div class="flex items-center justify-between gap-2 pt-1 text-[11px] font-mono">
        <a class="text-ink-muted hover:text-ink underline text-[11px] py-2" href="<?php echo htmlspecialchars($cb_privacy_url, ENT_QUOTES, 'UTF-8'); ?>">Политика 152-ФЗ →</a>
        <button id="cookie-accept-btn" type="button" class="btn snyusya-btn btn-primary text-xs font-mono font-bold cursor-pointer flex items-center justify-center shrink-0" style="min-height:44px; min-width:96px; padding:8px 16px; background:var(--snyusya-amber,#ffc700); color:#0c0c0c; border:1.5px solid var(--snyusya-border,#111111); border-radius:6px; box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);">
          Принять
        </button>
      </div>
    </div>

    <!-- Tablet / Desktop Editorial Card Layout -->
    <div class="cookie-banner-desktop space-y-2.5">
      <div class="flex items-start justify-between gap-2">
        <div class="flex items-center gap-1.5">
          <span class="portal-dot" aria-hidden="true"></span>
          <span class="font-mono text-xs font-bold uppercase text-ink tracking-wider">Файлы Cookie и аналитика</span>
        </div>
        <button id="cookie-close-btn-desk" type="button" class="text-ink hover:text-ink font-mono flex items-center justify-center p-1 rounded bg-paper cursor-pointer shrink-0" style="min-width:40px; min-height:40px; border:1.5px solid var(--snyusya-border,#111111);" aria-label="Закрыть без согласия">
          <?= tp_icon('x', 'w-4 h-4') ?>
        </button>
      </div>

      <p class="text-[12px] text-ink-muted leading-relaxed font-sans">
        Мы используем cookies для темы оформления и анонимной аналитики Яндекса. Персональные данные не собираются (152-ФЗ Zero-PII).
      </p>

      <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-paper-border text-[11px] font-mono">
        <a class="text-ink-muted hover:text-ink underline flex items-center" style="min-height:38px;" href="<?php echo htmlspecialchars($cb_privacy_url, ENT_QUOTES, 'UTF-8'); ?>">Политика 152-ФЗ →</a>
        <button id="cookie-accept-btn-desk" type="button" class="btn snyusya-btn btn-primary text-xs font-mono font-bold cursor-pointer flex items-center justify-center" style="min-height:40px; padding:8px 16px; background:var(--snyusya-amber,#ffc700); color:#0c0c0c; border:1.5px solid var(--snyusya-border,#111111); border-radius:6px; box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);">
          Принять
        </button>
      </div>
    </div>

  </div>
</div>

<script>
  (function() {
    try {
      const consent = localStorage.getItem('tp_cookie_consent');
      const dismissed = sessionStorage.getItem('tp_cookie_dismissed');
      const banner = document.getElementById('cookie-consent-banner');
      if (!consent && !dismissed && banner) {
        banner.classList.remove('hidden');
      }

      function hideBanner() {
        if (banner) {
          banner.classList.add('opacity-0', 'translate-y-4');
          setTimeout(() => banner.classList.add('hidden'), 300);
        }
      }

      function acceptCookie() {
        try { localStorage.setItem('tp_cookie_consent', 'accepted'); } catch(e){}
        hideBanner();
      }

      function dismissCookie() {
        try { sessionStorage.setItem('tp_cookie_dismissed', '1'); } catch(e){}
        hideBanner();
      }

      const acceptBtn = document.getElementById('cookie-accept-btn');
      const closeBtn = document.getElementById('cookie-close-btn');
      const acceptBtnDesk = document.getElementById('cookie-accept-btn-desk');
      const closeBtnDesk = document.getElementById('cookie-close-btn-desk');
      if (acceptBtn) acceptBtn.addEventListener('click', acceptCookie);
      if (closeBtn) closeBtn.addEventListener('click', dismissCookie);
      if (acceptBtnDesk) acceptBtnDesk.addEventListener('click', acceptCookie);
      if (closeBtnDesk) closeBtnDesk.addEventListener('click', dismissCookie);
    } catch (e) {
      console.error(e);
    }
  })();
</script>
