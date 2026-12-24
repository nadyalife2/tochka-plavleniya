/**
 * workbench.js — Интерактивная логика P0 инструментов верстака ТЧП
 *
 * Обрабатывает:
 *   1. Термокалькулятор (#temp)
 *   2. Подбор паяльника (#iron)
 *   3. Дерево дефектов (#defect)
 */
document.addEventListener('DOMContentLoaded', () => {
  const rules = window.TCHP_RULES || {};
  const tempRules = rules.temp || {};
  const ironRules = rules.iron || {};
  const defectTree = rules.defect || {};
  const fluxRules = rules.flux || {};

  // ───────────────────────────────────────────────────────────────────────────
  // 1. ТЕРМОКАЛЬКУЛЯТОР (#temp)
  // ───────────────────────────────────────────────────────────────────────────
  const tempSolder = document.getElementById('temp-solder');
  const tempWork = document.getElementById('temp-work');
  const tempRangeDisplay = document.getElementById('temp-range-display');
  const tempTipDisplay = document.getElementById('temp-tip-display');
  const tempAdviceDisplay = document.getElementById('temp-advice-display');
  const tempWarnDisplay = document.getElementById('temp-warn-display');
  const tempWarnBox = document.getElementById('temp-warn-box');
  const tempBarFill = document.getElementById('temp-bar-fill');

  const tempEmptyState = document.getElementById('temp-empty-state');
  const tempResultContent = document.getElementById('temp-result-content');
  const tempCalcBtn = document.getElementById('temp-calc-btn');
  const tempMeterBox = document.getElementById('temp-meter-box');
  const tempStatusBadge = document.getElementById('temp-status-badge');
  const tempArticleBox = document.getElementById('temp-article-box');
  const tempArticleLink = document.getElementById('temp-article-link');
  const tempArticleTitle = document.getElementById('temp-article-title');
  const quickTaskButtons = document.querySelectorAll('.quick-task-btn');
  const heatmapContainer = document.getElementById('temp-heatmap-container');
  const thermalCanvas = document.getElementById('thermal-canvas');
  const heatmapTalDisplay = document.getElementById('heatmap-tal-display');
  const heatmapTipTemp = document.getElementById('heatmap-tip-temp');
  const heatmapJointTemp = document.getElementById('heatmap-joint-temp');
  let thermalSim = null;

  let activeQuickTask = 'wire';

  function setQuickTask(taskKey) {
    activeQuickTask = taskKey;
    quickTaskButtons.forEach(btn => {
      if (btn.dataset.task === taskKey) {
        btn.classList.add('bg-accent', 'text-ink');
        btn.classList.remove('bg-paper', 'text-white');
      } else {
        btn.classList.remove('bg-accent', 'text-ink');
        btn.classList.add('bg-paper');
      }
    });

    if (taskKey === 'wire') {
      if (tempWork) tempWork.value = 'wire_medium';
      if (tempSolder) tempSolder.value = 'pos61';
    } else if (taskKey === 'pcb') {
      if (tempWork) tempWork.value = 'smd_medium';
      if (tempSolder) tempSolder.value = 'pos61';
    } else if (taskKey === 'pipe') {
      if (tempWork) tempWork.value = 'copper_pipe';
      if (tempSolder) tempSolder.value = 'pos61';
    } else if (taskKey === 'unknown') {
      if (tempWork) tempWork.value = '';
      if (tempSolder) tempSolder.value = '';
    }
    try {
      localStorage.setItem('tp_temp_task', taskKey);
      if (tempSolder) localStorage.setItem('tp_temp_solder', tempSolder.value);
      if (tempWork) localStorage.setItem('tp_temp_work', tempWork.value);
    } catch(e) {}
    updateTempCalculator();
  }

  quickTaskButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      setQuickTask(btn.dataset.task);
    });
  });

  // ───────────────────────────────────────────────────────────────────────────
  // ИНТЕРАКТИВНЫЙ СИМУЛЯТОР ТЕПЛОПРОВОДНОСТИ (CANVAS 2D HEATMAP // 60 FPS)
  // ───────────────────────────────────────────────────────────────────────────
  class ThermalSimulator {
    constructor(canvas) {
      this.canvas = canvas;
      this.ctx = canvas.getContext('2d', { alpha: false });
      this.w = canvas.width || 480;
      this.h = canvas.height || 130;
      this.cols = 60;
      this.rows = 20;
      this.cellW = this.w / this.cols;
      this.cellH = this.h / this.rows;

      this.grid = new Float32Array(this.cols * this.rows);
      this.prevGrid = new Float32Array(this.cols * this.rows);

      this.ambientTemp = 24.0;
      this.tipTemp = 280.0;
      this.meltTemp = 183.0;
      this.conductivity = 0.22;
      this.coolingRate = 0.018;

      this.tipX = this.cols / 2;
      this.tipY = this.rows / 2;
      this.isContactActive = false;
      this.isToggleActive = false;
      this.touchTimeSec = 0.0;
      this.contactSec = 0.0;
      this.peakPadTemp = this.ambientTemp;
      this.firstMeltSec = null;
      this.timeAccumulator = 0.0;
      this.lastFrameTime = performance.now();
      this.animId = null;
      this.isRunning = false;
      this.isVisible = true;
      this.shouldRun = false;

      this.verdictEl = document.getElementById('sim-verdict');
      this.progressEl = document.getElementById('sim-progress-fill');
      this.resultNoteEl = document.getElementById('sim-result-note');
      this.padBadgeEl = document.getElementById('heatmap-pad-badge');
      this.tipSlider = document.getElementById('sim-tip-slider');
      this.tipValEl = document.getElementById('sim-tip-val');
      this.loadSelect = document.getElementById('sim-load-select');
      this.tipShapeSelect = document.getElementById('sim-tip-shape');
      this.preheatCheckbox = document.getElementById('sim-preheat');
      this.step1El = document.getElementById('sim-step-1');
      this.step2El = document.getElementById('sim-step-2');
      this.step3El = document.getElementById('sim-step-3');
      this.loadType = 'smd_medium';
      this.tipShape = 'chisel';
      this.preheatEnabled = false;
      this.animTime = 0;
      this.tipLift = 1.0; // 1 = поднято над площадкой, 0 = касается площадки
      this.smokeParticles = [];
      this.heatCanvas = document.createElement('canvas');
      this.heatCanvas.width = this.w;
      this.heatCanvas.height = this.h;
      this.heatCtx = this.heatCanvas.getContext('2d');

      this.palette = this.generateIronbowPalette();
      this.initEvents();
      this.initVisibilityObserver();
      this.reset();
    }

    generateIronbowPalette() {
      const p = new Uint32Array(256);
      for (let i = 0; i < 256; i++) {
        const t = i / 255;
        let r = 0, g = 0, b = 0;
        if (t < 0.25) {
          const f = t / 0.25;
          r = Math.floor(20 + 70 * f);
          g = Math.floor(22 + 20 * f);
          b = Math.floor(35 + 120 * f);
        } else if (t < 0.55) {
          const f = (t - 0.25) / 0.30;
          r = Math.floor(90 + 130 * f);
          g = Math.floor(42 + 60 * f);
          b = Math.floor(155 * (1 - f));
        } else if (t < 0.85) {
          const f = (t - 0.55) / 0.30;
          r = Math.min(255, Math.floor(220 + 35 * f));
          g = Math.floor(102 + 97 * f);
          b = Math.floor(10 * f);
        } else {
          const f = (t - 0.85) / 0.15;
          r = 255;
          g = Math.floor(199 + 56 * f);
          b = Math.floor(150 * f);
        }
        p[i] = (255 << 24) | (b << 16) | (g << 8) | r;
      }
      return p;
    }

    releaseContact(showReport = false) {
      const wasActive = this.isContactActive;
      this.isContactActive = false;
      this.isToggleActive = false;
      const heatBtn = document.getElementById('sim-heat-btn');
      const heatLabel = document.getElementById('sim-heat-label');
      if (heatBtn) {
        heatBtn.setAttribute('aria-pressed', 'false');
        heatBtn.classList.remove('ring-2', 'ring-ink');
      }
      if (heatLabel) {
        heatLabel.textContent = '● Приложить жало';
      }
      if ((showReport || wasActive) && this.contactSec > 0.15) {
        this.showTakeaway();
      }
    }

    showTakeaway() {
      if (!this.resultNoteEl) return;
      const liq = this.liquidusTemp || 190;
      const peak = Math.round(this.peakPadTemp || this.ambientTemp);
      const t = this.contactSec;
      let msg = '';
      if (peak < liq) {
        if (t > 3.0) {
          msg = `Не хватило мощности / ширины жала! За ${t.toFixed(1)} с площадка нагрелась лишь до ${peak} °C (плавление с ${liq} °C), но держать дальше нельзя — отслоится дорожка. Возьмите широкое жало (клин), включите подогрев платы или поднимите уставку на 30–50 °C.`;
        } else if (this.tipTemp < liq + 40) {
          msg = `Холодная пайка: уставка ${Math.round(this.tipTemp)} °C слишком низкая (плавление с ${liq} °C). Поднимите ползунок на 30–50 °C и повторите.`;
        } else {
          msg = `Убрали слишком рано (${t.toFixed(1)} с, площадка успела до ${peak} °C из ${liq} °C) → холодная пайка. Подержите до появления зелёной зоны «РАСПЛАВ» или возьмите жало пошире.`;
        }
        this.resultNoteEl.className = 'p-2.5 rounded border font-mono text-xs text-ink leading-relaxed wash-rose';
      } else if (t > 3.0 || peak >= liq + 115) {
        msg = `Передержали (${t.toFixed(1)} с, пик ${peak} °C)! Риск отслоения дорожки и выгорания флюса. Увеличьте ширину жала (клин вместо иглы), снизьте уставку или добавьте подогрев платы, чтобы уложиться в 1.5–2.5 с.`;
        this.resultNoteEl.className = 'p-2.5 rounded border font-mono text-xs text-ink leading-relaxed wash-rose';
      } else {
        const meltInfo = this.firstMeltSec !== null ? `расплавился за ${this.firstMeltSec.toFixed(1)} с` : `пик ${peak} °C`;
        msg = `Отлично! Время касания ${t.toFixed(1)} с (${meltInfo}) — ровная галтель без риска для текстолита и компонентов.`;
        this.resultNoteEl.className = 'p-2.5 rounded border font-mono text-xs text-ink leading-relaxed wash-sage';
      }
      this.resultNoteEl.textContent = msg;
      this.resultNoteEl.classList.remove('hidden');
    }

    setContactActive(active, isToggle = false) {
      if (active) {
        if (this.resultNoteEl) this.resultNoteEl.classList.add('hidden');
        this.isContactActive = true;
        this.isToggleActive = isToggle;
        const heatBtn = document.getElementById('sim-heat-btn');
        const heatLabel = document.getElementById('sim-heat-label');
        if (heatBtn) {
          heatBtn.setAttribute('aria-pressed', 'true');
          heatBtn.classList.add('ring-2', 'ring-ink');
        }
        if (heatLabel) {
          heatLabel.textContent = '■ Убрать жало';
        }
        this.start();
      } else {
        this.releaseContact(true);
      }
    }

    toggleHeating() {
      if (this.isContactActive) {
        this.releaseContact(true);
      } else {
        this.setContactActive(true, true);
      }
    }

    reset() {
      for (let i = 0; i < this.grid.length; i++) {
        this.grid[i] = this.ambientTemp;
        this.prevGrid[i] = this.ambientTemp;
      }
      this.touchTimeSec = 0;
      this.contactSec = 0;
      this.peakPadTemp = this.ambientTemp;
      this.firstMeltSec = null;
      this.smokeParticles = [];
      this.timeAccumulator = 0;
      this.lastFrameTime = performance.now();
      if (this.resultNoteEl) this.resultNoteEl.classList.add('hidden');
      if (this.verdictEl) {
        this.verdictEl.textContent = 'Нажмите «Приложить жало» — проверим, расплавится ли припой за 3.0 с.';
        this.verdictEl.className = 'p-2 rounded border border-paper-border bg-paper font-mono text-xs font-bold text-ink';
      }
      if (this.progressEl) {
        this.progressEl.style.width = '0%';
        this.progressEl.style.backgroundColor = '#42cad1';
      }
      this.updateStepCues(0);
      this.releaseContact(false);
    }

    updateStepCues(activeStep) {
      const steps = [this.step1El, this.step2El, this.step3El];
      steps.forEach((el, idx) => {
        if (!el) return;
        const n = idx + 1;
        if (n === activeStep) {
          el.className = 'py-1 px-1 rounded border font-bold text-ink wash-sage';
        } else if (n === 3 && activeStep === 4) {
          el.className = 'py-1 px-1 rounded border font-bold text-ink wash-rose';
        } else {
          el.className = 'py-1 px-1 rounded border border-paper-border bg-paper text-ink-muted';
        }
      });
    }

    applyLoad(loadType) {
      // Скорость отвода тепла в текстолит/полигон (устойчиво по фон Нейману k <= 0.25)
      if (loadType === 'smd_small' || loadType === 'wire_thin') {
        this.loadType = 'smd_small';
        this.conductivity = 0.06;
        this.coolingRate = 0.012;
      } else if (loadType === 'smd_large' || loadType === 'copper_pipe' || loadType === 'wire_heavy') {
        this.loadType = 'smd_large';
        this.conductivity = 0.21;
        this.coolingRate = 0.055;
      } else if (loadType && loadType.startsWith('wire')) {
        this.loadType = 'smd_medium';
        this.conductivity = 0.14;
        this.coolingRate = 0.024;
      } else {
        this.loadType = 'smd_medium';
        this.conductivity = 0.12;
        this.coolingRate = 0.022;
      }
    }

    configure(tipTemp, solidusTemp, liquidusTemp, workType) {
      this.tipTemp = Math.round(tipTemp || 280);
      if (typeof liquidusTemp === 'string') {
        workType = liquidusTemp;
        liquidusTemp = solidusTemp;
      }
      this.solidusTemp = solidusTemp || 183;
      this.liquidusTemp = liquidusTemp || 190;
      this.meltTemp = this.liquidusTemp;
      this.applyLoad(workType);
      if (this.tipSlider) {
        this.tipSlider.value = String(Math.max(150, Math.min(420, this.tipTemp)));
      }
      if (this.tipValEl) {
        this.tipValEl.textContent = `${this.tipTemp} °C`;
      }
      if (this.loadSelect) {
        if (workType === 'smd_small' || workType === 'wire_thin') this.loadSelect.value = 'smd_small';
        else if (workType === 'smd_large' || workType === 'wire_heavy') this.loadSelect.value = 'smd_large';
        else this.loadSelect.value = 'smd_medium';
      }
      this.reset();
      this.start();
    }

    initEvents() {
      const getPos = (e) => {
        const rect = this.canvas.getBoundingClientRect();
        const clientX = e.clientX !== undefined ? e.clientX : (e.touches ? e.touches[0].clientX : rect.left + rect.width / 2);
        const clientY = e.clientY !== undefined ? e.clientY : (e.touches ? e.touches[0].clientY : rect.top + rect.height / 2);
        const x = Math.max(0, Math.min(this.w, (clientX - rect.left) * (this.w / rect.width)));
        const y = Math.max(0, Math.min(this.h, (clientY - rect.top) * (this.h / rect.height)));
        return {
          c: Math.floor(x / this.cellW),
          r: Math.floor(y / this.cellH)
        };
      };

      // Pointer Events для объединения мыши, стилуса и тачскрина на холсте
      this.canvas.addEventListener('pointerdown', (e) => {
        try { this.canvas.setPointerCapture(e.pointerId); } catch(err) {}
        const pos = getPos(e);
        this.tipX = pos.c;
        this.tipY = pos.r;
        this.setContactActive(true, false);
      });

      this.canvas.addEventListener('pointermove', (e) => {
        const pos = getPos(e);
        this.tipX = pos.c;
        this.tipY = pos.r;
        // Координаты обновляются без перезапуска цикла, не сбивая delta-time
      });

      this.canvas.addEventListener('pointerup', (e) => {
        try { this.canvas.releasePointerCapture(e.pointerId); } catch(err) {}
        if (!this.isToggleActive) {
          this.releaseContact();
        }
      });

      this.canvas.addEventListener('pointercancel', (e) => {
        try { this.canvas.releasePointerCapture(e.pointerId); } catch(err) {}
        if (!this.isToggleActive) {
          this.releaseContact();
        }
      });

      this.canvas.addEventListener('pointerleave', (e) => {
        if (!this.canvas.hasPointerCapture || !this.canvas.hasPointerCapture(e.pointerId)) {
          if (!this.isToggleActive) {
            this.releaseContact();
          }
        }
      });

      // Аппаратные кнопки доступности (нативный клик обрабатывает мышь, тач и клавиатурные Space/Enter без дублирования)
      const heatBtn = document.getElementById('sim-heat-btn');
      const releaseBtn = document.getElementById('sim-release-btn');
      const resetBtn = document.getElementById('sim-reset-btn');

      if (heatBtn) {
        heatBtn.addEventListener('click', (e) => {
          e.preventDefault();
          this.toggleHeating();
        });
      }

      if (releaseBtn) {
        releaseBtn.addEventListener('click', () => {
          this.releaseContact(true);
        });
      }

      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          this.reset();
          this.render();
          const liq = this.liquidusTemp || 190;
          if (heatmapTalDisplay) heatmapTalDisplay.textContent = 'Касание: 0.0 с (норма до 3.0 с)';
          if (heatmapJointTemp) heatmapJointTemp.textContent = `Площадка: ${Math.round(this.ambientTemp)} °C (плавление от ${liq} °C)`;
        });
      }

      if (this.tipSlider) {
        this.tipSlider.addEventListener('input', () => {
          const val = parseInt(this.tipSlider.value, 10) || 280;
          this.tipTemp = val;
          if (this.tipValEl) this.tipValEl.textContent = `${val} °C`;
          if (heatmapTipTemp) heatmapTipTemp.textContent = `${val} °C`;
        });
      }

      if (this.loadSelect) {
        this.loadSelect.addEventListener('change', () => {
          this.applyLoad(this.loadSelect.value);
          this.reset();
          this.render();
        });
      }

      if (this.tipShapeSelect) {
        this.tipShapeSelect.addEventListener('change', () => {
          this.tipShape = this.tipShapeSelect.value || 'chisel';
          this.reset();
          this.render();
        });
      }

      if (this.preheatCheckbox) {
        this.preheatCheckbox.addEventListener('change', () => {
          this.preheatEnabled = !!this.preheatCheckbox.checked;
          this.ambientTemp = this.preheatEnabled ? 100.0 : 24.0;
          this.reset();
          this.render();
          if (heatmapJointTemp) {
            heatmapJointTemp.textContent = `Площадка: ${Math.round(this.ambientTemp)} °C (плавление от ${this.liquidusTemp || 190} °C)`;
          }
        });
      }

      document.querySelectorAll('.sim-preset-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const load = btn.dataset.load || 'smd_medium';
          const temp = parseInt(btn.dataset.temp, 10) || 290;
          this.tipTemp = temp;
          this.tipShape = load === 'smd_small' ? 'needle' : 'chisel';
          if (this.tipShapeSelect) this.tipShapeSelect.value = this.tipShape;
          if (this.preheatCheckbox) {
            this.preheatEnabled = false;
            this.preheatCheckbox.checked = false;
            this.ambientTemp = 24.0;
          }
          if (this.tipSlider) this.tipSlider.value = String(temp);
          if (this.tipValEl) this.tipValEl.textContent = `${temp} °C`;
          if (heatmapTipTemp) heatmapTipTemp.textContent = `${temp} °C`;
          if (this.loadSelect) this.loadSelect.value = load;
          this.applyLoad(load);
          this.reset();
          this.render();
          this.start();
        });
      });

      // Гарантированный сброс контакта при потере фокуса страницы
      window.addEventListener('blur', () => {
        if (!this.isToggleActive) {
          this.releaseContact();
        }
      });

      // Сворачивание / разворачивание модели
      const toggleBtn = document.getElementById('toggle-sim-btn');
      const simBody = document.getElementById('temp-heatmap-body');
      const toggleStatus = document.getElementById('toggle-sim-status');
      if (toggleBtn && simBody) {
        toggleBtn.addEventListener('click', () => {
          const isHidden = simBody.classList.contains('hidden');
          if (isHidden) {
            simBody.classList.remove('hidden');
            toggleBtn.setAttribute('aria-expanded', 'true');
            if (toggleStatus) toggleStatus.textContent = 'Скрыть ↑';
            this.start();
          } else {
            simBody.classList.add('hidden');
            toggleBtn.setAttribute('aria-expanded', 'false');
            if (toggleStatus) toggleStatus.textContent = 'Открыть ↓';
            this.releaseContact(false);
            this.stop();
          }
        });
      }
    }

    step() {
      const now = performance.now();
      let frameTime = (now - (this.lastFrameTime || now)) / 1000;
      if (frameTime > 0.2) frameTime = 0.2; // Предотвращение лавинообразных скачков при зависании вкладки
      this.lastFrameTime = now;
      this.timeAccumulator += frameTime;

      // Фиксированный шаг моделирования (Fixed DT = 1/60 c) с субстеппингом для стабильности физики
      const FIXED_DT = 1 / 60;
      let substeps = 0;
      while (this.timeAccumulator >= FIXED_DT && substeps < 4) {
        this.substep(FIXED_DT);
        this.timeAccumulator -= FIXED_DT;
        substeps++;
      }

      // Обновление контрольных приборов интерфейса
      const cols = this.cols;
      const rows = this.rows;
      const padX = Math.floor(cols / 2);
      const padY = Math.floor(rows / 2);
      const padTemp = this.grid[padY * cols + padX];

      const liq = this.liquidusTemp || 190;
      const sol = this.solidusTemp || 183;
      this.animTime += Math.min(frameTime, 0.05);
      const targetLift = this.isContactActive ? 0.0 : 1.0;
      this.tipLift += (targetLift - this.tipLift) * 0.22;

      // Частицы пара канифоли / дыма перегрева
      if (this.isContactActive && padTemp >= 120 && Math.random() < (this.contactSec > 3.0 ? 0.48 : 0.16)) {
        const isBurn = this.contactSec > 3.0 || padTemp >= liq + 115;
        this.smokeParticles.push({
          x: this.w / 2 + (Math.random() - 0.5) * 20,
          y: this.h / 2 - 6,
          vx: (Math.random() - 0.5) * 0.45,
          vy: -(isBurn ? 1.35 : 0.75) - Math.random() * 0.5,
          r: isBurn ? 5 + Math.random() * 4 : 3 + Math.random() * 3,
          life: 1.0,
          burn: isBurn
        });
      }
      for (let i = this.smokeParticles.length - 1; i >= 0; i--) {
        const pt = this.smokeParticles[i];
        pt.x += pt.vx + Math.sin(this.animTime * 4 + i) * 0.15;
        pt.y += pt.vy;
        pt.r += pt.burn ? 0.14 : 0.08;
        pt.life -= pt.burn ? 0.018 : 0.024;
        if (pt.life <= 0) this.smokeParticles.splice(i, 1);
      }

      if (heatmapTipTemp) heatmapTipTemp.textContent = `${Math.round(this.tipTemp)} °C`;
      if (heatmapTalDisplay) {
        heatmapTalDisplay.textContent = `Касание: ${this.contactSec.toFixed(1)} с (норма до 3.0 с)`;
      }
      if (heatmapJointTemp) {
        heatmapJointTemp.textContent = `Площадка: ${Math.round(padTemp)} °C (плавление от ${liq} °C)`;
      }
      if (this.padBadgeEl) {
        if (padTemp < sol) this.padBadgeEl.textContent = 'Точка: холодная';
        else if (padTemp < liq) this.padBadgeEl.textContent = 'Точка: начинает плавиться';
        else if (this.contactSec > 3.0 || padTemp >= liq + 115) this.padBadgeEl.textContent = 'Точка: ПЕРЕГРЕВ!';
        else this.padBadgeEl.textContent = 'Точка: РАСПЛАВ (снимай!)';
      }
      if (this.progressEl) {
        const pct = Math.min(100, (this.contactSec / 4.0) * 100);
        this.progressEl.style.width = `${pct.toFixed(1)}%`;
        if (this.contactSec > 3.0 || padTemp >= liq + 115) {
          this.progressEl.style.backgroundColor = '#ed609b';
        } else if (padTemp >= liq) {
          this.progressEl.style.backgroundColor = '#78d624';
        } else {
          this.progressEl.style.backgroundColor = '#42cad1';
        }
      }
      if (this.isContactActive) {
        if (this.contactSec > 3.0 || padTemp >= liq + 115) this.updateStepCues(4);
        else if (padTemp >= liq) this.updateStepCues(3);
        else this.updateStepCues(2);
      } else if (this.contactSec < 0.05) {
        this.updateStepCues(1);
      }
      if (this.verdictEl && this.isContactActive) {
        if (this.contactSec > 3.0 || padTemp >= liq + 115) {
          this.verdictEl.textContent = `ПЕРЕГРЕВ (${this.contactSec.toFixed(1)} с, ${Math.round(padTemp)} °C) — УБИРАЙТЕ ЖАЛО! Риск отслоить дорожку.`;
          this.verdictEl.className = 'p-2 rounded border font-mono text-xs font-bold text-ink wash-rose';
        } else if (padTemp >= liq) {
          this.verdictEl.textContent = `РАСПЛАВИЛСЯ (${Math.round(padTemp)} °C за ${this.contactSec.toFixed(1)} с) — отлично, можно убирать жало!`;
          this.verdictEl.className = 'p-2 rounded border font-mono text-xs font-bold text-ink wash-sage';
        } else {
          this.verdictEl.textContent = `ГРЕЕМ… пока твёрдый (${Math.round(padTemp)} °C из ${liq} °C)`;
          this.verdictEl.className = 'p-2 rounded border border-paper-border bg-paper font-mono text-xs font-bold text-ink';
        }
      }
    }

    substep(dt) {
      const cols = this.cols;
      const rows = this.rows;
      const prev = this.prevGrid;
      const curr = this.grid;
      const k = this.conductivity;
      const loss = this.coolingRate;
      const ambient = this.ambientTemp;
      // Масштаб тепловой инерции (0.04) сохраняет реалистичные равновесные T и даёт живой прогрев ~0.9–2.5 с
      const dtScale = dt * 60 * 0.04;

      prev.set(curr);

      const tx = Math.max(1, Math.min(cols - 2, Math.floor(this.tipX)));
      const ty = Math.max(1, Math.min(rows - 2, Math.floor(this.tipY)));

      // Теплопередача зависит от реальной площади контакта выбранной формы жала
      if (this.isContactActive) {
        const tipFactor = this.tipShape === 'needle' ? 0.55 : (this.tipShape === 'knife' ? 1.75 : 1.0);
        const contactCoeff = Math.min(0.95, 0.55 * tipFactor) * dtScale;
        const contactCoeffEdge = Math.min(0.75, 0.30 * tipFactor) * dtScale;
        prev[ty * cols + tx] += (this.tipTemp - prev[ty * cols + tx]) * contactCoeff;
        if (tx > 0) prev[ty * cols + (tx - 1)] += (this.tipTemp * 0.95 - prev[ty * cols + (tx - 1)]) * contactCoeffEdge;
        if (tx < cols - 1) prev[ty * cols + (tx + 1)] += (this.tipTemp * 0.95 - prev[ty * cols + (tx + 1)]) * contactCoeffEdge;
        if (ty > 0) prev[(ty - 1) * cols + tx] += (this.tipTemp * 0.95 - prev[(ty - 1) * cols + tx]) * contactCoeffEdge;
        if (ty < rows - 1) prev[(ty + 1) * cols + tx] += (this.tipTemp * 0.95 - prev[(ty + 1) * cols + tx]) * contactCoeffEdge;
      }

      // 2D-уравнение теплопроводности (разностная схема Лапласа, строго откалиброванная под dt)
      for (let r = 1; r < rows - 1; r++) {
        const rowOffset = r * cols;
        for (let c = 1; c < cols - 1; c++) {
          const idx = rowOffset + c;
          const left = prev[idx - 1];
          const right = prev[idx + 1];
          const up = prev[idx - cols];
          const down = prev[idx + cols];
          const center = prev[idx];

          const laplacian = left + right + up + down - 4 * center;
          let newT = center + (k * laplacian - loss * (center - ambient)) * dtScale;
          curr[idx] = Math.max(ambient, Math.min(this.tipTemp + 20, newT));
        }
      }

      // Граничные условия: естественный теплоотвод в текстолит и окружающую среду по периметру
      const edgeLoss = 0.08 * dtScale;
      for (let c = 0; c < cols; c++) {
        curr[c] += (ambient - curr[c]) * edgeLoss;
        curr[(rows - 1) * cols + c] += (ambient - curr[(rows - 1) * cols + c]) * edgeLoss;
      }
      for (let r = 0; r < rows; r++) {
        curr[r * cols] += (ambient - curr[r * cols]) * edgeLoss;
        curr[r * cols + (cols - 1)] += (ambient - curr[r * cols + (cols - 1)]) * edgeLoss;
      }

      // Время контакта и пиковая температура контрольной площадки
      const padX = Math.floor(cols / 2);
      const padY = Math.floor(rows / 2);
      const padTemp = curr[padY * cols + padX];
      if (this.isContactActive) {
        this.contactSec += dt;
        if (padTemp > this.peakPadTemp) this.peakPadTemp = padTemp;
        if (this.firstMeltSec === null && padTemp >= (this.liquidusTemp || 190)) {
          this.firstMeltSec = this.contactSec;
        }
      }
      if (padTemp >= (this.liquidusTemp || 183)) {
        this.touchTimeSec += dt;
      }
    }

    render() {
      const ctx = this.ctx;
      const cx = this.w / 2;
      const cy = this.h / 2 + 12;
      const padX = Math.floor(this.cols / 2);
      const padY = Math.floor(this.rows / 2);
      const padTemp = this.grid[padY * this.cols + padX];
      const liq = this.liquidusTemp || 190;
      const sol = this.solidusTemp || 183;
      const isOverheat = this.contactSec > 3.0 || padTemp >= liq + 115;
      const isMolten = padTemp >= liq && !isOverheat;
      const isSoftening = padTemp >= sol && padTemp < liq;

      // 1. Текстолит FR-4 (матовая зелёная паяльная маска)
      ctx.fillStyle = '#153424';
      ctx.fillRect(0, 0, this.w, this.h);

      // Лёгкая инженерная сетка платы
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.06)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      for (let x = 0; x < this.w; x += 24) {
        ctx.moveTo(x, 0); ctx.lineTo(x, this.h);
      }
      for (let y = 0; y < this.h; y += 24) {
        ctx.moveTo(0, y); ctx.lineTo(this.w, y);
      }
      ctx.stroke();

      // 2. Медная дорожка / GND-полигон (визуально меняется от выбора типа платы!)
      if (this.loadType === 'smd_large') {
        // Широкий GND-полигон, реально уводящий тепло в стороны
        ctx.fillStyle = '#6f4c23';
        ctx.fillRect(16, cy - 38, this.w - 32, 76);
        ctx.strokeStyle = '#9f7036';
        ctx.lineWidth = 1.5;
        ctx.strokeRect(16, cy - 38, this.w - 32, 76);
        ctx.save();
        ctx.beginPath();
        ctx.rect(16, cy - 38, this.w - 32, 76);
        ctx.clip();
        ctx.strokeStyle = 'rgba(255, 210, 140, 0.14)';
        ctx.lineWidth = 2;
        for (let x = -60; x < this.w + 60; x += 14) {
          ctx.beginPath();
          ctx.moveTo(x, cy - 42);
          ctx.lineTo(x + 48, cy + 42);
          ctx.stroke();
        }
        ctx.restore();
      } else if (this.loadType === 'smd_small') {
        ctx.fillStyle = '#b47c3c';
        ctx.fillRect(40, cy - 3, this.w - 80, 6);
      } else {
        ctx.fillStyle = '#b47c3c';
        ctx.fillRect(24, cy - 7, this.w - 48, 14);
      }

      // 3. Тепловизионный слой поверх меди (показывает, как тепло утекает в GND-полигон)
      const imgData = this.heatCtx.createImageData(this.w, this.h);
      const buf = new Uint32Array(imgData.data.buffer);
      const cols = this.cols;
      const cellW = this.cellW;
      const cellH = this.cellH;
      const maxT = Math.max(350, this.tipTemp + 30);
      const rangeT = maxT - this.ambientTemp;

      for (let y = 0; y < this.h; y++) {
        const r = Math.min(this.rows - 1, Math.floor(y / cellH));
        const rowOffset = r * cols;
        const pyOffset = y * this.w;
        for (let x = 0; x < this.w; x++) {
          const c = Math.min(this.cols - 1, Math.floor(x / cellW));
          const tVal = this.grid[rowOffset + c];
          const norm = Math.max(0, Math.min(1, (tVal - this.ambientTemp) / rangeT));
          const palIdx = Math.floor(norm * 255);
          buf[pyOffset + x] = this.palette[palIdx];
        }
      }
      this.heatCtx.putImageData(imgData, 0, 0);
      ctx.save();
      ctx.globalAlpha = 0.56;
      ctx.drawImage(this.heatCanvas, 0, 0);
      ctx.restore();

      this.drawOverlays(cx, cy, padTemp, isSoftening, isMolten, isOverheat);
    }

    drawOverlays(cx, cy, padTemp, isSoftening, isMolten, isOverheat) {
      const ctx = this.ctx;
      const padR = this.loadType === 'smd_small' ? 18 : (this.loadType === 'smd_large' ? 28 : 23);

      // Подгорание текстолита и предупреждение об отслоении дорожки при перегреве
      if (isOverheat) {
        const burnGrad = ctx.createRadialGradient(cx, cy, padR * 0.6, cx, cy, padR + 26);
        burnGrad.addColorStop(0, 'rgba(32, 16, 10, 0.85)');
        burnGrad.addColorStop(1, 'rgba(32, 16, 10, 0)');
        ctx.fillStyle = burnGrad;
        ctx.beginPath();
        ctx.arc(cx, cy, padR + 26, 0, Math.PI * 2);
        ctx.fill();

        // Розово-красная дуга риска отслоения меди
        ctx.strokeStyle = '#ed609b';
        ctx.lineWidth = 3;
        ctx.setLineDash([5, 3]);
        ctx.beginPath();
        ctx.arc(cx, cy, padR + 9, 0.2, Math.PI * 1.45);
        ctx.stroke();
        ctx.setLineDash([]);
      }

      // Медная контактная площадка
      ctx.beginPath();
      ctx.arc(cx, cy, padR, 0, Math.PI * 2);
      ctx.fillStyle = isOverheat ? '#693421' : '#d29349';
      ctx.fill();
      ctx.lineWidth = 2.5;
      ctx.strokeStyle = isOverheat ? '#ed609b' : (isMolten ? '#78d624' : '#f2c779');
      ctx.stroke();

      // Анимированный припой (галтель вокруг вывода): тусклый ком → плавится → зеркальное серебро → обуглен
      const solderR = isMolten
        ? padR - 2.5
        : (isSoftening ? padR - 5 : padR - 7);

      if (isMolten) {
        // Зеркальный расплав (блестит!)
        const shine = ctx.createRadialGradient(cx - 5, cy - 6, 2, cx, cy, solderR);
        shine.addColorStop(0, '#ffffff');
        shine.addColorStop(0.35, '#dce6ef');
        shine.addColorStop(0.85, '#8d9baa');
        shine.addColorStop(1, '#586673');
        ctx.fillStyle = shine;
        ctx.beginPath();
        ctx.arc(cx, cy, solderR, 0, Math.PI * 2);
        ctx.fill();
        // Бегущий живой блик по мениску
        const shimmerA = -2.3 + Math.sin(this.animTime * 4.5) * 0.22;
        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.arc(cx, cy, solderR * 0.62, shimmerA, shimmerA + 0.95);
        ctx.stroke();
      } else if (isSoftening) {
        ctx.fillStyle = '#bcc4cc';
        ctx.beginPath();
        ctx.arc(cx, cy, solderR, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = '#ffc700';
        ctx.lineWidth = 2;
        ctx.stroke();
      } else if (isOverheat) {
        // Перегретая тусклая зернистая окись
        ctx.fillStyle = '#6c6866';
        ctx.beginPath();
        ctx.arc(cx, cy, padR - 4, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = '#ed609b';
        ctx.lineWidth = 1.5;
        ctx.stroke();
      } else {
        // Холодный матовый ком (шероховатая форма)
        ctx.fillStyle = '#8b9299';
        ctx.beginPath();
        for (let i = 0; i <= 14; i++) {
          const ang = (i / 14) * Math.PI * 2;
          const bump = 1 + (i % 2 === 0 ? 0.1 : -0.09);
          const px = cx + Math.cos(ang) * solderR * bump;
          const py = cy + Math.sin(ang) * solderR * bump;
          if (i === 0) ctx.moveTo(px, py);
          else ctx.lineTo(px, py);
        }
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = '#525960';
        ctx.lineWidth = 1.5;
        ctx.stroke();
      }

      // Вывод детали в центре площадки
      ctx.beginPath();
      ctx.arc(cx, cy, 4.5, 0, Math.PI * 2);
      ctx.fillStyle = '#2d3238';
      ctx.fill();
      ctx.beginPath();
      ctx.arc(cx - 1, cy - 1, 2.2, 0, Math.PI * 2);
      ctx.fillStyle = '#cfd6dc';
      ctx.fill();

      // Частицы пара канифоли / дыма перегрева
      for (const pt of this.smokeParticles) {
        ctx.fillStyle = pt.burn
          ? `rgba(40, 28, 32, ${(pt.life * 0.72).toFixed(2)})`
          : `rgba(220, 238, 240, ${(pt.life * 0.45).toFixed(2)})`;
        ctx.beginPath();
        ctx.arc(pt.x, pt.y, pt.r, 0, Math.PI * 2);
        ctx.fill();
      }

      // Анимированное жало паяльника (опускается на площадку при нажатии)
      const liftOffset = this.tipLift * 36;
      const tipX = cx + 6 + liftOffset * 0.7;
      const tipY = cy - 4 - liftOffset * 0.9;
      ctx.save();
      ctx.translate(tipX, tipY);
      ctx.rotate(-0.68);
      // Свечение кончика пропорционально температуре уставки
      const hotRatio = Math.max(0, Math.min(1, (this.tipTemp - 150) / 270));
      const coneColor = this.isContactActive
        ? `rgb(${Math.round(170 + 85 * hotRatio)}, ${Math.round(140 + 40 * hotRatio)}, ${Math.round(90 - 40 * hotRatio)})`
        : '#9ea7b0';
      // Кончик паяльника (реально меняет геометрию: игла 0.5 / клин 2.4 / широкий нож 4.0)
      ctx.fillStyle = coneColor;
      ctx.beginPath();
      if (this.tipShape === 'needle') {
        ctx.moveTo(-2, 0);
        ctx.lineTo(22, -4.5);
        ctx.lineTo(22, 4.5);
      } else if (this.tipShape === 'knife') {
        ctx.moveTo(0, -11);
        ctx.lineTo(2, 11);
        ctx.lineTo(20, 10);
        ctx.lineTo(20, -10);
      } else {
        ctx.moveTo(0, -3);
        ctx.lineTo(0, 3);
        ctx.lineTo(18, 7.5);
        ctx.lineTo(18, -7.5);
      }
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = '#111111';
      ctx.lineWidth = 1.4;
      ctx.stroke();
      // Стальной ствол картриджа
      const barrelX = this.tipShape === 'needle' ? 22 : (this.tipShape === 'knife' ? 20 : 18);
      ctx.fillStyle = '#cfd6de';
      ctx.fillRect(barrelX, -8.5, 92, 17);
      ctx.strokeRect(barrelX, -8.5, 92, 17);
      // Жёлтая термокольцевая риска (Морти-янтарь)
      ctx.fillStyle = '#ffc700';
      ctx.fillRect(barrelX + 18, -8.5, 8, 17);
      ctx.strokeRect(barrelX + 18, -8.5, 8, 17);
      ctx.restore();

      // Контрастная матовая плашка состояния (яркий принт «Рик и Морти», без полутонов)
      let statusText = `ТВЁРДЫЙ · ${Math.round(padTemp)} °C`;
      let statusBg = '#42cad1';
      let statusBorder = '#111111';
      let statusFg = '#0c0c0c';
      if (isOverheat) {
        statusText = `ПЕРЕГРЕВ · ОТСЛОЕНИЕ!`;
        statusBg = '#f26ca4';
        statusBorder = '#111111';
        statusFg = '#0c0c0c';
      } else if (isMolten) {
        statusText = `РАСПЛАВ · БЛЕСТИТ (снимай!)`;
        statusBg = '#78d624';
        statusBorder = '#111111';
        statusFg = '#0c0c0c';
      } else if (isSoftening) {
        statusText = `ПЛАВИТСЯ · ${Math.round(padTemp)} °C`;
        statusBg = '#ffc700';
        statusBorder = '#111111';
        statusFg = '#0c0c0c';
      }
      ctx.font = 'bold 13px "JetBrains Mono", monospace';
      const padW = ctx.measureText(statusText).width + 20;
      ctx.fillStyle = statusBg;
      ctx.fillRect(10, 10, padW, 28);
      ctx.strokeStyle = statusBorder;
      ctx.lineWidth = 1.5;
      ctx.strokeRect(10, 10, padW, 28);
      ctx.fillStyle = statusFg;
      ctx.textBaseline = 'middle';
      ctx.fillText(statusText, 20, 24);

      // Подпись типа меди (+ подогрев) справа внизу (solid badge)
      const baseCopper = this.loadType === 'smd_large'
        ? 'GND-полигон: уводит тепло!'
        : (this.loadType === 'smd_small' ? 'Тонкая SMD-дорожка' : 'Обычная дорожка');
      const copperLabel = this.preheatEnabled ? `${baseCopper} · подогрев 100°` : baseCopper;
      ctx.font = 'bold 12px "JetBrains Mono", monospace';
      const cw = ctx.measureText(copperLabel).width + 16;
      ctx.fillStyle = '#14161a';
      ctx.fillRect(this.w - cw - 10, this.h - 32, cw, 22);
      ctx.strokeStyle = '#3f3f46';
      ctx.lineWidth = 1;
      ctx.strokeRect(this.w - cw - 10, this.h - 32, cw, 22);
      ctx.fillStyle = '#f5f5f7';
      ctx.textBaseline = 'middle';
      ctx.fillText(copperLabel, this.w - cw - 2, this.h - 21);
    }

    initVisibilityObserver() {
      if ('IntersectionObserver' in window) {
        this.observer = new IntersectionObserver((entries) => {
          entries.forEach(entry => {
            this.isVisible = entry.isIntersecting;
            if (this.isVisible && this.shouldRun) {
              this.start();
            } else if (!this.isVisible && this.isRunning) {
              this.stopLoopOnly();
            }
          });
        }, { threshold: 0.05 });
        this.observer.observe(this.canvas);
      }

      document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
          this.releaseContact();
          if (this.isRunning) this.stopLoopOnly();
        } else if (this.isVisible && this.shouldRun) {
          this.lastFrameTime = performance.now();
          this.start();
        }
      });
    }

    start() {
      this.shouldRun = true;
      this.lastFrameTime = performance.now();
      if (!this.isVisible || this.isRunning) return;
      this.isRunning = true;

      const loop = () => {
        this.step();
        this.render();
        if (this.isRunning) {
          this.animId = requestAnimationFrame(loop);
        }
      };

      this.animId = requestAnimationFrame(loop);
    }

    stopLoopOnly() {
      this.isRunning = false;
      if (this.animId) cancelAnimationFrame(this.animId);
      this.animId = null;
    }

    stop() {
      this.shouldRun = false;
      this.stopLoopOnly();
    }
  }

  if (thermalCanvas) {
    thermalSim = new ThermalSimulator(thermalCanvas);
    window.thermalSim = thermalSim;
  }

  function updateTempCalculator() {
    if (!tempSolder || !tempWork || !tempRangeDisplay) return;

    // Сценарий «Не знаю» — не выдавать температуру вслепую
    if (activeQuickTask === 'unknown' && (!tempWork.value || !tempSolder.value)) {
      if (tempEmptyState) tempEmptyState.classList.add('hidden');
      if (tempResultContent) tempResultContent.classList.remove('hidden');
      if (tempMeterBox) tempMeterBox.style.display = 'none';
      if (heatmapContainer) heatmapContainer.style.display = 'none';
      if (thermalSim) thermalSim.stop();

      if (tempStatusBadge) {
        tempStatusBadge.textContent = 'ТРЕБУЕТСЯ ВЫБОР';
        tempStatusBadge.className = 'font-mono text-xs px-2 py-0.5 rounded font-bold uppercase bg-ink/75 text-white';
      }

      tempRangeDisplay.textContent = 'Определите задачу';
      tempRangeDisplay.style.fontSize = '1.35rem';
      if (tempTipDisplay) tempTipDisplay.textContent = 'Зависит от размера детали и металла';

      if (tempAdviceDisplay) {
        tempAdviceDisplay.innerHTML = '<strong>С чего начать выбор:</strong><br>1. <strong>Что соединяем:</strong> провод, детали на плате или сантехнику?<br>2. <strong>Сечение и масса:</strong> для тонких SMD нужна точность, для толстых жил — широкое жало.<br>3. Выберите соответствующий пункт в выпадающем списке слева, чтобы получить расчёт.';
      }

      if (tempWarnDisplay && tempWarnBox) {
        tempWarnDisplay.textContent = 'Не начинайте пайку вслепую на случайной температуре: для тонких дорожек перегрев выше 300 °C грозит отслоением меди, а для толстых проводов слабая температура приведёт к холодной пайке и залипанию жала.';
        tempWarnBox.style.display = 'block';
      }

      if (tempArticleLink && tempArticleTitle) {
        tempArticleLink.href = (window.TCHP_BASE || '/') + 'chto-kupit-dlya-pervoj-payki/';
        tempArticleTitle.textContent = 'С чего начать: базовые правила пайки и безопасность';
      }
      return;
    }

    const sVal = tempSolder.value;
    const wVal = tempWork.value;

    try {
      localStorage.setItem('tp_temp_solder', sVal);
      localStorage.setItem('tp_temp_work', wVal);
      localStorage.setItem('tp_temp_task', activeQuickTask);
    } catch (e) {}
    
    // State: Валидация выбора
    if (!sVal) {
      if (window.TCHP_UI) window.TCHP_UI.showFieldError(tempSolder, 'Укажите марку припоя (например, ПОС-61 или SAC305) для расчёта точки ликвидуса');
      return;
    } else if (window.TCHP_UI) {
      window.TCHP_UI.clearFieldError(tempSolder);
    }

    if (!wVal) {
      if (window.TCHP_UI) window.TCHP_UI.showFieldError(tempWork, 'Укажите тип детали или проводника: теплоёмкость меди определяет нужный запас тепла жала');
      return;
    } else if (window.TCHP_UI) {
      window.TCHP_UI.clearFieldError(tempWork);
    }

    const solderGroup = tempRules[sVal] || {};
    const item = solderGroup[wVal];

    // State: Результат
    if (tempEmptyState) {
      tempEmptyState.classList.add('hidden');
    }
    if (tempResultContent) {
      tempResultContent.classList.remove('hidden');
    }
    if (tempMeterBox) tempMeterBox.style.display = 'block';

    const isPipe = wVal === 'copper_pipe' || activeQuickTask === 'pipe';
    const isNoRec = !item || item.no_recommendation || (item.t_min === 0 && item.t_max === 0) || isPipe;

    if (isNoRec) {
      if (tempStatusBadge) {
        tempStatusBadge.textContent = 'НЕ ДЛЯ ЭТОГО';
        tempStatusBadge.className = 'font-mono text-xs px-2 py-0.5 rounded font-bold uppercase badge-danger';
      }

      tempRangeDisplay.textContent = 'Паяльник не подходит';
      tempRangeDisplay.style.fontSize = '1.35rem';
      tempRangeDisplay.classList.remove('temp-heat-pulse');
      if (tempMeterBox) tempMeterBox.style.display = 'none';
      if (tempBarFill) tempBarFill.style.width = '0%';
      if (heatmapContainer) heatmapContainer.style.display = 'none';
      if (thermalSim) thermalSim.stop();
      if (tempTipDisplay) tempTipDisplay.textContent = 'Требуется газовая горелка';
      
      if (tempAdviceDisplay) {
        tempAdviceDisplay.innerHTML = '<strong>Технологическое ограничение:</strong> Медные трубы и массивные фитинги обладают огромной теплоёмкостью. Пайка выполняется исключительно газовой горелкой с сантехническим мягким припоем и пастой-флюсом (ГОСТ 52948-2008).';
      }
      
      if (tempWarnDisplay && tempWarnBox) {
        tempWarnDisplay.textContent = 'Категорически нельзя паять медные трубы радиомонтажным паяльником — он мгновенно остынет, припой застынет комком. Для медных труб нужна горелка и сантехнические материалы; калькулятор паяльника не применим. Сантехнический кислотный флюс категорически запрещено переносить на платы или радиоэлектронику!';
        tempWarnBox.style.display = 'block';
      }

      if (tempArticleLink && tempArticleTitle) {
        tempArticleLink.href = (window.TCHP_BASE || '/') + 'temperaturnye-profili/';
        tempArticleTitle.textContent = 'Температурные профили и ограничения оборудования';
      }
      return;
    }

    // Режим нормального ориентира
    if (tempStatusBadge) {
      const avg = (item.t_min + item.t_max) / 2;
      if (avg <= 300) {
        tempStatusBadge.textContent = 'СТАРТОВЫЙ ОРИЕНТИР // СТАНДАРТНЫЙ РЕЖИМ';
        tempStatusBadge.className = 'font-mono text-xs px-2 py-0.5 rounded font-bold uppercase bg-paper-subtle border border-paper-border text-ink';
      } else {
        tempStatusBadge.textContent = 'ПОВЫШЕННЫЙ НАГРЕВ // ТРЕБУЕТСЯ ПРЕДНАГРЕВ';
        tempStatusBadge.className = 'font-mono text-xs px-2 py-0.5 rounded font-bold uppercase bg-amber-400 text-ink';
      }
    }

    tempRangeDisplay.style.fontSize = '';
    tempRangeDisplay.innerHTML = `${item.t_min} – ${item.t_max} <span class="text-amber-500 dark:text-amber-400 font-bold ml-1">°C</span>`;

    // Tactile micro-animation: trigger temperature heat pulse
    tempRangeDisplay.classList.remove('temp-heat-pulse');
    void tempRangeDisplay.offsetWidth;
    tempRangeDisplay.classList.add('temp-heat-pulse');

    // Visual temperature meter gauge (чтение динамических токенов)
    if (tempBarFill) {
      const avg = (item.t_min + item.t_max) / 2;
      const pct = Math.min(100, Math.max(10, ((avg - 100) / 300) * 100));
      tempBarFill.style.width = `${pct}%`;

      const accent = getComputedStyle(document.documentElement)
        .getPropertyValue('--color-accent')
        .trim() || '#FF6B2B';

      if (avg < 200) {
        tempBarFill.style.backgroundColor = 'var(--color-success, #1A7F4C)';
      } else if (avg <= 320) {
        tempBarFill.style.backgroundColor = accent;
      } else {
        tempBarFill.style.backgroundColor = 'var(--color-danger, #B3261E)';
      }
    }

    if (tempTipDisplay) {
      tempTipDisplay.textContent = item.tip ? `Форма жала: ${item.tip}` : 'Стандартное жало';
    }

    // Разделение практических рекомендаций по сценарию
    if (tempAdviceDisplay) {
      const jointText = item.t_joint ? `<div class="mb-1.5 text-xs text-accent font-mono font-bold">Ожидаемая T в зоне контакта: ~${item.t_joint}</div>` : '';
      let adviceText = item.advice || 'Контролируйте время контакта — достаточное для смачивания, но без перегрева.';
      
      if (wVal.startsWith('wire')) {
        adviceText = 'Нанесите каплю нейтрального флюса на проводник перед касанием жала. Используйте жало типа «клин» 2.4 мм для надежной теплопередачи.';
      } else if (wVal.startsWith('smd') || wVal === 'pth') {
        adviceText = 'Контролируйте время контакта — не более 2–3 секунд на площадку. При затрудненном плавлении увеличьте площадь жала, а не силу нажима.';
      }
      
      tempAdviceDisplay.innerHTML = `<strong>Уставка станции:</strong> ${item.t_min}–${item.t_max} °C (компенсирует тепловой градиент).<br>${jointText}<strong>Практический шаг:</strong> ${adviceText}`;
    }

    // Разделение предупреждений по сценарию (Провод vs Плата)
    if (tempWarnDisplay && tempWarnBox) {
      if (wVal.startsWith('wire')) {
        tempWarnDisplay.textContent = 'Риск расплавить изоляцию: не удерживайте жало на жиле дольше 2–3 секунд. При пайке многожильного провода прогревайте жилу и контактную клемму одновременно, не пережигая канифоль в чёрный шлак.';
      } else {
        tempWarnDisplay.textContent = 'Активные кислотные флюсы строго запрещены (разрушают текстолит и вызывают замыкания). Нельзя давить жалом на контактную площадку — отрыв дорожки происходит от механического нажима при перегреве!';
      }
      tempWarnBox.style.display = 'block';
    }

    if (tempArticleLink && tempArticleTitle) {
      if (wVal.startsWith('wire')) {
        tempArticleLink.href = (window.TCHP_BASE || '/') + 'luzhenie-provoda/';
        tempArticleTitle.textContent = 'Микроурок: Лужение провода без «деревянного» кончика';
      } else if (wVal === 'gnd' || wVal === 'pth' || wVal === 'smd_heavy') {
        tempArticleLink.href = (window.TCHP_BASE || '/') + 'podbor-zhala-k-polygonu/';
        tempArticleTitle.textContent = 'Микроурок: Подбор жала к массивному полигону (GND)';
      } else {
        tempArticleLink.href = (window.TCHP_BASE || '/') + 'pravilo-treh-sekund/';
        tempArticleTitle.textContent = 'Микроурок: Тепловое окно и правило 2–3 секунд';
      }
    }

    // Reveal and configure thermal simulation
    if (heatmapContainer) heatmapContainer.style.display = 'block';
    if (thermalCanvas) {
      if (!thermalSim) {
        thermalSim = new ThermalSimulator(thermalCanvas);
      }
      // Получаем физические параметры сплава из единого реестра TCHP_MATERIALS
      const mat = (window.TCHP_MATERIALS && window.TCHP_MATERIALS[sVal]) || {};
      const solT = mat.t_melt_min || 183;
      const liqT = mat.t_melt_max || 190;
      const avg = (item.t_min + item.t_max) / 2;
      thermalSim.configure(avg, solT, liqT, wVal);
    }

  }

  // State: До ввода
  if (tempCalcBtn) {
    tempCalcBtn.addEventListener('click', updateTempCalculator);
  }
  if (tempSolder) {
    tempSolder.addEventListener('change', () => {
      if (window.TCHP_UI) window.TCHP_UI.clearFieldError(tempSolder);
      try { localStorage.setItem('tp_temp_solder', tempSolder.value); } catch(e) {}
    });
  }
  if (tempWork) {
    tempWork.addEventListener('change', () => {
      if (window.TCHP_UI) window.TCHP_UI.clearFieldError(tempWork);
      try { localStorage.setItem('tp_temp_work', tempWork.value); } catch(e) {}
    });
  }

  // Handle URL query parameters (?tool=temp&task=wire, ?tool=iron, ?tool=checklist)
  const urlParams = new URLSearchParams(window.location.search);
  const toolParam = urlParams.get('tool');
  const taskParam = urlParams.get('task');

  if (taskParam) {
    setQuickTask(taskParam);
  } else if (toolParam === 'temp') {
    setQuickTask('wire');
  } else {
    let restored = false;
    try {
      const savedTask = localStorage.getItem('tp_temp_task');
      const savedSolder = localStorage.getItem('tp_temp_solder');
      const savedWork = localStorage.getItem('tp_temp_work');
      if (savedTask && savedSolder && savedWork) {
        activeQuickTask = savedTask;
        quickTaskButtons.forEach(btn => {
          if (btn.dataset.task === savedTask) {
            btn.classList.add('bg-accent', 'text-ink');
            btn.classList.remove('bg-paper', 'text-white');
          } else {
            btn.classList.remove('bg-accent', 'text-ink');
            btn.classList.add('bg-paper');
          }
        });
        if (tempSolder) tempSolder.value = savedSolder;
        if (tempWork) tempWork.value = savedWork;
        updateTempCalculator();
        restored = true;
      }
    } catch(e) {}

    if (!restored && quickTaskButtons.length > 0) {
      setQuickTask('wire');
    }
  }

  if (toolParam) {
    const targetElem = document.getElementById(toolParam);
    if (targetElem) {
      setTimeout(() => {
        targetElem.scrollIntoView({ behavior: 'smooth' });
      }, 100);
    }
  }


  // ───────────────────────────────────────────────────────────────────────────
  // 2. ПОДБОР ПАЯЛЬНИКА (#iron)
  // ───────────────────────────────────────────────────────────────────────────
  const ironTask = document.getElementById('iron-task');
  const ironIntensity = document.getElementById('iron-intensity');
  const ironClassDisplay = document.getElementById('iron-class-display');
  const ironControlDisplay = document.getElementById('iron-control-display');
  const ironTipDisplay = document.getElementById('iron-tip-display');
  const ironMustDisplay = document.getElementById('iron-must-display');
  const ironNiceDisplay = document.getElementById('iron-nice-display');
  const ironAvoidDisplay = document.getElementById('iron-avoid-display');
  const ironAvoidBox = document.getElementById('iron-avoid-box');
  const ironNoteDisplay = document.getElementById('iron-note-display');

  function updateIronSelector() {
    if (!ironTask || !ironIntensity || !ironClassDisplay) return;

    const tVal = ironTask.value;
    const iVal = ironIntensity.value;

    try {
      localStorage.setItem('tp_iron_task', tVal);
      localStorage.setItem('tp_iron_intensity', iVal);
    } catch(e) {}

    const taskGroup = ironRules[tVal] || {};
    const item = taskGroup[iVal];

    if (!item) return;

    ironClassDisplay.textContent = item.class || 'Универсальная станция';
    if (ironControlDisplay) ironControlDisplay.textContent = item.control || 'Цифровой термостат';
    if (ironTipDisplay) ironTipDisplay.textContent = item.tip_type || 'T12 / C245 совместимые';

    if (ironNoteDisplay) ironNoteDisplay.textContent = item.note || '';

    const presetsDisplay = document.getElementById('iron-presets-display');
    if (presetsDisplay) {
      const presetsMap = {
        wire: ['[USB-PD] Pinecil V2 (PD ≥65 Вт)', '[USB-PD] TS101 (PD/DC)', '[Паяльник] T12 Mini (~72 Вт)'],
        boards_tht: ['[Паяльник] KSGER T12, БП 220 В (~72 Вт)', '[Паяльник] Hakko FX-888D', '[Фен] Quick 957D (~580 Вт)'],
        smd: ['[Паяльник] KSGER T12, БП 220 В (~72 Вт)', '[Паяльник PRO] AiXun T3A, C245 (~200 Вт)', '[Фен] Quick 957D (~580 Вт)'],
        smd_fine: ['[Паяльник C210] Sugon T26D', '[Паяльник PRO] AiXun T3B', 'JBC CD-2BQF'],
        connectors: ['[Паяльник PRO] AiXun T3A, C245 (~200 Вт)', 'JBC Heavy Duty C245', '[Жало] T12-K / топорик'],
        bga_rework: ['[Фен] Quick 861DW (~1000 Вт)', '[Фен] Atten ST-862D', 'JBC CD-2BQF'],
        pipes: ['Горелка MAPP Gas', 'Мощный паяльник 150–200 Вт']
      };
      const list = presetsMap[tVal] || ['[Паяльник] KSGER T12 (~72 Вт)', '[Паяльник PRO] AiXun T3A (~200 Вт)', '[Фен] Quick 957D (~580 Вт)'];
      presetsDisplay.innerHTML = list.map(name => `<span class="px-2 py-0.5 rounded border font-bold" style="background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">${name}</span>`).join('');
    }


    // Must have list
    if (ironMustDisplay) {
      ironMustDisplay.innerHTML = '';
      if (item.must_have && item.must_have.length > 0) {
        item.must_have.forEach(str => {
          const li = document.createElement('li');
          li.className = 'flex items-center gap-1.5 text-xs font-mono text-ink';
          li.innerHTML = `<span class="text-accent font-bold">✓</span> ${str}`;
          ironMustDisplay.appendChild(li);
        });
      }
    }

    // Nice to have list
    if (ironNiceDisplay) {
      ironNiceDisplay.innerHTML = '';
      if (item.nice_to_have && item.nice_to_have.length > 0) {
        item.nice_to_have.forEach(str => {
          const li = document.createElement('li');
          li.className = 'flex items-center gap-1.5 text-xs font-mono text-ink-muted';
          li.innerHTML = `<span class="text-ink-faint">+</span> ${str}`;
          ironNiceDisplay.appendChild(li);
        });
      } else {
        const li = document.createElement('li');
        li.className = 'text-xs font-mono text-ink-faint italic';
        li.textContent = 'Базового комплекта достаточно';
        ironNiceDisplay.appendChild(li);
      }
    }

    // Avoid box
    if (ironAvoidBox && ironAvoidDisplay) {
      if (item.avoid && item.avoid.length > 0) {
        ironAvoidDisplay.textContent = item.avoid.join('. ');
        ironAvoidBox.style.display = 'flex';
      } else {
        ironAvoidBox.style.display = 'none';
      }
    }
  }

  if (ironTask && ironIntensity) {
    ironTask.addEventListener('change', updateIronSelector);
    ironIntensity.addEventListener('change', updateIronSelector);

    try {
      const savedIronTask = localStorage.getItem('tp_iron_task');
      const savedIronIntensity = localStorage.getItem('tp_iron_intensity');
      if (savedIronTask && ironRules[savedIronTask]) ironTask.value = savedIronTask;
      if (savedIronIntensity) ironIntensity.value = savedIronIntensity;
    } catch(e) {}

    updateIronSelector();
  }


  // ───────────────────────────────────────────────────────────────────────────
  // 3. ДЕРЕВО ДИАГНОСТИКИ ДЕФЕКТОВ (#defect)
  // ───────────────────────────────────────────────────────────────────────────
  const defectContainer = document.getElementById('defect-tree-container');
  const defectRestartBtn = document.getElementById('defect-restart-btn');

  let currentNodeId = 'root';

  function renderDefectNode(nodeId) {
    if (!defectContainer) return;
    const node = defectTree[nodeId];
    if (!node) return;

    currentNodeId = nodeId;
    defectContainer.innerHTML = '';

    if (nodeId !== 'root' && defectRestartBtn) {
      defectRestartBtn.style.display = 'inline-flex';
    } else if (defectRestartBtn) {
      defectRestartBtn.style.display = 'none';
    }

    // If node is question or symptom root
    if (node.type === 'symptom' || node.type === 'question') {
      const wrapper = document.createElement('div');
      wrapper.className = 'space-y-4';

      const title = document.createElement('h3');
      title.className = 'text-base sm:text-lg font-bold text-ink font-sans flex items-center gap-2';
      const cleanLabel = String(node.label || '').replace(/^ШАГ\s+/i, '');
      title.innerHTML = `<span class="sketch-pill-yellow text-ink font-mono text-xs">ШАГ</span> ${cleanLabel}`;
      wrapper.appendChild(title);

      const optionsGrid = document.createElement('div');
      optionsGrid.className = 'defect-grid pt-1';
      optionsGrid.style.display = 'flex';
      optionsGrid.style.flexDirection = 'column';
      optionsGrid.style.gap = '12px';

      if (node.options && node.options.length > 0) {
        node.options.forEach(opt => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'defect-option-btn text-left p-3.5 rounded-lg border border-paper-border bg-paper hover:border-accent hover:bg-paper-subtle transition-all cursor-pointer font-mono text-xs text-ink flex items-center justify-between group shadow-sm';
          btn.style.width = '100%';
          btn.style.maxWidth = '680px';
          btn.style.minHeight = '48px';
          btn.style.gap = '16px';
          btn.innerHTML = `
            <span>${opt.label}</span>
            <span class="text-ink group-hover:translate-x-0.5 transition-transform font-bold shrink-0" aria-hidden="true">→</span>
          `;
          btn.addEventListener('click', () => {
            renderDefectNode(opt.next);
            if (window.innerWidth < 768) {
              const resEl = document.getElementById('defect-diagnosis-result') || defectContainer;
              resEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
          });
          optionsGrid.appendChild(btn);
        });
      }

      wrapper.appendChild(optionsGrid);
      defectContainer.appendChild(wrapper);
    } 
    // If node is final diagnosis result
    else if (node.type === 'result') {
      const card = document.createElement('div');
      card.id = 'defect-diagnosis-result';
      card.className = 'p-5 sm:p-6 rounded-lg border border-paper-border bg-paper-subtle space-y-4';

      // Header with Severity badge
      const header = document.createElement('div');
      header.className = 'flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-paper-border';
      
      const title = document.createElement('h3');
      title.className = 'text-lg font-bold text-ink font-sans';
      title.textContent = node.label || 'Результат диагностики';

      let sevBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold" style="background:#ffc700; color:#0c0c0c; border:1px solid #111111;">Средняя критичность</span>';
      if (node.severity === 'high') {
        sevBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold" style="background:#f57ab0; color:#0c0c0c; border:1px solid #111111;">Критический дефект</span>';
      } else if (node.severity === 'low') {
        sevBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold" style="background:#78d624; color:#0c0c0c; border:1px solid #111111;">Легко устранимо</span>';
      }

      header.appendChild(title);
      header.innerHTML += sevBadge;
      card.appendChild(header);

      // Causes
      if (node.causes && node.causes.length > 0) {
        const cBlock = document.createElement('div');
        cBlock.className = 'space-y-1.5';
        cBlock.innerHTML = `
          <div class="text-[11px] font-mono uppercase font-bold text-accent">Первопричины:</div>
          <ul class="space-y-1 pl-1">
            ${node.causes.map(c => `<li class="text-xs font-mono text-ink flex items-start gap-2"><span class="text-accent font-bold">•</span> ${c}</li>`).join('')}
          </ul>
        `;
        card.appendChild(cBlock);
      }

      // Actions
      if (node.actions && node.actions.length > 0) {
        const aBlock = document.createElement('div');
        aBlock.className = 'space-y-1.5 p-3 rounded bg-paper border border-paper-border';
        aBlock.innerHTML = `
          <div class="text-[11px] font-mono uppercase font-bold text-green-700 dark:text-green-400">Что сделать прямо сейчас:</div>
          <ol class="space-y-1 pl-1">
            ${node.actions.map((a, i) => `<li class="text-xs font-mono text-ink flex items-start gap-2"><span class="font-bold text-ink-muted">${i+1}.</span> ${a}</li>`).join('')}
          </ol>
        `;
        card.appendChild(aBlock);
      }

      // Don't
      if (node.dont && node.dont.length > 0) {
        const dBlock = document.createElement('div');
        dBlock.className = 'space-y-1 text-xs font-mono text-red-700 dark:text-red-400';
        dBlock.innerHTML = `
          <div class="text-[11px] uppercase font-bold">Чего НЕ делать:</div>
          <div>${node.dont.join('. ')}</div>
        `;
        card.appendChild(dBlock);
      }

      // Articles links
      if (node.links && node.links.length > 0) {
        const lBlock = document.createElement('div');
        lBlock.className = 'pt-2 border-t border-paper-border flex flex-wrap items-center gap-2 text-xs font-mono';
        lBlock.innerHTML = `
          <span class="text-ink-muted">Статьи по теме:</span>
          ${node.links.map(l => `<a href="${window.TCHP_BASE || '/'}${encodeURIComponent(l)}/" class="text-accent hover:underline font-bold">${l} →</a>`).join(', ')}
        `;
        card.appendChild(lBlock);
      }

      defectContainer.appendChild(card);
    }
  }

  if (defectContainer && defectTree.root) {
    renderDefectNode('root');
  }

  if (defectRestartBtn) {
    defectRestartBtn.addEventListener('click', () => {
      renderDefectNode('root');
    });
  }

  // ───────────────────────────────────────────────────────────────────────────
  // 4. СЕЛЕКТОР ФЛЮСА (#flux-selector)
  // ───────────────────────────────────────────────────────────────────────────
  const fluxMetal = document.getElementById('flux-metal');
  const fluxProcess = document.getElementById('flux-process');
  const fluxWash = document.getElementById('flux-wash');
  const fluxCodeDisplay = document.getElementById('flux-code-display');
  const fluxTitleDisplay = document.getElementById('flux-title-display');
  const fluxWashDisplay = document.getElementById('flux-wash-display');
  const fluxWarnDisplay = document.getElementById('flux-warn-display');
  const fluxWarnBox = document.getElementById('flux-warn-box');
  const fluxArticleLink = document.getElementById('flux-article-link');

  function updateFluxSelector() {
    if (!fluxMetal || !fluxProcess || !fluxWash) return;
    
    const metal = fluxMetal.value;
    const process = fluxProcess.value;
    const wash = fluxWash.value;

    try {
      localStorage.setItem('tp_flux_metal', metal);
      localStorage.setItem('tp_flux_process', process);
      localStorage.setItem('tp_flux_wash', wash);
    } catch(e) {}

    const metalGroup = fluxRules[metal] || {};
    const processGroup = metalGroup[process] || {};
    const item = processGroup[wash];

    if (!item) return;

    if (fluxCodeDisplay) {
      fluxCodeDisplay.textContent = item.class_code;
      if (item.class_code === 'Недопустимо') {
        fluxCodeDisplay.className = 'text-2xl font-bold font-mono text-red-600 dark:text-red-400 mt-0.5';
      } else {
        fluxCodeDisplay.className = 'text-2xl font-bold font-mono text-ink mt-0.5';
      }
    }

    if (fluxTitleDisplay) {
      fluxTitleDisplay.textContent = item.title;
    }

    if (fluxWashDisplay) {
      fluxWashDisplay.textContent = item.wash_rule;
    }

    if (fluxWarnBox && fluxWarnDisplay) {
      if (item.warning) {
        fluxWarnDisplay.textContent = item.warning;
        if (item.hazard === 'high') {
          fluxWarnBox.className = 'p-3 rounded bg-red-50 border border-red-300 dark:border-red-800 dark:bg-red-950/30 flex items-start gap-2';
          fluxWarnDisplay.className = 'text-xs font-mono text-red-800 dark:text-red-300 leading-normal font-medium';
        } else {
          fluxWarnBox.className = 'p-3 rounded bg-amber-50 border border-amber-300 dark:border-amber-800 dark:bg-amber-950/30 flex items-start gap-2';
          fluxWarnDisplay.className = 'text-xs font-mono text-amber-800 dark:text-amber-300 leading-normal';
        }
        fluxWarnBox.style.display = 'flex';
      } else {
        fluxWarnBox.style.display = 'none';
      }
    }

    if (fluxArticleLink) fluxArticleLink.style.display = 'block';
  }

  if (fluxMetal && fluxProcess && fluxWash) {
    fluxMetal.addEventListener('change', updateFluxSelector);
    fluxProcess.addEventListener('change', updateFluxSelector);
    fluxWash.addEventListener('change', updateFluxSelector);

    try {
      const savedFluxMetal = localStorage.getItem('tp_flux_metal');
      const savedFluxProcess = localStorage.getItem('tp_flux_process');
      const savedFluxWash = localStorage.getItem('tp_flux_wash');
      if (savedFluxMetal && fluxRules[savedFluxMetal]) fluxMetal.value = savedFluxMetal;
      if (savedFluxProcess) fluxProcess.value = savedFluxProcess;
      if (savedFluxWash) fluxWash.value = savedFluxWash;
    } catch(e) {}

    // 1-Click Quick Scenario Presets
    const quickChips = document.querySelectorAll('.flux-quick-chip');
    quickChips.forEach(chip => {
      chip.addEventListener('click', function() {
        quickChips.forEach(c => {
          c.classList.remove('border-accent', 'text-accent', 'font-bold');
        });
        this.classList.add('border-accent', 'text-accent', 'font-bold');
        if (this.dataset.metal) fluxMetal.value = this.dataset.metal;
        if (this.dataset.process) fluxProcess.value = this.dataset.process;
        if (this.dataset.wash) fluxWash.value = this.dataset.wash;
        updateFluxSelector();
      });
    });

    updateFluxSelector();
  }

  // ───────────────────────────────────────────────────────────────────────────
  // 5. РАСХОД ПРИПОЯ (#solder-consumption) С УЧЁТОМ СПЛАВА И СЕРДЕЧНИКА ФЛЮСА
  // ───────────────────────────────────────────────────────────────────────────
  const consType = document.getElementById('cons-type');
  const consDiam = document.getElementById('cons-diam');
  const consAlloy = document.getElementById('cons-alloy');
  const consCore = document.getElementById('cons-core');
  const consCount = document.getElementById('cons-count');
  const consLength = document.getElementById('cons-length');
  const consWeight = document.getElementById('cons-weight');
  const consDensityNote = document.getElementById('cons-density-note');

  const ALLOY_SOLID_DENSITY = {
    pos61: 8.52,
    sn63pb37: 8.40,
    pos40: 9.30,
    sac305: 7.38,
    sn42bi58: 8.56
  };
  const FLUX_CORE_DENSITY = 1.08; // сосновая канифоль, г/см³

  function updateConsumption() {
    if (!consType || !consDiam || !consCount || !consLength || !consWeight) return;

    const type = consType.value || 'tht';
    const rawDiam = parseFloat(consDiam.value);
    const diam = (isNaN(rawDiam) || rawDiam <= 0) ? 0.8 : Math.max(0.2, Math.min(5.0, rawDiam));
    const alloyKey = consAlloy ? (consAlloy.value || 'pos61') : 'pos61';
    const corePct = consCore ? Math.max(0, Math.min(5, parseFloat(consCore.value) || 0)) : 2.0;
    const rawCount = parseInt(consCount.value, 10);
    const count = (isNaN(rawCount) || rawCount <= 0) ? 1 : Math.max(1, Math.min(100000, rawCount));

    try {
      localStorage.setItem('tp_cons_type', type);
      localStorage.setItem('tp_cons_diam', diam.toString());
      localStorage.setItem('tp_cons_alloy', alloyKey);
      localStorage.setItem('tp_cons_core', corePct.toString());
      localStorage.setItem('tp_cons_count', count.toString());
    } catch(e) {}

    // mm per point for 0.8mm wire as baseline
    let mmPerPoint = 10;
    if (type === 'smd') mmPerPoint = 3;
    if (type === 'wire') mmPerPoint = 20;

    // Adjust for diameter (volume preservation: r^2 * h = const)
    const lengthMm = mmPerPoint * count * Math.pow(0.8 / diam, 2);
    const totalLengthMm = lengthMm * 1.15; // +15% тех. запас
    const totalLengthCm = totalLengthMm / 10;

    const rhoMetal = ALLOY_SOLID_DENSITY[alloyKey] || 8.52;
    const rhoEff = corePct > 0
      ? 100 / (((100 - corePct) / rhoMetal) + (corePct / FLUX_CORE_DENSITY))
      : rhoMetal;
    const rCm = diam / 20;
    const volCm3 = Math.PI * rCm * rCm * totalLengthCm;
    const weightG = volCm3 * rhoEff;

    if (!isFinite(totalLengthCm) || totalLengthCm <= 0) {
      consLength.textContent = '~ 0 см';
      consWeight.textContent = 'Вес: ~ 0.0 г';
      return;
    }

    consLength.textContent = `~ ${Math.ceil(totalLengthCm)} см`;
    consWeight.textContent = `Вес: ~ ${weightG.toFixed(1)} г`;
    if (consDensityNote) {
      consDensityNote.textContent = `Эффективная плотность: ~${rhoEff.toFixed(2)} г/см³ (флюс ${corePct.toFixed(1)}%)`;
    }
  }

  if (consType && consDiam && consCount) {
    consType.addEventListener('change', updateConsumption);
    consDiam.addEventListener('change', updateConsumption);
    if (consAlloy) consAlloy.addEventListener('change', updateConsumption);
    if (consCore) consCore.addEventListener('change', updateConsumption);
    consCount.addEventListener('input', updateConsumption);

    try {
      const savedConsType = localStorage.getItem('tp_cons_type');
      const savedConsDiam = localStorage.getItem('tp_cons_diam');
      const savedConsAlloy = localStorage.getItem('tp_cons_alloy');
      const savedConsCore = localStorage.getItem('tp_cons_core');
      const savedConsCount = localStorage.getItem('tp_cons_count');
      if (savedConsType) consType.value = savedConsType;
      if (savedConsDiam) consDiam.value = savedConsDiam;
      if (savedConsAlloy && consAlloy) consAlloy.value = savedConsAlloy;
      if (savedConsCore !== null && consCore) consCore.value = savedConsCore;
      if (savedConsCount) consCount.value = savedConsCount;
    } catch(e) {}

    updateConsumption();
  }

  // ───────────────────────────────────────────────────────────────────────────
  // 5.5. СРАВНЕНИЕ ДВУХ СПЛАВОВ БОК О БОК (#alloy-compare-box)
  // ───────────────────────────────────────────────────────────────────────────
  const cmpA = document.getElementById('alloy-compare-a');
  const cmpB = document.getElementById('alloy-compare-b');
  const cmpRes = document.getElementById('alloy-compare-result');
  const cmpWarn = document.getElementById('alloy-compare-warn');
  const solderMap = rules.solders || {};

  function updateAlloyCompare() {
    if (!cmpA || !cmpB || !cmpRes) return;
    const a = solderMap[cmpA.value];
    const b = solderMap[cmpB.value];
    if (!a || !b) return;
    const meltStr = (s) => s.t_melt_min === s.t_melt_max ? `${s.t_melt_min} °C` : `${s.t_melt_min}–${s.t_melt_max} °C`;
    const diff = (b.t_melt_max || 0) - (a.t_melt_max || 0);
    const diffTxt = diff === 0 ? 'одинаковый ликвидус' : `${diff > 0 ? '+' : ''}${diff} °C к ${b.name}`;
    cmpRes.innerHTML = `
      <div class="p-2.5 rounded bg-paper border border-paper-border">
        <div class="text-ink-muted">${a.name}</div>
        <div class="font-bold text-ink">Плавление: ${meltStr(a)}</div>
        <div>Температура жала: ${a.t_work_min}–${a.t_work_max} °C</div>
      </div>
      <div class="p-2.5 rounded bg-paper border border-paper-border">
        <div class="text-ink-muted">${b.name}</div>
        <div class="font-bold text-ink">Плавление: ${meltStr(b)}</div>
        <div>Температура жала: ${b.t_work_min}–${b.t_work_max} °C</div>
      </div>
      <div class="p-2.5 rounded bg-paper border border-paper-border flex flex-col justify-center">
        <div class="text-ink-muted">Разница ликвидуса</div>
        <div class="font-bold text-ink">${diffTxt}</div>
        <div>${a.pb_pct > 0 || b.pb_pct > 0 ? 'Есть свинец (не RoHS)' : 'Без свинца (RoHS)'}</div>
      </div>
    `;

    if (cmpWarn) {
      const aHasBi = (a.bi_pct || 0) > 0;
      const bHasBi = (b.bi_pct || 0) > 0;
      const aHasPb = (a.pb_pct || 0) > 0;
      const bHasPb = (b.pb_pct || 0) > 0;
      const aHasCd = /cd|кадмий/i.test(String(a.other || ''));
      const bHasCd = /cd|кадмий/i.test(String(b.other || ''));

      if ((aHasBi && bHasPb) || (bHasBi && aHasPb)) {
        cmpWarn.textContent = 'ОПАСНОСТЬ СМЕШИВАНИЯ: висмут + свинец образуют хрупкую тройную эвтектику (~95 °C). Не смешивайте в одном паяном шве — полностью удалите остатки оплёткой.';
        cmpWarn.className = 'p-2.5 rounded border text-xs font-mono wash-rose text-ink';
      } else if (aHasCd || bHasCd) {
        cmpWarn.textContent = 'ТОКСИЧНОСТЬ (Cd): сплав Вуда содержит 12.5% кадмия (канцероген 1-й категории). Только с вытяжкой и полным удалением.';
        cmpWarn.className = 'p-2.5 rounded border text-xs font-mono wash-rose text-ink';
      } else if (a.id === b.id) {
        cmpWarn.textContent = 'Выбран один и тот же сплав — выберите разные марки для сравнения.';
        cmpWarn.className = 'p-2.5 rounded border text-xs font-mono bg-paper border-paper-border text-ink-muted';
      } else {
        cmpWarn.textContent = 'Совместимость: при смешивании свинцового и бессвинцового припоев свойства шва становятся непредсказуемыми — не смешивайте без полной очистки площадки.';
        cmpWarn.className = 'p-2.5 rounded border text-xs font-mono bg-paper border-paper-border text-ink-muted';
      }
      cmpWarn.classList.remove('hidden');
    }
  }

  if (cmpA && cmpB && cmpRes) {
    cmpA.addEventListener('change', updateAlloyCompare);
    cmpB.addEventListener('change', updateAlloyCompare);
    updateAlloyCompare();
  }

  // ───────────────────────────────────────────────────────────────────────────
  // 6. SCROLL-SPY & QUICK RAIL TOC / MOBILE SUBNAV NAVIGATION
  // ───────────────────────────────────────────────────────────────────────────
  const toolSectionIds = ['temp', 'iron', 'checklist', 'defect', 'calculator', 'flux-selector', 'solder-consumption', 'table'];
  const tocLinks = document.querySelectorAll('.workbench-toc-link');
  const subnavChips = document.querySelectorAll('.workbench-subnav-chip');

  function setActiveWorkbenchNav(activeId) {
    tocLinks.forEach(link => {
      const href = link.getAttribute('href');
      if (href === `#${activeId}`) {
        link.classList.add('active');
        link.setAttribute('aria-current', 'location');
      } else {
        link.classList.remove('active');
        link.removeAttribute('aria-current');
      }
    });

    subnavChips.forEach(chip => {
      const href = chip.getAttribute('href');
      if (href === `#${activeId}`) {
        chip.classList.add('active');
        chip.setAttribute('aria-current', 'true');
        chip.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
      } else {
        chip.classList.remove('active');
        chip.removeAttribute('aria-current');
      }
    });
  }

  // Smooth scroll click handler
  document.querySelectorAll('.workbench-toc-link, .workbench-subnav-chip').forEach(link => {
    link.addEventListener('click', (e) => {
      const href = link.getAttribute('href');
      if (!href || !href.startsWith('#')) return;
      const targetId = href.substring(1);
      const targetEl = document.getElementById(targetId);
      if (targetEl) {
        e.preventDefault();
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        history.replaceState(null, '', href);
        setActiveWorkbenchNav(targetId);
      }
    });
  });

  // IntersectionObserver Scroll-Spy
  if ('IntersectionObserver' in window && toolSectionIds.length > 0) {
    const observerState = new Map();

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        observerState.set(entry.target.id, entry.isIntersecting);
      });

      // Find first visible section in order
      for (const id of toolSectionIds) {
        if (observerState.get(id)) {
          setActiveWorkbenchNav(id);
          break;
        }
      }
    }, {
      rootMargin: '-15% 0px -65% 0px',
      threshold: 0
    });

    toolSectionIds.forEach(id => {
      const el = document.getElementById(id);
      if (el) observer.observe(el);
    });
  }

  // ───────────────────────────────────────────────────────────────────────────
  // 7. СОХРАНЕНИЕ ПРОГРЕССА ЧЕК-ЛИСТА (#checklist) В LOCALSTORAGE
  // ───────────────────────────────────────────────────────────────────────────
  const checklistWrap = document.getElementById('checklist-items');
  const checklistCounter = document.getElementById('checklist-progress');
  const checklistResetBtn = document.getElementById('checklist-reset-btn');
  if (checklistWrap) {
    const boxes = Array.from(checklistWrap.querySelectorAll('input[type="checkbox"]'));
    const STORAGE_KEY = 'tp_checklist_state';

    function updateChecklistUI() {
      const done = boxes.filter(b => b.checked).length;
      if (checklistCounter) {
        checklistCounter.textContent = `${done} / ${boxes.length} выполнено`;
      }
      if (checklistResetBtn) {
        checklistResetBtn.disabled = done === 0;
        checklistResetBtn.style.opacity = done === 0 ? '0.5' : '1';
      }
    }

    try {
      const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
      if (Array.isArray(saved)) {
        boxes.forEach((box, idx) => {
          box.checked = Boolean(saved[idx]);
        });
      }
    } catch (e) {}
    updateChecklistUI();

    boxes.forEach(box => {
      box.addEventListener('change', () => {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(boxes.map(b => b.checked)));
        } catch (e) {}
        updateChecklistUI();
      });
    });

    if (checklistResetBtn) {
      checklistResetBtn.addEventListener('click', () => {
        boxes.forEach(b => { b.checked = false; });
        try { localStorage.removeItem(STORAGE_KEY); } catch (e) {}
        updateChecklistUI();
      });
    }
  }

});

