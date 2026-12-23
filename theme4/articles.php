<?php
/**
 * articles.php — Отдельная страница каталога всех статей, техрегламентов и уроков
 *
 * Работает как в автономном режиме (router.php -> /articles/), так и в WordPress
 * через шаблон page-articles.php (slug `articles`, plus zero-404 fallback в functions.php).
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/articles-data.php';
require_once __DIR__ . '/includes/rubrics-data.php';

$page_title   = "Статьи и техрегламенты по пайке — ТОЧКА ПЛАВЛЕНИЯ";
$page_desc    = "Полный каталог инженерных статей, разборов дефектов, руководств по флюсам, сплавам ПОС-61 и SAC305 и практических микроуроков по монтажу РЭА.";
$current_page = 'articles';

$assets_base  = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
$site_root    = function_exists('home_url') ? home_url('/') : '/';
$canonical_url = function_exists('home_url') ? home_url('/articles/') : 'https://tochka-plavleniya.ru/articles/';

$bento_articles = tchp_collect_bento_articles($articles, $assets_base, 50);

// JSON-LD CollectionPage + BreadcrumbList (только если Rank Math не активен)
ob_start();
?>
  <?php if (!defined('RANK_MATH_VERSION') && !function_exists('rank_math')): ?>
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "CollectionPage",
        "@id": "<?= esc_url($canonical_url) ?>#collection",
        "url": "<?= esc_url($canonical_url) ?>",
        "name": <?= json_encode($page_title, JSON_UNESCAPED_UNICODE) ?>,
        "description": <?= json_encode($page_desc, JSON_UNESCAPED_UNICODE) ?>,
        "inLanguage": "ru-RU",
        "numberOfItems": <?= count($bento_articles) ?>
      },
      {
        "@type": "BreadcrumbList",
        "itemListElement": [
          {
            "@type": "ListItem",
            "position": 1,
            "name": "Главная",
            "item": "<?= esc_url(function_exists('home_url') ? home_url('/') : 'https://tochka-plavleniya.ru/') ?>"
          },
          {
            "@type": "ListItem",
            "position": 2,
            "name": "Статьи и уроки",
            "item": "<?= esc_url($canonical_url) ?>"
          }
        ]
      }
    ]
  }
  </script>
  <?php endif; ?>
<?php
$extra_head = ob_get_clean();
include __DIR__ . '/includes/header.php';
?>

  <main id="main-content" class="w-full flex-grow pb-8 space-y-6">

    <!-- 1. CATALOG HERO ZINE CARD -->
    <section class="zine-card" aria-labelledby="articles-catalog-title">
      <div class="margin-note margin-note--low">Сохраните нужный регламент в закладки</div>
      <div class="zine-card__bar">
        <span>БАЗА ЗНАНИЙ // КАТАЛОГ СТАТЕЙ</span>
        <span><span class="portal-dot" aria-hidden="true"></span><?= count($bento_articles) ?> МАТЕРИАЛОВ</span>
      </div>
      <div class="zine-card__body">
        <span class="otk-stamp font-mono" style="font-family: var(--font-mono, 'JetBrains Mono', monospace);" aria-label="Штамп ОТК">ОТК</span>
        <div class="articles-hero-grid pr-14">
          <div class="space-y-3 min-w-0">
            <nav aria-label="Хлебные крошки" class="text-xs font-mono text-ink-muted flex items-center gap-1.5 flex-wrap">
              <a class="hover:text-ink underline" href="<?= esc_url($site_root) ?>">Главная</a>
              <span aria-hidden="true">→</span>
              <span class="text-ink font-bold" aria-current="location">Статьи и уроки</span>
            </nav>

            <h1 id="articles-catalog-title" class="hero-title" style="margin-bottom: 6px;">Статьи, регламенты и уроки</h1>
            <p class="hero-lead" style="margin-bottom: 0;">
              Все практические руководства по пайке, сплавам, флюсам и разбору реального брака в одном каталоге — с поиском, фильтрами и сортировкой.
            </p>
          </div>
          <div class="articles-sec-grid" aria-label="Быстрый фильтр по разделам">
            <?php
            $rubric_pills = [
                ['tag' => 'basics',    'code' => 'SEC.01', 'label' => 'Старт и база'],
                ['tag' => 'materials', 'code' => 'SEC.02', 'label' => 'Сплавы и флюс'],
                ['tag' => 'smd',       'code' => 'SEC.03', 'label' => 'Практика SMD'],
                ['tag' => 'defect',    'code' => 'SEC.04', 'label' => 'Брак и IPC'],
            ];
            foreach ($rubric_pills as $rp):
            ?>
              <button type="button" data-sec-filter="<?= e($rp['tag']) ?>" class="tag-btn justify-start text-left" style="width: 100%; min-height: 40px;">
                [<?= $rp['code'] ?>] <?= e($rp['label']) ?>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 2. FULL INTERACTIVE BENTO CATALOG -->
    <section id="articles" class="section-frame scroll-mt-24" aria-labelledby="articles-heading">
      <div class="margin-note">Фильтруйте по сплавам, SMD и браку</div>
      <img
        src="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp"
        data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/4.webp"
        data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/4-anim.webp"
        alt="Снюся осматривает каталог статей с лупой"
        class="folder-mascot folder-mascot--top-right snyusya-hover-gif"
        width="112"
        height="112"
        loading="lazy"
        decoding="async"
        tabindex="0"
      />
      <h2 id="articles-heading" class="section-tab section-tab--articles">Все статьи и уроки (<?= count($bento_articles) ?>)</h2>
      <div class="section-box section-box--articles">
        <div class="folder-toolbar">
          <div class="search-box">
            <?= tp_icon('search', 'w-4 h-4 shrink-0') ?>
            <input id="article-search" type="search" aria-label="Поиск по статьям, сплавам, ГОСТ" placeholder="Поиск по статьям, сплавам, ГОСТ..." />
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <div class="tag-row" id="tag-filters" role="group" aria-label="Фильтр по тегам">
              <button type="button" class="tag-btn active" data-tag="all" aria-pressed="true">Все</button>
              <button type="button" class="tag-btn" data-tag="basics" aria-pressed="false">Новичкам</button>
              <button type="button" class="tag-btn" data-tag="smd" aria-pressed="false">SMD</button>
              <button type="button" class="tag-btn" data-tag="materials" aria-pressed="false">Сплавы и флюс</button>
              <button type="button" class="tag-btn" data-tag="tools" aria-pressed="false">Инструмент</button>
              <button type="button" class="tag-btn" data-tag="defect" aria-pressed="false">Брак и IPC</button>
            </div>
            <label for="article-sort" class="text-xs font-mono text-ink-muted whitespace-nowrap">Сортировка:</label>
            <select id="article-sort" class="bg-paper text-ink font-mono text-xs rounded px-2.5 py-1.5 cursor-pointer" style="min-height:40px; border:1.5px solid var(--snyusya-border,#111111);">
              <option value="default">Сначала новые</option>
              <option value="time_asc">Сначала быстрые ↑</option>
              <option value="time_desc">Сначала лонгриды ↓</option>
            </select>
          </div>
        </div>

        <div id="articles-grid" class="articles-bento">
          <?php
          $ssr_items = tchp_assign_bento_breakouts(array_slice($bento_articles, 0, 6), 2);
          foreach ($ssr_items as $idx => $ba):
            $layout_cls = $idx === 0 ? 'article-card--wide article-card--img-left'
              : (($idx === 1 || $idx === 2) ? 'article-card--img-right'
              : ($idx === 3 ? 'article-card--wide article-card--img-right' : 'article-card--half article-card--img-right'));
            $has_gif = !empty($ba['gif']);
            $img_kind = $ba['img_kind'] ?? 'photo';
            $is_breakout = !empty($ba['breakout']) && $img_kind === 'mascot';
            $img_cls = 'article-card__img';
            if ($img_kind === 'mascot') {
              $img_cls .= ' article-card__img--mascot' . ($is_breakout ? ' article-card__img--breakout' : '');
            } elseif ($img_kind === 'schematic') {
              $img_cls .= ' article-card__img--contained article-card__img--schematic';
            } else {
              $img_cls .= ' article-card__img--contained article-card__img--photo';
            }
          ?>
            <a href="<?= esc_url($ba['href']) ?>" class="article-card <?= $layout_cls ?>">
              <img src="<?= esc_url($ba['img']) ?>" data-img-kind="<?= esc_attr($img_kind) ?>" data-breakout="<?= $is_breakout ? '1' : '0' ?>" <?= $has_gif ? 'data-static="' . esc_attr($ba['img']) . '" data-gif="' . esc_attr($ba['gif']) . '"' : '' ?> alt="" class="<?= $img_cls ?><?= $has_gif ? ' snyusya-hover-gif' : '' ?>" />
              <div class="article-card__body">
                <div class="article-card__meta"><?= esc_html($ba['badge']) ?> · <?= esc_html($ba['time']) ?></div>
                <h3 class="article-card__title"><?= esc_html($ba['title']) ?></h3>
                <p class="article-card__excerpt"><?= esc_html($ba['excerpt']) ?></p>
              </div>
              <?php if ($idx === 0): ?><span class="arrow" aria-hidden="true">→</span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>

        <nav class="pagination" aria-label="Пагинация статей">
          <div id="pagination-info" class="pagination__info" aria-live="polite"></div>
          <div id="pagination-btns" class="pagination__btns"></div>
        </nav>
      </div>
    </section>

    <div class="pcb-connector" aria-hidden="true">
      <div class="pcb-bus"><span></span><span></span><span></span></div>
      <div class="pcb-bus"><span></span><span></span><span></span></div>
    </div>

    <!-- 3. WORKBENCH CALLOUT STRIP -->
    <section class="result-strip result-strip--breakout wash-cyan" aria-label="Переход к инженерным калькуляторам">
      <div class="space-y-2">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded uppercase" style="background:#42cad1; color:#0c0c0c; border:1.5px solid #111111;">Интерактивный верстак</span>
          <span class="font-mono text-xs text-ink-muted">8 калькуляторов</span>
        </div>
        <div class="text-base sm:text-lg font-sans font-bold text-ink leading-snug" style="max-width: 58ch;">
          Нужно быстро посчитать температуру жала, дозировку пасты или сравнить сплавы без чтения лонгрида?
        </div>
        <div class="result-strip__cta flex flex-wrap gap-3">
          <a href="<?= esc_url($site_root) ?>interactive.php#temp" class="btn btn-primary">Открыть верстак →</a>
          <a href="<?= esc_url($site_root) ?>interactive.php#table" class="btn btn-secondary">Реестр 9 сплавов</a>
        </div>
      </div>
      <img
        src="<?= esc_url($assets_base) ?>/assets/img/mascot/2.webp"
        data-static="<?= esc_url($assets_base) ?>/assets/img/mascot/2.webp"
        data-gif="<?= esc_url($assets_base) ?>/assets/img/mascot/2-anim.webp"
        alt="Снюся советует открыть интерактивный верстак"
        class="result-strip__mascot snyusya-hover-gif"
        tabindex="0"
      />
    </section>

  </main>

  <script>
    (function initArticlesCatalog() {
      const ARTICLES = <?= json_encode($bento_articles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const PAGE_SIZE = 6;
      let currentPage = 1;
      let activeTag = 'all';
      let searchQuery = '';
      let sortMode = 'default';

      const gridEl = document.getElementById('articles-grid');
      const infoEl = document.getElementById('pagination-info');
      const btnsEl = document.getElementById('pagination-btns');
      const tabEl = document.getElementById('articles-heading');
      const searchEl = document.getElementById('article-search');
      const sortEl = document.getElementById('article-sort');
      if (!gridEl || !infoEl || !btnsEl || !tabEl || !searchEl) return;

      const params = new URLSearchParams(window.location.search);
      if (params.get('q')) {
        searchQuery = params.get('q');
        searchEl.value = searchQuery;
      }
      if (params.get('tag')) {
        activeTag = params.get('tag');
        document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
          const isMatch = b.dataset.tag === activeTag;
          b.classList.toggle('active', isMatch);
          b.setAttribute('aria-pressed', String(isMatch));
        });
      }

      function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
      }

      function matchesTag(a, tag) {
        if (tag === 'all') return true;
        if (a.tag === tag) return true;
        if (tag === 'defect') {
          const hay = (a.title + ' ' + a.excerpt + ' ' + a.badge).toLowerCase();
          return a.tag === 'defects' || a.tag === 'oshibki' || /брак|дефект|перегрев|оплёт|ipc|смыв|разруш/.test(hay);
        }
        return false;
      }

      function getFiltered() {
        const q = searchQuery.trim().toLowerCase();
        const filtered = ARTICLES.filter((a) => {
          const matchTag = matchesTag(a, activeTag);
          const matchQ = !q ||
            a.title.toLowerCase().includes(q) ||
            a.badge.toLowerCase().includes(q) ||
            a.tag.toLowerCase().includes(q) ||
            a.excerpt.toLowerCase().includes(q);
          return matchTag && matchQ;
        });
        if (sortMode === 'time_asc') {
          return filtered.slice().sort((a, b) => (a.read_min || 0) - (b.read_min || 0));
        }
        if (sortMode === 'time_desc') {
          return filtered.slice().sort((a, b) => (b.read_min || 0) - (a.read_min || 0));
        }
        return filtered;
      }

      function getCardLayoutClass(idx) {
        if (idx === 0) return 'article-card--wide article-card--img-left';
        if (idx === 1 || idx === 2) return 'article-card--img-right';
        if (idx === 3) return 'article-card--wide article-card--img-right';
        return 'article-card--half article-card--img-right';
      }

      function resetFilters() {
        activeTag = 'all';
        searchQuery = '';
        sortMode = 'default';
        searchEl.value = '';
        if (sortEl) sortEl.value = 'default';
        currentPage = 1;
        document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
          const isAll = b.dataset.tag === 'all';
          b.classList.toggle('active', isAll);
          b.setAttribute('aria-pressed', String(isAll));
        });
        render();
        searchEl.focus();
      }

      function render() {
        const list = getFiltered();
        const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
        if (currentPage > totalPages) currentPage = totalPages;
        const start = (currentPage - 1) * PAGE_SIZE;
        const pageItems = list.slice(start, start + PAGE_SIZE);

        tabEl.textContent = list.length === ARTICLES.length
          ? `Все статьи и уроки (${ARTICLES.length})`
          : `Найдено: ${list.length} из ${ARTICLES.length}`;

        if (!pageItems.length) {
          gridEl.innerHTML = `
            <div class="empty-state" role="status">
              <div>По запросу ничего не найдено. Снюся проверил весь архив.</div>
              <div class="empty-state__actions">
                <button type="button" class="btn btn-secondary" id="reset-filters-btn">Сбросить фильтры</button>
              </div>
            </div>`;
          const resetBtn = document.getElementById('reset-filters-btn');
          if (resetBtn) resetBtn.addEventListener('click', resetFilters);
          infoEl.textContent = '0 результатов';
          btnsEl.innerHTML = '';
          return;
        }

        let breakoutCount = 0;
        let prevBreakout = false;
        gridEl.innerHTML = pageItems.map((a, idx) => {
          const gifClass = a.gif ? 'snyusya-hover-gif' : '';
          const kind = a.img_kind || 'photo';
          const canBreakout = Boolean(a.allow_breakout) && kind === 'mascot';
          const isBreakout = canBreakout && breakoutCount < 2 && !prevBreakout;
          if (isBreakout) breakoutCount++;
          prevBreakout = isBreakout;
          let imgCls = 'article-card__img';
          if (kind === 'mascot') {
            imgCls += ' article-card__img--mascot' + (isBreakout ? ' article-card__img--breakout' : '');
          } else if (kind === 'schematic') {
            imgCls += ' article-card__img--contained article-card__img--schematic';
          } else {
            imgCls += ' article-card__img--contained article-card__img--photo';
          }
          return `
            <a href="${escapeHtml(a.href)}" class="article-card ${getCardLayoutClass(idx)}">
              <img src="${escapeHtml(a.img)}" data-idx="${idx}" data-img-kind="${escapeHtml(kind)}" data-breakout="${isBreakout ? '1' : '0'}" alt="" class="${imgCls} ${gifClass}" />
              <div class="article-card__body">
                <div class="article-card__meta">${escapeHtml(a.badge)} · ${escapeHtml(a.time)}</div>
                <h3 class="article-card__title">${escapeHtml(a.title)}</h3>
                <p class="article-card__excerpt">${escapeHtml(a.excerpt)}</p>
              </div>
              ${idx === 0 ? '<span class="arrow" aria-hidden="true">→</span>' : ''}
            </a>
          `;
        }).join('');

        gridEl.querySelectorAll('img.article-card__img[data-idx]').forEach((imgEl) => {
          const item = pageItems[Number(imgEl.dataset.idx)];
          if (item && item.gif) {
            imgEl.dataset.static = item.img;
            imgEl.dataset.gif = item.gif;
          }
          imgEl.removeAttribute('data-idx');
        });

        const pagNav = btnsEl.closest('.pagination');
        if (totalPages <= 1) {
          infoEl.textContent = `Показано ${list.length} из ${ARTICLES.length}`;
          btnsEl.innerHTML = '';
          if (pagNav) pagNav.style.display = 'none';
        } else {
          if (pagNav) pagNav.style.display = '';
          infoEl.textContent = `Показано ${pageItems.length} из ${list.length} · Страница ${currentPage} из ${totalPages}`;
          let html = `<button type="button" class="page-btn" aria-label="Предыдущая страница" ${currentPage <= 1 ? 'disabled aria-disabled="true"' : ''} data-page="${currentPage - 1}">←</button>`;
          for (let p = 1; p <= totalPages; p++) {
            const activeAttr = p === currentPage ? 'aria-current="page"' : '';
            html += `<button type="button" class="page-btn ${p === currentPage ? 'active' : ''}" ${activeAttr} data-page="${p}">${p}</button>`;
          }
          html += `<button type="button" class="page-btn" aria-label="Следующая страница" ${currentPage >= totalPages ? 'disabled aria-disabled="true"' : ''} data-page="${currentPage + 1}">→</button>`;
          btnsEl.innerHTML = html;

          btnsEl.querySelectorAll('.page-btn[data-page]').forEach((btn) => {
            btn.addEventListener('click', () => {
              const p = Number(btn.dataset.page);
              if (p >= 1 && p <= totalPages) {
                currentPage = p;
                render();
                document.getElementById('articles').scrollIntoView({ behavior: 'smooth', block: 'start' });
              }
            });
          });
        }

        if (window.TCHP_UI && typeof window.TCHP_UI.initSnyusyaHoverGifs === 'function') {
          window.TCHP_UI.initSnyusyaHoverGifs(gridEl);
        }
      }

      searchEl.addEventListener('input', (e) => {
        searchQuery = e.target.value;
        currentPage = 1;
        render();
      });

      if (sortEl) {
        sortEl.addEventListener('change', (e) => {
          sortMode = e.target.value;
          currentPage = 1;
          render();
        });
      }

      document.querySelectorAll('#tag-filters .tag-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
            b.classList.remove('active');
            b.setAttribute('aria-pressed', 'false');
          });
          btn.classList.add('active');
          btn.setAttribute('aria-pressed', 'true');
          activeTag = btn.dataset.tag;
          currentPage = 1;
          render();
        });
      });

      document.querySelectorAll('[data-sec-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const targetTag = btn.dataset.secFilter;
          activeTag = targetTag;
          currentPage = 1;
          document.querySelectorAll('#tag-filters .tag-btn').forEach((b) => {
            const isMatch = b.dataset.tag === targetTag;
            b.classList.toggle('active', isMatch);
            b.setAttribute('aria-pressed', String(isMatch));
          });
          render();
          document.getElementById('articles').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
      });

      render();
    })();
  </script>

<?php include __DIR__ . '/includes/footer.php'; ?>
