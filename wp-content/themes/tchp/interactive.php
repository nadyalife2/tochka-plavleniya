<?php
$page_title = "Интерактивный верстак инженера — Калькуляторы и справочники";
$page_desc = "Интерактивный верстак инженера: термокалькулятор пайки, конфигуратор инструмента, дерево диагностики брака, расчет флюса и реестр сплавов.";
$current_page = 'interactive';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/articles-data.php';
require_once __DIR__ . '/data/solder-reference.php';
require_once __DIR__ . '/data/interactive-rules.php';

ob_start();
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$site_root = function_exists('home_url') ? home_url('/') : '/';
$tchp_wb_ver = file_exists(__DIR__ . '/assets/css/workbench.css') ? filemtime(__DIR__ . '/assets/css/workbench.css') : '1.0.0';
$tchp_int_ver = file_exists(__DIR__ . '/assets/css/interactive.css') ? filemtime(__DIR__ . '/assets/css/interactive.css') : '1.0.0';
$extra_head = '<link rel="stylesheet" href="' . esc_url($assets_base) . '/assets/css/workbench.css?v=' . $tchp_wb_ver . '"><link rel="stylesheet" href="' . esc_url($assets_base) . '/assets/css/interactive.css?v=' . $tchp_int_ver . '">';
$extra_head .= '<style>
  .interactive .preset-btn,
  .interactive .batch-btn,
  .interactive .quick-task-btn,
  .interactive .flux-quick-chip,
  .interactive .defect-option-btn,
  .interactive #defect-restart-btn,
  .interactive #solder-reset-btn { min-height: 40px; }
