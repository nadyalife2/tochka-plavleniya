<?php
/**
 * search-modal.php — Инженерный поиск по базе знаний ТЧП (Ctrl+K)
 * Мгновенная фильтрация по сплавам, флюсам, дефектам, инструментам и стандартам.
 */
?>
<!-- Global Search Modal Container -->
<div id="search-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="global-search-input">
  <div id="search-modal-box" style="background: var(--snyusya-paper, #ffffff); border: 1.5px solid var(--snyusya-border, #111111); box-shadow: 0 4px 0 var(--snyusya-shadow-color, #111111); border-radius: 10px;">
    
    <!-- Search Header / Input Bar -->
    <div class="flex items-center px-4 py-3.5 border-b border-paper-border" style="background: var(--snyusya-paper-header, #f0efe9);">
      <?= tp_icon('search', 'w-6 h-6 text-accent mr-3 select-none') ?>
      <input type="text" id="global-search-input" 
             class="w-full bg-transparent text-ink placeholder:text-ink-faint text-base sm:text-lg font-sans focus:outline-none focus:ring-0" 
             style="outline:none !important; box-shadow:none !important;"
             placeholder="Поиск: SAC305, RMA-218, надгробия, T12, IPC..." 
             autocomplete="off" 
             spellcheck="false">
      <div class="flex items-center gap-1.5 ml-2">
        <kbd class="hidden sm:inline-block text-[11px] font-mono px-2 py-0.5 bg-paper text-ink-muted rounded border border-paper-border select-none">ESC</kbd>
        <button type="button" id="search-modal-close" class="p-2 text-ink hover:text-ink transition-colors flex items-center justify-center rounded bg-paper cursor-pointer" style="min-width:44px; min-height:44px; border:1.5px solid var(--snyusya-border,#111111);" aria-label="Закрыть поиск" title="Закрыть поиск (Esc)">
          <?= tp_icon('x', 'w-5 h-5') ?>
        </button>

      </div>
    </div>

    <!-- Filter Category Badges -->
    <div class="flex items-center gap-1.5 px-4 py-2 border-b border-paper-border overflow-x-auto text-xs font-mono scrollbar-none bg-paper relative">
      <span class="text-ink-faint text-[11px] uppercase mr-1 select-none">Раздел:</span>
      <button type="button" data-filter="all" class="search-category-pill active px-2.5 py-1 rounded" aria-pressed="true">Все</button>
      <button type="button" data-filter="сплавы" class="search-category-pill px-2.5 py-1 rounded" aria-pressed="false">Сплавы</button>
      <button type="button" data-filter="флюсы" class="search-category-pill px-2.5 py-1 rounded" aria-pressed="false">Флюсы</button>
      <button type="button" data-filter="дефекты" class="search-category-pill px-2.5 py-1 rounded" aria-pressed="false">Дефекты</button>
      <button type="button" data-filter="инструменты" class="search-category-pill px-2.5 py-1 rounded" aria-pressed="false">Инструменты</button>
      <button type="button" data-filter="стандарты" class="search-category-pill px-2.5 py-1 rounded" aria-pressed="false">Стандарты</button>
    </div>

    <!-- Onboarding Quick Start Chips (1-Click Discovery) -->
    <div id="search-onboard-chips" class="px-4 py-1.5 border-b border-paper-border bg-paper-subtle flex items-center justify-between gap-2 overflow-x-auto scrollbar-none text-xs font-mono">
      <div class="flex items-center gap-1.5 shrink-0">
        <span class="text-ink-faint text-[10px] uppercase tracking-wider font-bold">Быстрый старт:</span>
        <button type="button" class="search-quick-chip px-2 py-0.5 rounded border border-paper-border bg-paper hover:border-accent hover:text-accent transition-colors text-[11px] cursor-pointer" data-query="ПОС-61">ПОС-61</button>
        <button type="button" class="search-quick-chip px-2 py-0.5 rounded border border-paper-border bg-paper hover:border-accent hover:text-accent transition-colors text-[11px] cursor-pointer" data-query="SAC305">SAC305</button>
        <button type="button" class="search-quick-chip px-2 py-0.5 rounded border border-paper-border bg-paper hover:border-accent hover:text-accent transition-colors text-[11px] cursor-pointer" data-query="RMA-218">RMA-218</button>
        <button type="button" class="search-quick-chip px-2 py-0.5 rounded border border-paper-border bg-paper hover:border-accent hover:text-accent transition-colors text-[11px] cursor-pointer" data-query="Мостики">Мостики</button>
      </div>
      <span class="text-[10px] text-ink-faint hidden sm:inline select-none">1 клик для поиска</span>
    </div>

    <!-- Live Search Results List -->
    <div id="search-results-container" role="region" aria-live="polite" aria-label="Результаты поиска" class="max-h-[60vh] sm:max-h-[420px] overflow-y-auto p-2 space-y-1 divide-y divide-paper-border/30">
      <!-- Injected by JavaScript -->
    </div>

    <!-- Search Footer Shortcut Tips -->
    <div class="px-4 py-2.5 bg-paper/80 dark:bg-card border-t border-paper-border flex items-center justify-between text-[11px] font-mono text-ink-muted select-none">
      <div class="flex items-center gap-3">
        <span><kbd class="px-1.5 py-0.5 bg-paper-border/60 rounded border border-paper-border text-ink">↑</kbd> <kbd class="px-1.5 py-0.5 bg-paper-border/60 rounded border border-paper-border text-ink">↓</kbd> Навигация</span>
        <span><kbd class="px-1.5 py-0.5 bg-paper-border/60 rounded border border-paper-border text-ink">Enter</kbd> Выбрать</span>
      </div>
      <span class="text-accent font-semibold flex items-center gap-1">
        <span class="w-1.5 h-1.5 rounded-full bg-accent inline-block"></span> ТЧП // Инженерная база
      </span>
    </div>

  </div>
