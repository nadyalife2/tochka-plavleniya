<?php
require_once __DIR__ . '/includes/articles-data.php';
require_once __DIR__ . '/includes/functions.php';

// Select article or micro-lesson
$slug = $_GET['slug'] ?? 'temperaturnye-profili';
$site_root = function_exists('home_url') ? home_url('/') : '/';
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$tchp_home = function_exists('home_url') ? home_url('/') : 'https://tochka-plavleniya.ru/';
$canonical_url = function_exists('home_url')
    ? home_url('/' . rawurlencode($slug) . '/')
    : 'https://tochka-plavleniya.ru/' . rawurlencode($slug) . '/';
$tchp_prefix_rel = static function (string $href) use ($site_root): string {
    if ($href === '' || str_starts_with($href, 'http://') || str_starts_with($href, 'https://') || str_starts_with($href, '/')) {
        return $href;
    }
    return rtrim($site_root, '/') . '/' . ltrim($href, '/');
};
$lesson = get_lesson_by_slug($slug);
$article = get_article_by_slug($slug);
if (!$article && !$lesson) { 
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}
if (!$article && $lesson) {
    $article = [
        'slug' => $lesson['slug'] ?? $slug,
        'title' => $lesson['title'],
        'excerpt' => ($lesson['subtitle'] ?? '') . ' — ' . ($lesson['tldr'] ?? ''),
        'date' => '10 авг 2026',
        'author' => 'ТОЧКА ПЛАВЛЕНИЯ',
        'read_time' => ($lesson['read_min'] ?? 5) . ' мин',
        'tag' => 'Микроурок',
        'tag_key' => 'uroki'
    ];
}

// Related articles (pick 3 other articles)
$related_articles = array_filter($articles, function($item) use ($article) {
    return ($item['slug'] ?? '') !== ($article['slug'] ?? '');
});
$related_articles = array_slice($related_articles, 0, 3);

// FAQ data for Schema.org & Accordion
if ($lesson && !empty($lesson['faq'])) {
    $faq_items = $lesson['faq'];
    $page_title = $lesson['title'] . ' // Микроурок (' . $lesson['read_min'] . ' мин) — ТОЧКА ПЛАВЛЕНИЯ';
    $page_desc = $lesson['subtitle'] . ' — ' . $lesson['tldr'];
} else {
    $faq_items = [
        "Какая максимальная температура допустима для бессвинцовой пайки BGA?" => "По стандарту IPC/JEDEC J-STD-020D абсолютный пиковый предел для большинства полупроводниковых BGA-корпусов составляет 250°C (не более 10 секунд). Оптимальный рабочий пик оплавления — ровно 238–242°C.",
        "Сколько секунд припой должен находиться в расплавленном состоянии (TAL)?" => "Время над ликвидусом (TAL) для сплава SAC305 (217°C) должно составлять от 45 до 75 секунд. Если TAL меньше 40 с — возможны непропаи («холодная пайка»). Если дольше 90 с — интерметаллический слой становится слишком толстым и хрупким, контакт отрывается при вибрации.",
        "Как избежать эффекта 'попкорна' при пайке влажных микросхем?" => "Храните чипы в заводских вакуумных влагозащитных пакетах с индикатором влажности. Если пакет вскрыт, поместите микросхемы в конвекционную печь при 100–110°C на 12–24 часа до пайки.",
        "Какой флюс использовать для реболлинга BGA: RMA или No-Clean?" => "Для реболлинга шаров рекомендуется канифольный среднеактивированный флюс (RMA или безотмывочный ROL0 с высокой вязкостью). Подложки BGA требуют тщательной промывки изопропанолом или спецраствором в ультразвуковой ванне после посадки."
    ];
    $page_title = $article['title'] . ' — ТОЧКА ПЛАВЛЕНИЯ';
    $page_desc = $article['excerpt'];
}
$current_page = 'article';
$tchp_article_css_ver = file_exists(__DIR__ . '/assets/css/article.css') ? filemtime(__DIR__ . '/assets/css/article.css') : '1.0.0';
ob_start();
?>
<link rel="stylesheet" href="<?= esc_url($assets_base) ?>/assets/css/article.css?v=<?= $tchp_article_css_ver ?>"/>

<style>
  .callout-safety {
    border: 1.5px solid var(--color-danger-border);
    background: var(--color-danger-bg);
    border-radius: var(--snyusya-radius-md, 10px);
    padding: 1rem 1.25rem;
    margin: 1.5rem 0;
    color: var(--color-danger);
  }
  .callout-safety strong { color: var(--color-danger); }
  .table-responsive {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin: 1.5rem 0;
  }
</style>

<!-- Schema.org JSON-LD -->
<?= render_article_schema($article, $faq_items) ?>
<?php
$extra_head = ob_get_clean();
include __DIR__ . '/includes/header.php';
?>
<!-- Reading Progress Bar -->
<div id="reading-progress" aria-hidden="true"></div>

