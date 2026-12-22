/**
 * ui-helpers.js — Общий слой UI-помощников для интерактивов верстака «ТОЧКА ПЛАВЛЕНИЯ»
 *
 * Предоставляет единые методы:
 * - formatTemperature(celsius)
 * - showFieldError(inputElement, message)
 * - clearFieldError(inputElement)
 * - showWorkbenchResult(container, options)
 * - copyToClipboard(text, triggerBtn, successText)
 */

(function(window) {
  'use strict';

  const activeAnimatedImgs = new Set();
  const boundReducedMotionQueries = typeof WeakSet === 'function' ? new WeakSet() : null;

  const TCHP_UI = {
    /**
     * Форматирование температуры в единый стандартный вид
     * @param {number|string} celsius
     * @returns {string}
     */
    formatTemperature(celsius) {
      if (celsius === null || celsius === undefined || celsius === '') return '—';
      const val = typeof celsius === 'number' ? Math.round(celsius) : String(celsius).trim();
      return `${val} °C`;
    },

    /**
     * Показ ошибки валидации поля без браузерного alert()
     * @param {HTMLElement} inputElement
     * @param {string} message
     */
    showFieldError(inputElement, message) {
      if (!inputElement) return;
      inputElement.classList.add('has-error');
      inputElement.setAttribute('aria-invalid', 'true');

      // Ищем или создаем контейнер сообщения об ошибке рядом с полем
      const parent = inputElement.parentElement;
      let errorEl = parent.querySelector('.field-error-msg');
      const errId = inputElement.id ? `${inputElement.id}-error` : `err-${Math.random().toString(36).substr(2, 9)}`;
      if (!errorEl) {
        errorEl = document.createElement('div');
        errorEl.id = errId;
        errorEl.className = 'field-error-msg text-xs font-mono text-red-600 dark:text-red-400 mt-1 flex items-center gap-1';
        parent.appendChild(errorEl);
      }
      errorEl.setAttribute('role', 'alert');
      inputElement.setAttribute('aria-describedby', errorEl.id);
      errorEl.innerHTML = `<span class="inline-block text-xs font-bold mr-1" aria-hidden="true">[!]</span> ${message}`;
      inputElement.focus();
    },

    /**
     * Очистка ошибки поля
     * @param {HTMLElement} inputElement
     */
    clearFieldError(inputElement) {
      if (!inputElement) return;
      inputElement.classList.remove('has-error');
      inputElement.removeAttribute('aria-invalid');
      const parent = inputElement.parentElement;
      const errorEl = parent.querySelector('.field-error-msg');
      if (errorEl) {
        if (inputElement.getAttribute('aria-describedby') === errorEl.id) {
          inputElement.removeAttribute('aria-describedby');
        }
        errorEl.remove();
      }
    },

    /**
     * Рендеринг структурированного результата в карточку верстака
     * @param {HTMLElement} container
     * @param {Object} options
     *   - title: string
     *   - value: string|number
     *   - unit?: string
     *   - badge?: string
     *   - advice?: string
     *   - tip?: string
     *   - warning?: string
     *   - level?: 'success'|'warning'|'danger'|'info'
     */
    showWorkbenchResult(container, options = {}) {
      if (!container) return;
      const {
        title = 'Результат расчета',
        value = '',
        unit = '',
        badge = '',
        advice = '',
        tip = '',
        warning = '',
        level = 'info'
      } = options;

      let badgeHtml = '';
      if (badge) {
        badgeHtml = `<span class="badge badge-neutral">${badge}</span>`;
      }

      let warningHtml = '';
      if (warning) {
        warningHtml = `
          <div class="alert alert-warning mt-3">
            <span class="inline-block font-mono font-bold text-amber-700 dark:text-amber-400 shrink-0 mr-1.5" aria-hidden="true">[ВНИМАНИЕ]</span>
            <div class="text-xs font-mono">${warning}</div>
          </div>
        `;
      }

      let tipHtml = '';
      if (tip) {
        tipHtml = `
          <div class="p-3 bg-paper rounded border border-paper-border text-xs font-mono space-y-1">
            <span class="text-ink-faint uppercase font-semibold">Рекомендация по оснастке:</span>
            <div class="text-ink font-medium">${tip}</div>
          </div>
        `;
      }

      let adviceHtml = '';
      if (advice) {
        adviceHtml = `
          <div class="text-xs font-mono text-ink-muted leading-relaxed pt-2 border-t border-paper-border">
            ${advice}
          </div>
        `;
      }

      container.innerHTML = `
        <div class="card p-5 space-y-4 animate-fade-in">
          <div class="flex items-center justify-between gap-2 pb-2 border-b border-paper-border">
            <span class="text-xs font-mono uppercase font-bold text-ink">${title}</span>
            ${badgeHtml}
          </div>
          <div class="flex items-baseline gap-2">
            <span class="text-3xl sm:text-4xl font-mono font-extrabold text-ink">${value}</span>
            ${unit ? `<span class="text-base font-mono text-ink-muted">${unit}</span>` : ''}
          </div>
          ${tipHtml}
          ${adviceHtml}
          ${warningHtml}
        </div>
      `;
    },

    /**
     * Безопасное копирование текста в буфер с визуальной обратной связью
     * @param {string} text
     * @param {HTMLElement} triggerBtn
     * @param {string} successText
     */
    copyToClipboard(text, triggerBtn, successText = '[✓ В БУФЕРЕ // ТЕХПАСПОРТ]') {
      if (!navigator.clipboard) {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try {
          document.execCommand('copy');
        } catch (err) {
          console.error('Clipboard copy failed', err);
        }
        document.body.removeChild(textarea);
      } else {
        navigator.clipboard.writeText(text).catch(err => {
          console.error('Clipboard writeText failed', err);
        });
      }

      if (triggerBtn) {
        const originalHtml = triggerBtn.innerHTML;
        triggerBtn.innerHTML = `<span class="font-mono text-accent font-bold tracking-tight">${successText}</span>`;
        triggerBtn.disabled = true;
        setTimeout(() => {
          triggerBtn.innerHTML = originalHtml;
          triggerBtn.disabled = false;
        }, 2000);
      }
    },

    /**
     * Инициализация анимированных превью маскота Снюси (.snyusya-hover-gif)
     * с защитой prefers-reduced-motion и идемпотентностью для динамических рендеров.
     * @param {Document|HTMLElement} [root=document]
     */
    initSnyusyaHoverGifs(root = document) {
      const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
      const mq = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
      const isReduced = () => Boolean(mq && mq.matches);

      if (mq && (!boundReducedMotionQueries || !boundReducedMotionQueries.has(mq))) {
        if (boundReducedMotionQueries) boundReducedMotionQueries.add(mq);
        const onMotionChange = (event) => {
          const reduced = event && typeof event.matches === 'boolean' ? event.matches : Boolean(mq.matches);
          if (!reduced) return;
          Array.from(activeAnimatedImgs).forEach((el) => {
            const resetSrc = el._snyusyaStaticSrc || el.dataset.static;
            if (resetSrc && el.getAttribute('src') !== resetSrc) {
              el.src = resetSrc;
            }
            activeAnimatedImgs.delete(el);
          });
        };
        if (typeof mq.addEventListener === 'function') {
          mq.addEventListener('change', onMotionChange);
        } else if (typeof mq.addListener === 'function') {
          mq.addListener(onMotionChange);
        }
      }

      const targets = [];
      if (scope !== document && typeof scope.matches === 'function' && scope.matches('.snyusya-hover-gif')) {
        targets.push(scope);
      }
      scope.querySelectorAll('.snyusya-hover-gif').forEach((el) => {
        if (!targets.includes(el)) targets.push(el);
      });

      targets.forEach((img) => {
        if (img.dataset.snyusyaBound === '1') return;
        const staticSrc = img.dataset.static || img.getAttribute('src');
        const gifSrc = img.dataset.gif;
        if (!staticSrc || !gifSrc) return;

        img.dataset.snyusyaBound = '1';
        img._snyusyaStaticSrc = staticSrc;
        const trigger = img.closest('a.article-card, a, button') || img;

        const showAnimated = () => {
          if (isReduced()) return;
          if (img.getAttribute('src') !== gifSrc) {
            img.src = gifSrc;
          }
          activeAnimatedImgs.add(img);
        };

        const showStatic = () => {
          if (img.getAttribute('src') !== staticSrc) {
            img.src = staticSrc;
          }
          activeAnimatedImgs.delete(img);
        };

        trigger.addEventListener('mouseenter', showAnimated);
        trigger.addEventListener('mouseleave', showStatic);
        trigger.addEventListener('focus', showAnimated);
        trigger.addEventListener('blur', showStatic);

        // На тач-экранах нет hover: одиночный тап по самостоятельному маскоту (не внутри ссылки)
        // запускает анимацию на 4 сек и возвращает статику при повторном тапе.
        if (!img.closest('a, button')) {
          img.style.cursor = 'pointer';
          let touchTimer = null;
          img.addEventListener('click', () => {
            if (isReduced()) return;
            const isPlaying = img.getAttribute('src') === gifSrc;
            if (isPlaying) {
              if (touchTimer) { clearTimeout(touchTimer); touchTimer = null; }
              showStatic();
            } else {
              showAnimated();
              if (touchTimer) clearTimeout(touchTimer);
              touchTimer = setTimeout(() => { showStatic(); touchTimer = null; }, 4000);
            }
          });
        }
      });
    }
  };

  window.TCHP_UI = TCHP_UI;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => TCHP_UI.initSnyusyaHoverGifs(document));
  } else {
    TCHP_UI.initSnyusyaHoverGifs(document);
  }
})(window);
