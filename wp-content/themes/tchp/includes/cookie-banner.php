<!-- Cookie Consent Banner (Snyusya Style / 152-ФЗ Zero-PII) -->
<?php
$cb_site_root = isset($site_root) ? (string) $site_root : (function_exists('home_url') ? home_url('/') : '/');
$cb_privacy_url = function_exists('home_url') ? home_url('/privacy/') : ($cb_site_root . 'privacy.php');
?>
<div id="cookie-consent-banner" class="cookie-banner-container transform transition-all duration-300 translate-y-0 opacity-100 hidden" role="region" aria-label="Уведомление о файлах cookie">
  <div class="relative" style="padding: 8px 12px; background: var(--snyusya-paper, #ffffff); border: 1.5px solid var(--snyusya-border, #111111); border-radius: 8px; box-shadow: 0 2px 0 var(--snyusya-shadow-color, #111111);">
    
    <!-- Mobile Ultra-Compact Single-Row Layout -->
    <div class="cookie-banner-mobile text-[11px] font-mono">
      <div class="flex items-center gap-1.5 min-w-0">
        <span class="portal-dot shrink-0" aria-hidden="true"></span>
        <span class="font-bold text-ink truncate">Cookies · <a class="text-ink-muted hover:text-ink underline" href="<?php echo htmlspecialchars($cb_privacy_url, ENT_QUOTES, 'UTF-8'); ?>">152-ФЗ</a></span>
      </div>
      <div class="flex items-center gap-1.5 shrink-0">
        <button id="cookie-accept-btn" type="button" class="btn snyusya-btn btn-primary text-xs font-mono font-bold cursor-pointer flex items-center justify-center shrink-0" style="min-height:38px; min-width:56px; padding:4px 12px; background:var(--snyusya-amber,#ffc700); color:#0c0c0c; border:1.5px solid var(--snyusya-border,#111111); border-radius:6px; box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);">
          ОК
        </button>
        <button id="cookie-close-btn" type="button" class="text-ink hover:text-ink flex items-center justify-center rounded bg-paper cursor-pointer shrink-0" style="min-width:38px; min-height:38px; border:1.5px solid var(--snyusya-border,#111111);" aria-label="Закрыть без согласия">
          <?= tp_icon('x', 'w-4 h-4') ?>
        </button>
      </div>
    </div>

    <!-- Tablet / Desktop Compact Single-Row Bar -->
    <div class="cookie-banner-desktop">
      <div class="flex items-center gap-2 min-w-0">
        <span class="portal-dot shrink-0" aria-hidden="true"></span>
        <span class="text-xs text-ink font-sans leading-snug truncate">
          <strong class="font-mono uppercase tracking-wide text-[11px]">Cookies (152-ФЗ Zero-PII):</strong>
          тема оформления и анонимная аналитика, без персональных данных.
          <a class="text-ink hover:text-ink underline font-mono text-[11px] ml-1 whitespace-nowrap" href="<?php echo htmlspecialchars($cb_privacy_url, ENT_QUOTES, 'UTF-8'); ?>">Политика →</a>
        </span>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button id="cookie-accept-btn-desk" type="button" class="btn snyusya-btn btn-primary text-xs font-mono font-bold cursor-pointer flex items-center justify-center whitespace-nowrap" style="min-height:36px; padding:4px 14px; background:var(--snyusya-amber,#ffc700); color:#0c0c0c; border:1.5px solid var(--snyusya-border,#111111); border-radius:6px; box-shadow:0 2px 0 var(--snyusya-shadow-color,#111111);">
          Принять
        </button>
        <button id="cookie-close-btn-desk" type="button" class="text-ink hover:text-ink font-mono flex items-center justify-center rounded bg-paper cursor-pointer shrink-0" style="min-width:36px; min-height:36px; border:1.5px solid var(--snyusya-border,#111111);" aria-label="Закрыть без согласия">
          <?= tp_icon('x', 'w-4 h-4') ?>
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
        document.body.classList.add('cookie-banner-open');
      }

      function hideBanner() {
        document.body.classList.remove('cookie-banner-open');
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