</div>

<script>
(function() {
  const TCHP_BASE = <?= json_encode(function_exists('home_url') ? home_url('/') : '/', JSON_UNESCAPED_SLASHES) ?>;
  const KNOWLEDGE_BASE = [
    // Сплавы и припои
    {
      title: "ПОС-61 (ГОСТ 21930-76)",
      category: "сплавы",
      badge: "183–190 °C // ГОСТ",
      desc: "Отечественный оловянно-свинцовый припой (59–61% Sn, остальное Pb). Имеет интервал кристаллизации 7 °C (не эвтектика). Сортамент проволоки с флюсом — ГОСТ 21931-76.",
      url: TCHP_BASE + "interactive.php#table",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "Sn63Pb37 (IPC J-STD-006C)",
      category: "сплавы",
      badge: "183 °C // Эвтектика",
      desc: "Зарубежный эвтектический оловянно-свинцовый припой (63% Sn / 37% Pb) с фиксированной точкой затвердевания 183 °C без пастообразного состояния.",
      url: TCHP_BASE + "interactive.php#table",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "SAC305 (Sn96.5Ag3.0Cu0.5)",
      category: "сплавы",
      badge: "217–220 °C // Lead-Free",
      desc: "Основной промышленный бессвинцовый стандарт (IPC J-STD-006C). Матовая сатинированная фактура галтели является естественной физической нормой.",
      url: TCHP_BASE + "temperaturnye-profili/#simulator",
      badgeColor: "bg-sky-100 dark:bg-sky-950/40 text-sky-800 dark:text-sky-300 border-sky-300"
    },
    {
      title: "Сплав Розе (Bi50Pb32Sn18)",
      category: "сплавы",
      badge: "94 °C // Демонтажный",
      desc: "Низкотемпературный сплав для безопасного демонтажа разъемов и экранов без перегрева текстолита. Хрупок, не предназначен для силовой пайки.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300 border-purple-300"
    },
    {
      title: "Сплав Вуда (Bi50Pb25Sn12.5Cd12.5)",
      category: "сплавы",
      badge: "68 °C // Токсичен (кадмий)",
      desc: "Сверхнизкотемпературный сплав. Содержит кадмий — требует вытяжки и не применяется для пищевой или бытовой электроники.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-rose-100 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border-rose-300"
    },
    {
      title: "ПОС-40 (Sn40Pb60)",
      category: "сплавы",
      badge: "183–238 °C // Интервал 55°C",
      desc: "Неэвтектический припой с широким пастообразным состоянием. Подходит для пайки проводов и радиаторов, но противопоказан для прецизионного SMD.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    // Флюсы
    {
      title: "RMA-218 (Cyberflux / Amtech)",
      category: "флюсы",
      badge: "ROL0 / Безотмывочный",
      desc: "Слабоактивированный канифольный гелевый флюс. Идеален для BGA, реболлинга и SMD микромонтажа. Не кипит и не разбрасывает шары при 240°C.",
      url: TCHP_BASE + "temperaturnye-profili/#materials-toolkit",
      badgeColor: "bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border-emerald-300"
    },
    {
      title: "NC-559-ASM (No-Clean)",
      category: "флюсы",
      badge: "ROL0 // Чистый остаток",
      desc: "Универсальный безотмывочный флюс средней вязкости с высоким поверхностным натяжением для центровки BGA чипов.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border-emerald-300"
    },
    {
      title: "Канифоль сосновая (ГОСТ 19113-84)",
      category: "флюсы",
      badge: "R0 // Нейтральный",
      desc: "Базовый флюс класса R. Диэлектрик при комнатной температуре. Требует очистки изопропанолом из-за хрупкости остатков и сбора пыли.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "ЛТИ-120 (Спиртоканифольный активированный)",
      category: "флюсы",
      badge: "ROM1 // Смывка обязательна",
      desc: "Содержит активаторы (триэтаноламин). Отлично лудит медь и сталь, но остатки гидрофильны — обязательна тщательная промывка плат.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300 border-red-300"
    },
    // Дефекты пайки
    {
      title: "Мостики припоя (Solder Bridging)",
      category: "дефекты",
      badge: "Короткое замыкание",
      desc: "Замыкание между соседними выводами QFP/SOIC. Причины: избыток пасты, низкая активность флюса или перекос трафарета. Устраняется медной оплеткой.",
      url: TCHP_BASE + "category/oshibki/",
      badgeColor: "bg-rose-100 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border-rose-300"
    },
    {
      title: "Эффект надгробия / Манхэттена (Tombstoning)",
      category: "дефекты",
      badge: "Обрыв SMD 0402/0603",
      desc: "Подъем пассивного компонента вертикально на одной контактной площадке из-за разницы скоростей расплавления припоя на противоположных концах.",
      url: TCHP_BASE + "category/oshibki/",
      badgeColor: "bg-orange-100 dark:bg-orange-950/40 text-orange-800 dark:text-orange-300 border-orange-300"
    },
    {
      title: "Холодная пайка (Cold Solder Joint)",
      category: "дефекты",
      badge: "IPC-A-610 Дефект",
      desc: "Зернистая тусклая поверхность галтели, отсутствие интерметаллического слоя. Возникает из-за недостаточного прогрева или сдвига детали при остывании.",
      url: TCHP_BASE + "category/oshibki/",
      badgeColor: "bg-rose-100 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border-rose-300"
    },
    {
      title: "Пористость BGA (Voiding)",
      category: "дефекты",
      badge: "IPC-7095 Class 3",
      desc: "Газовые пустоты в шариковых выводах свыше 25% площади сечения. Вызваны недостаточным временем фазы Soak (выпаривания растворителей флюса).",
      url: TCHP_BASE + "temperaturnye-profili/#simulator",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "Деламинация и коробление текстолита (Warpage)",
      category: "дефекты",
      badge: "Критический перегрев",
      desc: "Расслоение слоев FR-4 при превышении температуры стеклования Tg (130–170°C) без предварительного нижнего подогрева.",
      url: TCHP_BASE + "temperaturnye-profili/",
      badgeColor: "bg-rose-100 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border-rose-300"
    },
    // Оборудование и инструменты
    {
      title: "Quick 861DW (ESD Lead-Free 1000W)",
      category: "инструменты",
      badge: "Турбинный термофен",
      desc: "Эталонная термовоздушная станция с прямым потоком воздуха до 120 л/мин и керамическим нагревателем. Быстрый выход на режим за 3 секунды.",
      url: TCHP_BASE + "temperaturnye-profili/#materials-toolkit",
      badgeColor: "bg-sky-100 dark:bg-sky-950/40 text-sky-800 dark:text-sky-300 border-sky-300"
    },
    {
      title: "Картриджная система T12 vs JBC C245",
      category: "инструменты",
      badge: "Сравнение нагревателей",
      desc: "Картриджи со встроенной термопарой и нагревателем. JBC передает до 130 Вт в пятно контакта за счет моментального ПИД-отклика.",
      url: TCHP_BASE + "category/start/",
      badgeColor: "bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border-emerald-300"
    },
    {
      title: "Инфракрасный нижний подогрев плат",
      category: "инструменты",
      badge: "Обязательно для BGA",
      desc: "Снижает температурный градиент между верхней и нижней стороной платы, предотвращая коробление и тепловой удар по микросхемам.",
      url: TCHP_BASE + "category/praktika/",
      badgeColor: "bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300 border-purple-300"
    },
    // Стандарты и регламенты
    {
      title: "IPC-A-610H (Критерии качества пайки)",
      category: "стандарты",
      badge: "Международный стандарт",
      desc: "Определяет требования к галтелям припоя, смачиваемости выводов и дефектам для изделий Класса 1, 2 и 3 (High Reliability).",
      url: TCHP_BASE + "temperaturnye-profili/",
      badgeColor: "bg-teal-50 dark:bg-teal-900/40 text-teal-800 dark:text-teal-300 border-teal-300"
    },
    {
      title: "J-STD-020E (Классификация влагочувствительности MSL)",
      category: "стандарты",
      badge: "Reflow термопрофили",
      desc: "Регламентирует максимальные температуры пика (260°C) и времена выдержки для предотвращения эффекта попкорна в корпусах микросхем.",
      url: TCHP_BASE + "temperaturnye-profili/#thermal-zones",
      badgeColor: "bg-teal-50 dark:bg-teal-900/40 text-teal-800 dark:text-teal-300 border-teal-300"
    },
    {
      title: "ГОСТ 21931-76 (Припои оловянно-свинцовые)",
      category: "стандарты",
      badge: "ГОСТ РФ // Сплавы",
      desc: "Государственный стандарт на химический состав, марки и температуры солидус/ликвидус отечественных припоев серии ПОС.",
      url: TCHP_BASE + "category/materialy/",
      badgeColor: "bg-teal-50 dark:bg-teal-900/40 text-teal-800 dark:text-teal-300 border-teal-300"
    },
    // 10 Прикладных микроуроков ТЧП (2–3 мин)
    {
      title: "Лужение провода без «деревянного» кончика",
      category: "инструменты",
      badge: "Урок 2 мин // Монтаж",
      desc: "Физика капиллярного затекания: как защитить провод от ломкости под изоляцией и сохранить гибкость жил.",
      url: TCHP_BASE + "luzhenie-provoda/",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "Замена Type-C и micro-USB разъёма без фена",
      category: "инструменты",
      badge: "Урок 3 мин // Ремонт",
      desc: "Метод разбавления сплавом Розе: безопасный демонтаж разъемов без расплавления пластика и отрыва пятаков.",
      url: TCHP_BASE + "zamena-razema-payalnikom/",
      badgeColor: "bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300 border-purple-300"
    },
    {
      title: "Подбор жала к массивному полигону (GND)",
      category: "инструменты",
      badge: "Урок 2 мин // Теплопередача",
      desc: "Геометрия теплопередачи: почему игла типа I бесполезна на земляных шинах и как клин 2.4D решает проблему.",
      url: TCHP_BASE + "podbor-zhala-k-polygonu/",
      badgeColor: "bg-sky-100 dark:bg-sky-950/40 text-sky-800 dark:text-sky-300 border-sky-300"
    },
    {
      title: "Смывка флюса: почему No-Clean убивает мегаомы",
      category: "флюсы",
      badge: "Урок 3 мин // Химия",
      desc: "Паразитные утечки в цепях ОУ и кварцев, белые разводы активаторов и двухстадийная отмывка изопропилом.",
      url: TCHP_BASE + "smyvka-flyusa-pravila/",
      badgeColor: "bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border-emerald-300"
    },
    {
      title: "Антистатика (ESD) на верстаке: спасаем затворы MOSFET",
      category: "инструменты",
      badge: "Урок 2 мин // Безопасность",
      desc: "Почему невидимый разряд в 50 Вольт пробивает затворы полевиков и как организовать правильное заземление через 1 МОм.",
      url: TCHP_BASE + "antistatika-esd-praktika/",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "Выпайка оплёткой без отрыва контактных площадок",
      category: "дефекты",
      badge: "Урок 2 мин // Демонтаж",
      desc: "Механика поверхностного натяжения: почему нельзя тянуть остывающую медь и как синхронно уводить жало.",
      url: TCHP_BASE + "vypayka-opletkoy/",
      badgeColor: "bg-rose-100 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border-rose-300"
    },
    {
      title: "Дозирование припоя и вогнутый мениск по IPC-A-610",
      category: "стандарты",
      badge: "Урок 2 мин // Контроль",
      desc: "Анатомия идеальной пайки: почему выпуклый «шарик» считается браком и как получить правильный вогнутый мениск.",
      url: TCHP_BASE + "dozirovanie-menisk-ipc/",
      badgeColor: "bg-teal-50 dark:bg-teal-900/40 text-teal-800 dark:text-teal-300 border-teal-300"
    },
    {
      title: "Тепловое окно: правило 2–3 секунд",
      category: "стандарты",
      badge: "Урок 2 мин // Термодинамика",
      desc: "Термическая деструкция связующего FR-4: почему долгий нагрев при 260 °C опаснее быстрого контакта при 320 °C.",
      url: TCHP_BASE + "pravilo-treh-sekund/",
      badgeColor: "bg-sky-100 dark:bg-sky-950/40 text-sky-800 dark:text-sky-300 border-sky-300"
    },
    {
      title: "Реанимация почерневшего необгораемого жала",
      category: "инструменты",
      badge: "Урок 2 мин // Оснастка",
      desc: "Восстановление смачиваемости без наждачки и напильников: химический Tip Tinner, латунная стружка и консервация.",
      url: TCHP_BASE + "reanimaciya-zhala/",
      badgeColor: "bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border-amber-300"
    },
    {
      title: "Сращивание проводов и клеевая термоусадка",
      category: "инструменты",
      badge: "Урок 3 мин // Электромонтаж",
      desc: "Скрутка Western Union (линкольн), пропайка по всей длине и 100% герметизация клеевой термоусадкой IP67.",
      url: TCHP_BASE + "srashchivanie-provodov/",
      badgeColor: "bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300 border-purple-300"
    }
  ];

  let currentCategory = 'all';
  let activeIndex = -1;

  const modal = document.getElementById('search-modal');
  const modalBox = document.getElementById('search-modal-box');
  const searchInput = document.getElementById('global-search-input');
  const resultsContainer = document.getElementById('search-results-container');
  const closeBtn = document.getElementById('search-modal-close');
  const categoryPills = document.querySelectorAll('.search-category-pill');

  let lastFocusedElement = null;

  function openSearch() {
    if (!modal) return;
    lastFocusedElement = document.activeElement;
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    setTimeout(() => {
      searchInput.focus();
      renderResults(searchInput.value.trim());
    }, 50);
  }

  function closeSearch() {
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    searchInput.value = '';
    activeIndex = -1;
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    }
  }

  window.openSearchModal = openSearch;
  window.closeSearchModal = closeSearch;

  // Open triggers
  document.addEventListener('click', function(e) {
    const trigger = e.target.closest('#search-modal-trigger, .open-search-trigger');
    if (trigger) {
      e.preventDefault();
      openSearch();
    }
    if (e.target === modal) {
      closeSearch();
    }
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', closeSearch);
  }

  // Global Ctrl+K / Cmd+K / Slash keybindings
  document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      if (!modal) return;
      if (modal.classList.contains('active')) {
        closeSearch();
      } else {
        openSearch();
      }
    } else if (e.key === 'Escape' && modal && modal.classList.contains('active')) {
      e.preventDefault();
      closeSearch();
    } else if (e.key === 'Tab' && modal && modal.classList.contains('active')) {
      // Focus trap: Tab не уходит за пределы модального окна
      const focusables = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(el => el.offsetParent !== null);
      if (focusables.length) {
        const firstEl = focusables[0];
        const lastEl = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === firstEl) {
          e.preventDefault();
          lastEl.focus();
        } else if (!e.shiftKey && document.activeElement === lastEl) {
          e.preventDefault();
          firstEl.focus();
        }
      }
    }
  });

  // Filter pills
  categoryPills.forEach(pill => {
    pill.addEventListener('click', () => {
      categoryPills.forEach(p => {
        p.classList.remove('active');
        p.setAttribute('aria-pressed', 'false');
      });
      pill.classList.add('active');
      pill.setAttribute('aria-pressed', 'true');
      currentCategory = pill.dataset.filter;
      renderResults(searchInput.value.trim());
    });
  });

  // Quick Start Onboarding Chips click listener
  document.querySelectorAll('.search-quick-chip').forEach(chip => {
    chip.addEventListener('click', () => {
      const q = chip.dataset.query || chip.textContent.trim();
      if (searchInput) {
        searchInput.value = q;
        searchInput.focus();
        renderResults(q);
      }
    });
  });

  function renderResults(query) {
    if (!resultsContainer) return;
    const q = query.toLowerCase();
    const filtered = KNOWLEDGE_BASE.filter(item => {
      const matchCategory = currentCategory === 'all' || item.category === currentCategory;
      if (!matchCategory) return false;
      if (!q) return true;
      return item.title.toLowerCase().includes(q) ||
             item.desc.toLowerCase().includes(q) ||
             item.badge.toLowerCase().includes(q) ||
             item.category.toLowerCase().includes(q);
    });

    if (filtered.length === 0) {
      resultsContainer.innerHTML = `
        <div class="py-12 text-center text-ink-muted px-4">
          <div class="w-10 h-10 mx-auto mb-2 text-ink-faint flex items-center justify-center">
            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><line x1="8" y1="8" x2="14" y2="14"/></svg>
          </div>
          <p class="font-mono text-sm break-words max-w-full font-bold text-ink">В базе знаний пока нет материала по запросу «${escapeHtml(query)}»</p>
          <p class="text-xs text-ink-muted mt-1.5 max-w-md mx-auto leading-relaxed">Проверьте опечатки или воспользуйтесь быстрыми фильтрами разделов: Сплавы, Флюсы, Дефекты или Инструменты.</p>
        </div>
      `;
      activeIndex = -1;
      return;
    }

    resultsContainer.innerHTML = filtered.map((item, idx) => `
      <a href="${item.url}" class="search-result-item block p-3 rounded-lg hover:bg-paper-border/40 dark:hover:bg-paper/5 transition-colors border border-transparent hover:border-paper-border" data-index="${idx}">
        <div class="flex items-center justify-between gap-2 mb-1">
          <div class="flex items-center gap-2">
            <span class="font-sans font-bold text-ink text-sm sm:text-base">${highlightQuery(item.title, q)}</span>
            <span class="text-[10px] uppercase font-mono px-1.5 py-0.5 rounded border ${item.badgeColor}">${item.badge}</span>
          </div>
          <span class="text-[11px] font-mono text-ink-faint uppercase hidden sm:inline">${item.category}</span>
        </div>
        <p class="text-xs text-ink-muted line-clamp-2 leading-relaxed font-sans">${highlightQuery(item.desc, q)}</p>
      </a>
    `).join('');

    activeIndex = 0;
    updateActiveResult();
  }

  function highlightQuery(text, q) {
    if (!q) return escapeHtml(text);
    const regex = new RegExp(`(${escapeRegex(q)})`, 'gi');
    return escapeHtml(text).replace(regex, '<mark class="bg-amber-200 dark:bg-amber-900/60 text-ink font-semibold rounded px-0.5">$1</mark>');
  }

  function escapeHtml(str) {
    return str.replace(/[&<>"']/g, function(m) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
  }

  function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function updateActiveResult() {
    const items = resultsContainer.querySelectorAll('.search-result-item');
    items.forEach((it, idx) => {
      if (idx === activeIndex) {
        it.classList.add('bg-paper-border/50', 'dark:bg-paper/10', 'border-accent/40');
        it.scrollIntoView({ block: 'nearest' });
      } else {
        it.classList.remove('bg-paper-border/50', 'dark:bg-paper/10', 'border-accent/40');
      }
    });
  }

  // Keyboard navigation inside search results
  let searchRaf = null;
  if (searchInput) {
    searchInput.addEventListener('input', () => {
      if (searchRaf) cancelAnimationFrame(searchRaf);
      searchRaf = requestAnimationFrame(() => {
        renderResults(searchInput.value.trim());
      });
    });

    searchInput.addEventListener('keydown', (e) => {
      const items = resultsContainer.querySelectorAll('.search-result-item');
      if (items.length === 0) return;

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIndex = (activeIndex + 1) % items.length;
        updateActiveResult();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIndex = (activeIndex - 1 + items.length) % items.length;
        updateActiveResult();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (activeIndex >= 0 && activeIndex < items.length) {
          items[activeIndex].click();
        }
      }
    });
  }

})();
</script>