<!-- Main Container in Snyusya Notebook Layout -->
<main class="w-full flex-grow pb-10 space-y-6" id="main-content">

  <!-- Center Article + Table of Contents Layout -->
  <div class="relative grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

    <!-- Central Editorial Column (8 cols) -->
    <div class="lg:col-span-8 space-y-6 min-w-0">

      <!-- Article Header Zine Card -->
      <section class="zine-card">
        <div class="zine-card__bar">
          <span>СНЮСЯ · ТЕХРЕГЛАМЕНТ // ОТК-2026</span>
          <span><span class="portal-dot" aria-hidden="true"></span>[IPC-A-610J · КЛАСС 2]</span>
        </div>
        <div class="px-5 pt-4 pb-0">
          <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap pr-16" aria-label="Хлебные крошки">
            <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
            <span aria-hidden="true">→</span>
            <?php if (!empty($lesson)): ?>
              <a class="underline hover:text-ink" href="<?= esc_url(tchp_get_articles_url()) ?>">Статьи</a>
              <span aria-hidden="true">→</span>
              <span class="text-ink font-bold truncate max-w-xs sm:max-w-md"><?= e($lesson['title']) ?></span>
            <?php else: ?>
              <a class="underline hover:text-ink" href="<?= esc_url(tchp_get_articles_url()) ?>">Статьи</a>
              <span aria-hidden="true">→</span>
              <span class="text-ink font-bold truncate max-w-xs sm:max-w-md"><?= e($article['title']) ?></span>
            <?php endif; ?>
          </nav>
        </div>
        <div class="zine-card__body hero" style="padding-top: 14px;">
          <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
          <div>
            <?php
            $art_status = $article['status'] ?? 'in_review';
            $is_verified = ($art_status === 'verified' || (!empty($lesson) && empty($lesson['draft'])));
            $tag_key = strtolower((string)($article['tag_key'] ?? ''));
            $snyusya_line = 'Сверяй режим по припою,<br />а не «на глаз»!';
            if (strpos($slug, '0402') !== false || $tag_key === 'smd') {
                $snyusya_line = '0603 прощает жало,<br />0402 любит аккуратность!';
            } elseif ($tag_key === 'materials' || strpos($slug, 'flyus') !== false || strpos($slug, 'roze') !== false) {
                $snyusya_line = 'Выбирай сплав и флюс<br />до нагрева паяльника!';
            } elseif ($tag_key === 'tools' || strpos($slug, 'zhal') !== false) {
                $snyusya_line = 'Клин греет быстрее<br />тонкой иглы!';
            } elseif ($tag_key === 'defect' || $tag_key === 'oshibki') {
                $snyusya_line = 'Сначала причина брака,<br />потом правка шва!';
            }
            $title_raw = $lesson ? $lesson['title'] : $article['title'];
            $title_html = preg_replace('/(0402\s+vs\s+0603)/u', '<span class="whitespace-nowrap">$1</span>', e($title_raw));
            ?>
            <div class="article-meta-row pr-14">
              <span><?= e($lesson ? $lesson['author'] : ($article['author'] ?? 'Инженер Лаборатории ТЧП')) ?></span>
              <span>~<?= e($lesson ? $lesson['read_min'] : ($article['read_min'] ?? 8)) ?> мин</span>
              <span><?= e($lesson ? $lesson['difficulty'] : ($article['difficulty'] ?? 'Инженер')) ?></span>
              <?php if ($is_verified): ?>
                <span>Проверено</span>
              <?php endif; ?>
            </div>

            <h1 class="article-title">
              <?= $title_html ?>
            </h1>

            <p class="hero-lead" style="margin-bottom: 0;">
              <?= e($lesson ? $lesson['subtitle'] : $article['excerpt']) ?><?php if ($slug === 'temperaturnye-profili'): ?> Разбираем, почему стандартная пайка «по цифрам на табло фена» убивает многослойные платы, как выставить 4 фазы термопрофиля по IPC/JEDEC и не допустить коробления текстолита.<?php endif; ?>
            </p>
          </div>

          <div class="hero-visual">
            <div class="speech-bubble"><?= $snyusya_line ?></div>
            <img
              src="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
              data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
              data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/1-anim.webp"
              alt="Снюся представляет технический регламент"
              class="snyusya-blend snyusya-hover-gif"
              tabindex="0"
            />
          </div>
        </div>

        <div class="px-5 pb-5 space-y-3">
          <!-- Quick-Spec Passport Bar -->
          <div class="quick-spec-passport">
            <div class="passport-col">
              <span class="passport-label">ЖАЛО (ОРИЕНТИР ПОС-61)</span>
              <div class="te-display">
                <span class="te-ghost" aria-hidden="true">888 °C</span>
                <span class="te-active"><?= esc_html($article['temp_iron'] ?? '275 °C') ?></span>
              </div>
            </div>
            <div class="passport-col">
              <span class="passport-label">СПЛАВ ПРИПОЯ</span>
              <span class="passport-value"><?= esc_html($article['solder'] ?? 'ПОС-61 (SMD)') ?></span>
            </div>
            <div class="passport-col">
              <span class="passport-label">ВРЕМЯ КОНТАКТА (TAL)</span>
              <span class="passport-value"><?= esc_html($article['tal'] ?? '< 2.5 сек') ?></span>
            </div>
            <div class="passport-col">
              <span class="passport-label">КЛАСС ОТМЫВКИ</span>
              <span class="passport-value"><?= esc_html($article['flux_class'] ?? 'ROL0 / No-Clean') ?></span>
            </div>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-paper-border text-xs font-mono">
            <div class="flex flex-wrap items-center gap-1.5">
              <?php if (!empty($lesson)): ?>
                <span class="text-ink-muted font-bold">Оснастка:</span>
                <?php foreach (array_keys($lesson['required_tools']) as $tool): ?>
                  <span class="bg-paper-subtle px-2 py-0.5 rounded border border-paper-border text-ink"><?= e($tool) ?></span>
                <?php endforeach; ?>
              <?php elseif (!empty($article['required_tools'])): ?>
                <span class="text-ink-muted font-bold">Понадобится:</span>
                <?php foreach ($article['required_tools'] as $tool): ?>
                  <span class="bg-paper-subtle px-2 py-0.5 rounded border border-paper-border text-ink"><?= e($tool) ?></span>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <button type="button" onclick="window.print()" class="no-print hidden sm:inline-flex btn btn-secondary text-xs font-mono shrink-0" style="min-height:40px;" title="Распечатать технологическую карту (Ctrl+P)">
              <?= tp_icon('printer', 'w-4 h-4') ?>
              <span>Печать техкарты</span>
            </button>
          </div>
        </div>
      </section>

      <div class="pcb-connector" aria-hidden="true">
        <div class="pcb-bus"><span></span><span></span><span></span></div>
        <div class="pcb-bus"><span></span><span></span><span></span></div>
      </div>

      <article class="article-content space-y-6">

        <?php if (!empty($lesson)): ?>
        <!-- MICRO-LESSON COMPLETE APPLIED REGULATION -->

        <!-- 1. TL;DR Rule Card -->
        <div class="postit-note">
          <div class="postit-note__title">ГЛАВНЫЙ ИНЖЕНЕРНЫЙ ПРИНЦИП // 10 СЕКУНД</div>
          <p class="text-sm sm:text-base font-sans font-medium leading-relaxed m-0">
            <?= e($lesson['tldr']) ?>
          </p>
        </div>

        <!-- 2. Technical Map & Tools -->
        <section class="zine-card" id="sec-tools">
          <div class="zine-card__bar">
            <h2>ТЕХНОЛОГИЧЕСКАЯ КАРТА И ОСНАСТКА</h2>
            <span>IPC-A-610 / ГОСТ</span>
          </div>
          <div class="zine-card__body grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="p-4 rounded bg-paper-subtle space-y-2.5" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="text-xs font-mono font-bold uppercase tracking-wider text-ink pb-1.5 border-b border-paper-border flex items-center justify-between">
                <span>Инструмент и материалы</span>
                <span>SPECS</span>
              </div>
              <dl class="space-y-2 text-xs font-mono">
                <?php foreach ($lesson['required_tools'] as $tool_name => $tool_desc): ?>
                  <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5">
                    <dt class="text-ink-muted"><?= e($tool_name) ?>:</dt>
                    <dd class="font-bold text-ink sm:text-right"><?= e($tool_desc) ?></dd>
                  </div>
                <?php endforeach; ?>
              </dl>
            </div>

            <div class="p-4 rounded bg-paper-subtle space-y-2.5" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="text-xs font-mono font-bold uppercase tracking-wider text-ink pb-1.5 border-b border-paper-border flex items-center justify-between">
                <span>Параметры техпроцесса</span>
                <span>TOLERANCE</span>
              </div>
              <dl class="space-y-2 text-xs font-mono">
                <?php foreach ($lesson['key_specs'] as $spec_name => $spec_val): ?>
                  <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5">
                    <dt class="text-ink-muted"><?= e($spec_name) ?>:</dt>
                    <dd class="font-bold text-ink sm:text-right"><?= e($spec_val) ?></dd>
                  </div>
                <?php endforeach; ?>
              </dl>
            </div>
          </div>
        </section>

        <!-- 3. Step-by-Step Procedure -->
        <section class="zine-card">
          <div class="zine-card__bar">
            <h2>ПОШАГОВЫЙ РЕГЛАМЕНТ ОПЕРАЦИИ</h2>
            <span><?= count($lesson['steps']) ?> ШАГА</span>
          </div>
          <div class="zine-card__body space-y-3">
            <?php foreach ($lesson['steps'] as $st): ?>
              <div class="p-4 rounded bg-paper-subtle space-y-1.5" style="border:1.5px solid var(--snyusya-border,#111111);">
                <div class="flex items-center gap-2.5">
                  <span class="w-6 h-6 rounded bg-paper text-xs font-mono font-bold flex items-center justify-center text-ink shrink-0" style="border:1.5px solid var(--snyusya-border,#111111);"><?= $st['num'] ?></span>
                  <h3 class="text-base font-bold font-sans text-ink m-0"><?= e($st['title']) ?></h3>
                </div>
                <p class="text-sm font-sans text-ink-muted leading-relaxed pl-8 m-0">
                  <?= e($st['desc']) ?>
                </p>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- 4. Danger Rule Block -->
        <section class="section-frame">
          <h2 class="section-tab section-tab--defect">Категорически запрещено // Опасность брака</h2>
          <div class="section-box section-box--defect space-y-2.5">
            <h3 class="font-mono text-sm font-bold text-ink m-0">
              <?= e($lesson['danger_rule']['title']) ?>
            </h3>
            <p class="font-sans text-xs sm:text-sm text-ink leading-relaxed m-0">
              <?= e($lesson['danger_rule']['text']) ?>
            </p>
            <div class="font-hand text-base text-ink-muted italic pt-1 border-t border-paper-border">
              <?= e($lesson['danger_rule']['hand']) ?>
            </div>
          </div>
        </section>

        <!-- 5. Interactive Checklist Card -->
        <section class="zine-card" id="lesson-checklist-section">
          <div class="zine-card__bar">
            <h2>ЧЕК-ЛИСТ ГОТОВНОСТИ И КОНТРОЛЯ</h2>
            <span>Прогресс: <span id="lesson-check-counter">0/<?= count($lesson['checklist']) ?></span></span>
          </div>
          <div class="zine-card__body space-y-2.5">
            <?php foreach ($lesson['checklist'] as $idx => $chk_item): ?>
              <label class="flex items-start gap-3 p-3 rounded bg-paper-subtle hover:bg-paper cursor-pointer transition-all select-none" style="border:1.5px solid var(--snyusya-border,#111111);">
                <input type="checkbox" 
                       class="lesson-step-checkbox mt-0.5 w-4 h-4 rounded cursor-pointer"
                       data-lesson-slug="<?= e($lesson['slug']) ?>"
                       data-check-index="<?= $idx ?>">
                <span class="text-xs sm:text-sm font-mono text-ink leading-normal flex-1 check-text">
                  <?= e($chk_item) ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- 6. Workbench Calculator Callout -->
        <div class="zine-card">
          <div class="zine-card__bar">
            <span>ИНТЕРАКТИВНЫЙ ВЕРСТАК ТЧП</span>
            <span>ИНСТРУМЕНТЫ</span>
          </div>
          <div class="zine-card__body flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="space-y-1">
              <h3 class="text-base sm:text-lg font-bold text-ink m-0">Рассчитайте параметры для вашей задачи</h3>
              <p class="text-xs sm:text-sm text-ink-muted m-0">Используйте калькуляторы верстака для мгновенного подбора флюса, жала и расхода припоя.</p>
            </div>
            <a href="<?= esc_url($tchp_prefix_rel($lesson['interactive_link']['url'])) ?>" class="btn btn-primary shrink-0 sm:whitespace-nowrap">
              <span><?= e($lesson['interactive_link']['label']) ?></span>
              <?= tp_icon('arrow-right', 'w-4 h-4') ?>
            </a>
          </div>
        </div>

        <!-- 7. FAQ Accordion / Cards -->
        <?php if (!empty($lesson['faq'])): ?>
        <section class="zine-card" id="lesson-faq">
          <div class="zine-card__bar">
            <h2>ЧАСТЫЕ ВОПРОСЫ ПО РЕГЛАМЕНТУ</h2>
            <span>FAQ</span>
          </div>
          <div class="zine-card__body space-y-3">
            <?php foreach ($lesson['faq'] as $question => $answer): ?>
              <div class="p-4 rounded bg-paper-subtle space-y-1.5" style="border:1.5px solid var(--snyusya-border,#111111);">
                <h3 class="font-mono text-xs sm:text-sm font-bold text-ink flex items-start gap-2 m-0">
                  <span class="font-bold">В:</span>
                  <span><?= e($question) ?></span>
                </h3>
                <p class="font-sans text-xs sm:text-sm text-ink-muted leading-relaxed pl-5 m-0">
                  <?= e($answer) ?>
                </p>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>

        <!-- Script for Interactive Checklist state -->
        <script>
        document.addEventListener('DOMContentLoaded', function() {
          const checkboxes = document.querySelectorAll('.lesson-step-checkbox');
          const counter = document.getElementById('lesson-check-counter');
          const sidebarStatus = document.getElementById('sidebar-check-status');
          if (!checkboxes.length) return;

          const slug = checkboxes[0].dataset.lessonSlug;
          const storageKey = 'tp_lesson_chk_' + slug;

          function loadSaved() {
            try {
              const saved = JSON.parse(localStorage.getItem(storageKey) || '[]');
              checkboxes.forEach((cb, idx) => {
                if (saved.includes(idx)) {
                  cb.checked = true;
                  const textEl = cb.closest('label').querySelector('.check-text');
                  if (textEl) textEl.classList.add('line-through', 'text-ink-muted');
                }
              });
              updateCount();
            } catch (e) {}
          }

          function updateCount() {
            const checked = Array.from(checkboxes).filter(cb => cb.checked).length;
            const total = checkboxes.length;
            if (counter) counter.textContent = checked + '/' + total;
            if (sidebarStatus) sidebarStatus.textContent = checked + '/' + total + ' выполнено';
            
            const checkedIndices = Array.from(checkboxes)
              .map((cb, idx) => cb.checked ? idx : null)
              .filter(idx => idx !== null);
            localStorage.setItem(storageKey, JSON.stringify(checkedIndices));
          }

          checkboxes.forEach(cb => {
            cb.addEventListener('change', function() {
              const textEl = this.closest('label').querySelector('.check-text');
              if (textEl) {
                if (this.checked) {
                  textEl.classList.add('line-through', 'text-ink-muted');
                } else {
                  textEl.classList.remove('line-through', 'text-ink-muted');
                }
              }
              updateCount();
            });
          });

          loadSaved();
        });
        </script>
        <!-- /MICRO-LESSON -->

        <?php elseif ($slug === 'temperaturnye-profili'): ?>
        <div class="postit-note">
          <div class="postit-note__title">В ДВУХ СЛОВАХ (TL;DR)</div>
          <p class="text-sm sm:text-base leading-relaxed m-0">
            <strong>Ключевая мысль:</strong> Нагрев должен быть двухсторонним (нижний подогрев 140–160 °C обязателен). Без нижнего подогрева верхний фен перегревает чип до деструкции кремния, пока нижние слои меди остаются холодными.
          </p>
        </div>

        <!-- Section 1 -->
        <section class="zine-card scroll-mt-20" id="step-1">
          <div class="margin-note margin-note--tilt-left">Не верь табло фена — ставь термопару!</div>
          <div class="zine-card__bar">
            <h2>1. ТЕПЛОЁМКОСТЬ ТЕКСТОЛИТА И ПОЧЕМУ ФЕН ВРЁТ</h2>
            <span>ФИЗИКА НАГРЕВА</span>
          </div>
          <div class="zine-card__body space-y-4">
            <p class="m-0">
              Стандартная ошибка при пайке сложных чипов — выставлять на станции фиксированные 350 °C и греть плату сверху. Датчик станции измеряет температуру спирали внутри фена, а на поверхности текстолита и под корпусом BGA температура оказывается <strong>на 80–120 °C ниже</strong>.
            </p>

            <div class="p-4 rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="font-sans font-semibold text-ink">«Температура на сопле фена не имеет ничего общего с температурой припоя под чипом. Без замера на плате вы паяете вслепую».</div>
              <div class="mt-1 font-mono text-xs text-ink-muted">— заметка на полях лабораторного журнала</div>
            </div>

            <p class="m-0">
              Плата состоит из 6–12 слоёв FR-4 и сплошных полигонов питания/земли (GND). Медь моментально отводит тепло от точки нагрева. Попытка прогреть только верх чипа создаёт мощный тепловой градиент: текстолит изгибается «лодочкой» (<code class="font-mono text-xs">warpage</code>), а центральные шарики слипаются в короткое замыкание.
            </p>

            <figure class="my-4 rounded p-2.5 space-y-2" style="border:1.5px solid var(--snyusya-border,#111111); background:var(--snyusya-paper,#ffffff);">
              <img src="<?= esc_url($assets_base) ?>/assets/schematics/thermal-gradient.svg" alt="Схема термического градиента при локальном нагреве соплом фена" class="w-full h-auto block object-contain">
              <figcaption class="px-1 text-xs font-mono text-ink-muted flex items-center justify-between">
                <span><strong>Рис. 1.</strong> Схема термического градиента при локальном нагреве соплом фена.</span>
                <span class="hidden sm:inline">IPC/JEDEC</span>
              </figcaption>
            </figure>

            <div class="flex flex-wrap items-center gap-2 font-mono text-xs">
              <span class="px-2 py-1 rounded bg-paper-subtle border border-paper-border">ПОС-61: <strong>183–190 °C</strong></span>
              <span class="px-2 py-1 rounded bg-paper-subtle border border-paper-border">Sn63Pb37: <strong>183 °C</strong></span>
              <span class="px-2 py-1 rounded bg-paper-subtle border border-paper-border">Окно TAL: <strong>45–75 с</strong></span>
              <span class="px-2 py-1 rounded bg-paper-subtle border border-paper-border">Пик: <strong>до 245 °C</strong></span>
            </div>

            <div class="p-4 rounded bg-paper-subtle flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="space-y-1">
                <div class="font-mono text-xs font-bold uppercase">Интерактивный верстак</div>
                <div class="text-sm font-bold text-ink">Рассчитайте параметры для вашей платы</div>
                <div class="text-xs text-ink-muted">Используйте селектор флюса и калькулятор расхода припоя перед началом работы.</div>
              </div>
              <a href="<?= esc_url($site_root) ?>interactive.php#solder-consumption" class="btn btn-primary shrink-0 whitespace-nowrap">
                <span>Открыть инструменты</span>
                <?= tp_icon('arrow-right', 'w-4 h-4') ?>
              </a>
            </div>
          </div>
        </section>

        <!-- Section 2: 4 Stages + Interactive Calculator -->
        <section class="zine-card scroll-mt-20" id="step-2">
          <div class="zine-card__bar">
            <h2>2. ЧЕТЫРЕ ФАЗЫ КРИВОЙ ПАЙКИ (СИМУЛЯТОР)</h2>
            <span>IPC-7530A</span>
          </div>
          <div class="zine-card__body space-y-5">
            <p class="m-0">
              Технологический профиль пайки оплавлением регламентируется стандартом <code class="font-mono text-xs px-1.5 py-0.5 bg-paper-subtle border border-paper-border rounded">IPC-7530A</code>. Предел скорости нагрева: <strong>не более 2.0–2.5 °C/с</strong> (иначе риск деламинации).
            </p>

            <div class="p-4 rounded bg-paper-subtle" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="font-mono text-xs font-bold text-ink mb-2 flex items-center gap-2">
                <?= tp_icon('chart-line', 'w-4 h-4') ?>
                <span>Схема нагрева: T°C / Время (сек)</span>
              </div>
              <div class="w-full overflow-x-auto">
                <svg viewBox="0 0 540 220" class="w-full h-auto max-w-full" fill="none" role="img" aria-label="График температурного профиля пайки: кривая температуры от времени для 4 фаз стандарта IPC/JEDEC">
                  <title>График температурного профиля пайки: кривая нагрева и охлаждения по 4 фазам</title>
                  <rect width="540" height="220" rx="8" class="fill-paper stroke-paper-border" stroke-width="1.5"/>
                  <line x1="40" y1="180" x2="500" y2="180" class="stroke-paper-border-dark" stroke-width="1.5" stroke-dasharray="4 4"/>
                  <line x1="40" y1="110" x2="500" y2="110" class="stroke-paper-border-dark" stroke-width="1" stroke-dasharray="3 4"/>
                  <line x1="40" y1="50" x2="500" y2="50" class="stroke-paper-border-dark" stroke-width="1" stroke-dasharray="2 4"/>
                  <path d="M40 180 Q120 160 180 110 T320 50 T440 80 T500 180" class="stroke-ink" stroke-width="3" stroke-linecap="round" fill="none"/>
                  <circle cx="180" cy="110" r="7" class="fill-[#fde047] stroke-ink" stroke-width="2"/>
                  <circle cx="320" cy="50" r="7" class="fill-brand-orange stroke-ink" stroke-width="2"/>
                  <circle cx="440" cy="80" r="7" class="fill-[#2dd4bf] stroke-ink" stroke-width="2"/>
                  <text x="110" y="96" font-family="Caveat" font-size="19" font-weight="700" class="fill-ink">Preheat (150°C)</text>
                  <text x="280" y="36" font-family="Caveat" font-size="20" font-weight="700" class="fill-brand-orange">Peak (245°C) max</text>
                  <text x="430" y="115" font-family="Caveat" font-size="19" font-weight="700" class="fill-ink">Cooling (6°C/s)</text>
                  <text x="40" y="202" font-family="JetBrains Mono" font-size="11" class="fill-ink-muted">0s</text>
                  <text x="170" y="202" font-family="JetBrains Mono" font-size="11" class="fill-ink-muted">90s (Soak)</text>
                  <text x="305" y="202" font-family="JetBrains Mono" font-size="11" class="fill-ink-muted">210s (Reflow)</text>
                  <text x="470" y="202" font-family="JetBrains Mono" font-size="11" class="fill-ink-muted">300s</text>
                </svg>
              </div>
              <div class="mt-2 text-xs font-mono text-ink-muted flex items-center justify-between">
                <span>Рис. 2. Нормированная кривая SAC305 (Liquidus 217 °C)</span>
                <span>IPC/JEDEC J-STD-020</span>
              </div>
            </div>

            <!-- SIMULATOR WIDGET -->
            <div class="rounded bg-paper-subtle p-4 sm:p-5 space-y-4" id="simulator" style="border:1.5px solid var(--snyusya-border,#111111);">
              <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3 pb-2 border-b border-paper-border">
                <div>
                  <div class="text-xs font-mono text-ink-muted uppercase">Инженерный калькулятор</div>
                  <h3 class="text-lg font-bold text-ink m-0">Профиль термостола и фена</h3>
                </div>
                <div class="tag-row" id="alloy-selector">
                  <button class="alloy-btn tag-btn active" data-alloy="sac305" type="button">SAC305 (217–220°C)</button>
                  <button class="alloy-btn tag-btn" data-alloy="pos61" type="button">ПОС-61 (183–190°C)</button>
                  <button class="alloy-btn tag-btn" data-alloy="sn42" type="button">Sn42Bi58 (138°C)</button>
                </div>
              </div>

              <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-left" id="stage-tabs">
                <button class="stage-btn p-2.5 rounded border border-paper-border bg-paper text-left cursor-pointer" style="min-height:44px;" data-stage="0" type="button">
                  <div class="text-stamp font-mono text-ink-faint">01 ПРОГРЕВ</div>
                  <div class="text-xs font-mono text-ink mt-0.5" id="tab-temp-0">25°C → 150°C</div>
                </button>
                <button class="stage-btn p-2.5 rounded border border-paper-border bg-paper text-left cursor-pointer" style="min-height:44px;" data-stage="1" type="button">
                  <div class="text-stamp font-mono text-ink-faint">02 АКТИВАЦИЯ</div>
                  <div class="text-xs font-mono text-ink mt-0.5" id="tab-temp-1">150°C → 190°C</div>
                </button>
                <button class="stage-btn p-2.5 rounded border border-ink bg-callout text-left cursor-pointer" style="min-height:44px;" data-stage="2" type="button">
                  <div class="text-stamp font-mono text-ink font-semibold">03 ОПЛАВЛЕНИЕ *</div>
                  <div class="text-xs font-mono text-ink font-semibold mt-0.5" id="tab-temp-2">217°C → 240°C</div>
                </button>
                <button class="stage-btn p-2.5 rounded border border-paper-border bg-paper text-left cursor-pointer" style="min-height:44px;" data-stage="3" type="button">
                  <div class="text-stamp font-mono text-ink-faint">04 ОХЛАЖДЕНИЕ</div>
                  <div class="text-xs font-mono text-ink mt-0.5" id="tab-temp-3">240°C → 100°C</div>
                </button>
              </div>

              <div class="bg-paper p-4 rounded space-y-4" style="border:1.5px solid var(--snyusya-border,#111111);">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-2 border-b border-paper-border">
                  <div class="flex items-center gap-2">
                    <span class="text-xs font-mono px-1.5 py-0.5 bg-ink text-paper rounded font-bold" id="detail-tag">ФАЗА 03</span>
                    <span class="font-semibold text-ink text-sm" id="detail-title">Оплавление (Reflow) — 217°C → 240°C</span>
                  </div>
                  <button class="btn btn-secondary text-xs font-mono" style="min-height:38px;" id="copy-stage-btn" type="button">
                    <span id="copy-btn-text">Скопировать параметры</span>
                  </button>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs font-mono">
                  <div class="p-2 bg-paper-subtle rounded border border-paper-border">
                    <div class="text-ink-faint text-stamp">СКОРОСТЬ / TAL</div>
                    <div class="text-ink font-semibold mt-1" id="detail-speed">TAL: 45 — 75 сек</div>
                  </div>
                  <div class="p-2 bg-paper-subtle rounded border border-paper-border">
                    <div class="text-ink-faint text-stamp">ДЛИТЕЛЬНОСТЬ</div>
                    <div class="text-ink font-semibold mt-1" id="detail-duration">Пик: 10 — 20 сек</div>
                  </div>
                  <div class="p-2 bg-paper-subtle rounded border border-paper-border">
                    <div class="text-ink-faint text-stamp">НИЖНИЙ ПОДОГРЕВ</div>
                    <div class="text-ink font-semibold mt-1" id="detail-bottom">170°C — 185°C</div>
                  </div>
                  <div class="p-2 bg-paper-subtle rounded border border-paper-border">
                    <div class="text-ink-faint text-stamp">СОПЛО ФЕНА</div>
                    <div class="text-ink font-semibold mt-1" id="detail-top">255°C (35 л/мин)</div>
                  </div>
                </div>

                <div class="text-xs text-ink-muted space-y-2 pt-1">
                  <div>
                    <strong class="text-ink font-medium">Физика процесса:</strong>
                    <span id="detail-desc">Полный переход шариков в жидкую фазу, смачивание контактных площадок и диффузионный рост интерметаллического слоя Cu6Sn5.</span>
                  </div>
                  <div class="p-3 rounded border border-paper-border bg-paper-subtle text-xs leading-relaxed">
                    <strong class="font-mono uppercase">Внимание:</strong>
                    <span id="detail-warning">Превышение 248–250 °C на кристалле ведёт к деламинации кремниевой подложки и необратимому перегреву.</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Section 3: Alloy Temperature Windows -->
        <section class="zine-card scroll-mt-20" id="alloys">
          <div class="margin-note">ПОС-61 ≠ SAC305, не путай!</div>
          <div class="zine-card__bar">
            <h2>3. ТЕМПЕРАТУРНЫЕ ОКНА ОСНОВНЫХ СПЛАВОВ</h2>
            <span>ПОС-61 / SAC305 / Sn42Bi58</span>
          </div>
          <div class="zine-card__body space-y-4">
            <div class="tech-table-wrap">
              <table class="tech-table">
                <caption>Базовые температурные режимы пайки и реболлинга</caption>
                <thead>
                  <tr>
                    <th scope="col">Сплав</th>
                    <th scope="col">T плавл.</th>
                    <th scope="col">Окно пайки</th>
                    <th scope="col">Техпаспорт</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="mono">SAC305 (Sn96.5Ag3Cu0.5)</td>
                    <td class="mono">217 °C</td>
                    <td class="mono">235–245 °C</td>
                    <td>
                      <button class="tag-btn" type="button" onclick="if(window.TCHP_UI){window.TCHP_UI.copyToClipboard('SAC305 | Liquidus: 217C | Reflow Window: 235-245C | TAL: 45-75s', this);}else{navigator.clipboard.writeText('SAC305 | Liquidus: 217C | Reflow Window: 235-245C | TAL: 45-75s'); this.innerText='[✓]';}">Копировать</button>
                    </td>
                  </tr>
                  <tr>
                    <td class="mono">Sn63Pb37 / ПОС-61</td>
                    <td class="mono">183–190 °C</td>
                    <td class="mono">210–220 °C</td>
                    <td>
                      <button class="tag-btn" type="button" onclick="if(window.TCHP_UI){window.TCHP_UI.copyToClipboard('Sn63Pb37: 183C (эвтектика) | ПОС-61: 183-190C (ГОСТ 21931) | Окно: 210-220C | TAL: 30-50s', this);}else{navigator.clipboard.writeText('Sn63Pb37: 183C (эвтектика) | ПОС-61: 183-190C (ГОСТ 21931) | Окно: 210-220C | TAL: 30-50s'); this.innerText='[✓]';}">Копировать</button>
                    </td>
                  </tr>
                  <tr>
                    <td class="mono">Sn42Bi58</td>
                    <td class="mono">138 °C</td>
                    <td class="mono">165–175 °C</td>
                    <td>
                      <button class="tag-btn" type="button" onclick="if(window.TCHP_UI){window.TCHP_UI.copyToClipboard('Sn42Bi58 | Eutectic: 138C | Reflow Window: 165-175C | TAL: 30-45s', this);}else{navigator.clipboard.writeText('Sn42Bi58 | Eutectic: 138C | Reflow Window: 165-175C | TAL: 30-45s'); this.innerText='[✓]';}">Копировать</button>
                    </td>
                  </tr>
                  <tr>
                    <td class="mono">Сплав Розе (Демонтаж)</td>
                    <td class="mono">94–96 °C</td>
                    <td class="mono">130–140 °C</td>
                    <td>
                      <button class="tag-btn" type="button" onclick="if(window.TCHP_UI){window.TCHP_UI.copyToClipboard('Сплав Розе | Melting: 94-96C | Desoldering Window: 130-140C', this);}else{navigator.clipboard.writeText('Сплав Розе | Melting: 94-96C | Desoldering Window: 130-140C'); this.innerText='[✓]';}">Копировать</button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <aside class="postit-note postit-note--pink" aria-label="Краткая шпаргалка по термопрофилю">
              <div class="postit-note__title">Профиль (кратко)</div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 font-mono text-xs">
                <div>• Разогрев: <strong>150–180 °C</strong></div>
                <div>• Выдержка: <strong>180–200 °C</strong></div>
                <div>• Пик: <strong>235–245 °C</strong></div>
                <div>• Охлаждение: <strong>до 2.5 °C/с</strong></div>
              </div>
            </aside>
          </div>
        </section>

        <!-- Section 4: Practical details -->
        <section class="zine-card scroll-mt-20" id="step-4">
          <div class="zine-card__bar">
            <h2>4. ПРАКТИЧЕСКИЕ НЮАНСЫ: ТЕРМОПАРЫ, ВЛАГА И ДЕЛАМИНАЦИЯ</h2>
            <span>КОНТРОЛЬ ОТК</span>
          </div>
          <div class="zine-card__body space-y-4">
            <ul class="bullet-list">
              <li><strong>Точка замера температуры:</strong> закрепляйте термопару типа К каптоновым скотчем непосредственно возле корпуса микросхемы на поверхности платы.</li>
              <li><strong>Влажность микросхем (MSL 3):</strong> если BGA-компонент лежал на воздухе дольше 72 часов, сушите чип 12–24 часа при 100–110 °C перед пайкой.</li>
              <li><strong>Критическая скорость нагрева:</strong> быстрее 2.5–3.0 °C/с приводит к расслоению стеклотекстолита (деламинации).</li>
            </ul>

            <figure class="my-4 rounded p-2.5 space-y-2" style="border:1.5px solid var(--snyusya-border,#111111); background:var(--snyusya-paper,#ffffff);">
              <img src="<?= esc_url($assets_base) ?>/assets/schematics/thermocouple-mount.svg" alt="Схема монтажа термопары К-типа возле галтелей шариковых выводов BGA" class="w-full h-auto block object-contain">
              <figcaption class="px-1 text-xs font-mono text-ink-muted flex items-center justify-between">
                <span><strong>Рис. 3.</strong> Схема монтажа термопары К-типа возле галтелей BGA.</span>
                <span class="hidden sm:inline">К-тип / Каптон</span>
              </figcaption>
            </figure>

            <div class="step-split pt-2">
              <div class="postit-note postit-note--pink">
                <div class="postit-note__title">Контроль перегрева (ОТК)</div>
                <p class="font-sans text-sm leading-relaxed m-0">
                  Если плата потемнела или пошла волной вокруг BGA — снижайте скорость подъёма до 1.5–2 °C/с и добавьте нижний подогрев.
                </p>
              </div>
              <div class="hero-visual hero-visual--compact">
                <div class="speech-bubble">Замеряй у корпуса, не на фене!</div>
                <img src="<?= esc_url($assets_base) ?>/assets/img/mascot/2.webp" alt="Снюся предупреждает о перегреве платы" class="snyusya-blend" width="160" height="160" loading="lazy" decoding="async">
              </div>
            </div>
          </div>
        </section>

        <section class="result-strip result-strip--breakout wash-amber" aria-label="Итоговая проверка термопрофиля">
          <div class="space-y-2">
            <span class="pill-pink font-mono text-[11px] font-bold px-2 py-0.5 rounded uppercase">Итог раздела</span>
            <div class="text-base font-sans font-bold text-ink leading-snug">Сверьте кривую с таблицей сплава перед пайкой рабочих плат.</div>
            <div class="result-strip__cta flex flex-wrap gap-2">
              <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="btn btn-primary">Рассчитать термопрофиль</a>
            </div>
          </div>
          <img src="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp" data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp" data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/4-anim.webp" alt="Снюся проверяет пайку под лупой" class="result-strip__mascot snyusya-hover-gif" width="184" height="184" loading="lazy" decoding="async" tabindex="0">
        </section>

        <!-- Section: FAQ Accordion -->
        <section class="zine-card scroll-mt-20" id="faq">
          <div class="zine-card__bar">
            <h2>ЧАСТЫЕ ВОПРОСЫ</h2>
            <span>FAQ</span>
          </div>
          <div class="zine-card__body divide-y divide-paper-border">
            <?php 
            $faq_idx = 0;
            foreach ($faq_items as $question => $answer): 
                $faq_idx++;
                $faq_id = 'faq-item-' . $faq_idx;
            ?>
              <div class="py-3">
                <button class="faq-toggle w-full text-left flex items-center justify-between gap-4 font-bold text-ink text-sm sm:text-base cursor-pointer" style="min-height:44px;" type="button" aria-expanded="false" aria-controls="<?= $faq_id ?>">
                  <span><?= e($question) ?></span>
                  <span class="font-mono text-ink-muted text-sm plus-icon shrink-0" aria-hidden="true">+</span>
                </button>
                <div id="<?= $faq_id ?>" class="faq-content hidden pt-2 text-sm text-ink-muted leading-relaxed">
                  <?= e($answer) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- Self-Check Block -->
        <section class="section-frame">
          <h2 class="section-tab section-tab--calc">Проверьте себя на верстаке</h2>
          <div class="section-box section-box--calc space-y-4">
            <p class="text-sm text-ink-muted m-0">Готовы применить знания на практике? Воспользуйтесь инструментами верстака.</p>
            <div class="grid-2">
              <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="tool-card">
                <div class="tool-card__left">
                  <div class="tool-icon" aria-hidden="true"><?= tp_icon('tool-thermometer', 'tool-svg') ?></div>
                  <div><div class="tool-title">Термокалькулятор</div><div class="tool-desc">Рассчитать режим жала</div></div>
                </div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
              <a href="<?= esc_url($site_root) ?>interactive.php#defect" class="tool-card">
                <div class="tool-card__left">
                  <div class="tool-icon" aria-hidden="true"><?= tp_icon('tool-chip', 'tool-svg') ?></div>
                  <div><div class="tool-title">Дерево дефектов</div><div class="tool-desc">Диагностика брака пайки</div></div>
                </div>
                <span class="arrow" aria-hidden="true">→</span>
              </a>
            </div>
          </div>
        </section>
        <?php else: ?>
        <!-- Engineering Article Draft / In-Development Workbench View -->
        <section class="zine-card">
          <div class="zine-card__bar">
            <h2>ПАРАМЕТРЫ И СПЕЦИФИКАЦИЯ</h2>
            <span>ЛАБОРАТОРНЫЕ ЗАМЕРЫ</span>
          </div>
          <div class="zine-card__body space-y-4">
            <p class="text-sm text-ink-muted leading-relaxed m-0">
              Данный технический регламент проходит этап практической верификации параметров на термовоздушных и контактных станциях лаборатории. Ниже приведены базовые параметры и ссылки на готовые инструменты.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-mono">
              <div class="p-3 rounded bg-paper-subtle border border-paper-border"><strong>Категория:</strong> <?= e($article['tag'] ?? 'РЭА') ?></div>
              <div class="p-3 rounded bg-paper-subtle border border-paper-border"><strong>Сложность:</strong> <?= e($article['difficulty'] ?? 'Инженер') ?></div>
              <div class="p-3 rounded bg-paper-subtle border border-paper-border"><strong>Время:</strong> ~<?= e($article['read_min'] ?? 7) ?> минут</div>
              <div class="p-3 rounded bg-paper-subtle border border-paper-border"><strong>Инструмент:</strong> <?= e(implode(', ', $article['required_tools'] ?? ['Паяльная станция', 'Термопара'])) ?></div>
            </div>
            <div class="flex flex-wrap gap-2.5">
              <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="btn btn-primary">Калькулятор t°C пайки →</a>
              <a href="<?= esc_url(tchp_get_article_url('temperaturnye-profili', 1)) ?>" class="btn btn-secondary">Базовый регламент BGA →</a>
            </div>
          </div>
        </section>
        <?php endif; ?>

      </article>

      <!-- Result Strip + Copy Article Link + Mascot Breakout -->
      <div class="result-strip result-strip--breakout wash-sage">
        <div>
          <div>СТАТУС: Черновик на верификации (ориентиры по ГОСТ 21931-76 / IPC-A-610J).</div>
          <div class="result-strip__cta flex flex-wrap gap-2.5">
            <button type="button" id="copy-article-link-btn" onclick="navigator.clipboard.writeText(window.location.href).then(()=>{var t=this.querySelector('.btn-label');if(t){t.textContent='Скопировано!';setTimeout(()=>{t.textContent='Скопировать ссылку';},2500);}});" class="btn btn-secondary text-xs font-mono">
              <?= tp_icon('link', 'w-4 h-4') ?>
              <span class="btn-label">Скопировать ссылку</span>
            </button>
            <a href="<?= esc_url($site_root) ?>interactive.php" class="btn btn-primary">Открыть калькуляторы →</a>
          </div>
        </div>
        <img
          src="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
          data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/1.webp"
          data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/1-anim.webp"
          alt="Снюся подтверждает успешную проверку регламента"
          class="result-strip__mascot snyusya-hover-gif"
          tabindex="0"
        />
      </div>

      <!-- Related Reading -->
      <section class="section-frame">
        <h2 class="section-tab">Другие материалы</h2>
        <div class="section-box">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <?php foreach ($related_articles as $rel): ?>
              <a class="tool-card" href="<?= esc_url(tchp_get_article_url($rel['slug'] ?? '', $rel['id'] ?? 0)) ?>">
                <div class="tool-card__left">
                  <div>
                    <div class="article-card__meta"><?= e($rel['tag'] ?? 'Материал') ?></div>
                    <div class="tool-title text-xs"><?= e($rel['title']) ?></div>
                  </div>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

    </div>

    <!-- Sticky Floating Table of Contents Sidebar (Desktop) -->
    <aside class="hidden lg:block lg:col-span-4 sticky top-6 space-y-5 min-w-0">

      <?php if (!empty($lesson)): ?>
      <div class="zine-card">
        <div class="zine-card__bar">
          <span>ПАСПОРТ УРОКА</span>
          <span><?= e($lesson['read_min']) ?> МИН</span>
        </div>
        <div class="zine-card__body space-y-2 text-xs font-mono">
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Статус:</span><span class="font-bold text-emerald-700 dark:text-emerald-400">Регламент готов</span></div>
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Категория:</span><span class="font-bold"><?= e($lesson['tag']) ?></span></div>
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Сложность:</span><span><?= e($lesson['difficulty']) ?></span></div>
          <div class="flex justify-between pt-1"><span class="text-ink-muted">Чек-лист:</span><span id="sidebar-check-status" class="font-bold">0/<?= count($lesson['checklist']) ?> выполнено</span></div>
        </div>
      </div>

      <div class="zine-card">
        <div class="zine-card__bar">
          <span>ВСЕ 10 МИКРОУРОКОВ</span>
          <span>СЕРИЯ ТЧП</span>
        </div>
        <div class="zine-card__body">
          <nav class="space-y-1 text-xs font-mono max-h-[360px] overflow-y-auto pr-1">
            <?php foreach (get_all_lessons() as $idx => $l): ?>
              <?php $is_curr = ($l['slug'] === $lesson['slug']); ?>
              <a href="<?= esc_url(tchp_get_article_url($l['slug'] ?? '', 0)) ?>"
                 class="block px-2.5 py-2 rounded <?= $is_curr ? 'bg-ink text-paper font-bold' : 'text-ink-muted hover:text-ink hover:bg-paper-subtle' ?>">
                <div class="flex items-center justify-between gap-2">
                  <span class="truncate"><?= ($idx + 1) ?>. <?= e($l['title']) ?></span>
                  <span class="shrink-0"><?= $l['read_min'] ?>м</span>
                </div>
              </a>
            <?php endforeach; ?>
          </nav>
        </div>
      </div>

      <?php elseif ($slug === 'temperaturnye-profili'): ?>
      <div class="zine-card">
        <div class="zine-card__bar">
          <span>СОДЕРЖАНИЕ</span>
          <span>4 РАЗДЕЛА</span>
        </div>
        <div class="zine-card__body">
          <nav class="space-y-1 text-xs font-mono" id="toc-nav">
            <a class="toc-link block px-2 py-1.5 rounded text-ink font-semibold hover:bg-paper-subtle" href="#step-1">1. Теплоёмкость и датчики</a>
            <a class="toc-link block px-2 py-1.5 rounded text-ink-muted hover:text-ink hover:bg-paper-subtle" href="#step-2">2. Четыре фазы кривой</a>
            <a class="toc-link block px-2 py-1.5 rounded text-ink-muted hover:text-ink hover:bg-paper-subtle" href="#alloys">3. Температурные окна</a>
            <a class="toc-link block px-2 py-1.5 rounded text-ink-muted hover:text-ink hover:bg-paper-subtle" href="#step-4">4. Практика и защита от брака</a>
            <a class="toc-link block px-2 py-1.5 rounded text-ink-muted hover:text-ink hover:bg-paper-subtle" href="#faq">Частые вопросы</a>
          </nav>
        </div>
      </div>
      <?php else: ?>
      <div class="zine-card">
        <div class="zine-card__bar">
          <span>ПАСПОРТ МАТЕРИАЛА</span>
          <span>ТЧП-LAB</span>
        </div>
        <div class="zine-card__body space-y-2 text-xs font-mono">
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Статус:</span><span class="font-semibold text-amber-700 dark:text-amber-400">В разработке</span></div>
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Категория:</span><span><?= e($article['tag'] ?? 'РЭА') ?></span></div>
          <div class="flex justify-between py-1 border-b border-paper-border"><span class="text-ink-muted">Сложность:</span><span><?= e($article['difficulty'] ?? 'Инженер') ?></span></div>
          <div class="flex justify-between pt-1"><span class="text-ink-muted">Чтение:</span><span>~<?= e($article['read_min'] ?? 7) ?> мин</span></div>
        </div>
      </div>
      <?php endif; ?>

      <div class="postit-note space-y-3">
        <div class="postit-note__title">ЭКСПРЕСС-ВЕРСТАК // LAB</div>
        <p class="text-xs font-sans leading-relaxed m-0">
          Мгновенный расчёт сплавов, допустимого тока провода и проверка классов флюса прямо на странице статьи.
        </p>
        <button type="button" onclick="if(window.openLabDrawer)window.openLabDrawer();" aria-haspopup="dialog" aria-expanded="false" aria-controls="lab-drawer-backdrop" aria-label="Открыть выдвижной верстак" class="btn btn-primary w-full text-xs font-mono">
          <?= tp_icon('sliders', 'w-4 h-4') ?>
          <span>Выдвинуть верстак ↗</span>
        </button>
      </div>

    </aside>

  </div>
