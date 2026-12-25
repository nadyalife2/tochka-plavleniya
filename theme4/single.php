<?php
/**
 * The template for displaying all single posts
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 * @version 4.0.0
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/articles-data.php';

$site_root = function_exists('home_url') ? home_url('/') : '/';
$assets_base = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';

// 1. If viewed in WordPress and post exists in database
if (function_exists('have_posts') && have_posts()) {
    while (have_posts()) {
        the_post();

        $post_id    = get_the_ID();
        $page_title = get_the_title() . ' — ТОЧКА ПЛАВЛЕНИЯ';
        $excerpt_raw = has_excerpt() ? get_the_excerpt() : wp_trim_words(strip_tags(get_the_content()), 28, '...');
        $page_desc  = wp_strip_all_tags($excerpt_raw);
        $current_page = 'article';

        // Reading time calculation
        $reading_time = get_post_meta($post_id, 'tchp_reading_time', true);
        if (!$reading_time) {
            $content_text = strip_tags(get_the_content());
            $char_count   = function_exists('mb_strlen') ? mb_strlen($content_text, 'UTF-8') : strlen($content_text);
            $word_count   = $char_count > 0 ? (function_exists('mb_split') ? count(mb_split('\s+', $content_text)) : str_word_count($content_text)) : 80;
            $reading_time = max(2, ceil($word_count / 160));
        }

        // Categories & Standard badge
        $categories  = get_the_category();
        $primary_cat = !empty($categories) ? $categories[0] : null;
        $standard    = get_post_meta($post_id, 'tchp_standard', true) ?: '';
        $std_class   = get_post_meta($post_id, 'tchp_standard_class', true) ?: '';

        // Difficulty, editorial, tools & FAQ resolution
        $post_slug   = get_post_field('post_name', $post_id);
        $lesson_data = function_exists('get_lesson_by_slug') ? get_lesson_by_slug($post_slug) : null;
        $article_data = function_exists('get_article_by_slug') ? get_article_by_slug($post_slug) : null;

        $difficulty = get_post_meta($post_id, 'tchp_difficulty', true);
        if (!$difficulty) {
            if (!empty($lesson_data['difficulty'])) {
                $difficulty = $lesson_data['difficulty'];
            } elseif (!empty($article_data['difficulty'])) {
                $difficulty = $article_data['difficulty'];
            } else {
                $difficulty = 'Инженер';
            }
        }

        // Editorial data (Status, Reviewer, Date)
        $editorial = function_exists('tchp_get_editorial_data') 
            ? tchp_get_editorial_data($post_id) 
            : [
                'status'        => 'unreviewed',
                'reviewer_id'   => 0,
                'reviewer_name' => '',
                'reviewed_at'   => '',
                'is_outdated'   => false,
                'is_verified'   => false,
            ];

        // Tools resolution (Meta takes precedence, empty meta stays empty, lesson is fallback only if meta absent)
        $required_tools = function_exists('tchp_get_article_tools') 
            ? tchp_get_article_tools($post_id) 
            : [];

        if (empty($required_tools) && !metadata_exists('post', $post_id, 'tchp_tools') && !metadata_exists('post', $post_id, 'tchp_tools_needed')) {
            if (!empty($lesson_data['required_tools'])) {
                foreach ($lesson_data['required_tools'] as $name => $desc) {
                    $required_tools[] = ['name' => (string) $name, 'model' => '', 'purpose' => (string) $desc];
                }
            } elseif (!empty($article_data['required_tools'])) {
                foreach ($article_data['required_tools'] as $item) {
                    $required_tools[] = ['name' => (string) $item, 'model' => '', 'purpose' => ''];
                }
            }
        }

        // FAQ items, sources & canonical URL
        $article_faq = function_exists('tchp_get_article_faq') ? tchp_get_article_faq($post_id) : [];
        $article_sources = function_exists('tchp_get_article_sources') ? tchp_get_article_sources($post_id) : [];
        $canonical_url = function_exists('get_permalink') ? get_permalink($post_id) : '';
        $solder_alloy = get_post_meta($post_id, 'tchp_solder_alloy', true) ?: '';
        $temp_range   = get_post_meta($post_id, 'tchp_temp_range', true) ?: '';
        $temp_peak    = get_post_meta($post_id, 'tchp_temp_peak', true) ?: '';

        // Additional head tags (Schema.org & article CSS)
        $tchp_article_css_ver = file_exists(__DIR__ . '/assets/css/article.css') ? filemtime(__DIR__ . '/assets/css/article.css') : '1.0.0';
        ob_start();
        ?>
        <link rel="stylesheet" href="<?= esc_url($assets_base) ?>/assets/css/article.css?v=<?= $tchp_article_css_ver ?>">
        <?php
        $should_render_schema = function_exists('tchp_should_render_theme_schema')
            ? tchp_should_render_theme_schema($post_id)
            : !class_exists('RankMath');
        if ($should_render_schema && function_exists('tchp_render_wp_article_schema')) {
            echo tchp_render_wp_article_schema($post_id);
        }
        $extra_head = ob_get_clean();

        // Include unified header
        include __DIR__ . '/includes/header.php';
        ?>

        <!-- Reading progress bar -->
        <div id="reading-progress"></div>
        <script>
          window.addEventListener('scroll', function() {
            var h = document.documentElement, b = document.body;
            var st = 'scrollTop', sh = 'scrollHeight';
            var percent = (h[st]||b[st]) / ((h[sh]||b[sh]) - h.clientHeight) * 100;
            var el = document.getElementById('reading-progress');
            if (el) el.style.width = Math.min(100, Math.max(0, percent)) + '%';
          });
        </script>

        <!-- Main Container in Snyusya Notebook Layout -->
        <main class="w-full flex-grow pb-10 space-y-6" id="main-content">

          <!-- Breadcrumbs -->
          <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap" aria-label="Хлебные крошки">
            <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
            <span aria-hidden="true">→</span>
            <?php if ($primary_cat): ?>
              <a class="underline hover:text-ink" href="<?= esc_url(get_category_link($primary_cat->term_id)) ?>"><?= esc_html($primary_cat->name) ?></a>
              <span aria-hidden="true">→</span>
            <?php else: ?>
              <a class="underline hover:text-ink" href="<?= esc_url(function_exists('tchp_get_articles_url') ? tchp_get_articles_url() : ($site_root . 'articles/')) ?>">Статьи</a>
              <span aria-hidden="true">→</span>
            <?php endif; ?>
            <span class="text-ink font-bold truncate max-w-xs sm:max-w-md"><?= esc_html(get_the_title()) ?></span>
          </nav>

          <!-- Center Article + Table of Contents Layout -->
          <div class="relative grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- Central Editorial Column (8 cols) -->
            <div class="lg:col-span-8 space-y-6 min-w-0">

              <!-- Article Header Zine Card -->
              <section class="zine-card">
                <div class="zine-card__bar">
                  <span><?= !empty($standard) ? esc_html($standard) : 'ТЕХРЕГЛАМЕНТ РАБОТ' ?><?= !empty($std_class) ? ' · ' . esc_html($std_class) : '' ?></span>
                  <span><span class="portal-dot" aria-hidden="true"></span><?= !empty($editorial['is_verified']) ? 'ОТК-2026' : 'РЕДАКЦИЯ ТЧП' ?></span>
                </div>
                <div class="zine-card__body space-y-4">
                  <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>

                  <div class="article-meta-row pr-24">
                    <span><?= esc_html(get_the_author()) ?></span>
                    <span>~<?= esc_html($reading_time) ?> мин чтения</span>
                    <span>Уровень: <?= esc_html($difficulty) ?></span>
                    <?php if (!empty($standard)): ?>
                      <span><?= esc_html($standard) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($std_class)): ?>
                      <span><?= esc_html($std_class) ?></span>
                    <?php endif; ?>
                  </div>

                  <h1 class="article-title"><?= esc_html(get_the_title()) ?></h1>

                  <div class="quick-spec-passport p-3.5 rounded bg-paper-subtle space-y-2 text-xs font-mono" style="border: 1.5px solid var(--snyusya-border, #111111);">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-paper-border">
                      <span class="font-bold uppercase">ПАСПОРТ ТЕХПРОЦЕССА</span>
                      <time datetime="<?= esc_attr(get_the_date('c')) ?>"><?= esc_html(get_the_date('j F Y')) ?></time>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                      <div><span class="text-ink-muted block">Время:</span><strong>~<?= esc_html($reading_time) ?> мин</strong></div>
                      <div><span class="text-ink-muted block">Стандарт:</span><strong><?= esc_html($standard ?: 'IPC-A-610J') ?></strong></div>
                      <div><span class="text-ink-muted block">Сплав:</span><strong><?= esc_html($solder_alloy && $solder_alloy !== 'universal' ? safe_strtoupper($solder_alloy) : 'Универсальный') ?></strong></div>
                      <div><span class="text-ink-muted block">Режим жала:</span><strong><?= esc_html($temp_range ?: ($temp_peak ?: 'По паспорту')) ?></strong></div>
                    </div>
                    <?php if (!empty($required_tools)): ?>
                      <div class="pt-1 flex flex-wrap items-center gap-1.5">
                        <span class="text-ink-muted uppercase font-bold">Оснастка:</span>
                        <?php foreach ($required_tools as $tool):
                          $tool_name = is_array($tool) ? ($tool['name'] ?? '') : (string) $tool;
                          $tool_model = is_array($tool) ? ($tool['model'] ?? '') : '';
                          $tool_purpose = is_array($tool) ? ($tool['purpose'] ?? '') : '';
                          if (empty($tool_name)) continue;
                        ?>
                          <span class="px-2 py-0.5 rounded bg-paper border border-paper-border" <?= !empty($tool_purpose) ? 'title="' . esc_attr($tool_purpose) . '"' : '' ?>>
                            <?= esc_html($tool_name) ?><?= !empty($tool_model) ? ' (' . esc_html($tool_model) . ')' : '' ?>
                          </span>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="flex flex-wrap items-center gap-2.5 pt-1">
                    <button type="button" id="btnWorkbenchMode" onclick="toggleWorkbenchMode()" class="btn btn-secondary text-xs font-mono" style="min-height:40px;" title="Режим для чтения за паяльным верстаком: крупный контрастный шрифт и удержание экрана включенным (Wake Lock)">
                      <?= tp_icon('zap', 'w-4 h-4') ?>
                      <span>Верстак-режим</span>
                    </button>
                    <button type="button" onclick="window.print()" class="no-print hidden sm:inline-flex btn btn-secondary text-xs font-mono" style="min-height:40px;" title="Распечатать технологическую карту (Ctrl+P)">
                      <?= tp_icon('printer', 'w-4 h-4') ?>
                      <span>Печать техкарты</span>
                    </button>
                    <?php if (!empty($editorial['is_verified'])): ?>
                      <span class="flex items-center gap-1 text-emerald-700 dark:text-emerald-400 font-mono text-xs font-bold ml-auto" title="<?= esc_attr('Проверил инженер: ' . ($editorial['reviewer_name'] ?: 'ОТК') . (!empty($editorial['reviewed_at']) ? ' (' . date_i18n('d.m.Y', strtotime($editorial['reviewed_at'])) . ')' : '')) ?>">
                        <?= tp_icon('shield-check', 'w-4 h-4') ?>
                        <span>Проверено редакцией</span>
                      </span>
                    <?php else: ?>
                      <span class="flex items-center gap-1 text-ink-muted font-mono text-xs ml-auto" title="Материал ожидает подтверждения инженером ОТК">
                        <?= tp_icon('clock', 'w-4 h-4') ?>
                        <span>Редакционная проверка не завершена</span>
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
              </section>

                <?php
                // Детекция тем с высоким напряжением 220В / сетевые блоки питания
                $check_safety_text = get_the_title() . ' ' . get_the_content();
                $is_high_voltage = (bool) preg_match('/220\s*[ВBвb]|сетев|импульсн|400\s*[ВBвb]|высоковольт|блок\s*питани/ui', $check_safety_text);
                ?>
                <?php if ($is_high_voltage): ?>
                  <div class="section-frame" role="alert">
                    <div class="section-tab section-tab--defect flex items-center gap-1.5">
                      <?= tp_icon('alert-triangle', 'w-4 h-4') ?>
                      <span>ОТК БЕЗОПАСНОСТИ: ОПАСНОЕ НАПРЯЖЕНИЕ (220 В)</span>
                    </div>
                    <div class="section-box section-box--defect font-mono text-xs sm:text-sm leading-relaxed">
                      Работа с первичными цепями сетевого оборудования смертельно опасна. Перед началом пайки <strong>обесточьте устройство</strong> (выньте вилку из розетки) и <strong>разрядите входной сетевой электролит (400–450 В)</strong> через резистор 1–2 кОм мощностью 2–5 Вт. Запрещено закорачивать банку отвёрткой или касаться радиаторов горячей стороны!
                    </div>
                  </div>
                <?php endif; ?>

                <?php if (has_post_thumbnail()): ?>
                  <div class="zine-card overflow-hidden">
                    <div class="zine-card__body p-3">
                      <?php the_post_thumbnail('large', ['class' => 'w-full h-auto block object-cover rounded']); ?>
                    </div>
                  </div>
                <?php endif; ?>

                <?php
                // Clean content: remove duplicate lead paragraph and extract H2 headings for TOC
                $post_content_raw = get_the_content();
                $post_content_html = apply_filters('the_content', $post_content_raw);
                $excerpt_text = trim(strip_tags(get_the_excerpt()));

                // 1. Remove duplicate lead paragraph if the content starts with it
                if (!empty($excerpt_text)) {
                    $post_content_html = preg_replace_callback('/^\s*<p[^>]*>(.*?)<\/p>/is', function($matches) use ($excerpt_text) {
                        $p_text = trim(strip_tags($matches[1]));
                        $match_start = function_exists('mb_stripos') && function_exists('mb_substr')
                            ? (mb_stripos($p_text, mb_substr($excerpt_text, 0, 35, 'UTF-8'), 0, 'UTF-8') === 0)
                            : (stripos($p_text, substr($excerpt_text, 0, 35)) === 0);
                        if ($p_text === $excerpt_text || $match_start) {
                            return ''; // Drop duplicate lead
                        }
                        return $matches[0];
                    }, $post_content_html);
                }

                // 2. Extract Headings for TOC and ensure document-wide anchor uniqueness
                $article_toc = [];
                $detected_duplicates = [];
                $post_content_html = tchp_process_article_anchors($post_content_html, $article_toc, $detected_duplicates);
                ?>

                <?php if (!empty($excerpt_text)): ?>
                  <!-- AEO Answer First Technological Verdict Card -->
                  <div class="postit-note" aria-label="Технологический вердикт Answer First">
                    <div class="postit-note__title">ANSWER FIRST // ТЕХНОЛОГИЧЕСКИЙ ВЕРДИКТ</div>
                    <p class="text-sm sm:text-base font-semibold leading-snug m-0">
                      <?= esc_html($excerpt_text) ?>
                    </p>
                  </div>
                <?php endif; ?>

                <div class="pcb-connector" aria-hidden="true">
                  <div class="pcb-bus"><span></span><span></span><span></span></div>
                  <div class="pcb-bus"><span></span><span></span><span></span></div>
                </div>

                <!-- Gutenberg / Editor Dynamic Post Content -->
                <article class="article-content space-y-5 text-ink leading-relaxed">
                  <?= $post_content_html; ?>
                </article>

                <?php if (!empty($article_faq)): ?>
                  <!-- Visible FAQ Section (Single Source of Truth) -->
                  <section class="zine-card" id="article-faq" aria-labelledby="article-faq-title">
                    <div class="zine-card__bar">
                      <h2 id="article-faq-title">ЧАСТО ЗАДАВАЕМЫЕ ВОПРОСЫ (FAQ)</h2>
                      <span>ОТК // ВОПРОС-ОТВЕТ</span>
                    </div>
                    <div class="zine-card__body space-y-3">
                      <?php foreach ($article_faq as $faq_item): ?>
                        <details class="group rounded bg-paper-subtle p-3.5 open:bg-paper transition-colors" style="border: 1.5px solid var(--snyusya-border, #111111);">
                          <summary class="font-bold text-xs sm:text-sm text-ink cursor-pointer list-none flex items-center justify-between gap-2 select-none">
                            <span><?= esc_html($faq_item['q']) ?></span>
                            <span class="text-ink-muted text-xs font-mono" aria-hidden="true">▾</span>
                          </summary>
                          <div class="mt-2 text-xs sm:text-sm text-ink-muted leading-relaxed font-sans border-t border-paper-border pt-2">
                            <?= esc_html($faq_item['a']) ?>
                          </div>
                        </details>
                      <?php endforeach; ?>
                    </div>
                  </section>
                <?php endif; ?>

                <!-- Normative Sources & Citations Section -->
                <section class="zine-card" id="sec-sources" aria-labelledby="sec-sources-title">
                  <div class="zine-card__bar">
                    <h2 id="sec-sources-title">НОРМАТИВНЫЕ ИСТОЧНИКИ И СТАНДАРТЫ</h2>
                    <span>GEO / E-E-A-T</span>
                  </div>
                  <div class="zine-card__body">
                    <?php if (!empty($article_sources)): ?>
                      <ul class="bullet-list font-mono text-xs sm:text-sm">
                        <?php foreach ($article_sources as $src):
                          $s_title = is_array($src) ? ($src['title'] ?? ($src['name'] ?? ($src['url'] ?? ''))) : (string) $src;
                          $s_url   = is_array($src) ? ($src['url'] ?? '') : '';
                          $s_note  = is_array($src) ? ($src['note'] ?? '') : '';
                          if ($s_title === '' && $s_url === '') continue;
                        ?>
                          <li>
                            <?php if (!empty($s_url)): ?>
                              <a href="<?= esc_url($s_url) ?>" target="_blank" rel="noopener noreferrer" class="underline font-bold">
                                <?= esc_html($s_title ?: $s_url) ?>
                              </a>
                            <?php else: ?>
                              <strong><?= esc_html($s_title) ?></strong>
                            <?php endif; ?>
                            <?php if (!empty($s_note)): ?>
                              <span class="text-ink-muted"> — <?= esc_html($s_note) ?></span>
                            <?php endif; ?>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    <?php else: ?>
                      <p class="text-xs font-mono text-ink-muted m-0">
                        Технические данные сверены с ГОСТ 21930-76, ГОСТ 21931-76 и стандартом IPC-A-610J.
                      </p>
                    <?php endif; ?>
                  </div>
                </section>

                <?php
                $post_tags = get_the_tags();
                if (!empty($post_tags)):
                ?>
                  <div class="flex items-center gap-2 flex-wrap pt-1">
                    <span class="font-mono text-xs text-ink-muted">Теги:</span>
                    <?php foreach ($post_tags as $tag): ?>
                      <a href="<?= esc_url(get_tag_link($tag->term_id)) ?>" class="tag-btn">
                        #<?= esc_html($tag->name) ?>
                      </a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <!-- Interactive Tools Box & Share Strip -->
                <div class="result-strip">
                  <div>
                    <div class="text-sm">Инженерный справочник и калькуляторы ТЧП</div>
                    <div class="text-xs font-sans font-normal text-ink-muted mt-1">
                      Таблицы термопрофилей, допуски IPC-A-610 и подбор флюсов · Поделиться регламентом
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button" id="copy-article-link-btn" onclick="navigator.clipboard.writeText(window.location.href).then(()=>{var t=this.querySelector('.btn-label');if(t){t.textContent='Скопировано!';setTimeout(()=>{t.textContent='Скопировать ссылку';},2500);}});" class="btn btn-secondary text-xs font-mono">
                      <?= tp_icon('link', 'w-4 h-4') ?>
                      <span class="btn-label">Скопировать ссылку</span>
                    </button>
                    <a class="btn btn-primary text-xs font-mono" href="<?= esc_url($site_root) ?>interactive.php">
                      <span>Открыть калькуляторы →</span>
                    </a>
                  </div>
                </div>

                <!-- Post Navigation (Prev / Next) -->
                <nav class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2" aria-label="Навигация по статьям">
                  <?php
                  $prev_post = get_previous_post();
                  $next_post = get_next_post();
                  ?>
                  <?php if ($prev_post): ?>
                    <a href="<?= esc_url(get_permalink($prev_post)) ?>" class="tool-card">
                      <div class="tool-card__left">
                        <div>
                          <div class="article-card__meta">← Предыдущая статья</div>
                          <div class="tool-title"><?= esc_html(get_the_title($prev_post)) ?></div>
                        </div>
                      </div>
                    </a>
                  <?php else: ?>
                    <div></div>
                  <?php endif; ?>

                  <?php if ($next_post): ?>
                    <a href="<?= esc_url(get_permalink($next_post)) ?>" class="tool-card">
                      <div class="tool-card__left">
                        <div>
                          <div class="article-card__meta">Следующая статья →</div>
                          <div class="tool-title"><?= esc_html(get_the_title($next_post)) ?></div>
                        </div>
                      </div>
                    </a>
                  <?php endif; ?>
                </nav>

                <!-- Related Reading (3 articles) -->
                <?php
                $related_posts = get_posts([
                    'posts_per_page'      => 3,
                    'post__not_in'        => [$post_id],
                    'ignore_sticky_posts' => 1
                ]);
                if (!empty($related_posts)):
                ?>
                <div class="section-frame">
                  <h2 class="section-tab">Другие материалы</h2>
                  <div class="section-box">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                      <?php foreach ($related_posts as $rel): ?>
                        <?php
                        $rel_cats = get_the_category($rel->ID);
                        $rel_cat_name = !empty($rel_cats) ? $rel_cats[0]->name : 'Материал';
                        ?>
                        <a class="tool-card" href="<?= esc_url(get_permalink($rel)) ?>">
                          <div class="tool-card__left">
                            <div>
                              <div class="article-card__meta"><?= esc_html($rel_cat_name) ?></div>
                              <div class="tool-title text-xs"><?= esc_html(get_the_title($rel)) ?></div>
                            </div>
                          </div>
                        </a>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
                <?php endif; ?>

                <?php
                // Comments template (152-ФЗ disabled via filter)
                if (function_exists('comments_open') && (comments_open() || get_comments_number())):
                  if (function_exists('comments_template')) comments_template();
                endif;
                ?>

              </div><!-- /Central Editorial Column -->

              <!-- Sticky Floating Sidebar (Desktop) -->
              <aside class="hidden lg:block lg:col-span-4 sticky top-6 space-y-5 min-w-0">

                <!-- Article Passport Card -->
                <div class="zine-card">
                  <div class="zine-card__bar">
                    <span>ПАСПОРТ ТЕХПРОЦЕССА</span>
                    <span><?= esc_html($reading_time) ?> МИН</span>
                  </div>
                  <div class="zine-card__body space-y-2 text-xs font-mono">
                    <div class="flex items-center justify-between py-1 border-b border-paper-border">
                      <span class="text-ink-muted">Статус:</span>
                      <?php if (!empty($editorial['is_verified'])): ?>
                        <span class="font-bold text-emerald-700 dark:text-emerald-400">Регламент готов</span>
                      <?php elseif (!empty($editorial['is_outdated'])): ?>
                        <span class="font-bold text-amber-700 dark:text-amber-400">На ревизии</span>
                      <?php else: ?>
                        <span class="font-bold text-ink-muted">Черновик</span>
                      <?php endif; ?>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-paper-border">
                      <span class="text-ink-muted">Категория:</span>
                      <span class="text-ink font-bold"><?= esc_html($primary_cat ? $primary_cat->name : 'Монтаж РЭА') ?></span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-paper-border">
                      <span class="text-ink-muted">Сложность:</span>
                      <span class="text-ink font-bold"><?= esc_html($difficulty) ?></span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-paper-border">
                      <span class="text-ink-muted">Хронометраж:</span>
                      <span class="text-ink font-bold">~<?= esc_html($reading_time) ?> мин</span>
                    </div>
                    <div class="flex items-center justify-between pt-1">
                      <span class="text-ink-muted">Стандарт:</span>
                      <span class="font-bold text-ink font-mono"><?= esc_html($standard ?: 'IPC-A-610J') ?></span>
                    </div>
                  </div>
                </div>

                <!-- Article Table of Contents (TOC) -->
                <?php if (!empty($article_toc)): ?>
                <div class="zine-card" id="table-of-contents">
                  <div class="zine-card__bar">
                    <span>ОГЛАВЛЕНИЕ РЕГЛАМЕНТА</span>
                    <?php
                    $toc_cnt = count($article_toc);
                    $toc_mod100 = $toc_cnt % 100;
                    $toc_mod10 = $toc_cnt % 10;
                    $toc_word = ($toc_mod100 >= 11 && $toc_mod100 <= 14) ? 'ЭТАПОВ' : ($toc_mod10 === 1 ? 'ЭТАП' : ($toc_mod10 >= 2 && $toc_mod10 <= 4 ? 'ЭТАПА' : 'ЭТАПОВ'));
                    ?>
                    <span><?= $toc_cnt ?> <?= $toc_word ?></span>
                  </div>
                  <div class="zine-card__body">
                    <nav class="space-y-1 text-xs font-mono">
                      <?php foreach ($article_toc as $idx => $toc_item): ?>
                        <a href="#<?= esc_attr($toc_item['id']) ?>"
                           class="flex items-center gap-2 px-2.5 py-1.5 rounded transition-all text-ink-muted hover:text-ink hover:bg-paper-subtle">
                          <span class="text-ink font-bold shrink-0">§ <?= sprintf('%02d', $idx + 1) ?></span>
                          <span class="truncate"><?= esc_html($toc_item['title']) ?></span>
                        </a>
                      <?php endforeach; ?>
                    </nav>
                  </div>
                </div>
                <?php endif; ?>

                <!-- Series / Category Articles Navigation -->
                <?php
                $series_query_args = [
                    'posts_per_page'      => 6,
                    'post__not_in'        => [$post_id],
                    'ignore_sticky_posts' => 1
                ];
                if ($primary_cat) {
                    $series_query_args['cat'] = $primary_cat->term_id;
                }
                $series_posts = get_posts($series_query_args);
                if (!empty($series_posts)):
                ?>
                <div class="zine-card">
                  <div class="zine-card__bar">
                    <span>СТАТЬИ РАЗДЕЛА</span>
                    <span>СЕРИЯ ТЧП</span>
                  </div>
                  <div class="zine-card__body">
                    <nav class="space-y-1 text-xs font-mono max-h-[360px] overflow-y-auto pr-1">
                      <div class="block px-2.5 py-2 rounded bg-ink text-paper font-bold" aria-current="page">
                        <div class="flex items-center justify-between gap-2">
                          <span class="truncate">→ <?= esc_html(get_the_title()) ?></span>
                          <span class="shrink-0"><?= esc_html($reading_time) ?>м</span>
                        </div>
                      </div>
                      <?php foreach ($series_posts as $idx => $sp): ?>
                        <a href="<?= esc_url(get_permalink($sp)) ?>"
                           class="block px-2.5 py-2 rounded text-ink-muted hover:text-ink hover:bg-paper-subtle">
                          <div class="flex items-center justify-between gap-2">
                            <span class="truncate"><?= ($idx + 2) ?>. <?= esc_html(get_the_title($sp)) ?></span>
                            <span class="shrink-0">~5м</span>
                          </div>
                        </a>
                      <?php endforeach; ?>
                    </nav>
                  </div>
                </div>
                <?php endif; ?>

                <!-- Interactive Workbench Bridge -->
                <div class="postit-note space-y-3">
                  <div class="postit-note__title">ВЕРСТАК // LAB-TOOL</div>
                  <p class="text-xs font-sans leading-relaxed m-0">
                    Рассчитайте безопасный терморежим жала или подберите флюс под ваш сплав в 1 клик.
                  </p>
                  <a class="btn btn-primary w-full text-xs font-mono" href="<?= esc_url($site_root) ?>interactive.php">
                    <span>Открыть калькуляторы →</span>
                  </a>
                </div>

                <!-- Verified Engineer Badge -->
                <div class="zine-card">
                  <div class="zine-card__bar">
                    <span>АВТОР И КОНТРОЛЬ</span>
                    <span>ТЧП</span>
                  </div>
                  <div class="zine-card__body space-y-2.5">
                    <div class="flex items-center gap-3">
                      <div class="w-9 h-9 rounded border border-paper-border bg-ink text-paper font-mono font-bold flex items-center justify-center text-xs shrink-0">
                        ТП
                      </div>
                      <div>
                        <div class="font-bold text-ink text-xs font-sans"><?= !empty($editorial['reviewer_name']) ? esc_html($editorial['reviewer_name']) : esc_html(get_the_author()) ?></div>
                        <div class="text-stamp text-ink-muted font-mono">Лаборатория ТОЧКА ПЛАВЛЕНИЯ</div>
                      </div>
                    </div>
                    <div class="border-t border-paper-border pt-2">
                      <?php if (!empty($editorial['is_verified'])): ?>
                        <span class="text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">
                          ✓ Инженерная верификация
                        </span>
                      <?php elseif (!empty($editorial['is_outdated'])): ?>
                        <span class="inline-flex items-center gap-1.5 text-xs font-mono text-amber-700 dark:text-amber-400">
                          <?= tp_icon('alert-triangle', 'w-3.5 h-3.5') ?>
                          <span>Требуется повторная верификация</span>
                        </span>
                      <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 text-xs font-mono text-ink-muted">
                          <?= tp_icon('clock', 'w-3.5 h-3.5') ?>
                          <span>Ожидает проверки инженером</span>
                        </span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>

              </aside>

            </div><!-- /Layout Grid -->

        </main>

        <!-- Interactive Checklist Client Script -->
        <script>
        document.addEventListener('DOMContentLoaded', function() {
          const checkboxes = document.querySelectorAll('.checklist-box input[type="checkbox"], .article-content input[type="checkbox"]');
          if (!checkboxes.length) return;
          const pageKey = 'tp_chk_' + window.location.pathname;

          try {
            const saved = JSON.parse(localStorage.getItem(pageKey) || '[]');
            checkboxes.forEach((cb, idx) => {
              if (saved.includes(idx)) {
                cb.checked = true;
                const parent = cb.closest('li') || cb.closest('label');
                if (parent) parent.classList.add('line-through', 'opacity-70');
              }
            });
          } catch(e) {}

          checkboxes.forEach((cb, idx) => {
            cb.addEventListener('change', function() {
              const parent = this.closest('li') || this.closest('label');
              if (parent) {
                if (this.checked) {
                  parent.classList.add('line-through', 'opacity-70');
                } else {
                  parent.classList.remove('line-through', 'opacity-70');
                }
              }
              const checkedIndices = Array.from(checkboxes)
                .map((c, i) => c.checked ? i : null)
                .filter(i => i !== null);
              localStorage.setItem(pageKey, JSON.stringify(checkedIndices));
            });
          });
        });

        // Режим «У верстака» (Workbench Mode) с удержанием экрана через Wake Lock API
        let tchpWakeLock = null;
        function toggleWorkbenchMode() {
          const body = document.body;
          const btn = document.getElementById('btnWorkbenchMode');
          const iconHtml = btn && btn.querySelector('svg') ? btn.querySelector('svg').outerHTML : '';
          const isActive = body.classList.toggle('workbench-mode-active');
          if (isActive) {
            if (btn) {
              btn.style.backgroundColor = '#ffc700';
              btn.style.color = '#0c0c0c';
              btn.innerHTML = iconHtml + '<span>Верстак: ВКЛ (экран горит)</span>';
            }
            if ('wakeLock' in navigator) {
              navigator.wakeLock.request('screen').then(wl => {
                tchpWakeLock = wl;
              }).catch(() => {});
            }
          } else {
            if (btn) {
              btn.style.backgroundColor = '';
              btn.style.color = '';
              btn.innerHTML = iconHtml + '<span>Верстак-режим</span>';
            }
            if (tchpWakeLock) {
              tchpWakeLock.release().catch(() => {});
              tchpWakeLock = null;
            }
          }
        }
        </script>

        <?php
        include __DIR__ . '/includes/footer.php';
        break; // Display single post
    }
} else {
    // 2. Fallback: check static articles if viewed outside WordPress database
    $slug = $_GET['slug'] ?? '';
    if (!empty($slug) && (get_article_by_slug($slug) || get_lesson_by_slug($slug))) {
        require __DIR__ . '/article.php';
    } else {
        http_response_code(404);
        require __DIR__ . '/404.php';
    }
}