</style>';
$extra_head .= '
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "WebApplication",
  "@id": "https://tochka-plavleniya.ru/interactive#app",
  "name": "Инженерный верстак инженера ТОЧКА ПЛАВЛЕНИЯ",
  "url": "https://tochka-plavleniya.ru/interactive.php",
  "applicationCategory": "EngineeringApplication",
  "operatingSystem": "All",
  "browserRequirements": "Requires JavaScript. Requires HTML5.",
  "offers": {
    "@type": "Offer",
    "price": "0",
    "priceCurrency": "RUB"
  },
  "featureList": [
    "Расчет терморежима жала паяльной станции по ГОСТ 21931 и IPC",
    "Подбор геометрии жал картриджей T12 и C245",
    "Диагностическое дерево причин брака пайки по стандарту IPC-A-610",
    "Калькулятор дозировки и расхода паяльной пасты (IPC-7095C)",
    "Селектор флюса по коррозионной активности (J-STD-004B)",
    "Справочный реестр ликвидуса и солидуса 9 марок припоев"
  ],
  "creator": {
    "@type": "Organization",
    "name": "ТОЧКА ПЛАВЛЕНИЯ",
    "url": "https://tochka-plavleniya.ru"
  }
}
</script>';
include __DIR__ . '/includes/header.php';
?>

  <!-- Main Container -->
  <main class="interactive w-full flex-grow pt-8 pb-16 relative" id="main-content">

    <!-- Desktop Floating Engineering Index (TOC Rail) -->
    <aside class="workbench-toc-rail" aria-label="Инженерный навигатор верстака">
      <div class="workbench-toc-header">
        <span>ВЕРСТАК // ИНДЕКС</span>
        <span class="text-accent font-bold whitespace-nowrap">8 КАЛЬК.</span>
      </div>
      <ul class="workbench-toc-list">
        <li><a href="#temp" class="workbench-toc-link active" data-tool="temp"><span class="font-bold text-accent">01</span> Терморежим</a></li>
        <li><a href="#iron" class="workbench-toc-link" data-tool="iron"><span class="font-bold text-ink-muted">02</span> Паяльник</a></li>
        <li><a href="#checklist" class="workbench-toc-link" data-tool="checklist"><span class="font-bold text-ink-muted">03</span> Чек-лист</a></li>
        <li><a href="#defect" class="workbench-toc-link" data-tool="defect"><span class="font-bold text-ink-muted">04</span> Диагностика</a></li>
        <li><a href="#calculator" class="workbench-toc-link" data-tool="calculator"><span class="font-bold text-ink-muted">05</span> Дозировка</a></li>
        <li><a href="#flux-selector" class="workbench-toc-link" data-tool="flux-selector"><span class="font-bold text-ink-muted">06</span> Выбор флюса</a></li>
        <li><a href="#solder-consumption" class="workbench-toc-link" data-tool="solder-consumption"><span class="font-bold text-ink-muted">07</span> Расход припоя</a></li>
        <li><a href="#table" class="workbench-toc-link" data-tool="table"><span class="font-bold text-ink-muted">08</span> Реестр сплавов</a></li>
      </ul>
      <a href="#" class="workbench-toc-top" onclick="window.scrollTo({top: 0, behavior: 'smooth'}); return false;">
        <span>↑ В начало</span>
      </a>
    </aside>

    <div class="space-y-8">

      <!-- HERO / HUB ZINE CARD -->
      <section class="zine-card">
        <div class="zine-card__bar">
          <span>ВЕРСТАК // ИНЖЕНЕРНЫЙ СПРАВОЧНИК 2026</span>
          <span><span class="portal-dot" aria-hidden="true"></span>ГОСТ 21930-76 / 21931-76 &amp; IPC J-STD-006C</span>
        </div>
        <div class="zine-card__body space-y-5">
          <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
          <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap pr-16" aria-label="Хлебные крошки">
            <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
            <span aria-hidden="true">→</span>
            <span class="text-ink font-bold">Интерактивный верстак инженера</span>
          </nav>

          <div class="hero">
            <div class="space-y-3 min-w-0">
              <span class="hero-eyebrow">8 КАЛЬКУЛЯТОРОВ РАДИОМОНТАЖА</span>
              <h1 class="hero-title">Интерактивный верстак инженера</h1>
              <p class="hero-lead">
                Решение конкретных монтажных задач за 1 клик: расчёт безопасного терморежима станции, подбор паяльного оборудования, диагностика причин брака и нормы расхода химии.
              </p>
              <div class="article-meta-row">
                <span>ГОСТ 21931-76</span>
                <span>IPC-A-610G</span>
                <span>8 калькуляторов</span>
                <span class="pill-pink">Без регистрации</span>
              </div>
            </div>
            <div class="hero-visual hero-visual--compact">
              <div class="speech-bubble">Сначала расчёт,<br />потом паяльник!</div>
              <img src="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp" data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp" data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/4-anim.webp" alt="Снюся на интерактивном верстаке" class="snyusya-blend snyusya-hover-gif" width="180" height="180" fetchpriority="high" decoding="async" tabindex="0">
            </div>
          </div>

          <!-- Инженерный блок верстака (FIG. 1.1 - 3.1) -->
          <div class="workbench-section mt-4 hidden md:block">
            <div class="workbench-container">
              <div class="cards-grid">

                <!-- Карточка 1: Терморежим -->
                <div class="tech-card">
                  <div class="card-header">
                    <div class="card-title-group">
                      <span class="icon-thermo">
                        <?= tp_icon('thermometer', 'w-4 h-4') ?>
                      </span>
                      <span class="card-title">Терморежим</span>
                    </div>
                    <span class="fig-badge">[ЧЕРТЁЖ // FIG. 1.1]</span>
                  </div>

                  <div class="card-diagram">
                    <img src="<?= esc_url($assets_base) ?>/assets/schematics/tip-cutaway.svg" alt="Схема жала в разрезе" width="320" height="170" loading="lazy" />
                  </div>

                  <div class="card-quick-inputs">
                    <div class="input-row">
                      <label for="quick-temp-work">Тип монтажа</label>
                      <select id="quick-temp-work" aria-label="Быстрый выбор типа монтажа">
                        <option value="smd_medium" selected>SMD 0603–1206</option>
                        <option value="smd_small">Прецизионный SMD</option>
                        <option value="pth">Выводной THT</option>
                        <option value="wire_medium">Провода / Разъемы</option>
                        <option value="smd_large">Полигоны / Медь</option>
                      </select>
                    </div>
                    <div class="input-row">
                      <label for="quick-temp-solder">Припой</label>
                      <select id="quick-temp-solder" aria-label="Быстрый выбор марки припоя">
                        <option value="sac305" selected>SAC305 (217–220 °C)</option>
                        <option value="pos61">ПОС-61 (183–190 °C)</option>
                        <option value="sn63pb37">Sn63Pb37 (183 °C)</option>
                        <option value="sn42bi58">Sn42Bi58 (138 °C)</option>
                      </select>
                    </div>
                  </div>

                  <div class="card-info">
                    <h3>ПОДБОР ТЕМПЕРАТУРЫ ПАЙКИ</h3>
                    <p>Узнайте оптимальный диапазон °C для станции по марке припоя и типу монтажа.</p>
                  </div>

                  <div class="card-footer">
                    <span class="spec-tag font-bold font-mono" id="quick-temp-result">305–340 °C</span>
                    <a href="#temp" class="card-btn">Детальный расчёт →</a>
                  </div>
                </div>

                <!-- Карточка 2: Выбор железа -->
                <div class="tech-card">
                  <div class="card-header">
                    <div class="card-title-group">
                      <span class="icon-tools">
                        <?= tp_icon('wrench', 'w-4 h-4') ?>
                      </span>
                      <span class="card-title">Выбор железа</span>
                    </div>
                    <span class="fig-badge">[СПЕЦИФИКАЦИЯ // FIG. 2.1]</span>
                  </div>

                  <div class="card-diagram">
                    <img src="<?= esc_url($assets_base) ?>/assets/schematics/cartridges-compare.svg" alt="Сравнение картриджей T12 и C245" width="320" height="170" loading="lazy" />
                  </div>

                  <div class="card-quick-inputs">
                    <div class="input-row">
                      <span class="row-label">Картриджи:</span>
                      <span class="font-mono text-xs font-bold text-ink">T12 / C245 / C210</span>
                    </div>
                    <div class="input-row">
                      <span class="row-label">Нагрев:</span>
                      <span class="font-mono text-xs font-bold text-ink">2–8 сек (PID-контроль)</span>
                    </div>
                  </div>

                  <div class="card-info">
                    <h3>ВЫБОР ЖЕЛЕЗА И КАРТРИДЖЕЙ</h3>
                    <p>Подбор класса станции, картриджей и комплекта под профиль работ и бюджет.</p>
                  </div>

                  <div class="card-footer">
                    <span class="spec-tag">КОНФИГУРАТОР</span>
                    <a href="#iron" class="card-btn">Сконфигурировать →</a>
                  </div>
                </div>

                <!-- Карточка 3: Диагностика -->
                <div class="tech-card">
                  <div class="card-header">
                    <div class="card-title-group">
                      <span class="icon-search">
                        <?= tp_icon('search', 'w-4 h-4') ?>
                      </span>
                      <span class="card-title">Диагностика</span>
                    </div>
                    <span class="fig-badge">[ДЕФЕКТОСКОП // FIG. 3.1]</span>
                  </div>

                  <div class="card-diagram">
                    <img src="<?= esc_url($assets_base) ?>/assets/schematics/bga-defect-crosssection.svg" alt="Срез BGA-пайки и дефекты" width="320" height="170" loading="lazy" />
                  </div>

                  <div class="card-quick-inputs">
                    <div class="input-row">
                      <span class="row-label">Дефекты:</span>
                      <span class="font-mono text-xs font-bold text-ink">Пустоты, мостики, трещины</span>
                    </div>
                    <div class="input-row">
                      <span class="row-label">Стандарт:</span>
                      <span class="font-mono text-xs font-bold text-ink">Class 2 &amp; 3 (IPC-A-610)</span>
                    </div>
                  </div>

                  <div class="card-info">
                    <h3>ДИАГНОСТИКА БРАКА</h3>
                    <p>Припой скатывается шариком? Дорожка отслоилась? Найдём первопричину.</p>
                  </div>

                  <div class="card-footer">
                    <span class="spec-tag">IPC-A-610</span>
                    <a href="#defect" class="card-btn">Найти ошибку →</a>
                  </div>
                </div>

              </div>
            </div>
          </div>

          <div class="pt-1 hidden lg:flex flex-wrap items-center gap-2">
            <span class="text-xs font-mono text-ink-muted">Быстрый переход:</span>
            <a href="#flux-selector" class="tag-btn">Селектор флюса</a>
            <a href="#solder-consumption" class="tag-btn">Расход припоя</a>
            <a href="#calculator" class="tag-btn">Дозировка пасты</a>
            <a href="#table" class="tag-btn">Сплавы (ГОСТ)</a>
          </div>
        </div>
      </section>

      <div class="pcb-connector" aria-hidden="true">
        <div class="pcb-bus"><span></span><span></span><span></span></div>
        <div class="pcb-bus"><span></span><span></span><span></span></div>
      </div>

      <!-- Mobile / Tablet Quick-Nav Chips (Below Hero) -->
      <nav class="workbench-subnav-mobile scroll-fade-right" aria-label="Быстрый переход по верстаку">
        <a href="#temp" class="workbench-subnav-chip active" data-tool="temp">01 // Терморежим</a>
        <a href="#iron" class="workbench-subnav-chip" data-tool="iron">02 // Паяльник</a>
        <a href="#checklist" class="workbench-subnav-chip" data-tool="checklist">03 // Чек-лист</a>
        <a href="#defect" class="workbench-subnav-chip" data-tool="defect">04 // Диагностика</a>
        <a href="#calculator" class="workbench-subnav-chip" data-tool="calculator">05 // Дозировка</a>
        <a href="#flux-selector" class="workbench-subnav-chip" data-tool="flux-selector">06 // Флюс</a>
        <a href="#solder-consumption" class="workbench-subnav-chip" data-tool="solder-consumption">07 // Расход</a>
        <a href="#table" class="workbench-subnav-chip" data-tool="table">08 // Сплавы</a>
      </nav>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P0 ИНСТРУМЕНТ 1: ТЕРМОКАЛЬКУЛЯТОР (#temp)                             -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="temp" class="card-tool space-y-6 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="sketch-pill-yellow text-ink font-mono text-xs font-bold">01 // ТЕРМОРЕЖИМ ПАЙКИ</span>
              <span class="text-xs font-mono text-ink-muted hidden sm:inline-block">ГОСТ 21931-76 / IPC J-STD-006C</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-2 font-serif">Какую температуру выставить на паяльнике?</h2>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">Узнайте точный температурный режим для вашей задачи, чтобы не сжечь компоненты, не отслоить дорожки и получить надежный блестящий контакт.</p>
            <div class="mt-3 flex items-center gap-2">
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">Для новичков</span>
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">~ 1 мин</span>
            </div>
          </div>
          <div class="font-hand text-base text-ink-muted/80 italic hidden sm:block text-right rotate-[-1deg]">
            «Замеряйте температуру контактно у галтели»
          </div>
        </div>

        <!-- Quick Task Selector: 1-Click for Провод, Плата, Труба, Не знаю -->
        <div class="mb-4 p-3.5 rounded-md border border-paper-border bg-paper-subtle space-y-2 shadow-2xs">
          <div class="flex items-center justify-between font-mono text-xs">
            <span class="font-bold text-ink uppercase tracking-wider">Сценарии монтажа:</span>
            <span class="text-ink-muted hidden sm:inline text-xs">Выберите задачу для быстрого ориентира:</span>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" id="quick-task-buttons">
            <button type="button" data-task="wire" class="quick-task-btn px-3 py-2 rounded font-mono text-xs font-bold border border-paper-border bg-paper hover:border-accent hover:text-accent transition-all text-center cursor-pointer shadow-2xs active:translate-y-0.5">
              <span class="opacity-60 mr-1 text-stamp font-normal">[01]</span>Провод
            </button>
            <button type="button" data-task="pcb" class="quick-task-btn px-3 py-2 rounded font-mono text-xs font-bold border border-paper-border bg-paper hover:border-accent hover:text-accent transition-all text-center cursor-pointer shadow-2xs active:translate-y-0.5">
              <span class="opacity-60 mr-1 text-stamp font-normal">[02]</span>Плата SMD
            </button>
            <button type="button" data-task="pipe" class="quick-task-btn px-3 py-2 rounded font-mono text-xs font-bold border border-paper-border bg-paper hover:border-accent hover:text-accent transition-all text-center cursor-pointer shadow-2xs active:translate-y-0.5">
              <span class="opacity-60 mr-1 text-stamp font-normal">[03]</span>Медь / Труба
            </button>
            <button type="button" data-task="unknown" class="quick-task-btn px-3 py-2 rounded font-mono text-xs font-bold border border-paper-border bg-paper hover:border-accent hover:text-accent transition-all text-center cursor-pointer shadow-2xs active:translate-y-0.5" title="Пошаговый подбор для нестандартных деталей">
              <span class="opacity-60 mr-1 text-stamp font-normal">[04]</span>Не знаю задачу
            </button>
          </div>
        </div>

        <div class="tool-two-col">
          
          <!-- Controls -->
          <div class="space-y-4">
            <div>
              <label for="temp-work" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">1. Что вы собираетесь паять?</label>
              <select id="temp-work" class="input-base font-mono">
                <option value="" selected disabled>-- Выберите задачу --</option>
                <option value="smd_medium">SMD 0603–1206 / микросхемы SOP, QFP</option>
                <option value="smd_small">Прецизионный SMD (0201–0402)</option>
                <option value="smd_large">Крупные микросхемы / полигоны (QFN, D-PAK)</option>
                <option value="pth">Выводной монтаж (THT) / разъемы</option>
                <option value="wire_thin">Тонкие провода (до 0.5 мм²)</option>
                <option value="wire_medium">Обычные провода (0.5–2.5 мм²)</option>
                <option value="wire_heavy">Толстые провода (> 2.5 мм²)</option>
                <option value="bga">BGA чипы (реболлинг / фен)</option>
                <option value="copper_pipe">Медные трубы</option>
              </select>
            </div>

            <div>
              <label for="temp-solder" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">2. Какой припой вы используете?</label>
              <select id="temp-solder" class="input-base font-mono">
                <option value="" selected disabled>-- Выберите припой --</option>
                <option value="pos61">ПОС-61 (ГОСТ 21931 • 183–190 °C)</option>
                <option value="sn63pb37">Sn63Pb37 (Эвтектика • 183 °C)</option>
                <option value="sac305">SAC305 (RoHS • 217–220 °C)</option>
                <option value="pos40">ПОС-40 (ГОСТ 21931 • 183–238 °C)</option>
                <option value="sn42bi58">Sn42Bi58 (Низкотемп. • 138 °C)</option>
                <option value="roze">Сплав Розе (Демонтаж • 94 °C)</option>
              </select>
            </div>

            <button type="button" id="temp-calc-btn" class="btn-primary w-full mt-4 min-h-[48px]">Рассчитать терморежим</button>
          </div>

          <!-- Result Board (Specification Card) -->
          <div>
            <div id="temp-result-board" class="p-5 rounded-lg border border-paper-border bg-paper-subtle space-y-4 shadow-xs transition-all">
              <!-- Header -->
              <div class="flex items-center justify-between flex-wrap gap-2 pb-3 border-b border-paper-border">
                <div class="flex items-center gap-2 min-w-0">
                  <span class="w-2 h-2 rounded-full bg-accent inline-block shrink-0"></span>
                  <span class="font-mono text-xs font-bold uppercase tracking-wider text-ink whitespace-nowrap">ПРОТОКОЛ // СТАНЦИЯ</span>
                </div>
                <span id="temp-status-badge" class="font-mono text-[11px] px-2 py-0.5 rounded font-bold uppercase whitespace-nowrap shrink-0" style="background:#ffc700; color:#0c0c0c; border:1.5px solid #111111;">ОРИЕНТИР</span>
              </div>

              <!-- State 1: Empty state (in flow, no overlapping absolute elements) -->
              <div id="temp-empty-state" class="py-6 flex flex-col items-center justify-center text-center space-y-2">
                <div class="sketch-icon-badge mb-1" title="Лабораторный калибровочный термометр">
                  <svg class="w-7 h-7 text-accent" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.5 14.5V4.5a2 2 0 0 1 4 0v10a4 4 0 1 1-4 0z"></path>
                    <path d="M12.5 10v6" stroke-width="2.2"></path>
                    <circle cx="12.5" cy="18" r="2.2" fill="currentColor" stroke="none"></circle>
                    <line x1="14.5" y1="6" x2="18.5" y2="6" stroke-width="1.3"></line>
                    <line x1="14.5" y1="8.5" x2="17" y2="8.5" stroke-width="1"></line>
                    <line x1="14.5" y1="11" x2="18.5" y2="11" stroke-width="1.3"></line>
                    <line x1="14.5" y1="13.5" x2="17" y2="13.5" stroke-width="1"></line>
                    <circle cx="21" cy="6" r="1.1" stroke-width="1.1"></circle>
                    <path d="M25.5 6.2a2 2 0 0 0-1.6-.9c-1.1 0-1.8.8-1.8 1.9s.7 1.9 1.8 1.9c.7 0 1.3-.4 1.6-.9" stroke-width="1.2"></path>
                  </svg>
                </div>
                <div class="text-xs font-mono font-bold uppercase text-ink">Укажите параметры слева</div>
                <p class="text-xs font-mono text-ink-muted max-w-xs leading-relaxed">
                  Выберите задачу и марку припоя, чтобы рассчитать оптимальный диапазон жала
                </p>
                <div class="font-hand text-base text-ink-muted/90 italic pt-1">
                  «Стартовый режим станции и защита от перегрева»
                </div>
              </div>
              
              <!-- State 2: Result content (Строго 3 строки: 1. Ориентир, 2. Нельзя, 3. Статья) -->
              <div id="temp-result-content" aria-live="polite" aria-atomic="true" class="hidden space-y-3.5">
                
                <!-- Строка 1: Ориентир температуры -->
                <div class="p-3.5 rounded border border-paper-border bg-paper space-y-2">
                  <div class="flex items-center justify-between gap-2 font-mono text-xs flex-wrap">
                    <span class="text-ink-muted uppercase font-bold">1. УСТАВКА НА СТАНЦИИ:</span>
                    <span id="temp-mode-label" class="text-xs font-mono text-ink-faint">Индикация станции · жало ±10–15&nbsp;°C</span>
                  </div>
                  <div class="flex items-baseline gap-2 flex-wrap pt-0.5">
                    <div id="temp-range-display" class="text-2xl sm:text-3xl font-bold font-mono text-ink leading-none" style="font-variant-numeric: tabular-nums;">
                      260 – 310 <span class="text-amber-500 dark:text-amber-400 font-bold ml-1">°C</span>
                    </div>
                    <span id="temp-tip-display" class="text-xs font-mono text-ink-muted">Стартовый ориентир (с запасом на отвод тепла; не норма стандарта)</span>
                  </div>

                  <!-- Встроенная шкала температуры станции с физикой нагрева -->
                  <div id="temp-meter-box" class="pt-2 pb-1 space-y-1.5" style="display:none;">
                    <div class="meter-bar">
                      <div id="temp-bar-fill" class="meter-fill" style="width: 50%; background-color: var(--color-accent);"></div>
                    </div>
                    <div class="flex items-center justify-between text-stamp font-mono text-ink-faint">
                      <span>100°C</span>
                      <span class="opacity-70">200°C</span>
                      <span class="opacity-90 font-bold text-accent">300°C</span>
                      <span>450°C</span>
                    </div>
                  </div>

                  <div id="temp-advice-display" class="text-xs font-mono text-ink-muted pt-1"></div>
                </div>

                <!-- Строка 2: «НЕЛЬЗЯ» (категорический запрет и опасный фактор) -->
                <div id="temp-warn-box" class="p-3.5 rounded border border-paper-border wash-rose space-y-1">
                  <div class="flex items-center gap-1.5 font-mono text-xs font-bold text-ink">
                    <svg class="w-4 h-4 shrink-0 stroke-current" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span>2. ОСТОРОЖНО (РИСК ПЕРЕГРЕВА):</span>
                  </div>
                  <p id="temp-warn-display" class="font-mono text-xs text-ink leading-relaxed">
                    Не греть полигон дольше 3&nbsp;с и не давить жалом на контактную площадку.
                  </p>
                  <p class="font-mono text-[11px] text-ink/80 leading-snug pt-0.5">
                    Для ПОС-61 (свинец): работайте при вентиляции и мойте руки после пайки.
                  </p>
                </div>

                <!-- Строка 3: Ссылка на одну статью -->
                <div id="temp-article-box" class="p-3.5 rounded border border-paper-border bg-paper space-y-1">
                  <span class="text-xs font-mono text-ink-muted uppercase block font-bold">3. РУКОВОДСТВО:</span>
                  <a id="temp-article-link" href="<?= esc_url(function_exists('home_url') ? home_url('/temperaturnye-profili/') : ($site_root . 'temperaturnye-profili/')) ?>" class="text-xs font-mono font-bold text-ink hover:text-accent underline flex items-center justify-between group">
                    <span id="temp-article-title">Температурные профили: как не перегреть плату</span>
                    <span class="group-hover:translate-x-1 transition-transform">→</span>
                  </a>
                </div>

                <div class="font-hand text-sm text-ink-muted/80 italic pt-1 border-t border-paper-border/60">
                  «Припой должен плавиться от тепла вывода и дорожки, а не от прямого касания жала»
                </div>

              </div>
            </div>
          </div>
        </div>

          <!-- Полноширинный интерактивный тренажёр (не растягивает правую колонку калькулятора!) -->
          <div id="temp-heatmap-container" class="mt-4 pt-4 border-t border-paper-border space-y-2.5" style="display:none;">
            <button type="button" id="toggle-sim-btn" class="w-full text-xs font-mono font-bold flex items-center justify-between p-2.5 rounded border border-paper-border bg-paper hover:bg-paper-subtle transition-all cursor-pointer" aria-expanded="false" aria-controls="temp-heatmap-body">
              <span class="flex items-center gap-2 uppercase text-ink">
                <span class="w-2 h-2 rounded-full bg-accent inline-block shrink-0"></span>
                Тренажёр: успеете ли расплавить припой за 3 сек?
              </span>
              <span id="toggle-sim-status" class="text-accent font-mono text-[11px] shrink-0">Открыть ↓</span>
            </button>

            <div id="temp-heatmap-body" class="p-4 rounded border border-paper-border wash-cyan hidden">
              <div class="tool-two-col items-start">
                <!-- Левая колонка: живая плата, шкала, 3 шага, кнопки -->
                <div class="space-y-2.5">
                  <div id="sim-verdict" class="p-2 rounded border border-paper-border bg-paper font-mono text-xs font-bold text-ink" aria-live="polite">
                    Отдельный опыт (обычная плата): нажмите «Приложить жало» и проверьте, успеет ли припой расплавиться за <span style="white-space: nowrap;">3,0&nbsp;с</span>.
                  </div>

                  <div class="space-y-1">
                    <div class="flex flex-wrap items-center justify-between gap-1 text-stamp font-mono" style="font-variant-numeric: tabular-nums;">
                      <span id="heatmap-tal-display" class="text-ink font-bold">Касание:&nbsp;<span style="white-space: nowrap;">0,0&nbsp;с</span> (учебный лимит&nbsp;<span style="white-space: nowrap;">≤3,0&nbsp;с</span>)</span>
                      <span id="heatmap-joint-temp" class="text-ink font-bold">Площадка:&nbsp;24&nbsp;°C (солидус&nbsp;183&nbsp;°C / ликвидус&nbsp;190&nbsp;°C)</span>
                    </div>
                    <div class="w-full rounded bg-paper border border-paper-border overflow-hidden" style="height: 10px;">
                      <div id="sim-progress-fill" class="transition-all" style="height: 100%; width: 0%; background-color: #42cad1;"></div>
                    </div>
                    <div class="flex justify-between gap-2 font-mono text-ink-muted" style="font-size: 11px;">
                      <span class="whitespace-nowrap">Твёрдый</span>
                      <span class="whitespace-nowrap text-center">Смочен<span class="hidden sm:inline"> — снимай!</span></span>
                      <span class="whitespace-nowrap text-right">&gt;3&nbsp;с<span class="hidden sm:inline"> лимит</span></span>
                    </div>
                  </div>

                  <div class="relative rounded overflow-hidden border border-paper-border bg-[#14161a]">
                    <canvas id="thermal-canvas" width="480" height="190" class="w-full block cursor-crosshair touch-none" style="width: 100%; height: auto; aspect-ratio: 480 / 190;" aria-label="Интерактивный тренажёр прогрева паяльной площадки"></canvas>
                    <div class="sr-only">
                      <span>Жало: <strong id="heatmap-tip-temp">290 °C</strong></span>
                      <span id="heatmap-pad-badge">Точка: холодная</span>
                    </div>
                  </div>

                  <div class="font-mono text-center" style="display: flex; flex-wrap: wrap; gap: 6px; font-size: 11px;">
                    <div id="sim-step-1" class="py-1 px-1.5 rounded border whitespace-nowrap font-bold" style="flex: 1 1 82px; background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">1. Приложи</div>
                    <div id="sim-step-2" class="py-1 px-1.5 rounded border whitespace-nowrap" style="flex: 1 1 82px; background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">2. Жди смачивания</div>
                    <div id="sim-step-3" class="py-1 px-1.5 rounded border whitespace-nowrap" style="flex: 1 1 82px; background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">3. Убери ≤3&nbsp;с</div>
                  </div>

                  <div class="flex flex-wrap items-center justify-between gap-2 font-mono" style="font-size: 11px; color: #0c0c0c;">
                    <span class="inline-flex items-center gap-1"><span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:#8b9299;border:1px solid #111;"></span>Холодный</span>
                    <span class="inline-flex items-center gap-1"><span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:#78d624;border:1px solid #111;"></span>Смочен (для SAC допустима матовость)</span>
                    <span class="inline-flex items-center gap-1"><span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:#f57ab0;border:1px solid #111;"></span>&gt;3&nbsp;с (лимит)</span>
                  </div>

                  <div class="flex flex-wrap items-stretch gap-2 pt-0.5">
                    <button type="button" id="sim-heat-btn" class="sim-btn w-full sm:w-auto sm:flex-1 py-1.5 px-3 rounded border border-paper-border bg-accent text-ink font-mono text-xs font-bold hover:bg-accent-hover active:scale-95 transition-all cursor-pointer shadow-xs select-none whitespace-nowrap" aria-pressed="false" title="Приложить жало к площадке или убрать его">
                      <span id="sim-heat-label">● Приложить жало</span>
                    </button>
                    <button type="button" id="sim-release-btn" class="sim-btn flex-1 sm:flex-none py-1.5 px-3 rounded border border-paper-border bg-paper hover:bg-paper-subtle text-ink font-mono text-xs font-bold transition-all cursor-pointer select-none whitespace-nowrap" title="Убрать жало и получить разбор результата">
                      Убрать жало
                    </button>
                    <button type="button" id="sim-reset-btn" class="sim-btn flex-1 sm:flex-none py-1.5 px-3 rounded border border-paper-border bg-paper hover:bg-paper-subtle text-ink-muted font-mono text-xs transition-all cursor-pointer select-none whitespace-nowrap" title="Остудить плату и начать заново">
                      Остудить
                    </button>
                  </div>
                </div>

                <!-- Правая колонка: готовые опыты, температура, тип платы, форма жала, подогрев, вывод -->
                <div class="space-y-3">
                  <div class="space-y-1">
                    <div class="text-stamp font-mono font-bold text-ink uppercase">Выберите готовый опыт или крутите сами:</div>
                    <div class="font-mono" style="display: flex; flex-wrap: wrap; gap: 6px; font-size: 11px;">
                      <button type="button" class="sim-preset-btn sim-btn py-1.5 px-1.5 rounded border border-paper-border bg-paper hover:bg-paper-subtle text-ink font-bold cursor-pointer transition-all whitespace-nowrap" style="flex: 1 1 82px;" data-load="smd_small" data-temp="270">SMD · 270°</button>
                      <button type="button" class="sim-preset-btn sim-btn py-1.5 px-1.5 rounded border border-paper-border bg-paper hover:bg-paper-subtle text-ink font-bold cursor-pointer transition-all whitespace-nowrap" style="flex: 1 1 82px;" data-load="smd_medium" data-temp="290">Плата · 290°</button>
                      <button type="button" class="sim-preset-btn sim-btn py-1.5 px-1.5 rounded border border-paper-border bg-paper hover:bg-paper-subtle text-ink font-bold cursor-pointer transition-all whitespace-nowrap" style="flex: 1 1 82px;" data-load="smd_large" data-temp="260">GND · 260° (холодный)</button>
                    </div>
                  </div>

                  <div class="grid grid-cols-1 gap-3 text-xs font-mono">
                    <div>
                      <div class="flex items-center justify-between gap-2 mb-1">
                        <label for="sim-tip-slider" class="font-bold text-ink">Температура паяльника</label>
                        <span id="sim-tip-val" class="font-bold text-ink px-1.5 py-0.5 rounded bg-paper border border-paper-border whitespace-nowrap shrink-0">290 °C</span>
                      </div>
                      <input type="range" id="sim-tip-slider" min="150" max="420" step="5" value="290" class="w-full cursor-pointer" />
                    </div>
                    <div>
                      <label for="sim-load-select" class="block font-bold text-ink mb-1">Тип платы (теплоотвод)</label>
                      <select id="sim-load-select" class="input-base font-mono text-xs py-1.5 w-full">
                        <option value="smd_small">Тонкая SMD-площадка (быстро)</option>
                        <option value="smd_medium" selected>Обычная плата / вывод (средне)</option>
                        <option value="smd_large">Толстый GND-полигон (медленно)</option>
                      </select>
                    </div>
                    <div>
                      <label for="sim-tip-shape" class="block font-bold text-ink mb-1">Форма жала паяльника</label>
                      <select id="sim-tip-shape" class="input-base font-mono text-xs py-1.5 w-full">
                        <option value="needle">Игла / конус 0.5 мм (узкий контакт)</option>
                        <option value="chisel" selected>Клин 2.4 мм (универсальное)</option>
                        <option value="knife">Широкий нож 4.0 мм (для GND)</option>
                      </select>
                    </div>
                    <label for="sim-preheat" class="flex items-center gap-2 p-2 rounded border border-paper-border bg-paper cursor-pointer select-none">
                      <input type="checkbox" id="sim-preheat" class="w-4 h-4 cursor-pointer shrink-0" />
                      <span class="font-bold text-ink leading-tight">Нижний подогрев платы (100 °C)</span>
                    </label>
                  </div>

                  <div id="sim-result-note" class="hidden p-2.5 rounded border border-paper-border bg-paper font-mono text-xs text-ink leading-relaxed" aria-live="polite"></div>

                  <p class="text-stamp font-mono text-ink-muted leading-tight">
                    Сравните дорожку SMD и широкий GND-полигон: медь прямо на экране уводит тепло в стороны — поэтому вместо 400 °C нужно широкое жало или подогрев.
                  </p>
                </div>
              </div>
            </div>
          </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P0 ИНСТРУМЕНТ 2: КОНФИГУРАТОР ПАЯЛЬНИКА (#iron)                      -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="iron" class="card-tool space-y-6 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="sketch-pill-gray text-ink font-mono text-xs font-bold">02 // КОНФИГУРАТОР ВЕРСТАКА</span>
              <span class="text-xs font-mono text-ink-muted hidden sm:inline-block">Спецификация оборудования</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-2 font-serif">Что купить для пайки?</h2>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">Ответьте на два вопроса, и мы подскажем оптимальный класс оборудования: от недорогого паяльника для дома до профессиональной станции.</p>
          </div>
          <div class="font-hand text-base text-ink-muted/80 italic hidden sm:block text-right rotate-[0.5deg]">
            «Подбор картриджа под теплоёмкость»
          </div>
        </div>

        <div class="tool-two-col">
          
          <!-- Selectors -->
          <div class="space-y-4">
            <div>
              <label for="iron-task" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">1. Что вы будете паять чаще всего?</label>
              <select id="iron-task" class="input-base font-mono">
                <option value="wire">Провода, кабели, бытовая пайка дома</option>
                <option value="boards_tht">Печатные платы (выводной THT монтаж)</option>
                <option value="smd" selected>Платы с SMD-деталями (ремонт электроники)</option>
                <option value="smd_fine">Прецизионный ремонт (0201, микроскоп)</option>
                <option value="connectors">Силовые разъемы (XT60, авто, дроны)</option>
                <option value="bga_rework">Замена BGA чипов (ноутбуки, видеокарты)</option>
                <option value="pipes">Медные водопроводные трубы</option>
              </select>
            </div>

            <div>
              <label for="iron-intensity" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">2. Как часто планируете паять?</label>
              <select id="iron-intensity" class="input-base font-mono">
                <option value="rare">Эпизодически (1–2 раза в месяц)</option>
                <option value="regular" selected>Регулярно (хобби, DIY, сборка плат)</option>
                <option value="daily">Ежедневно (проф. сервисный центр)</option>
              </select>
            </div>

            <!-- Avoid Alert -->
            <div id="iron-avoid-box" class="p-3 rounded border wash-rose flex items-start gap-2" style="display:none; border-color:#111111;">
              <svg class="w-4 h-4 text-ink shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <div>
                <div class="text-xs font-mono uppercase font-bold text-ink">Чего избегать:</div>
                <div id="iron-avoid-display" class="text-xs font-mono text-ink"></div>
              </div>
            </div>
          </div>

          <!-- Recommendation Spec Card -->
          <div class="p-5 rounded-lg border border-paper-border wash-cyan space-y-4 shadow-xs" aria-live="polite" role="status">
            <div>
              <span class="text-xs font-mono uppercase tracking-wider font-bold" style="color: #0b6b74;">Рекомендуемый класс оборудования:</span>
              <div id="iron-class-display" class="text-lg font-bold font-sans text-ink mt-0.5">
                Паяльная станция + термофен
              </div>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-paper-border text-xs font-mono">
              <div>
                <span class="block text-xs uppercase font-bold" style="color: #0c0c0c;">Термоконтроль:</span>
                <span id="iron-control-display" class="font-bold text-ink">Цифровой термостат (T12 / C245)</span>
              </div>
              <div>
                <span class="block text-xs uppercase font-bold" style="color: #0c0c0c;">Базовая форма жала:</span>
                <span id="iron-tip-display" class="font-bold text-ink">Скошенное 2,0&nbsp;мм / 45° (BC2); конус 0,2–0,5&nbsp;мм — для мелочи</span>
              </div>
            </div>

            <div class="pt-2 border-t border-paper-border text-xs font-mono">
              <span class="block text-xs uppercase font-bold mb-1" style="color: #0c0c0c;">Примеры оборудования (роль · мощность):</span>
              <div id="iron-presets-display" class="flex flex-wrap gap-1.5">
                <span class="px-2 py-0.5 rounded border font-bold" style="background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">[Паяльник] KSGER T12, БП 220&nbsp;В (~72&nbsp;Вт)</span>
                <span class="px-2 py-0.5 rounded border font-bold" style="background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">[Паяльник PRO] AiXun T3A, C245 (~200&nbsp;Вт)</span>
                <span class="px-2 py-0.5 rounded border font-bold" style="background: #ffffff; color: #0c0c0c; border-color: #0c0c0c;">[Фен] Quick 957D (~580&nbsp;Вт)</span>
              </div>
            </div>


            <div class="pt-2 border-t border-paper-border space-y-2">
              <div class="text-xs font-mono uppercase font-bold text-ink">Обязательный минимум на верстаке:</div>
              <ul id="iron-must-display" class="space-y-1"></ul>
            </div>

            <div class="pt-2 border-t border-paper-border space-y-1">
              <div class="text-xs font-mono uppercase font-bold" style="color: #0c0c0c;">Рекомендуемые расширения:</div>
              <ul id="iron-nice-display" class="space-y-1"></ul>
            </div>

            <p id="iron-note-display" class="text-xs font-mono italic pt-1" style="color: #0c0c0c;"></p>
            <div class="font-mono text-xs pt-2 border-t border-paper-border/60 space-y-1" style="color: #0c0c0c;">
              <p><strong>Ватты ≠ температура:</strong> мощность отвечает за скорость восстановления температуры под нагрузкой. Для массивных GND-полигонов нужны C245, широкое жало и нижний подогрев; T12 подходит для средних плат.</p>
              <a href="#temp" class="inline-block font-bold underline">Дальше: выставьте температуру в калькуляторе 01 →</a>
            </div>
          </div>

        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P0 ИНСТРУМЕНТ 3: ЧЕК-ЛИСТ ПОДГОТОВКИ И БЕЗОПАСНОСТИ (#checklist)        -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="checklist" class="card-tool space-y-6 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="sketch-pill-yellow text-ink font-mono text-xs font-bold">03 // ЧЕК-ЛИСТ ПАЙКИ</span>
              <span class="text-xs font-mono text-ink-muted hidden sm:inline-block">J-STD-001 · J-STD-004 · IEC 61340-5-1</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-2 font-serif">Чек-лист подготовки рабочего места и жала</h2>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">Пройдите шаги безопасности до старта и залудите жало сразу при первом разогреве.</p>
          </div>
          <div class="flex flex-wrap items-center gap-2 shrink-0 font-mono text-xs">
            <span id="checklist-progress" class="px-2.5 py-1 rounded font-bold whitespace-nowrap" style="background:#f5f5f7; color:#0c0c0c; border:1.5px solid #111111;" aria-live="polite">0 / 5 выполнено</span>
            <button type="button" id="checklist-reset-btn" class="btn btn-secondary text-xs px-2.5 py-1 cursor-pointer whitespace-nowrap" style="min-height:36px;">Сбросить</button>
          </div>
        </div>

        <div class="space-y-3 font-mono text-xs" id="checklist-items">
          <label class="flex items-start gap-3 p-3.5 rounded border border-paper-border bg-paper cursor-pointer hover:border-accent transition-colors">
            <input type="checkbox" class="mt-0.5 accent-[#FF6B2B] w-4 h-4 cursor-pointer">
            <span><strong>1. Антистатика (ESD):</strong> Надет ESD-браслет, коврик подключён к заземлению <strong>через резистор 1&nbsp;МОм</strong>, жало станции заземлено.</span>
          </label>
          <label class="flex items-start gap-3 p-3.5 rounded border border-paper-border bg-paper cursor-pointer hover:border-accent transition-colors">
            <input type="checkbox" class="mt-0.5 accent-[#FF6B2B] w-4 h-4 cursor-pointer">
            <span><strong>2. Вентиляция и глаза:</strong> Включена вытяжка (пары канифоли вредны при вдыхании); при демонтаже и обрезке выводов надеты защитные очки.</span>
          </label>
          <label class="flex items-start gap-3 p-3.5 rounded border border-paper-border bg-paper cursor-pointer hover:border-accent transition-colors">
            <input type="checkbox" class="mt-0.5 accent-[#FF6B2B] w-4 h-4 cursor-pointer">
            <span><strong>3. Безопасность питания:</strong> Плата обесточена (сеть 230&nbsp;В, ЛБП, USB, АКБ отключены), конденсаторы разряжены и проверены мультиметром (0&nbsp;В).</span>
          </label>
          <label class="flex items-start gap-3 p-3.5 rounded border border-paper-border bg-paper cursor-pointer hover:border-accent transition-colors">
            <input type="checkbox" class="mt-0.5 accent-[#FF6B2B] w-4 h-4 cursor-pointer">
            <span><strong>4. Выбор флюса:</strong> Нейтральный флюс (ROL0 / REL0 по J-STD-004 или No-Clean); кислотные флюсы запрещены, канифоль смыть ИПС.</span>
          </label>
          <label class="flex items-start gap-3 p-3.5 rounded border border-paper-border bg-paper cursor-pointer hover:border-accent transition-colors">
            <input type="checkbox" class="mt-0.5 accent-[#FF6B2B] w-4 h-4 cursor-pointer">
            <span><strong>5. Подготовка жала:</strong> Рядом латунная стружка / слегка влажная губка; жало залужено при первом разогреве (~190–220&nbsp;°C), защищая железное покрытие (Fe).</span>
          </label>
        </div>

        <div class="p-3 rounded border border-paper-border wash-amber font-mono text-xs" style="color: #0c0c0c;">
          <strong>После пайки (финал сессии):</strong> оставьте каплю припоя на кончике жала перед выключением, осмотрите швы (IPC-A-610) и вымойте руки с мылом (для ПОС-61).
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P0 ИНСТРУМЕНТ 4: ДЕРЕВО ДИАГНОСТИКИ ДЕФЕКТОВ (#defect)                 -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="defect" class="card-tool space-y-6 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="sketch-pill-yellow text-ink font-mono text-xs font-bold">04 // ДИАГНОСТИКА ДЕФЕКТОВ</span>
              <span class="text-xs font-mono text-ink-muted hidden sm:inline-block">IPC-A-610J · J-STD-001J · IPC-7711/7721</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-2 font-serif">Пайка не получилась. Что делать?</h2>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">Сначала одна проверка безопасности, затем выбор симптома — и мы по шагам найдём причину дефекта и способ исправления.</p>
            <div class="mt-3 flex items-center gap-2">
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">Средний</span>
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">~ 3 мин</span>
            </div>
          </div>
          <div class="flex flex-col sm:items-end gap-2">
            <div class="font-hand text-base text-ink-muted/80 italic hidden sm:block text-right rotate-[-1deg]">
              «Пошаговое устранение первопричины»
            </div>
            <button type="button" id="defect-restart-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded font-mono text-xs border border-paper-border bg-paper hover:border-ink transition-colors text-ink shadow-2xs" style="display:none;">
              <svg class="w-3.5 h-3.5 text-ink shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
              <span>Начать сначала</span>
            </button>
          </div>
        </div>

        <!-- Dynamic Decision Tree Container -->
        <div id="defect-tree-container" aria-live="polite" class="min-h-[220px]">
          <!-- Rendered dynamically by workbench.js -->
        </div>
      </section>


      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P1 ИНСТРУМЕНТ 5: КАЛЬКУЛЯТОР ДОЗИРОВКИ ПАСТЫ И ФЛЮСА (#calculator)    -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="calculator" class="card-tool relative space-y-6 bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="sketch-pill-gray text-ink font-mono text-xs font-bold">05 // ДОЗИРОВКА МАТЕРИАЛОВ</span>
              <span class="font-hand text-accent font-bold text-lg hidden sm:inline-flex items-center gap-1.5 italic rotate-[-1deg]">
                «Апертурный расчёт (Indium Corp)»
              </span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-2 font-serif">Сколько пасты или флюса наносить?</h2>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">Рассчитайте точную дозировку пасты или флюса для вашей платы, чтобы избежать замыканий из-за избытка материала.</p>
            <div class="mt-3 flex items-center gap-2">
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">Инженерный</span>
              <span class="px-2 py-0.5 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted">~ 2 мин</span>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded text-xs font-mono bg-paper-subtle border border-paper-border text-ink-muted whitespace-nowrap">IPC-7525C · Indium Greely</span>
          </div>
        </div>

        <!-- Presets bar -->
        <div class="space-y-2">
          <div class="flex items-center justify-between">
            <span class="text-xs font-mono font-semibold text-ink-muted uppercase">Быстрые пресеты зон монтажа:</span>
            <span class="text-xs font-mono text-ink-faint">Нажмите, чтобы подставить</span>
          </div>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="preset-btn px-3 py-1.5 rounded text-xs font-mono border border-paper-border bg-paper hover:border-accent text-ink transition-colors shadow-2xs" data-area="9">Arduino Nano (9 см²)</button>
            <button type="button" class="preset-btn px-3 py-1.5 rounded text-xs font-mono border border-paper-border bg-paper hover:border-accent text-ink transition-colors shadow-2xs" data-area="18">ESP32 DevKit (18 см²)</button>
            <button type="button" class="preset-btn active px-3 py-1.5 rounded text-xs font-mono border border-accent bg-paper font-bold text-accent transition-colors shadow-2xs" data-area="35">GPU VRAM (35 см²)</button>
            <button type="button" class="preset-btn px-3 py-1.5 rounded text-xs font-mono border border-paper-border bg-paper hover:border-accent text-ink transition-colors shadow-2xs" data-area="120">ATX зона VRM/SMD (120 см²)</button>
          </div>
        </div>

        <!-- Workbench Grid: Controls + Sticky Note Result -->
        <div id="calc-workbench-grid" style="display:flex; flex-direction:column; gap:1.5rem;">
          <div style="display:grid; grid-template-columns:1fr; gap:1.5rem; align-items:start;">
            <div id="calc-workbench-grid-inner" style="display:contents;">

              <!-- Controls column -->
              <div style="display:flex; flex-direction:column; gap:1.25rem;">
                <!-- Area Control -->
                <div style="padding:1rem; border-radius:var(--radius-md); background:var(--color-paper-subtle); border:1px solid var(--color-paper-border);">
                  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:0.75rem;">
                    <label for="flux-area-slider" style="font-size:var(--text-xs); font-family:monospace; font-weight:700; text-transform:uppercase; color:var(--color-ink); letter-spacing:0.05em;">Площадь монтажной зоны:</label>
                    <div style="display:flex; align-items:center; gap:6px;">
                      <input type="number" id="flux-area" aria-label="Площадь монтажной зоны, см²" value="35" min="1" max="500" style="width:72px; padding:4px 8px; text-align:right; border-radius:var(--radius-md); background:var(--color-paper); border:1px solid var(--color-paper-border-dark); color:var(--color-ink); font-family:monospace; font-size:14px; font-weight:700; outline:none;"/>
                      <span style="font-size:var(--text-xs); font-family:monospace; font-weight:700; color:var(--color-ink-muted);">см²</span>
                    </div>
                  </div>
                  <input type="range" id="flux-area-slider" min="1" max="200" value="35" class="range-slider" style="width:100%; cursor:pointer; margin-bottom:0.5rem;"/>
                  <div style="display:flex; justify-content:space-between; font-size:var(--text-stamp); font-family:monospace; color:var(--color-ink-faint);">
                    <span>1 см²</span>
                    <span>50 см²</span>
                    <span>100 см²</span>
                    <span>200 см²</span>
                  </div>
                </div>

                <!-- Chemistry Selector -->
                <div>
                  <label for="flux-type" style="display:block; font-size:var(--text-xs); font-family:monospace; font-weight:700; text-transform:uppercase; color:var(--color-ink); margin-bottom:8px; letter-spacing:0.05em;">Материал и технология нанесения:</label>
                  <select id="flux-type" style="width:100%; padding:10px 14px; border-radius:var(--radius-md); background:var(--color-paper); border:1px solid var(--color-paper-border-dark); color:var(--color-ink); font-family:monospace; font-size:var(--text-sm); outline:none;">
                    <option value="paste_sac" selected>Паяльная паста SAC305 (Sn96.5Ag3Cu0.5, 88.5% металла) — трафарет</option>
                    <option value="paste_sn63">Паяльная паста Sn63Pb37 (эвтектика, 90% металла) — трафарет</option>
                    <option value="bga_nc">Безотмывочный гель BGA (NC-559 / ROL0) — тонкий слой 50–70 мкм</option>
                    <option value="smd_rma">Канифольный гель средней активности RMA (ROM1) — кисть/дозатор</option>
                    <option value="clean_ws">Водосмывной флюс высокой активности WS (ORH1) — смыв водой</option>
                  </select>
                </div>

                <!-- Stencil Thickness Control (shown for solder pastes) -->
                <div id="stencil-thickness-group">
                  <label for="stencil-thickness" style="display:block; font-size:var(--text-xs); font-family:monospace; font-weight:700; text-transform:uppercase; color:var(--color-ink); margin-bottom:8px; letter-spacing:0.05em;">Толщина трафарета (высота столбика пасты, апертура 18%):</label>
                  <select id="stencil-thickness" style="width:100%; padding:10px 14px; border-radius:var(--radius-md); background:var(--color-paper); border:1px solid var(--color-paper-border-dark); color:var(--color-ink); font-family:monospace; font-size:var(--text-sm); outline:none;">
                    <option value="100">100 мкм (0.10 мм — тонкий шаг, QFN, BGA 0.5 мм)</option>
                    <option value="120" selected>120 мкм (0.12 мм — стандартный SMD монтаж 0603/SOIC/QFP)</option>
                    <option value="130">130 мкм (0.13 мм — универсальный стандарт)</option>
                    <option value="150">150 мкм (0.15 мм — силовые платы, компоненты 0805–1206, разъёмы)</option>
                  </select>
                </div>

                <!-- Batch multiplier -->
                <div>
                  <span class="block text-xs font-mono font-bold uppercase text-ink mb-2 tracking-[0.05em]">Объём партии плат:</span>
                  <div style="display:flex; flex-wrap:wrap; gap:8px;">
                    <button type="button" class="batch-btn" data-qty="1" style="padding:6px 12px; border-radius:var(--radius-md); font-size:var(--text-xs); font-family:monospace; font-weight:700; border:1.5px solid var(--snyusya-border,#111111); background:var(--snyusya-amber,#ffc700); color:#0c0c0c; cursor:pointer;">1 плата</button>
                    <button type="button" class="batch-btn" data-qty="5" style="padding:6px 12px; border-radius:var(--radius-md); font-size:var(--text-xs); font-family:monospace; border:1px solid var(--color-paper-border); background:var(--color-paper); color:var(--color-ink); cursor:pointer;">5 плат</button>
                    <button type="button" class="batch-btn" data-qty="10" style="padding:6px 12px; border-radius:var(--radius-md); font-size:var(--text-xs); font-family:monospace; border:1px solid var(--color-paper-border); background:var(--color-paper); color:var(--color-ink); cursor:pointer;">10 плат</button>
                    <button type="button" class="batch-btn" data-qty="50" style="padding:6px 12px; border-radius:var(--radius-md); font-size:var(--text-xs); font-family:monospace; border:1px solid var(--color-paper-border); background:var(--color-paper); color:var(--color-ink); cursor:pointer;">50 плат (серия)</button>
                  </div>
                </div>
              </div>

              <!-- Specification Card (Engineer's Memo) -->
              <div>
                <div id="engineer-memo" class="p-5 rounded-lg border border-paper-border bg-paper-subtle space-y-4 shadow-xs transition-all" aria-live="polite" role="status">
                  <!-- Header -->
                  <div class="flex items-center justify-between pb-3 border-b border-paper-border">
                    <span class="inline-flex items-center gap-2">
                      <svg class="w-4 h-4 text-accent shrink-0 inline-block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="17" x2="12" y2="22"/><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h1a1 1 0 0 0 0-2H8a1 1 0 0 0 0 2h1v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24Z"/></svg>
                      <span class="font-mono text-xs font-bold uppercase tracking-wider text-ink">ТЕХНОЛОГИЧЕСКИЙ РЕГЛАМЕНТ</span>
                    </span>
                    <span class="font-mono text-xs font-bold text-ink-muted uppercase tracking-wider px-2 py-0.5 rounded border border-paper-border bg-paper">IPC-A-610</span>
                  </div>

                  <!-- Dosage highlight -->
                  <div>
                    <div class="text-xs font-mono font-bold uppercase text-ink-muted mb-1">Рекомендуемая дозировка:</div>
                    <div class="flex items-baseline gap-2 flex-wrap">
                      <span id="res-volume" class="font-mono text-3xl sm:text-4xl font-bold text-accent leading-none">~0.18 мл</span>
                      <span id="batch-note" class="text-xs font-mono text-ink-faint">(на 1 плату)</span>
                    </div>
                  </div>

                  <!-- Hand-drawn PCB sketch card -->
                  <div class="p-3 rounded border border-paper-border bg-paper flex items-center gap-3">
                    <svg id="pcb-svg" width="70" height="70" viewBox="0 0 80 80" fill="none"
                         stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                         class="text-ink-muted shrink-0 transition-all duration-200" style="display:block; opacity:0.85;">
                      <rect x="5" y="5" width="70" height="70" rx="3" stroke-width="1.4" stroke-dasharray="2.5 1.5" fill="none"/>
                      <circle cx="12" cy="12" r="2.2" stroke-width="1.1" fill="none"/>
                      <circle cx="68" cy="12" r="2.2" stroke-width="1.1" fill="none"/>
                      <circle cx="12" cy="68" r="2.2" stroke-width="1.1" fill="none"/>
                      <circle cx="68" cy="68" r="2.2" stroke-width="1.1" fill="none"/>
                      <rect x="26" y="26" width="28" height="28" rx="2" stroke-width="1.4" stroke-dasharray="3 1.5" fill="none"/>
                      <circle cx="33" cy="33" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="40" cy="33" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="47" cy="33" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="33" cy="40" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="40" cy="40" r="1.8" fill="var(--color-accent)" stroke="none" opacity="0.9"/>
                      <circle cx="47" cy="40" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="33" cy="47" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="40" cy="47" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <circle cx="47" cy="47" r="1.3" fill="currentColor" stroke="none" opacity="0.6"/>
                      <line x1="5" y1="33" x2="26" y2="33" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="5" y1="40" x2="26" y2="40" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="5" y1="47" x2="26" y2="47" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="54" y1="33" x2="75" y2="33" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="54" y1="40" x2="75" y2="40" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="54" y1="47" x2="75" y2="47" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="33" y1="5" x2="33" y2="26" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="47" y1="5" x2="47" y2="26" stroke-width="0.9" stroke-dasharray="1.5 1.2"/>
                      <line x1="5" y1="77" x2="75" y2="77" stroke-width="0.7" stroke-dasharray="1 1" opacity="0.5"/>
                      <line x1="5" y1="74" x2="5" y2="80" stroke-width="0.7" opacity="0.5"/>
                      <line x1="75" y1="74" x2="75" y2="80" stroke-width="0.7" opacity="0.5"/>
                    </svg>
                    <div>
                      <div class="text-stamp font-mono uppercase font-bold text-ink-muted mb-0.5">Зарисовка платы:</div>
                      <div id="pcb-dimensions" class="text-xs font-mono font-bold text-ink">59 × 59 мм (35 см²)</div>
                      <div class="text-stamp font-mono text-ink-faint mt-0.5">↑ масштаб к площади</div>
                    </div>
                  </div>

                  <!-- Process description -->
                  <p id="res-desc" class="text-xs font-mono text-ink-muted leading-relaxed">
                    Для 35 см² при BGA реболлинге наносите тонкий слой 50-70 мкм. Избыток вызывает кипение и сдвиг чипа.
                  </p>

                  <!-- Wash tip -->
                  <div class="p-3 rounded border border-paper-border bg-paper flex items-start gap-2 text-xs font-mono">
                    <svg class="w-4 h-4 text-accent shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span id="wash-tip" class="leading-normal">Отмывка: опциональна (No-Clean)</span>
                  </div>

                  <!-- Action copy button -->
                  <div>
                    <button type="button" id="copy-flux-btn" class="w-full inline-flex items-center justify-center gap-2 px-3 py-2.5 rounded text-xs font-mono font-bold border border-paper-border-dark bg-paper text-ink hover:border-ink transition-colors cursor-pointer shadow-xs">
                      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" class="shrink-0" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/>
                      </svg>
                      <span id="copy-flux-text" aria-live="polite">Скопировать регламент (дозировка и отмывка)</span>
                    </button>
                  </div>

                  <div class="font-hand text-sm text-ink-muted/80 italic pt-1 border-t border-paper-border/60">
                    «Меньше флюса — меньше грязи и паразитных утечек по высокой частоте»
                  </div>
                </div>
              </div>

            </div><!-- /#calc-workbench-grid-inner -->
          </div>
        </div>

        <!-- Bottom: Chemical Comparison Matrix -->
        <div class="pt-4 border-t border-paper-border space-y-3">
          <div class="flex items-center justify-between">
            <span class="text-xs font-mono font-bold uppercase text-ink">Сравнение расхода по типам химии для текущей зоны (<span id="matrix-area" class="text-accent">35 см²</span>):</span>
            <span class="text-xs font-mono text-ink-faint">Мгновенный пересчёт</span>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="p-3 rounded border border-paper-border bg-paper-subtle space-y-1">
              <div class="text-xs font-mono text-ink-muted uppercase">Гель BGA (ROL0)</div>
              <div id="matrix-bga" class="text-sm font-mono font-bold text-ink">0.21 мл</div>
            </div>
            <div class="p-3 rounded border border-paper-border bg-paper-subtle space-y-1">
              <div class="text-xs font-mono text-ink-muted uppercase">RMA канифоль (ROM1)</div>
              <div id="matrix-rma" class="text-sm font-mono font-bold text-ink">0.28 мл</div>
            </div>
            <div class="p-3 rounded border border-paper-border bg-paper-subtle space-y-1">
              <div class="text-xs font-mono text-ink-muted uppercase">Паста SAC305 (120 мкм)</div>
              <div id="matrix-paste" class="text-sm font-mono font-bold text-ink">0.37 г</div>
            </div>
            <div class="p-3 rounded border border-paper-border bg-paper-subtle space-y-1">
              <div class="text-xs font-mono text-ink-muted uppercase">Водосмывной WS (ORH1)</div>
              <div id="matrix-ws" class="text-sm font-mono font-bold text-ink">0.21 мл</div>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P1 ИНСТРУМЕНТ 6: СЕЛЕКТОР ФЛЮСА (#flux-selector)                       -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="flux-selector" class="card-tool space-y-6 mt-8 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <span id="flux" class="sr-only" aria-hidden="true"></span>
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="text-xs font-mono font-bold text-accent uppercase tracking-wider">06 // ПОДБОР ФЛЮСА</span>
              <span class="sketch-pill-yellow">ГОСТ Р МЭК 61190-1-1</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-1 font-serif">Какой флюс выбрать для работы?</h2>
            <p class="text-sm text-ink-muted mt-2">Ответьте на три вопроса, чтобы подобрать подходящий класс флюса и узнать требования к очистке платы.</p>
            <div class="mt-3 flex items-center gap-2 flex-wrap">
              <span class="sketch-pill-gray">J-STD-004D</span>
              <span class="sketch-pill-gray">~ 1 мин</span>
              <span class="font-hand text-base text-amber-800 dark:text-amber-400 font-semibold tracking-wide ml-2">«Флюс активируется теплом, смывается дисциплиной»</span>
            </div>
          </div>
          <div class="text-xs font-mono text-ink-faint hidden sm:block text-right">Стандарты IPC-A-610 / J-STD-001</div>
        </div>
        
        <div class="tool-two-col">
          <div class="space-y-4">
            <!-- 1-Click Quick Presets -->
            <div class="p-2.5 rounded bg-paper-subtle/80 border border-paper-border space-y-1.5">
              <span class="text-xs font-mono font-bold text-accent uppercase tracking-wider block">Быстрый подбор в 1 клик:</span>
              <div class="flex items-center gap-1.5 flex-wrap">
                <button type="button" class="flux-quick-chip px-2.5 py-1 text-xs font-mono rounded bg-paper border border-paper-border hover:border-accent hover:text-accent font-semibold transition-all active:scale-95 cursor-pointer shadow-xs" data-metal="enig_cu" data-process="manual_smd" data-wash="noclean">Плата / SMD</button>
                <button type="button" class="flux-quick-chip px-2.5 py-1 text-xs font-mono rounded bg-paper border border-paper-border hover:border-accent hover:text-accent font-semibold transition-all active:scale-95 cursor-pointer shadow-xs" data-metal="enig_cu" data-process="tht_wire" data-wash="noclean">Провода / THT</button>
                <button type="button" class="flux-quick-chip px-2.5 py-1 text-xs font-mono rounded bg-paper border border-paper-border hover:border-accent hover:text-accent font-semibold transition-all active:scale-95 cursor-pointer shadow-xs" data-metal="osp_oxidized" data-process="manual_smd" data-wash="alcohol">Окислы / Ремонт</button>
              </div>
            </div>

            <div>
              <label for="flux-metal" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">1. В каком состоянии плата и детали?</label>
              <select id="flux-metal" class="input-base font-mono">
                <option value="enig_cu">Новая плата, чистые контакты (ENIG / HASL)</option>
                <option value="osp_oxidized">Окисленная медь / плата после хранения</option>
                <option value="steel_nickel">Сталь, нержавейка, никель, экраны</option>
                <option value="aluminum">Алюминиевые провода или радиаторы</option>
              </select>
            </div>
            <div>
              <label for="flux-process" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">2. Как именно вы будете паять?</label>
              <select id="flux-process" class="input-base font-mono">
                <option value="manual_smd">Ручной ремонт SMD / пайка феном</option>
                <option value="tht_wire">Провода, разъёмы и выводные детали (THT)</option>
                <option value="stencil">Паста через трафарет (для печи)</option>
                <option value="heavy">Толстые провода и массивные клеммы</option>
              </select>
            </div>
            <div>
              <label for="flux-wash" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">3. Будете ли вы отмывать плату после пайки?</label>
              <select id="flux-wash" class="input-base font-mono">
                <option value="noclean">Нет — оставить как есть (No-Clean)</option>
                <option value="alcohol">Да — смывка или ИПС</option>
                <option value="diwater">Да — УЗ-ванна с водой</option>
              </select>
            </div>
          </div>
          
          <div class="p-5 rounded-lg border border-paper-border bg-paper-subtle space-y-4 flex flex-col justify-center shadow-xs" aria-live="polite" role="status">

            <div>
              <span class="text-xs font-mono uppercase tracking-wider font-bold" style="color: #0b6b74;">Рекомендуемый класс (ГОСТ Р МЭК 61190-1-1 / J-STD-004D):</span>
              <div id="flux-code-display" class="text-2xl font-bold font-mono text-ink mt-0.5" style="font-variant-numeric: slashed-zero;">ROL0</div>
              <div id="flux-title-display" class="text-xs font-mono font-bold text-ink mt-1">Гель ROL0: Amtech NC-559-V2-TF (жидкий ORL0: Kester 959T)</div>
            </div>

            <div class="space-y-1.5 pt-2 border-t border-paper-border">
              <span class="text-xs font-mono uppercase tracking-wider text-ink-muted font-bold">Регламент очистки (J-STD-001J / IPC-A-610J):</span>
              <p id="flux-wash-display" class="text-xs font-mono text-ink leading-relaxed">
                <strong>RO</strong> — канифоль · <strong>L</strong> — низкая активность · <strong>0</strong> — &lt;0,05% галоген-ионов (не гарантия halogen-free). Остатки <em>No-Clean</em> допустимы только по TDS продукта; для ВЧ, высокоомных цепей и перед лаком нужна совместимая смывка. <strong>Кислотные (IN) флюсы для электроники запрещены.</strong>
              </p>
            </div>

            <div id="flux-warn-box" class="p-3 rounded border wash-amber flex items-start gap-2" style="display:none; border-color:#111111;">
              <svg class="w-4 h-4 text-ink shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
              <span id="flux-warn-display" class="text-xs font-mono text-ink leading-normal"></span>
            </div>

            <div id="flux-article-link" class="pt-3 border-t border-paper-border">
              <a href="<?= esc_url($site_root . 'gid-po-flyusam/') ?>" class="inline-flex items-center gap-1.5 text-xs font-mono text-accent font-bold hover:underline">
                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-0.5-.05"/><path d="M6 2v17.5a2.5 2.5 0 0 1 2.5-2.5H20"/></svg>
                <span>Читать подробный гид по флюсам</span>
              </a>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P1 ИНСТРУМЕНТ 4.2: РАСХОД ПРИПОЯ (#solder-consumption)                 -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="solder-consumption" class="card-tool space-y-6 mt-8 mb-8 relative bg-paper border border-paper-border rounded-lg p-5 sm:p-7 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-paper-border">
          <div>
            <div class="flex items-center gap-3">
              <span class="text-xs font-mono font-bold text-ink uppercase tracking-wider pill-pink px-2 py-0.5 rounded">07 // РАСХОД МАТЕРИАЛОВ</span>
              <span class="sketch-pill-gray">Сборщику</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-bold text-ink mt-1 font-serif">Сколько припоя уйдет на работу?</h2>
            <p class="text-sm text-ink-muted mt-2">Оцените расход проволочного припоя перед началом большой сборки, чтобы не пришлось докупать катушку в середине процесса.</p>
            <div class="mt-3 flex items-center gap-2 flex-wrap">
              <span class="sketch-pill-gray">~ 1 мин</span>
              <span class="font-hand text-base text-ink-muted font-semibold tracking-wide ml-2">«Закладывайте +15% на обрезки и очистку жала»</span>
            </div>
          </div>
          <div class="text-xs font-mono text-ink-faint hidden sm:block text-right">Запас +15%</div>
        </div>
        
        <div class="tool-two-col">
          <div class="space-y-4">
            <div>
              <label for="cons-type" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">Что именно паяем?</label>
              <select id="cons-type" class="input-base font-mono">
                <option value="tht">Обычные детали с ножками в отверстия (THT)</option>
                <option value="smd">SMD компоненты (дозирование проволоки вручную)</option>
                <option value="wire">Сращивание и лужение проводов</option>
              </select>
            </div>
            <div>
              <label for="cons-diam" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">Какой толщины проволока припоя?</label>
              <select id="cons-diam" class="input-base font-mono">
                <option value="0.5">0.5 мм</option>
                <option value="0.8" selected>0.8 мм (стандарт)</option>
                <option value="1.0">1.0 мм</option>
              </select>
            </div>
            <div>
              <label for="cons-alloy" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">Марка сплава (плотность)</label>
              <select id="cons-alloy" class="input-base font-mono">
                <option value="pos61" selected>ПОС-61 (8.52 г/см³)</option>
                <option value="sn63pb37">Sn63Pb37 (8.40 г/см³)</option>
                <option value="pos40">ПОС-40 (9.30 г/см³)</option>
                <option value="sac305">SAC305 (7.38 г/см³)</option>
                <option value="sn42bi58">Sn42Bi58 (8.56 г/см³)</option>
              </select>
            </div>
            <div>
              <label for="cons-core" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">Флюс-сердечник (ГОСТ 21931: 1–3% по массе)</label>
              <select id="cons-core" class="input-base font-mono">
                <option value="0">Без флюса (сплошная проволока, 0%)</option>
                <option value="1.5">Трубчатый с канифолью (1.5%)</option>
                <option value="2.0" selected>Трубчатый стандартный (2.0%)</option>
                <option value="2.5">Трубчатый обильный (2.5%)</option>
              </select>
            </div>
            <div>
              <label for="cons-count" class="block text-xs font-mono font-bold uppercase text-ink mb-1.5">Сколько всего точек (или стыков) нужно запаять?</label>
              <input type="number" id="cons-count" value="100" min="1" max="10000" class="input-base font-mono">
            </div>
          </div>
          
          <div class="p-5 rounded-lg border border-paper-border wash-amber shadow-xs space-y-4 flex flex-col justify-center relative" aria-live="polite" role="status">
            <div class="text-center">
              <span class="text-xs font-mono uppercase tracking-wider text-ink-muted font-bold block mb-2">Ориентировочный расход:</span>
              <div id="cons-length" class="text-3xl font-bold font-mono text-ink">
                ~ 120 см
              </div>
              <div id="cons-weight" class="text-sm font-mono text-ink-muted mt-1">
                Вес: ~ 4.5 г
              </div>
              <div id="cons-density-note" class="text-xs font-mono text-ink-faint mt-1">
                Эффективная плотность: ~7.49 г/см³
              </div>
            </div>
            <div class="pt-3 border-t border-paper-border text-center">
              <a href="<?= esc_url($site_root . 'temperaturnye-profili/') ?>" class="inline-flex items-center gap-1.5 text-xs font-mono text-accent font-bold hover:underline">
                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-0.5-.05"/><path d="M6 2v17.5a2.5 2.5 0 0 1 2.5-2.5H20"/></svg>
                <span>Как правильно дозировать припой</span>
              </a>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <!-- P1 ИНСТРУМЕНТ 5: РЕЕСТР СПЛАВОВ И ПРИПОЕВ (#table, #solder-table)        -->
      <!-- ═══════════════════════════════════════════════════════════════════════ -->
      <section id="table" class="scroll-mt-20 card-tool section-frame space-y-6 relative">
        <a id="solder-table" class="block absolute -top-24 pointer-events-none" aria-hidden="true"></a>
        <div class="section-tab">08 // СПРАВОЧНИК МЕТАЛЛОВ (ГОСТ 21930-76)</div>
        <div class="section-box space-y-5">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-paper-border">
            <div>
              <h2 class="text-xl font-bold text-ink font-sans m-0">Реестр сплавов и температур плавления</h2>
              <span class="font-mono text-xs text-ink-muted">IPC J-STD-006C &amp; ГОСТ</span>
            </div>
            <div class="w-full sm:w-80 flex items-center gap-2">
              <input type="text" id="solder-search" aria-label="Поиск по реестру сплавов и припоев" placeholder="Поиск (ПОС-61, SAC305, 183°C)..." class="input-base font-mono text-xs flex-1"/>
              <button type="button" id="solder-reset-btn" class="btn btn-secondary text-xs px-2.5 py-1.5 whitespace-nowrap hidden" title="Сбросить поиск и фильтры">✕ Сброс</button>
            </div>
          </div>

          <div class="tech-table-wrap">
            <table id="solder-table-grid" class="tech-table w-full text-left font-mono text-xs border-collapse">
            <thead>
              <tr class="border-b border-paper-border bg-paper-subtle text-ink">
                <th class="py-2.5 px-3">Марка сплава</th>
                <th class="py-2.5 px-3">Химический состав</th>
                <th class="py-2.5 px-3">T° солидус / ликвидус</th>
                <th class="py-2.5 px-3">Стандарт</th>
                <th class="py-2.5 px-3">Применение</th>
              </tr>
            </thead>
            <tbody id="solder-tbody" class="divide-y divide-paper-border text-ink-muted">
              <?php foreach ($SOLDER_DATA as $solder): ?>
                <tr class="hover:bg-paper-subtle/50 transition-colors">
                  <td class="py-2.5 px-3 font-bold text-ink whitespace-nowrap">
                    <?= e($solder['name']) ?>
                    <?php if ($solder['type'] === 'leadfree'): ?>
                      <span class="rohs-tag rohs-yes ml-1">RoHS</span>
                    <?php elseif ($solder['type'] === 'lowtemp'): ?>
                      <span class="ml-1 px-1.5 py-0.5 rounded text-xs font-mono font-bold" style="background:#ffc700; color:#0c0c0c; border:1px solid #111111;">Низкотемп.</span>
                    <?php else: ?>
                      <span class="rohs-tag rohs-no ml-1">Pb</span>
                    <?php endif; ?>
                  </td>
                  <td class="py-2.5 px-3">
                    <?php
                    $comps = [];
                    if (!empty($solder['sn_range'])) {
                        $comps[] = $solder['sn_range'] . '% Sn';
                    } elseif ($solder['sn_pct'] > 0) {
                        $comps[] = $solder['sn_pct'] . '% Sn';
                    }
                    if ($solder['pb_pct'] > 0) {
                        $comps[] = (!empty($solder['sn_range']) && $solder['id'] === 'pos61' ? 'ост. Pb (39–41%)' : $solder['pb_pct'] . '% Pb');
                    }
                    if ($solder['ag_pct'] > 0) $comps[] = $solder['ag_pct'] . '% Ag';
                    if ($solder['bi_pct'] > 0) $comps[] = $solder['bi_pct'] . '% Bi';
                    if ($solder['cu_pct'] > 0) $comps[] = $solder['cu_pct'] . '% Cu';
                    if (!empty($solder['other'])) $comps[] = $solder['other'];
                    echo implode(', ', $comps);
                    ?>
                  </td>
                  <td class="py-2.5 px-3 font-bold text-ink">
                    <?php if ($solder['t_melt_min'] === $solder['t_melt_max']): ?>
                      <?= $solder['t_melt_min'] ?> °C
                    <?php else: ?>
                      <?= $solder['t_melt_min'] ?> – <?= $solder['t_melt_max'] ?> °C
                    <?php endif; ?>
                  </td>
                  <td class="py-2.5 px-3">
                    <span class="px-1.5 py-0.5 rounded bg-paper border border-paper-border text-xs">
                      <?= e($solder['std']) ?>
                    </span>
                  </td>
                  <td class="py-2.5 px-3">
                    <?= e(implode(', ', array_slice($solder['uses'], 0, 2))) ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

          <!-- Интерактивное сравнение 2 сплавов бок о бок -->
          <div class="p-4 rounded-lg border border-paper-border wash-sage space-y-3" id="alloy-compare-box">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h3 class="text-sm font-mono font-bold uppercase text-ink m-0">Сравнение двух сплавов и совместимость</h3>
              <span class="text-xs font-mono text-ink-muted">SSOT: materials-registry.php</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="alloy-compare-a" class="block text-xs font-mono text-ink-muted mb-1">Сплав А</label>
                <select id="alloy-compare-a" class="input-base font-mono text-xs">
                  <?php foreach ($SOLDER_DATA as $s): ?>
                    <option value="<?= e($s['id']) ?>"<?= $s['id'] === 'pos61' ? ' selected' : '' ?>><?= e($s['name']) ?> (<?= $s['t_melt_min'] === $s['t_melt_max'] ? $s['t_melt_min'] : $s['t_melt_min'] . '–' . $s['t_melt_max'] ?> °C)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label for="alloy-compare-b" class="block text-xs font-mono text-ink-muted mb-1">Сплав Б</label>
                <select id="alloy-compare-b" class="input-base font-mono text-xs">
                  <?php foreach ($SOLDER_DATA as $s): ?>
                    <option value="<?= e($s['id']) ?>"<?= $s['id'] === 'sac305' ? ' selected' : '' ?>><?= e($s['name']) ?> (<?= $s['t_melt_min'] === $s['t_melt_max'] ? $s['t_melt_min'] : $s['t_melt_min'] . '–' . $s['t_melt_max'] ?> °C)</option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div id="alloy-compare-result" class="grid grid-cols-1 sm:grid-cols-3 gap-2 font-mono text-xs" aria-live="polite"></div>
            <div id="alloy-compare-warn" class="p-2.5 rounded border text-xs font-mono hidden"></div>
          </div>
        </div>
      </section>

      <!-- СВЯЗАННЫЕ СТАТЬИ БАЗЫ ЗНАНИЙ (ИНФОРМАЦИОННЫЙ МОСТ ВЕРСТАК -> ЖУРНАЛ) -->
      <section class="section-frame">
        <div class="section-tab section-tab--articles">База знаний журнала</div>
        <div class="section-box section-box--articles space-y-4">
          <div class="flex items-end justify-between flex-wrap gap-2">
            <h2 class="text-xl sm:text-2xl font-bold text-ink font-sans m-0">
              Теоретическая база к расчётам верстака
            </h2>
            <a href="<?= esc_url(tchp_get_articles_url()) ?>" class="text-xs font-mono text-ink underline font-bold">
              Все статьи журнала →
            </a>
          </div>

          <div class="grid-2">
            <a href="<?= esc_url($site_root . 'temperaturnye-profili/') ?>" class="tool-card">
              <div class="tool-card__left">
                <div>
                  <div class="article-card__meta">[ОСНОВЫ]</div>
                  <div class="tool-title">Температурные профили: как не перегреть плату</div>
                  <div class="tool-desc">Теплоёмкость текстолита и кривые нагрева для BGA-монтажа.</div>
                </div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>

            <a href="<?= esc_url($site_root . 'gid-po-flyusam/') ?>" class="tool-card">
              <div class="tool-card__left">
                <div>
                  <div class="article-card__meta">[МАТЕРИАЛЫ]</div>
                  <div class="tool-title">Гид по флюсам: RMA, NC и no-clean в шприце</div>
                  <div class="tool-desc">Какой флюс оставить, а какой обязательно смыть с платы.</div>
                </div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>

            <a href="<?= esc_url($site_root . 'zhala-payalnika/') ?>" class="tool-card">
              <div class="tool-card__left">
                <div>
                  <div class="article-card__meta">[ИНСТРУМЕНТЫ]</div>
                  <div class="tool-title">Жала паяльника: T12 против JBC C245</div>
                  <div class="tool-desc">Скорость нагрева, теплоотдача и ресурс картриджей.</div>
                </div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>

            <a href="<?= esc_url($site_root . 'splav-roze/') ?>" class="tool-card">
              <div class="tool-card__left">
                <div>
                  <div class="article-card__meta">[МАТЕРИАЛЫ]</div>
                  <div class="tool-title">Сплав Розе и Вуда: риски и правила</div>
                  <div class="tool-desc">Как не оставить хрупкий сплав в силовом контакте.</div>
                </div>
              </div>
              <span class="arrow" aria-hidden="true">→</span>
            </a>
          </div>
        </div>
      </section>

    </div>
  </main>

  <!-- Pass Rules to Client-Side Workbench Engine -->
  <script>
    window.TCHP_RULES = {
      temp: <?= json_encode($TEMP_RULES, JSON_UNESCAPED_UNICODE) ?>,
      iron: <?= json_encode($IRON_RULES, JSON_UNESCAPED_UNICODE) ?>,
      defect: <?= json_encode($DEFECT_TREE, JSON_UNESCAPED_UNICODE) ?>,
      flux: <?= json_encode($FLUX_RULES, JSON_UNESCAPED_UNICODE) ?>,
      solders: <?= json_encode($SOLDER_DATA, JSON_UNESCAPED_UNICODE) ?>
    };
  </script>

  <!-- Scripts (ui-helpers.js loaded synchronously in header.php) -->
  <?php
    $tchp_wb_js_ver = file_exists(__DIR__ . '/assets/js/workbench.js') ? filemtime(__DIR__ . '/assets/js/workbench.js') : '1.0.0';
    $tchp_fc_js_ver = file_exists(__DIR__ . '/assets/js/flux-calc.js') ? filemtime(__DIR__ . '/assets/js/flux-calc.js') : '1.0.0';
    $tchp_st_js_ver = file_exists(__DIR__ . '/assets/js/solder-table.js') ? filemtime(__DIR__ . '/assets/js/solder-table.js') : '1.0.0';
  ?>
  <script src="<?= esc_url($assets_base) ?>/assets/js/workbench.js?v=<?= $tchp_wb_js_ver ?>"></script>
  <script src="<?= esc_url($assets_base) ?>/assets/js/flux-calc.js?v=<?= $tchp_fc_js_ver ?>"></script>
  <script src="<?= esc_url($assets_base) ?>/assets/js/solder-table.js?v=<?= $tchp_st_js_ver ?>"></script>
  <script>
    (function() {
      // Sync Card 1 mini-selectors with Temperature Calculator (#temp) and compute live result
      const qWork = document.getElementById('quick-temp-work');
      const qSolder = document.getElementById('quick-temp-solder');
      const qResult = document.getElementById('quick-temp-result');
      const mainWork = document.getElementById('temp-work');
      const mainSolder = document.getElementById('temp-solder');

      function updateQuickCardResult() {
        if (!qResult) return;
        const sVal = qSolder ? qSolder.value : 'sac305';
        const wVal = qWork ? qWork.value : 'smd_medium';
        const rules = window.TCHP_RULES?.temp;
        if (rules && rules[sVal] && rules[sVal][wVal]) {
          const rule = rules[sVal][wVal];
          if (rule.t_min && rule.t_max) {
            qResult.textContent = `${rule.t_min}–${rule.t_max} °C`;
            return;
          }
        }
        qResult.textContent = '305–340 °C';
      }

      const syncQuickToMain = () => {
        if (qWork && mainWork && qWork.value) {
          mainWork.value = qWork.value;
          mainWork.dispatchEvent(new Event('change'));
        }
        if (qSolder && mainSolder && qSolder.value) {
          mainSolder.value = qSolder.value;
          mainSolder.dispatchEvent(new Event('change'));
        }
        updateQuickCardResult();
      };

      if (qWork) {
        qWork.addEventListener('change', syncQuickToMain);
      }
      if (qSolder) {
        qSolder.addEventListener('change', syncQuickToMain);
      }

      const tempCardBtn = document.querySelector('a[href="#temp"].card-btn');
      if (tempCardBtn) {
        tempCardBtn.addEventListener('click', syncQuickToMain);
      }

      // Initial calculation on load
      updateQuickCardResult();
    })();
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