</main>

<!-- Interactive Simulator & UX Scripts -->
<script>
(function() {
  const alloyData = {
    sac305: {
      name: 'SAC305 (Sn96.5 Ag3.0 Cu0.5)',
      stages: [
        {
          tabTemp: '25°C → 150°C',
          tag: 'ФАЗА 01',
          title: 'Прогрев (Preheat) — 25°C → 150°C',
          speed: '1.0 — 2.5°C/сек',
          duration: '60 — 90 сек',
          bottom: '120°C — 140°C',
          top: '180°C (25 л/мин)',
          desc: 'Плавный подогрев многослойной платы для исключения термического удара и коробления текстолита.',
          warning: 'Скорость свыше 3.0°C/с приводит к микротрещинам в керамических конденсаторах MLCC.'
        },
        {
          tabTemp: '150°C → 190°C',
          tag: 'ФАЗА 02',
          title: 'Активация (Soak) — 150°C → 190°C',
          speed: '0.5 — 1.0°C/сек',
          duration: '60 — 120 сек',
          bottom: '150°C — 160°C',
          top: '210°C (30 л/мин)',
          desc: 'Выравнивание температурного поля под чипом и по краям платы. Химическое травление оксидов меди флюсом.',
          warning: 'Слишком долгий soak (>120с) полностью выжигает активность флюса до фазы оплавления.'
        },
        {
          tabTemp: '217°C → 240°C',
          tag: 'ФАЗА 03',
          title: 'Оплавление (Reflow) — 217°C → 240°C',
          speed: 'TAL: 45 — 75 сек',
          duration: 'Пик: 10 — 20 сек',
          bottom: '170°C — 185°C',
          top: '255°C (35 л/мин)',
          desc: 'Полный переход шариков в жидкую фазу, смачивание контактных площадок и диффузионный рост интерметаллического слоя Cu6Sn5.',
          warning: 'Превышение 248–250°C на кристалле ведет к деламинации кремниевой подложки и необратимому перегреву.'
        },
        {
          tabTemp: '240°C → 100°C',
          tag: 'ФАЗА 04',
          title: 'Охлаждение (Cooling) — 240°C → 100°C',
          speed: '2.0 — 4.0°C/сек',
          duration: '40 — 60 сек',
          bottom: 'Отключен',
          top: 'Остывание (обдув)',
          desc: 'Быстрая контролируемая кристаллизация припоя, обеспечивающая мелкодисперсную пластичную структуру галтелей.',
          warning: 'Охлаждение медленнее 1°C/с образует хрупкие игольчатые кристаллы интерметаллида.'
        }
      ]
    },
    pos61: {
      name: 'ПОС-61 (ГОСТ 21930-76, 59–61% Sn)',
      stages: [
        {
          tabTemp: '25°C → 130°C',
          tag: 'ФАЗА 01',
          title: 'Прогрев (Preheat) — 25°C → 130°C',
          speed: '1.0 — 2.0°C/сек',
          duration: '60 — 80 сек',
          bottom: '110°C — 120°C',
          top: '160°C (25 л/мин)',
          desc: 'Плавный подъем температуры для безопасного старта испарения растворителей флюса.',
          warning: 'Избегайте локального нагрева: нижний подогрев обязателен для свинца на платах толще 1.2 мм.'
        },
        {
          tabTemp: '130°C → 165°C',
          tag: 'ФАЗА 02',
          title: 'Активация (Soak) — 130°C → 165°C',
          speed: '0.5 — 1.0°C/сек',
          duration: '50 — 90 сек',
          bottom: '135°C — 145°C',
          top: '185°C (30 л/мин)',
          desc: 'Равномерный прогрев шариков BGA и активация смоляных кислот флюса.',
          warning: 'Не задерживайте температуру выше 170°C, чтобы не истощить флюс.'
        },
        {
          tabTemp: '183°C → 215°C',
          tag: 'ФАЗА 03',
          title: 'Оплавление (Reflow) — 183°C (солидус) / 190°C (ликвидус) → 215°C',
          speed: 'TAL (>190°C): 35 — 60 сек',
          duration: 'Пик: 10 — 15 сек',
          bottom: '150°C — 160°C',
          top: '225°C (30 л/мин)',
          desc: 'Переход через температурный интервал кристаллизации (солидус 183 °C, ликвидус 190 °C). Зеркальная блестящая галтель при температуре соединения выше 205 °C.',
          warning: 'Нагрев свыше 225°C избыточен. В интервале 183–190 °C недопустимы механические колебания платы.'
        },
        {
          tabTemp: '215°C → 90°C',
          tag: 'ФАЗА 04',
          title: 'Охлаждение (Cooling) — 215°C → 90°C',
          speed: '2.0 — 3.5°C/сек',
          duration: '35 — 50 сек',
          bottom: 'Отключен',
          top: 'Остывание (обдув)',
          desc: 'Формирование блестящей гладкой структуры паяного соединения без раковин.',
          warning: 'Не допускайте резкого удара холодом из компрессора (термошок).'
        }
      ]
    },
    sn42: {
      name: 'Sn42Bi58 (Низкотемпературный)',
      stages: [
        {
          tabTemp: '25°C → 100°C',
          tag: 'ФАЗА 01',
          title: 'Прогрев (Preheat) — 25°C → 100°C',
          speed: '1.0°C/сек',
          duration: '50 — 70 сек',
          bottom: '80°C — 90°C',
          top: '130°C (20 л/мин)',
          desc: 'Деликатный нагрев термопластичных шлейфов и тонких подложек.',
          warning: 'Осторожно с давлением воздуха из сопла: пластик разъемов размягчается.'
        },
        {
          tabTemp: '100°C → 125°C',
          tag: 'ФАЗА 02',
          title: 'Активация (Soak) — 100°C → 125°C',
          speed: '0.4 — 0.8°C/сек',
          duration: '40 — 60 сек',
          bottom: '100°C — 110°C',
          top: '145°C (25 л/мин)',
          desc: 'Стабилизация температуры перед мгновенной эвтектикой висмута.',
          warning: 'Не применяйте высокоактивные спирто-канифольные флюсы с высокой температурой активации.'
        },
        {
          tabTemp: '138°C → 165°C',
          tag: 'ФАЗА 03',
          title: 'Оплавление (Reflow) — 138°C → 165°C',
          speed: 'TAL: 30 — 45 сек',
          duration: 'Пик: 8 — 12 сек',
          bottom: '120°C — 130°C',
          top: '175°C (25 л/мин)',
          desc: 'Низкотемпературная посадка чувствительных кремниевых датчиков и светодиодов.',
          warning: 'Висмут хрупок на изгиб: не используйте для плат с механической нагрузкой.'
        },
        {
          tabTemp: '165°C → 80°C',
          tag: 'ФАЗА 04',
          title: 'Охлаждение (Cooling) — 165°C → 80°C',
          speed: '1.5 — 2.5°C/сек',
          duration: '30 — 40 сек',
          bottom: 'Отключен',
          top: 'Остывание (обдув)',
          desc: 'Аккуратный естественный спад температуры без температурного шока полимеров.',
          warning: 'Не подвергайте плату механическим вибрациям до полного затвердевания (130°C).'
        }
      ]
    }
  };

  let currentAlloy = 'sac305';
  let currentStage = 2; // Reflow active

  function renderSimulator() {
    if (!document.getElementById('simulator') || !document.getElementById('detail-tag')) return;
    const alloy = alloyData[currentAlloy];

    // Update tab temps
    for (let i = 0; i < 4; i++) {
      const tabElem = document.getElementById('tab-temp-' + i);
      if (tabElem) tabElem.textContent = alloy.stages[i].tabTemp;
    }

    // Style stage tabs
    const stageButtons = document.querySelectorAll('.stage-btn');
    stageButtons.forEach((btn, idx) => {
      const titleDiv = btn.querySelector('div:first-child');
      const tempDiv = btn.querySelector('div:last-child');
      if (idx === currentStage) {
        btn.className = 'stage-btn p-2.5 rounded border border-ink bg-callout text-left transition-all shadow-sm';
        if (titleDiv) titleDiv.className = 'text-stamp font-mono text-ink font-semibold';
        if (tempDiv) tempDiv.className = 'text-xs font-mono text-ink font-semibold mt-0.5';
      } else {
        btn.className = 'stage-btn p-2.5 rounded border border-paper-border bg-paper text-left transition-all hover:border-paper-border-dark';
        if (titleDiv) titleDiv.className = 'text-stamp font-mono text-ink-faint';
        if (tempDiv) tempDiv.className = 'text-xs font-mono text-ink mt-0.5';
      }
    });

    // Update active stage details
    const st = alloy.stages[currentStage];
    document.getElementById('detail-tag').textContent = st.tag;
    document.getElementById('detail-title').textContent = st.title;
    document.getElementById('detail-speed').textContent = st.speed;
    document.getElementById('detail-duration').textContent = st.duration;
    document.getElementById('detail-bottom').textContent = st.bottom;
    document.getElementById('detail-top').textContent = st.top;
    document.getElementById('detail-desc').textContent = st.desc;
    document.getElementById('detail-warning').textContent = st.warning;
  }

  // Alloy clicks
  const alloyButtons = document.querySelectorAll('.alloy-btn');
  alloyButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      currentAlloy = btn.getAttribute('data-alloy');
      alloyButtons.forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-pressed', 'false');
      });
      btn.classList.add('active');
      btn.setAttribute('aria-pressed', 'true');
      renderSimulator();
    });
  });

  // Stage tab clicks
  const stageButtons = document.querySelectorAll('.stage-btn');
  stageButtons.forEach((btn, idx) => {
    btn.addEventListener('click', () => {
      currentStage = idx;
      renderSimulator();
    });
  });

  // Copy stage parameters
  const copyBtn = document.getElementById('copy-stage-btn');
  const copyBtnText = document.getElementById('copy-btn-text');
  if (copyBtn) {
    copyBtn.addEventListener('click', () => {
      const st = alloyData[currentAlloy].stages[currentStage];
      const text = `${alloyData[currentAlloy].name} | ${st.title} | Скорость/TAL: ${st.speed} | Стол: ${st.bottom} | Фен: ${st.top}`;
      if (window.TCHP_UI && window.TCHP_UI.copyToClipboard) {
        window.TCHP_UI.copyToClipboard(text, copyBtnText, 'Скопировано в буфер!');
      } else {
        navigator.clipboard.writeText(text).then(() => {
          copyBtnText.textContent = 'Скопировано в буфер!';
          setTimeout(() => {
            copyBtnText.textContent = 'Скопировать параметры';
          }, 2000);
        });
      }
    });
  }

  // FAQ accordion with accessible state
  const faqToggles = document.querySelectorAll('.faq-toggle');
  faqToggles.forEach(btn => {
    btn.addEventListener('click', () => {
      const content = btn.nextElementSibling;
      const plus = btn.querySelector('.plus-icon');
      const isClosed = content.classList.contains('hidden');
      
      if (isClosed) {
        content.classList.remove('hidden');
        btn.setAttribute('aria-expanded', 'true');
        if (plus) plus.textContent = '—';
      } else {
        content.classList.add('hidden');
        btn.setAttribute('aria-expanded', 'false');
        if (plus) plus.textContent = '+';
      }
    });
  });

  // Highlight active TOC link on scroll
  const sections = document.querySelectorAll('section[id]');
  const tocLinks = document.querySelectorAll('.toc-link');

  window.addEventListener('scroll', () => {
    let current = '';
    sections.forEach(sec => {
      const top = sec.offsetTop - 110;
      if (window.pageYOffset >= top) {
        current = sec.getAttribute('id');
      }
    });

    tocLinks.forEach(link => {
      const href = link.getAttribute('href').replace('#', '');
      if (href === current) {
        link.classList.add('text-ink', 'font-semibold', 'bg-paper-subtle');
        link.classList.remove('text-ink-muted');
      } else {
        link.classList.remove('text-ink', 'font-semibold', 'bg-paper-subtle');
        link.classList.add('text-ink-muted');
      }
    });
  });

  // Reading Progress Bar listener
  window.addEventListener('scroll', () => {
    const h = document.documentElement, b = document.body;
    const st = 'scrollTop', sh = 'scrollHeight';
    const percent = ((h[st]||b[st]) / ((h[sh]||b[sh]) - h.clientHeight)) * 100;
    const bar = document.getElementById('reading-progress');
    if (bar) bar.style.width = Math.min(100, Math.max(0, percent)) + '%';
  }, { passive: true });

  // Initial run
  renderSimulator();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
