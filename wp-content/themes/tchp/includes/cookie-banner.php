<!-- Cookie Consent Banner (In-Flow Snyusya Style / 152-ФЗ Zero-PII) -->
<?php
$cb_site_root = isset($site_root) ? (string) $site_root : (function_exists('home_url') ? home_url('/') : '/');
$cb_privacy_url = function_exists('home_url') ? home_url('/cookies/') : ($cb_site_root . 'cookies.php');
?>
<section id="cookie-consent-banner" class="cookie-banner-container" role="region" aria-label="Уведомление о файлах cookie">
  <div class="cookie-banner-inner">
    <div class="cookie-banner-text">
      <span class="portal-dot shrink-0" aria-hidden="true"></span>
      <span>
        <strong>Cookies (152-ФЗ Zero-PII):</strong>
        тема оформления и анонимная аналитика без персональных данных.
        <a class="underline font-mono text-xs whitespace-nowrap ml-1" href="<?php echo htmlspecialchars($cb_privacy_url, ENT_QUOTES, 'UTF-8'); ?>">Политика →</a>
      </span>
    </div>
    <div class="cookie-banner-actions">
      <button id="cookie-accept-btn" type="button" data-cookie="accept" class="cookie-banner-accept">
        Принять
      </button>
      <button id="cookie-close-btn" type="button" data-cookie="close" class="cookie-banner-close" aria-label="Отклонить необязательные cookies">
        <?= tp_icon('x', 'w-4 h-4') ?>
      </button>
    </div>
  </div>
</section>

<script>
  (function() {
    'use strict';
    const KEY = 'tp_cookie_consent';
    const VERSION = 1;
    const TTL_MS = 365 * 24 * 60 * 60 * 1000;
    const banner = document.getElementById('cookie-consent-banner');

    const store = {
      get(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
      set(k, v) { try { window.localStorage.setItem(k, v); return true; } catch (e) { return false; } },
      remove(k) { try { window.localStorage.removeItem(k); } catch (e) {} }
    };

    function getConsent() {
      const raw = store.get(KEY);
      if (!raw) return null;
      if (raw === 'accepted') return { v: VERSION, at: Date.now(), accepted: true };
      try {
        const data = JSON.parse(raw);
        if (!data || data.v !== VERSION) return null;
        if (Date.now() - Number(data.at || 0) > TTL_MS) return null;
        return data;
      } catch (e) {
        store.remove(KEY);
        return null;
      }
    }

    function writeConsent(accepted) {
      store.set(KEY, JSON.stringify({ v: VERSION, at: Date.now(), accepted: Boolean(accepted) }));
    }

    function showBar() {
      document.documentElement.classList.add('show-cookie-bar');
      if (banner) banner.classList.remove('is-hidden');
    }

    function hideBar() {
      document.documentElement.classList.remove('show-cookie-bar');
      if (banner) banner.classList.add('is-hidden');
    }

    window.cookieConsent = {
      status() {
        const c = getConsent();
        return c ? (c.accepted ? 'accepted' : 'rejected') : 'unset';
      },
      accept() {
        writeConsent(true);
        hideBar();
        return 'accepted';
      },
      revoke() {
        writeConsent(false);
        hideBar();
        return 'rejected';
      },
      reopen() {
        store.remove(KEY);
        showBar();
        return 'unset';
      }
    };

    if (getConsent()) {
      hideBar();
    } else {
      showBar();
    }

    if (banner) {
      banner.addEventListener('click', function(e) {
        if (e.target.closest('[data-cookie="accept"]')) {
          window.cookieConsent.accept();
        } else if (e.target.closest('[data-cookie="close"]')) {
          window.cookieConsent.revoke();
        }
      });
    }

    window.addEventListener('storage', function(e) {
      if (e.key !== KEY) return;
      if (getConsent()) hideBar();
      else showBar();
    });
  })();
</script>
