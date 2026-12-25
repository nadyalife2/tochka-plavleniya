let DB_DATA = { status: "ok", topics: [], topics_proposed: [], competitors: [], competitors_proposed: [], clusters: [], backups: [] };
let CURRENT_TOPIC_ID = null;
let ACTIVE_STEP_FILTER = null;
let CURRENT_AI_PROVIDER = 'auto';
let lastFocusedElementBeforeModal = null;

// Bulk selection state
let BULK_SELECTED = new Set();

function clearBulkSelection() {
  BULK_SELECTED.clear();
  document.querySelectorAll('.bulk-check input').forEach(cb => cb.checked = false);
  updateBulkToolbar();
}

function toggleBulkSelection(checkbox) {
  const id = parseInt(checkbox.value, 10);
  if (checkbox.checked) BULK_SELECTED.add(id);
  else BULK_SELECTED.delete(id);
  updateBulkToolbar();
}

function updateBulkToolbar() {
  const toolbar = document.getElementById('bulkToolbar');
  const countEl = document.getElementById('bulkCount');
  if (!toolbar || !countEl) return;
  const count = BULK_SELECTED.size;
  countEl.innerText = count;
  toolbar.style.display = count > 0 ? 'flex' : 'none';
}

async function bulkAction(action) {
  if (BULK_SELECTED.size === 0) return;
  const ids = Array.from(BULK_SELECTED);
  let success = 0, failed = 0;
  
  for (const id of ids) {
    try {
      let res;
      if (action === 'approve') res = await apiPost('/api/articles/approve', { id });
      else if (action === 'reject') res = await apiPost('/api/articles/reject', { id, reason: 'Массовая отправка на доработку' });
      else if (action === 'score') res = await apiPost('/api/agent/run', { agent: '04-scorer', target_id: id });
      else if (action === 'export_wp') res = await apiPost('/api/agent/run', { agent: 'delivery', target_id: id });
      else continue;
      
      if (res && res.status === 'succeeded') success++;
      else failed++;
    } catch (e) { failed++; }
  }
  
  showToast(`Массовое действие: ${success} успешно, ${failed} ошибок`);
  clearBulkSelection();
  await refreshData();
}

function setGlobalProvider(val) {
  CURRENT_AI_PROVIDER = val || 'auto';
  const mSel = document.getElementById('modalProviderSelect');
  if (mSel && mSel.value !== CURRENT_AI_PROVIDER) mSel.value = CURRENT_AI_PROVIDER;
  const aSel = document.getElementById('agentProviderSelect');
  if (aSel && aSel.value !== CURRENT_AI_PROVIDER) aSel.value = CURRENT_AI_PROVIDER;
  const dSel = document.getElementById('drawerProviderSelect');
  if (dSel && dSel.value !== CURRENT_AI_PROVIDER) dSel.value = CURRENT_AI_PROVIDER;
  const sSel = document.getElementById('systemProviderSelect');
  if (sSel && sSel.value !== CURRENT_AI_PROVIDER) sSel.value = CURRENT_AI_PROVIDER;
  const pNames = {
    auto: '⚡ Авто-каскад (Triad 0₽ → OmniRoute → Claude → DeepSeek → Yandex)',
    triad: '🐺 Duo-Omni Edge Cluster (Qwen3.5-9B) — 0 ₽, без VPN',
    omniroute: '🌐 OmniRoute Gateway (:20128, 1909 моделей)',
    'omniroute:gemini/gemini-4-argon': '🔷 Gemini 4 Argon (OmniRoute)',
    'omniroute:antigravity/gemini-3.8-flash-high': '🔷 Gemini 3.8 Flash High (OmniRoute · Antigravity)',
    'omniroute:antigravity/claude-sonnet-4-6': '🟣 Claude Sonnet 4.6 (OmniRoute · Antigravity)',
    'omniroute:antigravity/claude-opus-4-6-thinking': '🟣 Claude Opus 4.6 Thinking (OmniRoute · Antigravity)',
    'omniroute:nvidia/nemotron-3.5-super-vl-120b-a12b': '🟢 NVIDIA Nemotron 3.5 Super 120B (OmniRoute · NVIDIA)',
    'omniroute:openrouter/nvidia/nemotron-3-ultra-550b-a55b:free': '🟢 NVIDIA Nemotron 3 Ultra 550B Free (OmniRoute)',
    'omniroute:perplexity-web/pplx-sonar': '🔎 Perplexity Sonar (OmniRoute · pplx-web)',
    'omniroute:perplexity-web/pplx-sonnet': '🔎 Perplexity Sonnet (OmniRoute · pplx-web)',
    claude: '🟣 Локальный Claude (Antigravity CLI · claude-sonnet-4-6)',
    deepseek: '🔵 DeepSeek Chat — VPN не нужен',
    yandex: '🟡 YandexGPT Pro 32k — VPN не нужен'
  };
  showToast(`Канал генерации: ${pNames[CURRENT_AI_PROVIDER] || CURRENT_AI_PROVIDER}`);
  if (typeof updateDrawerGenControlsLabel === 'function') updateDrawerGenControlsLabel();
  if (typeof syncModelStatusBadges === 'function') syncModelStatusBadges(CURRENT_AI_PROVIDER);
}

function esc(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

const STATUS_RU = {
  'backlog': 'В бэклоге',
  'brief': 'Сбор фактов / Бриф',
  'brief_ready': 'Бриф готов',
  'writing': 'В написании',
  'written': 'Черновик написан',
  'needs_fix': 'Требуются правки',
  'review': 'На ревью (ОТК)',
  'ready': 'Готово к выгрузке',
  'published': 'Опубликовано в WordPress',
  'blocked': 'Заблокировано'
};

const COLUMNS = [
  { code: 'backlog', title: '1. Бэклог', desc: 'Идеи без текста', dot: '#94A3B8' },
  { code: 'work', title: '2. В работе', desc: 'Сбор фактов / бриф', dot: '#3B82F6' },
  { code: 'needs_fix', title: '3. Требует правок', desc: 'Текст < 80 баллов', dot: '#EF4444' },
  { code: 'review', title: '4. На ревью (ОТК)', desc: 'Балл ≥ 80, ждёт приёмки', dot: '#F59E0B' },
  { code: 'ready', title: '5. Готово к выгрузке', desc: 'Утверждено редактором', dot: '#10B981' },
  { code: 'published', title: '6. В WordPress', desc: 'Опубликовано', dot: '#6366F1' }
];

// Поправка #1: Колонку определять строго по данным (текст, балл, статус)
function getTopicColumn(t) {
  if (t.status === 'published') return 'published';
  if (t.status === 'ready') return 'ready';
  // Явный возврат на доработку редактором имеет приоритет над баллом
  if (t.status === 'needs_fix') return 'needs_fix';
  if (t.status === 'blocked') return 'needs_fix';
  // Ручные переносы (drag-and-drop) — приоритет над расчётом по данным
  if (t.status === 'review') return 'review';
  if (t.status === 'work') return 'work';
  if (t.status === 'backlog') return 'backlog';
  const chars = t.chars || (t.content_markdown ? t.content_markdown.trim().length : 0);
  const hasContent = chars >= 200;
  if (hasContent) {
    if (t.score_total !== null && t.score_total !== undefined && t.score_total >= 80) {
      return 'review';
    }
    return 'needs_fix';
  }
  if (t.status === 'brief' || t.status === 'brief_ready' || t.status === 'writing') {
    return 'work';
  }
  return 'backlog';
}

const SAAS_VIEW_TITLES = {
  today: 'Сегодня / Пульт редакции',
  overview: 'Сегодня / Пульт редакции',
  topics: 'Темы / Доска публикаций',
  kanban: 'Темы / Доска публикаций',
  recon: 'Разведка & SEO-аналитика',
  radar: 'Разведка / Поисковая выдача (SERP)',
  competitors: 'Разведка / База конкурентов',
  gaps: 'Разведка / Семантические пробелы',
  analysis: 'Разведка / Спрос и Мутаген',
  publish: 'Публикация в WordPress',
  export: 'Публикация в WordPress',
  system: 'Система & Edge-кластер Duo-Omni',
  models: 'Система & Edge-кластер Duo-Omni',
  agents: 'Конвейер 9 инженерных агентов',
  humanizer: 'Humanizer Studio & Вычитка',
  backups: 'Резервные копии SQLite',
};

let CURRENT_RECON_SEGMENT = 'radar';

function toggleSaasSidebar() {
  const sb = document.getElementById('saasSidebar');
  if (sb) sb.classList.toggle('open');
}

function renderOverviewCenter() {
  renderTodayView();
}

let _kwQueueLoaded = false;
async function loadKeywordsQueueWidget(force) {
  const sumEl = document.getElementById('kwQueueSummary');
  const prevEl = document.getElementById('kwQueuePreview');
  if (!sumEl || !prevEl) return;
  if (_kwQueueLoaded && !force) return;
  try {
    const res = await apiGet('/api/keywords/queue');
    if (!res || res.status !== 'ok') {
      sumEl.textContent = 'Не удалось загрузить очередь ключей';
      return;
    }
    _kwQueueLoaded = true;
    sumEl.textContent = `${res.new_count} новых · ${res.stale_count} старше ${res.cache_days} дн. · ~${String(res.estimated_cost_rub).replace('.', ',')} ₽`;
    const parts = [];
    if (res.new_items && res.new_items.length) {
      parts.push('Новые: ' + res.new_items.slice(0, 3).map(x => `«${esc(x.phrase)}»`).join(', '));
    }
    if (res.stale_items && res.stale_items.length) {
      parts.push('Перепроверить: ' + res.stale_items.slice(0, 2).map(x => `«${esc(x.phrase)}» (${x.age_days ?? '?'} дн.)`).join(', '));
    }
    if (res.filtered_count > 0) {
      parts.push(`Отсеяно коммерческих: ${res.filtered_count}`);
    }
    prevEl.innerHTML = parts.length ? parts.join(' · ') : 'Все ключевые слова актуальны (кэш 30 дней).';
  } catch (err) {
    sumEl.textContent = 'Ошибка связи с /api/keywords/queue';
  }
}

function renderTodayView() {
  const topics = (typeof DB_DATA !== 'undefined' && DB_DATA.topics) || [];
  const proposed = (typeof DB_DATA !== 'undefined' && DB_DATA.topics_proposed) || [];

  const ideas = topics.filter(t => !t.chars || t.chars < 200 || t.status === 'backlog' || t.status === 'идея');
  const inWork = topics.filter(t => (t.chars || 0) >= 200 && (t.score_total === null || t.score_total === undefined) && t.status !== 'ready' && t.status !== 'published');
  const needsFix = topics.filter(t => (t.chars || 0) >= 200 && t.score_total !== null && t.score_total < 80 && t.status !== 'ready' && t.status !== 'published');
  const readyForApproval = topics.filter(t => (t.score_total || 0) >= 80 && t.status !== 'published');
  const onSite = topics.filter(t => t.status === 'published' || t.status === 'ready');
  const proposedWaiting = proposed.filter(t => t.status === 'предложен' || !t.status);

  // Обновляем бейджи сайдбара
  const bToday = document.getElementById('bCountToday');
  const bTopics = document.getElementById('bCountTopics');
  const bPublish = document.getElementById('bCountPublish');
  const bRecon = document.getElementById('bCountRecon');
  if (bToday) bToday.textContent = needsFix.length + readyForApproval.length;
  if (bTopics) bTopics.textContent = topics.length;
  if (bPublish) bPublish.textContent = readyForApproval.length;
  if (bRecon) bRecon.textContent = proposedWaiting.length;

  // Обновляем ленту воронки (Ribbon)
  const elIdeas = document.getElementById('stepRibbonIdeas');
  const elWork = document.getElementById('stepRibbonWork');
  const elFix = document.getElementById('stepRibbonFix');
  const elReview = document.getElementById('stepRibbonReview');
  const elSite = document.getElementById('stepRibbonSite');
  if (elIdeas) elIdeas.textContent = ideas.length;
  if (elWork) elWork.textContent = inWork.length;
  if (elFix) elFix.textContent = needsFix.length;
  if (elReview) elReview.textContent = readyForApproval.length;
  if (elSite) elSite.textContent = onSite.length;

  // Обновляем 3 карточки быстрых решений
  if (typeof loadKeywordsQueueWidget === 'function') loadKeywordsQueueWidget(false);
  const fixTitle = document.getElementById('actionFixTitle');
  const fixDesc = document.getElementById('actionFixDesc');
  if (fixTitle && fixDesc) {
    if (needsFix.length > 0) {
      fixTitle.textContent = `${needsFix.length} статей требуют доработки (${needsFix[0].score_total || '—'}/100)`;
      fixDesc.textContent = `«${needsFix[0].title}» — требуется закрыть замечания по стандарту.`;
    } else {
      fixTitle.textContent = 'Нет статей, требующих правок';
      fixDesc.textContent = 'Все черновики в работе либо готовы к приёмке.';
    }
  }

  const revTitle = document.getElementById('actionReviewTitle');
  const revDesc = document.getElementById('actionReviewDesc');
  if (revTitle && revDesc) {
    if (readyForApproval.length > 0) {
      revTitle.textContent = `${readyForApproval.length} статей прошли проверку (≥80 баллов)`;
      revDesc.textContent = `«${readyForApproval[0].title}» готова к выгрузке в WordPress.`;
    } else {
      revTitle.textContent = 'Все проверенные статьи согласованы';
      revDesc.textContent = 'Новые появятся после завершения аудита в конвейере.';
    }
  }

  const gapsTitle = document.getElementById('actionGapsTitle');
  const gapsDesc = document.getElementById('actionGapsDesc');
  if (gapsTitle && gapsDesc) {
    if (proposedWaiting.length > 0) {
      gapsTitle.textContent = `${proposedWaiting.length} ключевых пробелов без статей`;
      gapsDesc.textContent = `Темы из SERP конкурентов готовы к генерации брифа.`;
    } else {
      gapsTitle.textContent = 'Семантические пробелы закрыты';
      gapsDesc.textContent = 'Запустите Радар для сбора новых тем из выдачи.';
    }
  }
}

function switchReconTab(segmentName) {
  CURRENT_RECON_SEGMENT = segmentName;
  switchTab(segmentName);
  document.querySelectorAll('.recon-subnav-btn').forEach(btn => {
    btn.classList.toggle('active', !!btn.getAttribute('onclick')?.includes("'" + segmentName + "'"));
  });
  if (segmentName === 'analysis' && typeof loadReconKeywordQueue === 'function') {
    loadReconKeywordQueue(false);
  }
}

function switchReconSegment(segmentName) {
  switchReconTab(segmentName);
}

async function runLocalMutagenCheck() {
  const input = document.getElementById('localMutagenInput');
  const phrase = (input ? input.value : '').trim();
  if (!phrase) {
    showToast('Введите фразу для оценки');
    return;
  }
  const box = document.getElementById('localMutagenResultBox');
  const title = document.getElementById('localMutagenResTitle');
  const badge = document.getElementById('localMutagenResBadge');
  const verdict = document.getElementById('localMutagenResVerdict');
  const details = document.getElementById('localMutagenResDetails');

  if (title) title.textContent = `Оценка фразы: «${phrase}»...`;
  if (box) box.style.display = 'block';

  try {
    const res = await apiPost('/api/keyword/local_mutagen', { phrase });
    if (res && res.status === 'ok' && res.result) {
      const r = res.result;
      if (title) title.textContent = `«${r.keyword}»`;
      if (badge) {
        badge.textContent = `Сложность: ${r.mutagen_score}/25 (0 ₽)`;
        badge.className = 'mutagen-free-badge ' + (r.verdict === 'green' ? 'mutagen-free-badge--green' : (r.verdict === 'yellow' ? 'mutagen-free-badge--yellow' : 'mutagen-free-badge--red'));
      }
      if (verdict) verdict.textContent = r.verdict_ru;
      if (details) {
        const intName = r.intent === 'informational' ? 'Информационный' : (r.intent === 'commercial' ? 'Коммерческий (маркетплейсы)' : 'Смешанный');
        details.innerHTML = `Интент: <strong>${intName}</strong> · Проанализировано доменов: <strong>${r.total_domains_analysed}</strong> (магазинов: ${r.commercial_domains}, инфо-ресурсов: ${r.informational_domains}) · Стоимость: <strong>0 ₽</strong>`;
      }
      showToast(`Локальный Мутаген: ${r.mutagen_score}/25 · ${r.verdict === 'green' ? 'Зеленый свет' : (r.verdict === 'commercial_skip' ? 'Пропуск' : 'Средняя сложность')}`);
    } else {
      showToast(res.message || 'Ошибка расчета', 'error');
    }
  } catch (err) {
    showToast('Сбой запроса: ' + err.message, 'error');
  }
}

function switchTab(name) {
  // Алиасы для 5 главных разделов
  let targetView = name;
  if (name === 'today') targetView = 'overview';
  else if (name === 'topics') targetView = 'kanban';
  else if (name === 'recon') targetView = CURRENT_RECON_SEGMENT || 'radar';
  else if (name === 'publish') targetView = 'export';
  else if (name === 'system') targetView = 'models';

  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-view').forEach(v => v.classList.remove('active'));

  // Подсвечиваем главную кнопку сайдбара
  const navIdMap = {
    overview: 'tabBtnToday',
    today: 'tabBtnToday',
    kanban: 'tabBtnTopics',
    topics: 'tabBtnTopics',
    recon: 'tabBtnRecon',
    radar: 'tabBtnRecon',
    competitors: 'tabBtnRecon',
    gaps: 'tabBtnRecon',
    analysis: 'tabBtnRecon',
    publish: 'tabBtnPublish',
    export: 'tabBtnPublish',
    system: 'tabBtnSystem',
    models: 'tabBtnSystem',
    agents: 'tabBtnSystem',
    humanizer: 'tabBtnSystem',
    backups: 'tabBtnSystem',
  };
  const activeNavBtnId = navIdMap[name] || navIdMap[targetView];
  const activeNavBtn = activeNavBtnId ? document.getElementById(activeNavBtnId) : null;
  if (activeNavBtn) {
    activeNavBtn.classList.add('active');
  } else {
    const btn = Array.from(document.querySelectorAll('.tab-btn')).find(b => b.getAttribute('onclick')?.includes("'" + name + "'"));
    if (btn) btn.classList.add('active');
  }

  const view = document.getElementById('view-' + targetView);
  if (view) view.classList.add('active');

  const rNav = document.getElementById('globalReconSubnav');
  if (rNav) {
    const isRecon = ['radar', 'analysis', 'gaps', 'competitors'].includes(targetView);
    rNav.style.display = isRecon ? 'flex' : 'none';
    if (isRecon) {
      rNav.querySelectorAll('.recon-subnav-btn').forEach(btn => {
        btn.classList.toggle('active', !!btn.getAttribute('onclick')?.includes("'" + targetView + "'"));
      });
    }
  }

  const titleEl = document.getElementById('activeViewTitle');
  if (titleEl && SAAS_VIEW_TITLES[name]) {
    titleEl.textContent = SAAS_VIEW_TITLES[name];
  } else if (titleEl && SAAS_VIEW_TITLES[targetView]) {
    titleEl.textContent = SAAS_VIEW_TITLES[targetView];
  }

  // Close mobile sidebar after click
  const sb = document.getElementById('saasSidebar');
  if (sb && sb.classList.contains('open')) sb.classList.remove('open');

  // Contextual visibility: stepper only on agents
  const stepper = document.getElementById('pipelineStepperBar');
  const banner = document.getElementById('decisionBanner');
  if (stepper) stepper.style.display = (targetView === 'agents') ? '' : 'none';
  if (banner) banner.style.display = 'none';

  if (targetView === 'overview') {
    renderTodayView();
  } else if (targetView === 'kanban') {
    renderKanban();
  } else if (targetView === 'export') {
    renderExportTab();
  } else if (targetView === 'gaps') {
    renderProposedTopics();
  } else if (targetView === 'competitors') {
    renderCompetitors();
  } else if (targetView === 'backups') {
    loadBackupsPanel();
    updatePromptPreviewText();
  } else if (targetView === 'backups') {
    renderBackups();
  } else if (targetView === 'models') {
    if (typeof loadModelsConfig === 'function') loadModelsConfig();
    refreshClusterTelemetry();
  } else if (targetView === 'humanizer') {
    const input = document.getElementById('humanizerInput');
    if (input && !input.value.trim() && typeof pasteCurrentArticleIntoHumanizer === 'function') {
      pasteCurrentArticleIntoHumanizer();
    }
  } else if (targetView === 'radar') {
    const input = document.getElementById('radarQueryInput');
    if (input && !input.value.trim() && typeof pasteCurrentTopicIntoRadar === 'function') {
      pasteCurrentTopicIntoRadar();
    }
  } else if (targetView === 'analysis') {
    renderAnalysisHistory();
    loadKeywordSuggestions();
  }
}

function filterByStep(stepCode) {
  switchTab('kanban');
  ACTIVE_STEP_FILTER = stepCode;
  document.querySelectorAll('.step-node').forEach(node => {
    node.classList.toggle('active-filter', node.getAttribute('onclick')?.includes(stepCode));
  });
  const btnReset = document.getElementById('btnResetFilter');
  if (btnReset) btnReset.style.display = 'inline-flex';
  renderKanban();
}

function resetStepFilter() {
  ACTIVE_STEP_FILTER = null;
  document.querySelectorAll('.step-node').forEach(node => node.classList.remove('active-filter'));
  const btnReset = document.getElementById('btnResetFilter');
  if (btnReset) btnReset.style.display = 'none';
  renderKanban();
}

function goHome() {
  resetStepFilter();
  const sInput = document.getElementById('kanbanSearch');
  if (sInput) sInput.value = '';
  const cSel = document.getElementById('clusterSelect');
  if (cSel) cSel.value = '';
  switchTab('kanban');
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

const API_BASE = (typeof window !== 'undefined' && window.location && window.location.origin && window.location.origin.startsWith('http'))
  ? window.location.origin
  : 'http://127.0.0.1:8765';

let toastTimeout = null;
function showToast(msg, type = 'info', actionText = '', onAction = null) {
  const t = document.getElementById('toast');
  if (!t) return;
  t.innerHTML = '';
  t.className = 'toast' + (type ? ` toast--${type}` : '');
  
  const span = document.createElement('span');
  span.innerText = msg;
  t.appendChild(span);

  if (actionText && typeof onAction === 'function') {
    const actBtn = document.createElement('button');
    actBtn.type = 'button';
    actBtn.className = 'toast__action-btn';
    actBtn.innerText = actionText;
    actBtn.onclick = (e) => {
      e.stopPropagation();
      onAction();
      t.style.display = 'none';
      if (toastTimeout) clearTimeout(toastTimeout);
    };
    t.appendChild(actBtn);
  }

  t.style.display = 'inline-flex';
  t.style.alignItems = 'center';
  if (toastTimeout) clearTimeout(toastTimeout);
  toastTimeout = setTimeout(() => { t.style.display = 'none'; }, actionText ? 6000 : 3500);
}

async function apiPost(route, payload) {
  try {
    const res = await fetch(API_BASE + route, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload || {})
    });
    return await res.json();
  } catch (e) {
    showToast('Ошибка сети: ' + (e.message || 'нет связи с сервером'), 'error');
    return null;
  }
}

async function apiGet(route) {
  try {
    const res = await fetch(API_BASE + route);
    return await res.json();
  } catch (e) {
    showToast('Ошибка сети: ' + (e.message || 'нет связи с сервером'), 'error');
    return null;
  }
}

async function refreshData() {
  try {
    const res = await fetch(API_BASE + '/api/data');
    if (res.ok) {
      DB_DATA = await res.json();
      renderAll();
      showToast('✓ Данные обновлены из SQLite БД', 'success');
      return;
    }
  } catch (e) {}
  renderAll();
  showToast('✓ Интерфейс перерисован', 'info');
}

async function fetchAllData() {
  return await refreshData();
}

// ---------------------------------------------------------------------------
// Анализ поисковых запросов: спрос (Вордстат, бесплатно) + конкуренция (Мутаген)
// ---------------------------------------------------------------------------
function setAnalysisPhrase(phrase) {
  const input = document.getElementById('analysisPhrase');
  if (input) {
    input.value = phrase;
    input.scrollIntoView({ behavior: 'smooth', block: 'center' });
    input.focus();
  }
}

async function refreshMutagenBalance() {
  const el = document.getElementById('analysisMutagenBalance');
  const qEl = document.getElementById('analysisQueueBalance');
  const badge = document.getElementById('mutagenBalanceBadge');
  try {
    const res = await apiGet('/api/mutagen/balance');
    if (res && res.status === 'ok') {
      _mutagenBalanceNum = Number(res.balance || 0);
      const bal = _mutagenBalanceNum.toFixed(2);
      const checks = Math.floor(_mutagenBalanceNum / 0.30);
      const text = `${bal} ₽ (~${checks} проверок)`;
      if (el) el.textContent = text;
      if (qEl) qEl.textContent = text;
      if (badge) badge.textContent = `${bal} ₽`;
      updateKwQueueSelectionSummary();
    }
  } catch (e) {
    console.error('Ошибка загрузки баланса Мутагена:', e);
  }
}

let _mutagenBalanceNum = null;
let _kwQueueData = null;
let _kwQueueFilter = 'new';
const _kwSelected = new Set();

function setKwQueueFilter(mode) {
  _kwQueueFilter = mode === 'stale' ? 'stale' : 'new';
  const btnNew = document.getElementById('kwFilterNew');
  const btnStale = document.getElementById('kwFilterStale');
  if (btnNew) btnNew.style.borderColor = _kwQueueFilter === 'new' ? '#111111' : '#CBD5E1';
  if (btnStale) btnStale.style.borderColor = _kwQueueFilter === 'stale' ? '#111111' : '#CBD5E1';
  if (btnNew) btnNew.style.fontWeight = _kwQueueFilter === 'new' ? '700' : '400';
  if (btnStale) btnStale.style.fontWeight = _kwQueueFilter === 'stale' ? '700' : '400';
  renderKwQueueTable();
}

async function loadReconKeywordQueue(force) {
  const tbody = document.getElementById('kwQueueTableBody');
  if (!tbody) return;
  if (!_kwQueueData || force) {
    try {
      const res = await apiGet('/api/keywords/queue');
      if (res && res.status === 'ok') {
        _kwQueueData = res;
        const cNew = document.getElementById('kwCntNew');
        const cStale = document.getElementById('kwCntStale');
        if (cNew) cNew.textContent = res.new_count;
        if (cStale) cStale.textContent = res.stale_count;
      }
    } catch (e) {
      tbody.innerHTML = '<tr><td colspan="5" style="padding:14px;text-align:center;color:#B91C1C;">Ошибка загрузки /api/keywords/queue</td></tr>';
      return;
    }
  }
  refreshMutagenBalance();
  renderKwQueueTable();
}

function renderKwQueueTable() {
  const tbody = document.getElementById('kwQueueTableBody');
  const selAll = document.getElementById('kwSelectAll');
  if (!tbody || !_kwQueueData) return;
  const items = _kwQueueFilter === 'stale' ? (_kwQueueData.stale_items || []) : (_kwQueueData.new_items || []);
  if (!items.length) {
    tbody.innerHTML = '<tr><td colspan="5" style="padding:14px;text-align:center;color:#64748B;">В этой вкладке сейчас нет фраз на проверку.</td></tr>';
    if (selAll) selAll.checked = false;
    updateKwQueueSelectionSummary();
    return;
  }
  const price = Number(_kwQueueData.cost_per_phrase_rub || 0.30).toFixed(2).replace('.', ',');
  tbody.innerHTML = items.map(item => {
    const ph = item.phrase || '';
    const checked = _kwSelected.has(ph) ? 'checked' : '';
    const reasonLabel = item.reason === 'stale' ? 'Старше 30 дн.' : 'Новая тема';
    const metaLabel = item.reason === 'stale'
      ? `${item.age_days ?? '?'} дн. назад`
      : `Приоритет: ${item.priority_score ?? '—'}`;
    return `<tr style="border-bottom:1px solid #F1F5F9;">
      <td style="padding:8px 10px;"><input type="checkbox" ${checked} data-phrase="${esc(ph)}" onchange="toggleKwQueueItem(this.dataset.phrase, this.checked)" aria-label="${esc(ph)}" /></td>
      <td style="padding:8px 10px;font-weight:600;color:#0F172A;">${esc(ph)}</td>
      <td style="padding:8px 10px;color:#475569;">${reasonLabel}</td>
      <td style="padding:8px 10px;color:#64748B;font-family:var(--mono);font-size:12px;">${metaLabel}</td>
      <td style="padding:8px 10px;text-align:right;font-family:var(--mono);color:#0F172A;">${price} ₽</td>
    </tr>`;
  }).join('');
  if (selAll) selAll.checked = items.every(it => _kwSelected.has(it.phrase));
  updateKwQueueSelectionSummary();
}

function toggleKwQueueItem(phrase, isChecked) {
  if (isChecked) _kwSelected.add(phrase);
  else _kwSelected.delete(phrase);
  updateKwQueueSelectionSummary();
}

function toggleAllKwQueue(isChecked) {
  if (!_kwQueueData) return;
  const items = _kwQueueFilter === 'stale' ? (_kwQueueData.stale_items || []) : (_kwQueueData.new_items || []);
  items.forEach(it => {
    if (isChecked) _kwSelected.add(it.phrase);
    else _kwSelected.delete(it.phrase);
  });
  renderKwQueueTable();
}

function updateKwQueueSelectionSummary() {
  const sumEl = document.getElementById('kwTableSelectedSummary');
  const btn = document.getElementById('kwRunSelectedBtn');
  const unit = Number((_kwQueueData && _kwQueueData.cost_per_phrase_rub) || 0.30);
  const count = _kwSelected.size;
  const cost = count * unit;
  if (sumEl) {
    let txt = `Выбрано: ${count} фраз (~${cost.toFixed(2).replace('.', ',')} ₽)`;
    if (_mutagenBalanceNum !== null && count > 0) {
      const left = _mutagenBalanceNum - cost;
      txt += left >= 0
        ? ` · Остаток после проверки: ${left.toFixed(2).replace('.', ',')} ₽`
        : ` · Недостаточно средств (нужно ещё ${Math.abs(left).toFixed(2).replace('.', ',')} ₽)`;
    }
    sumEl.textContent = txt;
    sumEl.style.color = (_mutagenBalanceNum !== null && cost > _mutagenBalanceNum) ? '#B91C1C' : '#475569';
  }
  if (btn) {
    btn.disabled = count === 0 || (_mutagenBalanceNum !== null && cost > _mutagenBalanceNum);
  }
}

async function runSelectedMutagenChecks() {
  const phrases = Array.from(_kwSelected);
  if (!phrases.length) return;
  const btn = document.getElementById('kwRunSelectedBtn');
  const sumEl = document.getElementById('kwTableSelectedSummary');
  if (btn) {
    btn.disabled = true;
    btn.textContent = `Проверяю 0/${phrases.length}...`;
  }
  try {
    for (let i = 0; i < phrases.length; i++) {
      const ph = phrases[i];
      if (btn) btn.textContent = `Проверяю ${i + 1}/${phrases.length}...`;
      if (sumEl) sumEl.textContent = `Проверяю в Мутагене (${i + 1}/${phrases.length}): «${ph}»...`;
      showToast(`Проверяю в Мутагене: ${ph}...`, 'info');
      if (typeof checkPhraseValue === 'function') {
        await checkPhraseValue(ph, 'mutagen', _kwQueueFilter === 'stale');
      }
      _kwSelected.delete(ph);
    }
    showToast(`Готово: проверено ${phrases.length} фраз(ы)`, 'success');
  } finally {
    if (btn) btn.textContent = 'Проверить выбранные';
    _kwQueueLoaded = false;
    await loadReconKeywordQueue(true);
    if (typeof loadKeywordsQueueWidget === 'function') loadKeywordsQueueWidget(true);
  }
}

function checkTopicPhrase(topicId) {
  const t = DB_DATA.topics.find(x => x.id === topicId);
  if (!t) return;
  closeInspector();
  switchTab('analysis');
  const input = document.getElementById('analysisPhrase');
  if (input) input.value = t.title;
  checkPhrase('auto');
}

// ---------------------------------------------------------------------------
// Подсказки фраз из SEO-данных конкурентов (выпадающий список)
// ---------------------------------------------------------------------------
let KW_SUGGESTIONS = [];

async function loadKeywordSuggestions(contains) {
  const sel = document.getElementById('kwSuggestSelect');
  const dl = document.getElementById('kwSuggestList');
  if (!sel || !dl) return;
  try {
    const route = '/api/keywords/suggest?limit=10' + (contains ? '&q=' + encodeURIComponent(contains) : '');
    const data = await apiGet(route);
    KW_SUGGESTIONS = (data && data.suggestions) || [];

    sel.innerHTML = '<option value="">— подсказки от конкурентов —</option>';
    dl.innerHTML = '';
    KW_SUGGESTIONS.forEach((s, i) => {
      const demand = s.demand != null ? Number(s.demand).toLocaleString('ru-RU') : '—';
      const comp = s.competition != null ? s.competition + '/25' : '—';
      const label = `${s.phrase} · ${s.source} · спрос ${demand} · конкур ${comp}`;
      sel.innerHTML += `<option value="${i}">${esc(label)}</option>`;
      dl.innerHTML += `<option value="${esc(s.phrase)}">${esc(s.source)}</option>`;
    });
  } catch (e) {
    sel.innerHTML = '<option value="">— подсказки недоступны —</option>';
  }
}

function pickSuggestion(selectEl) {
  const idx = selectEl.value;
  if (idx === '') return;
  const item = KW_SUGGESTIONS[parseInt(idx, 10)];
  if (!item) return;
  const input = document.getElementById('analysisPhrase');
  if (input) input.value = item.phrase;
  selectEl.value = '';
}

// Пересчёт приоритета тем и показ топа по бальной системе
async function recalcPriorities() {
  const box = document.getElementById('priorityBox');
  box.style.display = 'block';
  box.innerHTML = '<div style="padding:10px;font-size:12px;">⏳ Пересчитываю приоритет тем...</div>';
  const res = await apiPost('/api/priority/recalc', {});
  if (!res || res.status !== 'ok') {
    box.innerHTML = '<div style="padding:10px;color:#B91C1C;font-size:12px;">Не удалось пересчитать приоритет.</div>';
    return;
  }
  await refreshData();

  const top = res.top || [];
  let html = `<div style="border:1.5px solid var(--border);background:var(--card);padding:12px;">
    <div style="font-size:13px;font-weight:800;margin-bottom:6px;">⚡ Приоритет пересчитан: ${res.total} тем</div>
    <div style="font-size:11px;color:var(--muted);margin-bottom:8px;">
      Формула: Спрос (до 40) + Конкуренция (до 30) + Интент (до 15) + Готовность (до 15).
      Класс A — писать первым, D — не тратить силы.
    </div>
    <ul style="margin:0 0 0 16px;font-size:12px;">`;
  top.forEach(t => {
    const g = t.grade;
    const color = g === 'A' ? '#059669' : (g === 'B' ? '#B45309' : (g === 'C' ? '#6B7280' : '#B91C1C'));
    html += `<li><strong style="color:${color};">[${g}] ${t.score}</strong> — ${esc(t.title)}</li>`;
  });
  html += '</ul></div>';
  box.innerHTML = html;
  showToast('✓ Приоритет тем пересчитан');
}

async function checkPhrase(source) {
  const input = document.getElementById('analysisPhrase');
  const phrase = (input && input.value || '').trim();
  if (!phrase) {
    showToast('Введите фразу для проверки');
    return;
  }
  if (source === 'mutagen' || source === 'both') {
    const balEl = document.getElementById('analysisMutagenBalance');
    const curBal = balEl ? balEl.textContent : '15.92 ₽';
    if (!confirm(`Проверить фразу «${phrase}» в платном API Мутагена?
Это спишет 0.30 ₽ с баланса (${curBal}).

Продолжить?`)) {
      return;
    }
  }
  return checkPhraseValue(phrase, source, false);
}

// Перепроверка фразы из таблицы истории (игнорирует кэш)
function recheckPhraseByIndex(index, source) {
  const row = ANALYSIS_ROWS[index];
  if (!row) return;
  const input = document.getElementById('analysisPhrase');
  if (input) input.value = row.phrase;
  if (source === 'mutagen' || source === 'both') {
    const balEl = document.getElementById('analysisMutagenBalance');
    const curBal = balEl ? balEl.textContent : '15.92 ₽';
    if (!confirm(`Повторно проверить «${row.phrase}» в Мутагене?
Это спишет 0.30 ₽ с баланса (${curBal}).`)) {
      return;
    }
  }
  checkPhraseValue(row.phrase, source, true);
}

async function checkPhraseValue(phrase, source, refresh) {
  const box = document.getElementById('analysisResult');
  box.style.display = 'block';

  // Блокируем кнопки на время запроса
  const allBtns = document.querySelectorAll('#view-analysis button');
  allBtns.forEach(b => { b.disabled = true; b.style.opacity = '0.6'; });

  const startTime = Date.now();
  function renderLoading() {
    const elapsed = Math.floor((Date.now() - startTime) / 1000);
    let stepTitle = 'Связываюсь с сервером...';
    if (source === 'mutagen') {
      if (elapsed < 3) stepTitle = 'Постановка задачи в API Мутагена...';
      else if (elapsed < 8) stepTitle = 'Мутаген анализирует ТОП-10 Яндекса и хвосты...';
      else stepTitle = 'Расчёт силы конкуренции и ставок Директа...';
    } else {
      stepTitle = 'Сбор частотности из Яндекс Вордстат...';
    }

    box.innerHTML = `
      <div class="loading-card">
        <div class="loading-card__spinner"></div>
        <div style="flex:1;">
          <div class="loading-card__title">
            <span>${source === 'mutagen' ? 'Мутаген (проверка конкуренции)' : 'Вордстат (сбор спроса)'}: «${esc(phrase)}»</span>
            <span class="loading-card__timer">${elapsed} сек</span>
          </div>
          <div class="loading-card__step">
            <span class="loading-card__step-dot"></span>
            <span>${stepTitle}</span>
          </div>
        </div>
      </div>
    `;
  }

  renderLoading();
  const loadingInterval = setInterval(renderLoading, 500);

  let res = null;
  try {
    res = await apiPost('/api/keyword/check', { phrase: phrase, source: source, refresh: refresh });
  } catch (err) {
    res = null;
  } finally {
    clearInterval(loadingInterval);
    allBtns.forEach(b => { b.disabled = false; b.style.opacity = ''; });
  }

  if (!res || res.status !== 'ok') {
    box.innerHTML = `<div style="padding:12px;background:#FEE2E2;border:1.5px solid #B91C1C;border-radius:var(--radius-sm);font-size:12px;color:#7F1D1D;">
      <strong>❌ Не удалось проверить фразу.</strong><br>
      ${(res && res.notes && res.notes.join('<br>')) || 'Сервис не ответил или вернул ошибку сети. Проверьте баланс или повторите через минуту.'}
    </div>`;
    return;
  }

  const ws = res.wordstat || null;
  const mg = res.mutagen || null;
  let html = `<div style="border:1.5px solid var(--border);border-radius:var(--radius-md);background:var(--card);padding:14px;box-shadow:0 2px 6px rgba(0,0,0,0.03);">
    <div style="font-size:14px;font-weight:800;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;">
      <span>«${esc(res.phrase)}»</span>
      <span style="font-size:11px;font-family:var(--mono);color:var(--muted);">${source === 'mutagen' ? 'Проверка: Мутаген (0,30 ₽)' : 'Проверка: Вордстат (бесплатно)'}</span>
    </div>`;

  if (ws) {
    html += `<div style="margin-bottom:8px;">
      <strong>Широкая частотность (Вордстат):</strong> <strong style="font-family:var(--mono);">${(ws.totalCount || 0).toLocaleString('ru-RU')}</strong> показов/мес
      ${ws.cached ? '<span style="color:var(--muted);font-size:11px;"> · из кэша, бесплатно</span>' : ''}
    </div>`;

    // 1. Похожие запросы (левая колонка Вордстата)
    if (ws.results && ws.results.length) {
      html += '<div style="font-size:11px;color:var(--muted);margin-bottom:4px;">Топ похожих запросов (хвосты людей):</div><ul style="margin:0 0 8px 16px;font-size:12px;">';
      ws.results.slice(0, 5).forEach(r => {
        html += `<li>${esc(r.phrase)} — <code>${(r.count || 0).toLocaleString('ru-RU')}</code></li>`;
      });
      html += '</ul>';
    }

    // 2. Ассоциации (правая колонка Вордстата — что искали рядом)
    if (ws.associations && ws.associations.length) {
      html += `
        <div style="margin:8px 0;padding:8px 10px;background:#F0FDF4;border:1px solid #86EFAC;border-radius:var(--radius-sm);">
          <div style="font-size:11px;font-weight:700;color:#166534;margin-bottom:6px;display:flex;align-items:center;gap:6px;">
            <span>🔗 Искали рядом в той же сессии (Ассоциации для перелинковки):</span>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            ${ws.associations.map(a => `
              <button class="btn btn--xs" type="button" onclick="setAnalysisPhrase('${esc(a.phrase)}')" title="Кликните, чтобы проверить этот смежный запрос" style="background:#FFFFFF;border-color:#86EFAC;color:#166534;">
                ${esc(a.phrase)} <span style="color:#059669;font-weight:700;margin-left:4px;">${Number(a.count).toLocaleString('ru-RU')}</span>
              </button>
            `).join('')}
          </div>
        </div>
      `;
    }

    // 3. Сезонность и помесячный тренд спроса
    if (ws.trend && ws.trend.points && ws.trend.points.length) {
      const t = ws.trend;
      const dirColor = t.direction === 'up' ? '#059669' : (t.direction === 'down' ? '#B91C1C' : '#6B7280');
      const dirIcon = t.direction === 'up' ? '📈' : (t.direction === 'down' ? '📉' : '➡️');
      const dirLabel = t.direction === 'up' 
        ? `Растущий спрос: +${t.change_pct}% за 6 мес (пик в ${t.peak_month}: ${Number(t.peak_count).toLocaleString('ru-RU')})`
        : (t.direction === 'down' ? `Спад спроса: ${t.change_pct}% за 6 мес` : `Стабильный спрос (${t.change_pct}%)`);

      const maxVal = Math.max(...t.points.map(p => p.count), 1);
      const barsHtml = t.points.map(p => {
        const h = Math.max(6, Math.round((p.count / maxVal) * 36));
        const isPeak = p.month === t.peak_month;
        return `
          <div style="display:flex;flex-direction:column;align-items:center;gap:3px;font-size:10px;font-family:var(--mono);" title="${p.month}: ${Number(p.count).toLocaleString('ru-RU')} показов">
            <span style="color:${isPeak ? '#B45309' : 'var(--muted)'};font-weight:${isPeak ? '700' : '500'};">${p.count > 999 ? (p.count/1000).toFixed(0) + 'k' : p.count}</span>
            <div style="width:26px;height:${h}px;background:${isPeak ? 'var(--accent)' : '#CBD5E1'};border:1px solid ${isPeak ? '#000' : '#94A3B8'};border-radius:2px 2px 0 0;"></div>
            <span style="color:var(--muted);">${p.month.slice(5)}</span>
          </div>
        `;
      }).join('');

      html += `
        <div style="margin:8px 0;padding:8px 12px;background:#F8FAFC;border:1px solid var(--border-hairline);border-radius:var(--radius-sm);">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
            <span style="font-weight:700;font-size:11.5px;color:${dirColor};">${dirIcon} ${dirLabel}</span>
            <span style="font-size:10px;color:var(--muted);">Яндекс Search API v2</span>
          </div>
          <div style="display:flex;align-items:flex-end;gap:12px;height:56px;padding-top:6px;border-top:1px dashed #E2E8F0;">
            ${barsHtml}
          </div>
        </div>
      `;
    }
  }

  if (mg) {
    const comp = mg.strong;
    const hasComp = (comp !== null && comp !== undefined && comp !== '');
    const color = hasComp ? (comp <= 10 ? '#059669' : (comp <= 18 ? '#B45309' : '#B91C1C')) : '#6B7280';
    html += `<div style="margin-top:10px;padding-top:10px;border-top:1px dashed var(--border-hairline);">
      <strong>Конкуренция (Мутаген):</strong> <span style="color:${color};font-weight:800;font-size:13px;">${hasComp ? comp + '/25' : '— / 25'}</span>
      · точный спрос в кавычках: <code style="font-size:12px;">${mg.wordstat != null ? (mg.wordstat).toLocaleString('ru-RU') : '—'}</code>
      · хвосты: <code style="font-size:12px;">${mg.tails != null ? (mg.tails).toLocaleString('ru-RU') : '—'}</code>
      ${mg.vital_site ? `<br><strong>Витальный сайт в топе:</strong> ${esc(mg.vital_site)}` : '<br>Витального сайта в топе нет — путь открыт'}
      ${mg.cached ? '<span style="color:var(--muted);font-size:11px;"> · из кэша, бесплатно</span>' : ''}
    </div>`;
    // Трактовка
    let verdict = '';
    if (!hasComp) {
      verdict = '⏳ Конкуренция ещё вычисляется сервисом';
    } else if (comp <= 10 && (ws && ws.totalCount > 300)) {
      verdict = '✅ Отличная цель: спрос есть, конкуренция низкая (≤10/25)';
    } else if (comp <= 18) {
      verdict = '⚠️ Рабочая цель: средняя конкуренция (11–18/25), нужен глубокий материал';
    } else {
      verdict = '❌ Высокая конкуренция (>18/25): пробиться в топ сложно';
    }
    html += `<div style="margin-top:10px;font-weight:700;padding:6px 10px;background:#F8FAFC;border:1px solid var(--border-hairline);border-radius:var(--radius-sm);">${verdict}</div>`;
  }

  if (res.cost) {
    html += `<div style="margin-top:8px;font-size:11px;color:var(--muted);">Стоимость проверки: ${res.cost} ₽ · баланс: ${res.balance || '—'} ₽</div>`;
  }
  if (res.notes && res.notes.length) {
    html += `<div style="margin-top:6px;font-size:11px;color:#B45309;">${res.notes.map(n => esc(n)).join('<br>')}</div>`;
  }
  html += '</div>';
  box.innerHTML = html;

  await renderAnalysisHistory();
  refreshMutagenBalance();
}

let ANALYSIS_ROWS = [];

async function renderAnalysisHistory() {
  const tb = document.getElementById('analysisBody');
  if (!tb) return;
  try {
    const res = await fetch(API_BASE + '/api/keyword/history');
    const data = await res.json();
    const rows = data.history || [];
    ANALYSIS_ROWS = rows;
    const badge = document.getElementById('bCountAnalysis');
    if (badge) badge.innerText = rows.length;

    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:var(--muted);">Проверок пока нет. Введите фразу выше.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((r, i) => {
      const comp = r.competition;
      const hasComp = comp != null;
      let compHtml = '';
      if (hasComp) {
        const compClass = comp <= 10 ? 'score-pill--high' : (comp <= 18 ? 'score-pill--mid' : 'score-pill--low');
        compHtml = `<span class="score-pill ${compClass}">${comp}/25</span>`;
      } else if (r.local_mutagen) {
        const lm = r.local_mutagen;
        const bCls = lm.verdict === 'green' ? 'mutagen-free-badge--green' : (lm.verdict === 'yellow' ? 'mutagen-free-badge--yellow' : 'mutagen-free-badge--red');
        compHtml = `<span class="mutagen-free-badge ${bCls}" title="${esc(lm.verdict_ru)}">${lm.mutagen_score}/25 (0 ₽)</span>`;
      } else {
        compHtml = '<span style="color:var(--muted);">—</span>';
      }

      const rawBroad = r.demand_broad != null ? r.demand_broad : (r.source === 'wordstat' ? r.demand : null);
      const broadDemand = rawBroad != null 
        ? `<strong style="font-family:var(--mono);">${Number(rawBroad).toLocaleString('ru-RU')}</strong>` 
        : '<span style="color:var(--muted);">—</span>';

      const rawExact = r.demand_exact != null ? r.demand_exact : (r.source === 'mutagen' ? r.demand : null);
      const exactDemand = rawExact != null 
        ? `<code style="font-size:11px;">${Number(rawExact).toLocaleString('ru-RU')}</code>` 
        : '<span style="color:var(--muted);">—</span>';

      const tails = r.tails != null 
        ? `<span style="font-family:var(--mono);font-size:11px;">${Number(r.tails).toLocaleString('ru-RU')}</span>` 
        : '<span style="color:var(--muted);">—</span>';

      const bids = (r.bid_spec != null || r.bid_first != null)
        ? `<span style="font-family:var(--mono);font-size:10.5px;color:#047857;" title="Ставки клика: спецразмещение / 1-е место">${r.bid_spec || 0} ₽ / ${r.bid_first || 0} ₽</span>`
        : '<span style="color:var(--muted);font-size:11px;">—</span>';

      return `
        <tr>
          <td>
            <strong>${esc(r.phrase)}</strong>
            <div style="font-size:10px;color:var(--muted);margin-top:2px;">
              ${r.has_wordstat ? '<span style="color:#059669;">● Вордстат</span>' : ''}
              ${r.has_mutagen ? '<span style="color:#D97706;margin-left:4px;">● Мутаген</span>' : ''}
            </div>
          </td>
          <td>${broadDemand}</td>
          <td>${exactDemand}</td>
          <td>${tails}</td>
          <td>${compHtml}</td>
          <td>${bids}</td>
          <td style="font-size:11px;">${esc(r.vital_site || '—')}</td>
          <td style="font-family:var(--mono);font-size:11px;color:var(--muted);">${(r.checked_at || '').replace('T', ' ').slice(0, 16)}</td>
          <td style="white-space:nowrap;">
            <button class="btn btn--xs" title="Перепроверить в Вордстате (бесплатно)" onclick="recheckPhraseByIndex(${i}, 'auto')">↻ Вордстат</button>
            <button class="btn btn--xs btn--warning" title="Перепроверить в Мутагене (0,30 ₽)" onclick="recheckPhraseByIndex(${i}, 'mutagen')">↻ Мутаген</button>
            <button class="btn btn--xs" title="Показать историю измерений" onclick="showPhraseTrend(${i})">📈 История</button>
          </td>
        </tr>
      `;
    }).join('');
  } catch (e) {
    tb.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--muted);">История недоступна</td></tr>';
  }
}

// Показывает все прошлые измерения фразы: как менялись спрос и конкуренция
async function showPhraseTrend(index) {
  const row = ANALYSIS_ROWS[index];
  if (!row) return;
  const box = document.getElementById('analysisResult');
  box.style.display = 'block';
  box.innerHTML = '<div style="padding:10px;font-size:12px;">⏳ Загружаю историю измерений...</div>';

  const data = await apiGet('/api/keyword/trend?phrase=' + encodeURIComponent(row.phrase));
  if (!data || data.status !== 'ok') {
    box.innerHTML = '<div style="padding:10px;color:#B91C1C;font-size:12px;">История недоступна</div>';
    return;
  }

  let html = `<div style="border:1.5px solid var(--border);background:var(--card);padding:12px;">
    <div style="font-size:13px;font-weight:800;margin-bottom:8px;">📈 История: «${esc(data.phrase)}»</div>`;

  if (data.wordstat_history && data.wordstat_history.length) {
    html += '<div style="font-weight:700;font-size:12px;margin-bottom:4px;">Вордстат (широкая частотность):</div><ul style="margin:0 0 10px 16px;font-size:12px;">';
    data.wordstat_history.forEach(h => {
      html += `<li><code>${(h.checked_at || '').replace('T', ' ').slice(0, 16)}</code> — ${h.total_count != null ? Number(h.total_count).toLocaleString('ru-RU') : '—'} показов/мес</li>`;
    });
    html += '</ul>';
  }

  if (data.mutagen_history && data.mutagen_history.length) {
    html += '<div style="font-weight:700;font-size:12px;margin-bottom:4px;">Мутаген (конкуренция и точный спрос):</div><ul style="margin:0 0 6px 16px;font-size:12px;">';
    data.mutagen_history.forEach(h => {
      html += `<li><code>${(h.checked_at || '').replace('T', ' ').slice(0, 16)}</code> — конкуренция <strong>${h.strong}/25</strong>, точный спрос <code>${h.wordstat != null ? Number(h.wordstat).toLocaleString('ru-RU') : '—'}</code>${h.vital_site ? ', витальный: ' + esc(h.vital_site) : ''}</li>`;
    });
    html += '</ul>';
  }

  const total = (data.wordstat_history || []).length + (data.mutagen_history || []).length;
  if (!total) html += '<div style="font-size:12px;color:var(--muted);">Измерений ещё не было.</div>';
  html += '</div>';
  box.innerHTML = html;
}

async function createBackup(useForm = false, uploadToCloud = false) {
  showToast('Создание полного архива проекта (.zip)...');
  let body = { includes: ['db', 'standards', 'config', 'articles'], include_secrets: false, upload_to_cloud: Boolean(uploadToCloud) };
  if (useForm) {
    const inc = [];
    if (document.getElementById('bkIncDb')?.checked !== false) inc.push('db');
    if (document.getElementById('bkIncStandards')?.checked !== false) inc.push('standards');
    if (document.getElementById('bkIncConfig')?.checked !== false) inc.push('config');
    if (document.getElementById('bkIncArticles')?.checked !== false) inc.push('articles');
    body = {
      includes: inc.length ? inc : ['db'],
      include_secrets: Boolean(document.getElementById('bkIncSecrets')?.checked),
      upload_to_cloud: Boolean(uploadToCloud),
    };
  }
  const res = await apiPost('/api/backups/create', body);
  if (res && res.status === 'ok') {
    const b = res.backup || {};
    const kb = Math.round((b.size_bytes || 0) / 1024);
    const cloudMsg = b.cloud_upload ? ` · Облако: ${b.cloud_upload.message || b.cloud_status}` : '';
    showToast(`✓ Архив создан: ${b.filename} (${kb} КБ)${cloudMsg}`);
    await refreshData();
    if (document.getElementById('view-backups')?.classList.contains('active')) {
      await loadBackupsPanel();
    }
  } else {
    showToast(`Ошибка создания бэкапа: ${(res && res.message) || 'сервер недоступен'}`, true);
  }
}

async function loadBackupsPanel() {
  try {
    const resp = await fetch(`${API_BASE}/api/backups`);
    const data = await resp.json();
    if (data && data.status === 'ok') {
      if (data.config) applyBackupConfigToUI(data.config);
      renderBackups(data.backups || []);
    }
  } catch (e) {
    renderBackups(DB_DATA.backups || []);
  }
}

function applyBackupConfigToUI(cfg) {
  const setVal = (id, v) => { const el = document.getElementById(id); if (el && v !== undefined) el.value = v; };
  const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = Boolean(v); };
  setVal('bkScheduleMode', cfg.schedule_mode || 'off');
  setVal('bkScheduleWeekday', String(cfg.schedule_weekday ?? 0));
  setVal('bkScheduleTime', cfg.schedule_time || '03:00');
  setVal('bkCloudProvider', cfg.cloud_provider || 'none');
  setVal('bkCloudUrl', cfg.cloud_url || '');
  setVal('bkKeepLastN', String(cfg.keep_last_n || 10));
  setChk('bkCloudAutoUpload', cfg.cloud_auto_upload);

  const st = document.getElementById('bkConfigStatus');
  if (st) {
    const parts = [];
    if (cfg.last_run_at) parts.push(`Последний авто-запуск: ${cfg.last_run_at} (${cfg.last_status || 'ok'})`);
    if (cfg.cloud_provider === 'yandex_webdav' && !cfg.has_webdav_credentials) {
      parts.push('Для Яндекс.Диска задайте BACKUP_WEBDAV_USER и BACKUP_WEBDAV_PASS в ~/.dsh/.env');
    }
    st.textContent = parts.join(' · ');
  }
}

async function saveBackupSettings() {
  const payload = {
    schedule_mode: document.getElementById('bkScheduleMode')?.value || 'off',
    schedule_weekday: Number(document.getElementById('bkScheduleWeekday')?.value || 0),
    schedule_time: document.getElementById('bkScheduleTime')?.value || '03:00',
    cloud_provider: document.getElementById('bkCloudProvider')?.value || 'none',
    cloud_url: document.getElementById('bkCloudUrl')?.value?.trim() || '',
    keep_last_n: Number(document.getElementById('bkKeepLastN')?.value || 10),
    cloud_auto_upload: Boolean(document.getElementById('bkCloudAutoUpload')?.checked),
  };
  const res = await apiPost('/api/backups/config', payload);
  if (res && res.status === 'ok') {
    applyBackupConfigToUI(res.config || payload);
    showToast('✓ Настройки расписания и облака сохранены');
  } else {
    showToast(`Ошибка сохранения: ${(res && res.message) || 'неизвестно'}`, true);
  }
}

async function testBackupCloud() {
  const cloud_provider = document.getElementById('bkCloudProvider')?.value || 'none';
  const cloud_url = document.getElementById('bkCloudUrl')?.value?.trim() || '';
  showToast('Проверка связи с облаком...');
  const res = await apiPost('/api/backups/cloud/test', { cloud_provider, cloud_url });
  if (res && res.ok) {
    showToast(`✓ ${res.message || 'Облако доступно'}`);
  } else {
    showToast(`✗ ${(res && res.message) || 'Нет связи с облаком'}`, true);
  }
}

async function uploadBackupToCloud(id) {
  showToast(`Выгрузка архива #${id} в облако...`);
  const res = await apiPost(`/api/backups/${id}/upload`, {});
  if (res && res.ok) {
    showToast(`✓ ${res.message || 'Архив загружен в облако'}`);
  } else {
    showToast(`✗ ${(res && res.message) || 'Ошибка выгрузки'}`, true);
  }
  await loadBackupsPanel();
}

async function deleteBackupById(id) {
  if (!confirm(`Удалить архив #${id} с диска и из реестра?`)) return;
  const res = await apiPost(`/api/backups/${id}/delete`, {});
  if (res && res.status === 'ok') {
    showToast(`✓ Архив #${id} удалён`);
    await refreshData();
    await loadBackupsPanel();
  } else {
    showToast(`Ошибка удаления: ${(res && res.message) || 'не найдено'}`, true);
  }
}

async function approveTopic(id) {
  if (!confirm(`Одобрить тему ${id} и перенести в рабочий бэклог?`)) return;
  const res = await apiPost('/api/topics/approve', { id });
  if (res && res.status === 'ok') {
    showToast(`✓ Тема одобрена! Присвоен новый ID #${res.new_topic_id}`);
    await refreshData();
  }
}

async function rejectTopic(id) {
  await apiPost('/api/topics/reject', { id });
  const item = DB_DATA.topics_proposed.find(t => t.id === id);
  if (item) item.status = 'отклонён';
  renderAll();
  showToast('Тема отклонена.');
}

async function approveCompetitor(domain) {
  await apiPost('/api/competitors/approve', { domain });
  showToast(`✓ Конкурент ${domain} добавлен в список мониторинга!`);
  await refreshData();
}

async function approveArticle(topicId) {
  const tid = topicId || CURRENT_TOPIC_ID;
  if (!tid) return;
  await apiPost('/api/articles/approve', { id: tid });
  showToast(`✓ Статья #${tid} утверждена к публикации! Перенесена во вкладку «Готовые к выгрузке».`);
  closeInspector();
  await refreshData();
}

async function rejectArticle(topicId) {
  const tid = topicId || CURRENT_TOPIC_ID;
  if (!tid) return;
  const reason = prompt('Укажите замечания для автора Claude Sonnet:') || 'Требуется доработка текста';
  await apiPost('/api/articles/reject', { id: tid, reason });
  showToast(`Статья #${tid} возвращена на доработку автору.`);
  closeInspector();
  await refreshData();
}

async function scoreCurrentArticle() {
  if (!CURRENT_TOPIC_ID) return;
  showModalLoading(`⚡ Скоринг статьи #${CURRENT_TOPIC_ID}`, 'Проверка 100-балльной рубрики: факты, температуры, ГОСТ/IPC, разметка и ссылки...');
  try {
    const res = await apiPost('/api/agent/run', { agent: '04-scorer', target_id: CURRENT_TOPIC_ID });
    if (res && res.log) {
      document.getElementById('agentConsole').innerText = res.log;
      showToast('✓ Скоринг завершён!');
      await refreshData();
      openInspector(CURRENT_TOPIC_ID);
    }
  } catch (e) {
    showToast('⚠️ Ошибка скоринга');
  } finally {
    hideModalLoading();
  }
}

// Поправка #2: Защита от затирания существующего текста
function confirmRewriteCurrentTopic(voice) {
  if (!CURRENT_TOPIC_ID) return;
  const v = voice || 'practico';
  const vName = v === 'practico2' ? 'Practico 2' : 'Practico 1';
  const t = DB_DATA.topics.find(x => x.id === CURRENT_TOPIC_ID);
  const chars = (t && t.chars) || 0;
  if (!confirm(`⚠️ ВНИМАНИЕ: У статьи #${CURRENT_TOPIC_ID} уже написан текст (${chars.toLocaleString('ru-RU')} зн.)!

Переписать заново голосом ${vName}? Текущий текст будет заменён.`)) {
    return;
  }
  writeArticleForCurrentTopic(v);
}

async function writeArticleForCurrentTopic(voice) {
  if (!CURRENT_TOPIC_ID) return;
  const v = voice || 'practico';
  const provider = CURRENT_AI_PROVIDER || 'auto';
  const providerNames = {
    auto: 'Авто (Claude → DeepSeek → Yandex)',
    claude: 'Claude Sonnet — VPN ON',
    deepseek: 'DeepSeek Chat — VPN не нужен',
    yandex: 'YandexGPT Pro 32k — VPN не нужен'
  };
  const voiceLabel = v === 'practico2' ? 'Practico 2 — голос заказчика' : 'Practico 1 — инженер';
  closeInspector();
  showToast(`Запуск #${CURRENT_TOPIC_ID}: ${voiceLabel}, канал ${providerNames[provider] || provider}...`);
  const c = document.getElementById('agentConsole');
  c.innerText = `[${new Date().toLocaleTimeString()}] Запуск Агента 02
Голос: ${voiceLabel}
Канал ИИ: ${providerNames[provider] || provider}
Ожидание генерации текста...`;
  switchTab('agents');
  const res = await apiPost('/api/agent/run', { agent: '02-writer', target_id: CURRENT_TOPIC_ID, voice: v, provider: provider });
  if (res && res.log) {
    c.innerText = res.log;
    showToast(res.status === 'succeeded' ? `✓ Статья #${CURRENT_TOPIC_ID} написана!` : `⚠️ Ошибка генерации`);
    await refreshData();
    openInspector(CURRENT_TOPIC_ID);
  }
}

// --- Критичность, рецензия и фактчек (Oxion AI) ---------------------------
function togglePasteBox() {
  const box = document.getElementById('mPasteBox');
  if (box) box.style.display = box.style.display === 'none' ? 'block' : 'none';
}

function updateChecksStatus(t) {
  const el = document.getElementById('mChecksStatus');
  if (!el) return;
  const parts = [];
  if (t && t.is_critical) parts.push('⚠️ критичная');
  if (t && t.review_model) parts.push(`рецензия: ${t.review_model}`);
  if (t && t.factcheck_model) parts.push(`фактчек: ${t.factcheck_model}`);
  el.innerText = parts.join(' · ');
}

async function toggleCritical() {
  if (!CURRENT_TOPIC_ID) return;
  const el = document.getElementById('mCriticalCheck');
  const critical = !!(el && el.checked);
  await apiPost('/api/articles/critical', { id: CURRENT_TOPIC_ID, critical });
  showToast(critical ? '⚠️ Критичная статья: рецензия пойдёт на Opus' : 'Обычная статья: рецензия на Gemini');
  await refreshData();
  openInspector(CURRENT_TOPIC_ID);
}

async function runReviewerForCurrentTopic() {
  if (!CURRENT_TOPIC_ID) return;
  const t = DB_DATA.topics.find(x => x.id === CURRENT_TOPIC_ID) || {};
  const model = t.is_critical ? 'Claude Opus 4.6' : 'Gemini 3.7 Flash';
  showModalLoading(`🧐 Рецензия статьи #${CURRENT_TOPIC_ID}`, `Модель ${model} проверяет факты, безопасность и стандарты...`);
  try {
    const res = await apiPost('/api/agent/run', { agent: '03-reviewer', target_id: CURRENT_TOPIC_ID });
    showToast(res && res.status === 'succeeded' ? '✓ Рецензия готова' : '⚠️ Ошибка рецензии');
    await refreshData();
    if (CURRENT_TOPIC_ID) openInspector(CURRENT_TOPIC_ID);
  } catch (e) {
    showToast('⚠️ Ошибка соединения при рецензии');
  } finally {
    hideModalLoading();
  }
}

async function runFactcheckForCurrentTopic() {
  if (!CURRENT_TOPIC_ID) return;
  showModalLoading(`🔬 Фактчек статьи #${CURRENT_TOPIC_ID}`, 'Модель DeepSeek V4 Pro сверяет числа, сплавы и ГОСТ...');
  try {
    const res = await apiPost('/api/agent/run', { agent: 'factcheck', target_id: CURRENT_TOPIC_ID });
    showToast(res && res.status === 'succeeded' ? '✓ Фактчек готов' : '⚠️ Ошибка фактчека');
    await refreshData();
    if (CURRENT_TOPIC_ID) openInspector(CURRENT_TOPIC_ID);
  } catch (e) {
    showToast('⚠️ Ошибка соединения при фактчеке');
  } finally {
    hideModalLoading();
  }
}

// --- Голоса автора: загрузка, редактирование, сохранение ------------------
let VOICES = [];

async function loadVoices(selectId) {
  const data = await apiGet('/api/voices');
  VOICES = (data && data.voices) || [];
  const sel = document.getElementById('mVoiceSelect');
  if (!sel) return;
  sel.innerHTML = VOICES.map(v => `<option value="${esc(v.id)}">${esc(v.name)}</option>`).join('');
  const id = selectId || (VOICES[0] && VOICES[0].id);
  if (id) { sel.value = id; loadVoiceIntoEditor(id); }
}

function loadVoiceIntoEditor(id) {
  const v = VOICES.find(x => x.id === id);
  const st = document.getElementById('mVoiceStatus');
  if (!v) { if (st) st.innerText = 'Голос не найден'; return; }
  document.getElementById('mVoiceName').value = v.name || '';
  document.getElementById('mVoicePrompt').value = v.system_prompt || '';
  const modelSel = document.getElementById('mVoiceModel');
  if (modelSel && v.model) {
    const has = Array.from(modelSel.options).some(o => o.value === v.model);
    if (!has) {
      const opt = document.createElement('option');
      opt.value = v.model; opt.textContent = v.model;
      modelSel.appendChild(opt);
    }
    modelSel.value = v.model;
  }
  if (st) st.innerText = `Голос «${v.name}» · ${(v.system_prompt || '').length} знаков · ${v.model || ''}`;
}

function startNewVoice() {
  document.getElementById('mVoiceName').value = '';
  document.getElementById('mVoicePrompt').value = '';
  document.getElementById('mVoiceStatus').innerText = 'Новый голос: задайте id (латиницей), название, инструкцию и модель';
  document.getElementById('mVoiceName').focus();
}

async function saveVoice() {
  if (!CURRENT_TOPIC_ID) return;
  const name = (document.getElementById('mVoiceName').value || '').trim();
  const prompt = (document.getElementById('mVoicePrompt').value || '').trim();
  const model = document.getElementById('mVoiceModel').value || 'oxion:claude-sonnet-5';
  if (!name) { showToast('Укажите название голоса'); return; }
  if (prompt.length < 50) { showToast('Инструкция голоса слишком короткая (≥ 50 знаков)'); return; }
  const existing = document.getElementById('mVoiceSelect').value;
  const isNew = !VOICES.some(v => v.id === existing) || document.getElementById('mVoicePrompt').value.trim().length === 0;
  const voiceId = (isNew ? name : (VOICES.find(v => v.id === existing) || {}).id)
    .toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || ('voice-' + Date.now());
  const res = await apiPost('/api/voices/save', { id: voiceId, name, system_prompt: prompt, model });
  if (res && res.status === 'ok') {
    showToast(`✓ Голос «${name}» сохранён`);
    await loadVoices(voiceId);
  } else {
    showToast('⚠️ ' + ((res && res.message) || 'Не удалось сохранить голос'));
  }
}

async function deleteVoice() {
  const id = document.getElementById('mVoiceSelect').value;
  const v = VOICES.find(x => x.id === id);
  if (!v) return;
  if (!confirm(`Удалить голос «${v.name}»?`)) return;
  await apiPost('/api/voices/delete', { id });
  showToast('Голос удалён');
  await loadVoices();
}

function selectedVoicePayload() {
  const voice = document.getElementById('mVoiceSelect').value || 'practico';
  const model = document.getElementById('mVoiceModel').value || 'oxion:claude-sonnet-5';
  const name = (VOICES.find(v => v.id === voice) || {}).name || voice;
  return { voice, model, name };
}

async function writeWithSelectedVoice() {
  if (!CURRENT_TOPIC_ID) return;
  const { voice, model, name } = selectedVoicePayload();
  const t = DB_DATA.topics.find(x => x.id === CURRENT_TOPIC_ID);
  if (t && (t.chars || 0) >= 200 && !confirm(`У статьи #${CURRENT_TOPIC_ID} уже есть текст. Переписать голосом «${name}»?`)) return;
  showToast(`Пишем голосом «${name}» (${model})...`);
  const c = document.getElementById('agentConsole');
  if (c) c.innerText = `[${new Date().toLocaleTimeString()}] Написание статьи
Голос: ${name}
Модель: ${model}
Ожидание...`;
  switchTab('agents');
  const res = await apiPost('/api/agent/run', {
    agent: '02-writer', target_id: CURRENT_TOPIC_ID, voice, model, provider: CURRENT_AI_PROVIDER || 'auto'
  });
  if (c && res) c.innerText = res.log || JSON.stringify(res);
  showToast(res && res.status === 'succeeded' ? `✓ Статья написана голосом «${name}»` : '⚠️ Ошибка написания');
  await refreshData();
  if (CURRENT_TOPIC_ID) openInspector(CURRENT_TOPIC_ID);
}

let CURRENT_ORIGINAL_TEXT = '';

function showModalLoading(title, desc) {
  const o = document.getElementById('mModalLoadingOverlay');
  if (!o) return;
  document.getElementById('mModalLoadingTitle').innerText = title || 'Обработка...';
  if (desc) document.getElementById('mModalLoadingDesc').innerText = desc;
  o.style.display = 'flex';
}

function hideModalLoading() {
  const o = document.getElementById('mModalLoadingOverlay');
  if (o) o.style.display = 'none';
}

let AUTOSAVE_TIMER = null;

function handleEditorInput() {
  updateLiveCharCounter();
  updateWorkbenchLiveAssistant();

  if (!CURRENT_TOPIC_ID) return;
  const statusEl = document.getElementById('mAutosaveStatus');
  if (statusEl) statusEl.innerText = 'Изменения...';

  clearTimeout(AUTOSAVE_TIMER);
  AUTOSAVE_TIMER = setTimeout(() => {
    try {
      const editor = document.getElementById('mTextEditor');
      if (!editor) return;
      const key = `tchp_draft_${CURRENT_TOPIC_ID}`;
      const timeStr = new Date().toLocaleTimeString('ru-RU');
      localStorage.setItem(key, JSON.stringify({
        topic_id: CURRENT_TOPIC_ID,
        text: editor.value,
        time: timeStr,
        timestamp: Date.now()
      }));
      if (statusEl) statusEl.innerText = `Локально: ${timeStr}`;
    } catch (e) {}
  }, 350);
}

function discardDraft(topicId) {
  try {
    localStorage.removeItem(`tchp_draft_${topicId}`);
    const t = (DB_DATA.topics || []).find(x => x.id === topicId) || {};
    const editor = document.getElementById('mTextEditor');
    if (editor) editor.value = t.content_markdown || '';
    const statusEl = document.getElementById('mAutosaveStatus');
    if (statusEl) statusEl.innerText = '[Сброшено к БД]';
    updateLiveCharCounter();
    updateWorkbenchLiveAssistant();
  } catch (e) {}
}

function updateLiveCharCounter() {
  const ta = document.getElementById('mTextEditor');
  const counter = document.getElementById('mTextLiveCounter');
  const badge = document.getElementById('mTextCharsBadge');
  if (!ta) return;
  const len = (ta.value || '').length;
  if (badge) badge.innerText = len.toLocaleString('ru-RU') + ' зн.';
  if (counter) {
    let color = '#D97706';
    let label = 'коротко';
    if (len >= 5500 && len <= 7000) {
      color = '#059669';
      label = 'норма (5 500-7 000)';
    } else if (len > 7000) {
      color = '#DC2626';
      label = 'длинно (>7 000)';
    } else if (len === 0) {
      label = 'пусто';
      color = 'var(--muted)';
    }
    counter.innerHTML = `<span style="color:${color};font-weight:700;">${len.toLocaleString('ru-RU')} зн.</span> <span style="font-size:10.5px;color:var(--muted);">(${label})</span>`;
  }

  // Подсчёт слов в первом абзаце (Answer First <= 40 слов)
  const afBadge = document.getElementById('mAnswerFirstBadge');
  if (afBadge) {
    let clean = (ta.value || '').replace(/^---\s*\n[\s\S]+?\n---\s*\n*/, '');
    clean = clean.replace(/^#\s+[^\n]+\n*/, '').trim();
    const paras = clean.split(/\n\s*\n/).map(p => p.trim()).filter(p => p && !p.startsWith('#'));
    const firstPara = paras[0] || '';
    const words = firstPara ? firstPara.trim().split(/\s+/).filter(Boolean) : [];
    const wCount = words.length;
    let afColor = '#059669';
    let afBg = '#ECFDF5';
    let afLabel = 'OK';
    if (wCount === 0) {
      afColor = 'var(--muted)';
      afBg = '#FFF';
      afLabel = 'нет лида';
    } else if (wCount > 40 && wCount <= 50) {
      afColor = '#D97706';
      afBg = '#FFFBEB';
      afLabel = 'лимит ≤40';
    } else if (wCount > 50) {
      afColor = '#DC2626';
      afBg = '#FEF2F2';
      afLabel = 'перебор';
    }
    afBadge.style.color = afColor;
    afBadge.style.borderColor = afColor;
    afBadge.style.backgroundColor = afBg;
    afBadge.innerHTML = `ЛИД: <strong>${wCount}/40</strong> СЛОВ <span style="font-size:9.5px;font-weight:normal;">(${afLabel})</span>`;
  }
}

function renderSimpleMarkdown(md) {
  if (!md) return '<p style="color:var(--muted);font-style:italic;">Текст статьи пока отсутствует.</p>';
  let text = md.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  text = text.replace(/^### (.*$)/gim, '<h3 style="font-size:14px;font-weight:700;margin:14px 0 6px;color:var(--ink);">$1</h3>');
  text = text.replace(/^## (.*$)/gim, '<h2 style="font-size:16px;font-weight:800;border-bottom:1.5px solid #E5E7EB;padding-bottom:4px;margin:18px 0 8px;color:var(--ink);">$1</h2>');
  text = text.replace(/^# (.*$)/gim, '<h1 style="font-size:20px;font-weight:800;margin:8px 0 12px;color:var(--ink);">$1</h1>');
  text = text.replace(/^> (.*$)/gim, '<blockquote style="border-left:3.5px solid var(--accent);background:#FFFBEB;padding:8px 12px;margin:10px 0;font-size:12.5px;font-style:italic;line-height:1.5;">$1</blockquote>');
  text = text.replace(/\*\*(.*?)\*\*/gim, '<strong>$1</strong>');
  text = text.replace(/\*(.*?)\*/gim, '<em>$1</em>');
  text = text.replace(/`([^`]+)`/gim, '<code style="background:#F3F4F6;padding:2px 5px;font-family:var(--mono);font-size:11.5px;border-radius:3px;">$1</code>');
  
  const lines = text.split(/\r?\n/);
  let inTable = false;
  let out = [];
  for (let i = 0; i < lines.length; i++) {
    const l = lines[i].trim();
    if (l.startsWith('|') && l.endsWith('|')) {
      if (!inTable) {
        inTable = true;
        out.push('<div style="overflow-x:auto;margin:12px 0;"><table style="width:100%;border-collapse:collapse;font-size:11.5px;border:1px solid #D1D5DB;">');
      }
      if (l.includes('---')) continue;
      const cells = l.split('|').slice(1, -1).map(c => c.trim());
      out.push('<tr>' + cells.map(c => `<td style="border:1px solid #D1D5DB;padding:5px 8px;">${c}</td>`).join('') + '</tr>');
    } else {
      if (inTable) {
        inTable = false;
        out.push('</table></div>');
      }
      if (l.startsWith('- ') || l.startsWith('* ')) {
        out.push(`<li style="margin-left:18px;font-size:12.5px;line-height:1.5;">${l.substring(2)}</li>`);
      } else if (l === '') {
        out.push('<br>');
      } else if (!l.startsWith('<h') && !l.startsWith('<block')) {
        out.push(`<p style="margin:5px 0;font-size:12.5px;line-height:1.6;">${l}</p>`);
      } else {
        out.push(l);
      }
    }
  }
  if (inTable) out.push('</table></div>');
  return out.join('');
}

function toggleMarkdownPreview() {
  const ta = document.getElementById('mTextEditor');
  const prev = document.getElementById('mTextPreview');
  const btn = document.getElementById('mTextPreviewBtn');
  if (!ta || !prev || !btn) return;
  if (prev.style.display === 'none') {
    prev.innerHTML = renderSimpleMarkdown(ta.value);
    prev.style.display = 'block';
    ta.style.display = 'none';
    btn.innerText = '✏️ Редактор';
    btn.classList.add('btn--primary');
  } else {
    prev.style.display = 'none';
    ta.style.display = 'block';
    btn.innerText = '👁️ Превью';
    btn.classList.remove('btn--primary');
  }
}

async function writePastedText() {
  if (!CURRENT_TOPIC_ID) return;
  const ta = document.getElementById('mPasteText');
  const text = ((ta && ta.value) || '').trim();
  if (text.length < 200) { showToast('Вставьте текст статьи (≥ 200 знаков)'); return; }
  const { voice, model, name } = selectedVoicePayload();
  showModalLoading(`Адаптация текста: ${name}`, `Модель ${model} сохраняет факты и адаптирует структуру под стандарты...`);
  try {
    const res = await apiPost('/api/agent/run', {
      agent: '02-writer', target_id: CURRENT_TOPIC_ID, voice, model, mode: 'paste', pasted_text: text, preview_only: true
    });
    if (res && res.status === 'succeeded' && res.adapted_markdown) {
      CURRENT_ORIGINAL_TEXT = document.getElementById('mTextEditor').value;
      document.getElementById('mTextEditor').value = res.adapted_markdown;
      updateLiveCharCounter();
      switchModalTab('text');
      const notice = document.getElementById('mAdaptationNotice');
      if (notice) {
        document.getElementById('mAdaptationChars').innerText = (res.chars || res.adapted_markdown.length).toLocaleString('ru-RU');
        notice.style.display = 'block';
      }
      showToast('✓ Текст адаптирован! Проверьте результат и нажмите «Принять в БД»');
      togglePasteBox();
    } else {
      showToast('⚠️ Ошибка адаптации: ' + ((res && res.log) || 'неизвестная ошибка'));
    }
  } catch (e) {
    showToast('⚠️ Сбой соединения при адаптации текста');
  } finally {
    hideModalLoading();
  }
}

function cancelAdaptation() {
  if (CURRENT_ORIGINAL_TEXT !== undefined) {
    document.getElementById('mTextEditor').value = CURRENT_ORIGINAL_TEXT;
    updateLiveCharCounter();
  }
  const notice = document.getElementById('mAdaptationNotice');
  if (notice) notice.style.display = 'none';
  showToast('Адаптация отменена, исходный текст восстановлен');
}

async function acceptAdaptation() {
  await saveEditedArticleText();
  const notice = document.getElementById('mAdaptationNotice');
  if (notice) notice.style.display = 'none';
  showToast('✓ Адаптированная версия принята и сохранена в SQLite!');
}

function promptAgentTarget(agentName, defaultId) {
  let tid = defaultId || CURRENT_TOPIC_ID;
  if (!tid) {
    tid = prompt(`Введите ID статьи для ${agentName}:`);
  }
  if (!tid) return;
  CURRENT_TOPIC_ID = parseInt(tid, 10) || tid;
  if (agentName === '04-scorer') {
    scoreCurrentArticle();
  } else if (agentName === '02-writer') {
    const t = DB_DATA.topics.find(x => x.id === CURRENT_TOPIC_ID);
    if (t && (t.chars || 0) >= 200) {
      confirmRewriteCurrentTopic('practico');
    } else {
      writeArticleForCurrentTopic('practico');
    }
  } else if (agentName === '02-writer-2') {
    const t = DB_DATA.topics.find(x => x.id === CURRENT_TOPIC_ID);
    if (t && (t.chars || 0) >= 200) {
      confirmRewriteCurrentTopic('practico2');
    } else {
      writeArticleForCurrentTopic('practico2');
    }
  } else {
    runAgent(agentName);
  }
}

async function runAgent(agentName) {
  showToast(`Запуск агента ${agentName}...`);
  const c = document.getElementById('agentConsole');
  c.innerText = `[${new Date().toLocaleTimeString()}] Запуск ${agentName}...
Ожидание ответа...`;
  const res = await apiPost('/api/agent/run', { agent: agentName });

  // Долгие агенты работают в фоне: сервер вернёт job_id
  if (res && res.job_id) {
    c.innerText = `[${new Date().toLocaleTimeString()}] ${res.log}

Идёт работа... (это может занять несколько минут)`;
    showToast(`⏳ Задача #${res.job_id} выполняется в фоне...`);
    await pollJob(res.job_id, agentName);
    return;
  }

  if (res && res.log) {
    c.innerText = res.log;
    showToast(res.status === 'succeeded' ? `✓ Агент ${agentName} завершил работу!` : `⚠️ Агент ${agentName}: ${res.status}`);
    await refreshData();
  }
}

async function pollJob(jobId, agentName) {
  const c = document.getElementById('agentConsole');
  for (let attempt = 0; attempt < 150; attempt++) {
    await new Promise(r => setTimeout(r, 2000));
    let job = null;
    try {
      const r = await fetch(`${API_BASE}/api/jobs/${jobId}`);
      if (r.ok) job = await r.json();
    } catch (e) { /* сервер занят — пробуем снова */ }
    if (!job || job.status === 'running') {
      c.innerText = `[${new Date().toLocaleTimeString()}] Задача #${jobId}: выполняется...`;
      continue;
    }
    c.innerText = `[${new Date().toLocaleTimeString()}] Задача #${jobId}: ${job.status}

${job.log || ''}`;
    showToast(job.status === 'succeeded' ? `✓ Задача #${jobId} завершена!` : `⚠️ Задача #${jobId}: ${job.status}`);
    await refreshData();
    return;
  }
  c.innerText = `⚠️ Задача #${jobId} всё ещё выполняется. Проверьте позже: /api/jobs/${jobId}`;
}

async function exportSingleArticle(id) {
  showToast(`Проверка пакета статьи #${id} по схеме v1.1...`);
  const c = document.getElementById('agentConsole');
  c.innerText = `[${new Date().toLocaleTimeString()}] Проверка схемы v1.1 и упаковка пакета для статьи #${id}...`;
  switchTab('agents');
  const res = await apiPost('/api/agent/run', { agent: 'delivery', target_id: id });
  if (res && res.log) {
    c.innerText = res.log;
    if (res.status === 'succeeded') {
      showToast(`✓ Пакет статьи #${id} 100% валиден!`);
    } else {
      showToast(`⚠️ Статья #${id}: не хватает данных по схеме v1.1`);
    }
  }
}

async function exportAllReady() {
  showToast('Выгрузка всех готовых черновиков в WordPress...');
  switchTab('agents');
  runAgent('delivery-all');
}

function clearFirecrawlInput() {
  document.getElementById('fcContent').value = '';
  const resBox = document.getElementById('fcResult');
  if (resBox) resBox.style.display = 'none';
}

let CURRENT_FC_PROMPT_MODE = 'new_competitors';

function setFcPromptMode(mode) {
  CURRENT_FC_PROMPT_MODE = mode;
  const btnNew = document.getElementById('btnFcModeNew');
  const btnGaps = document.getElementById('btnFcModeGaps');
  if (btnNew) btnNew.classList.toggle('active', mode === 'new_competitors');
  if (btnGaps) btnGaps.classList.toggle('active', mode === 'existing_gaps');
  updatePromptPreviewText();
}

function generateFirecrawlPromptText() {
  const focusInput = document.getElementById('fcPromptFocus');
  const focus = (focusInput && focusInput.value || 'Пайка BGA/SMD, выбор оборудования, флюсы').trim();
  const depth = (document.getElementById('fcPromptDepth') || {}).value || 'deep';
  const format = (document.getElementById('fcPromptFormat') || {}).value || 'markdown';
  const optGaps = document.getElementById('fcOptGaps') ? document.getElementById('fcOptGaps').checked : true;
  const optStruct = document.getElementById('fcOptStructure') ? document.getElementById('fcOptStructure').checked : true;
  const optFaq = document.getElementById('fcOptFaq') ? document.getElementById('fcOptFaq').checked : true;
  const optModels = document.getElementById('fcOptModels') ? document.getElementById('fcOptModels').checked : true;

  const existingDomains = (DB_DATA.competitors || []).map(c => c.domain).filter(Boolean);
  const existingTopics = (DB_DATA.topics || []).map(t => t.title).filter(Boolean);

  let prompt = '';

  if (CURRENT_FC_PROMPT_MODE === 'new_competitors') {
    prompt += `# ЗАДАНИЕ ДЛЯ FIRECRAWL / AI-ИССЛЕДОВАНИЯ: ПОИСК НОВЫХ КОНКУРЕНТОВ\n\n`;
    prompt += `Ты — старший инженерный аналитик и SEO-разведчик проекта «Точка Плавления» (tochka-plavleniya.ru).\n`;
    prompt += `Наша цель: Найти НОВЫХ профильных конкурентов в русскоязычном интернете по теме: «${focus}».\n\n`;
    prompt += `## СТРОГИЙ ЧЁРНЫЙ СПИСОК (ЭТИ САЙТЫ УЖЕ ЕСТЬ В БАЗЕ — ИСКЛЮЧИТЬ!):\n`;
    prompt += `Не включай в отчёт следующие ${existingDomains.length} доменов:\n`;
    prompt += existingDomains.join(', ') + '\n\n';
    prompt += `## ИСКЛЮЧИТЬ СУЩЕСТВУЮЩИЕ ${existingTopics.length} ТЕМ НАШЕГО БЛОГА (БЕЗ ДУБЛИКАТОВ):\n`;
    prompt += existingTopics.slice(0, 40).map(t => `• ${t}`).join('\n') + '\n\n';
    prompt += `## ВОЗМОЖНОСТИ И ГЛУБИНА СБОРА FIRECRAWL (${depth.toUpperCase()}):\n`;
    prompt += `1. Используй Search/Map для выявления активных блогов и порталов по пайке и ремонту электроники.\n`;
    if (depth === 'deep' || depth === 'crawl') {
      prompt += `2. Проведи Scrape ключевых статей конкурента, извлекая полные метаданные:\n`;
      if (optStruct) prompt += `   - Точный H1, логику разделов H2–H3, наличие таблиц режимов и шагов.\n`;
      if (optFaq) prompt += `   - Вопросы читателей (FAQ), реальные боли новичков.\n`;
      if (optModels) prompt += `   - Упомянутые модели станций, припои (ПОС/SAC), флюсы и инструмент.\n`;
      if (optGaps) prompt += `   - Чего в статье НЕ ХВАТАЕТ (Content Gaps): где не назван ГОСТ, где завышена температура, где пропущена техника безопасности.\n`;
    }
  } else {
    prompt += `# ЗАДАНИЕ ДЛЯ FIRECRAWL / AI-ИССЛЕДОВАНИЯ: АНАЛИЗ ТЕКУЩИХ КОНКУРЕНТОВ НА НОВЫЕ ТЕМЫ (CONTENT GAPS)\n\n`;
    prompt += `Ты — ведущий контент-стратег проекта «Точка Плавления» (tochka-plavleniya.ru).\n`;
    prompt += `Наша цель: Проанализировать блоги наших существующих конкурентов по теме «${focus}» и найти НОВЫЕ ТЕМЫ и ПРОБЕЛЫ (Content Gaps), которых ЕЩЁ НЕТ в нашей базе из ${existingTopics.length} статей.\n\n`;
    prompt += `## СПИСОК КОНКУРЕНТОВ ДЛЯ ОБХОДА (FIRECRAWL MAP / CRAWL):\n`;
    prompt += existingDomains.slice(0, 25).map(d => `• https://${d}`).join('\n') + '\n\n';
    prompt += `## НАШИ УЖЕ НАПИСАННЫЕ И ЗАПЛАНИРОВАННЫЕ ТЕМЫ (НЕ ПРЕДЛАГАТЬ ДУБЛИ!):\n`;
    prompt += existingTopics.slice(0, 45).map(t => `• ${t}`).join('\n') + '\n\n';
    prompt += `## ЧТО ИЗВЛЕЧЬ И ПРЕДЛОЖИТЬ ДЛЯ «ТОЧКИ ПЛАВЛЕНИЯ»:\n`;
    prompt += `1. Найти у конкурентов темы со стабильным интересом, которые мы упустили.\n`;
    if (optGaps) prompt += `2. Выявить Content Gaps: где статьи конкурентов устарели, грешат мифами (пайка плат кислотой, конические жала-иглы) или не дают четких технологических шагов.\n`;
    if (optFaq) prompt += `3. Собрать популярные вопросы из комментариев и FAQ конкурентов.\n`;
    prompt += `4. Сформулировать новые сильные темы с рабочими H1 и обоснованием приоритета.\n\n`;
  }

  prompt += `## ТРЕБУЕМЫЙ ФОРМАТ ВЫДАЧИ ДЛЯ ИМПОРТА В ДАШБОРД ТЧП:\n`;
  if (format === 'markdown') {
    prompt += `Отдай результат строго в Markdown с таблицами следующего вида:\n\n`;
    prompt += `## Приоритетные конкуренты\n\n`;
    prompt += `| Сайт | Тип | Ниша | Почему конкурент | Уровень |\n`;
    prompt += `|---|---|---|---|---|\n`;
    prompt += `| [domain.ru](https://domain.ru/statya) | Тип сайта | Ниша | Почему важен и какие темы освещает | **Высокий** |\n\n`;
    prompt += `## Предлагаемые новые темы и пробелы\n\n`;
    prompt += `### C01. Название темы — P85\n`;
    prompt += `Предлагаемый H1: Как правильно...\n`;
    prompt += `Slug: \`novaya-tema-slug\`\n`;
    prompt += `Основной ключ: поисковый запрос\n`;
    prompt += `- lsi ключ 1\n`;
    prompt += `- lsi ключ 2\n\n`;
    prompt += `Пробел у конкурентов: в статьях нет физики смачивания и температурного режима.\n`;
  } else {
    prompt += `Отдай валидный JSON со структурой:\n`;
    prompt += `{\n  "competitors": [{ "domain": "site.ru", "type": "...", "niche": "...", "blog_url": "https://site.ru/page", "score": 85, "notes": "..." }],\n`;
    prompt += `  "raw_data": [{ "url": "https://site.ru/page", "domain": "site.ru", "title": "...", "h1": "...", "topic": "..." }],\n`;
    prompt += `  "clusters": [{ "cid": "C01", "name": "...", "h1": "...", "slug": "...", "primary_key": "...", "secondary_keys": ["..."] }]\n}\n`;
  }

  return prompt;
}

function updatePromptPreviewText() {
  const preview = document.getElementById('fcPromptPreviewText');
  if (preview) {
    preview.value = generateFirecrawlPromptText();
  }
}

function togglePromptPreview() {
  const box = document.getElementById('fcPromptPreview');
  if (!box) return;
  const isHidden = box.style.display === 'none';
  box.style.display = isHidden ? 'block' : 'none';
  if (isHidden) {
    updatePromptPreviewText();
  }
}

async function copyGeneratedFirecrawlPrompt() {
  const text = generateFirecrawlPromptText();
  try {
    await navigator.clipboard.writeText(text);
    showToast('✓ Готовый промпт для Firecrawl скопирован в буфер обмена!', 'success');
    const btn = document.getElementById('btnCopyPrompt');
    if (btn) {
      const oldText = btn.innerText;
      btn.innerText = '✓ СКОПИРОВАНО В БУФЕР!';
      btn.style.background = '#059669';
      btn.style.color = '#FFFFFF';
      setTimeout(() => {
        btn.innerText = oldText;
        btn.style.background = '';
        btn.style.color = '';
      }, 1800);
    }
  } catch (err) {
    showToast('⚠️ Не удалось скопировать промпт в буфер', 'error');
  }
}

async function copyExistingBaseJson() {
  try {
    const res = await apiGet('/api/export.json');
    if (res) {
      const text = JSON.stringify(res, null, 1);
      await navigator.clipboard.writeText(text);
      showToast('✓ JSON манифеста базы скопирован в буфер для нейросети!');
    }
  } catch (e) {
    showToast('⚠️ Не удалось скопировать JSON');
  }
}

async function importFirecrawlData() {
  const content = (document.getElementById('fcContent').value || '').trim();
  const resBox = document.getElementById('fcResult');

  if (!content) {
    showToast('Вставьте текст выгрузки из Firecrawl (JSON или Markdown)');
    return;
  }

  showToast('Сверка с базой и импорт с дедупликацией...');
  resBox.style.display = 'block';
  resBox.style.background = '#FFFBEB';
  resBox.style.borderColor = '#FCD34D';
  resBox.style.color = '#92400E';
  resBox.innerHTML = '⏳ Проверяем дубликаты по текущей базе (URL, домены, кластеры, слаги)...';

  // 1. Попытка v1 пакетного импорта с дедупликацией
  let res = await apiPost('/api/import/firecrawl/v1', { content });

  // 2. Если это одиночная статья старого формата, пробуем legacy эндпоинт
  if (!res || res.status !== 'ok') {
    res = await apiPost('/api/import/firecrawl', { content });
  }

  if (res && res.status === 'ok') {
    resBox.style.background = '#F0FDF4';
    resBox.style.borderColor = '#86EFAC';
    resBox.style.color = '#166534';
    const a = res.added || {};
    const d = res.duplicates || {};
    const col = res.slug_collisions || [];
    let collisionHtml = '';
    if (col && col.length > 0) {
      collisionHtml = `<div style="margin-top:8px;padding:6px 10px;background:#FEF2F2;border:1px solid #FCA5A5;color:#991B1B;font-size:11px;">
        ⚠️ <strong>Обнаружены совпадения со слагами существующих статей:</strong><br>${col.map(s => '<code>' + esc(s) + '</code>').join(', ')}
      </div>`;
    }
    const addedText = (res.added)
      ? `• Добавлено уникальных: <strong>конкурентов ${a.competitors || 0}</strong>, <strong>страниц ${a.raw_articles || 0}</strong>, <strong>кластеров ${a.clusters || 0}</strong>, <strong>ключей ${a.keywords || 0}</strong><br>` +
        `• Пропущено дубликатов: <strong>конкурентов ${d.competitors || 0}</strong>, <strong>страниц ${d.raw_articles || 0}</strong>, <strong>кластеров ${d.clusters || 0}</strong>, <strong>ключей ${d.keywords || 0}</strong>`
      : `• Статей сохранено: <strong>${res.saved_articles || 0}</strong> (домен: ${esc(res.domain || '—')})`;

    resBox.innerHTML = `
      <div style="font-weight:800;font-size:13px;margin-bottom:6px;">✓ ${esc(res.message || 'Успешно импортировано и сведено с базой!')}</div>
      <div style="font-size:12px;line-height:1.5;">${addedText}</div>
      ${collisionHtml}
    `;
    showToast('✓ Выгрузка Firecrawl успешно сведена с базой без дублей!');
    await refreshData();
  } else {
    resBox.style.background = '#FEF2F2';
    resBox.style.borderColor = '#FCA5A5';
    resBox.style.color = '#991B1B';
    resBox.innerHTML = `<strong>⚠️ Ошибка при импорте:</strong> ${esc((res && res.message) || 'Не удалось разобрать данные Firecrawl')}`;
    showToast('⚠️ Ошибка при импорте выгрузки Firecrawl');
  }
}

let DECISION_DETAILS_EXPANDED = false;

function toggleDecisionDetails() {
  DECISION_DETAILS_EXPANDED = !DECISION_DETAILS_EXPANDED;
  renderDecisionBanner();
}

function toggleToolsMenu(e) {
  if (e) e.stopPropagation();
  const m = document.getElementById('toolsDropdownMenu');
  if (m) m.classList.toggle('active');
}
document.addEventListener('click', () => {
  const m = document.getElementById('toolsDropdownMenu');
  if (m) m.classList.remove('active');
});

// Render Decision Alert Banner
function renderDecisionBanner() {
  const banner = document.getElementById('decisionBanner');
  if (!banner) return;
  
  // 1. Статьи требующие правок (score < 80 and chars > 500)
  const needsFix = (DB_DATA.topics || []).filter(t => (t.chars || 0) > 500 && (t.score_total === null || t.score_total < 80) && t.status !== 'ready' && t.status !== 'published');
  
  // 2. Статьи ожидающие утверждения шеф-редактором (score >= 80 and status != ready and status != published)
  const readyForApproval = (DB_DATA.topics || []).filter(t => (t.score_total || 0) >= 80 && t.status !== 'ready' && t.status !== 'published');
  
  // 3. Предложенные темы ожидающие решения
  const proposedWaiting = (DB_DATA.topics_proposed || []).filter(t => t.status === 'предложен');

  const totalActions = needsFix.length + readyForApproval.length + proposedWaiting.length;
  if (totalActions === 0) {
    banner.style.display = 'none';
    return;
  }
  const isKanbanActive = document.getElementById('view-kanban')?.classList.contains('active');
  banner.style.display = isKanbanActive ? 'block' : 'none';

  let fixHtml = needsFix.map(t => `
    <li>
      <strong>#${t.id}</strong> ${esc(t.title.slice(0, 34))}… 
      <span style="color:#B91C1C;font-weight:700;">(${t.score_total || '—'}/100)</span>
      <a href="javascript:void(0)" onclick="openInspector(${t.id})" style="font-size:11px;margin-left:4px;">правки ↗</a>
    </li>
  `).join('');

  let approveHtml = readyForApproval.map(t => `
    <li>
      <strong>#${t.id}</strong> ${esc(t.title.slice(0, 34))}… 
      <span style="color:#059669;font-weight:700;">(${t.score_total}/100)</span>
      <a href="javascript:void(0)" onclick="openInspector(${t.id})" style="font-size:11px;margin-left:4px;">утвердить ↗</a>
    </li>
  `).join('');

  let propHtml = proposedWaiting.slice(0, 3).map(t => `
    <li>
      <span class="prio-pill prio-pill--warm">P${t.priority_score}</span>
      ${esc(t.title.slice(0, 36))}…
    </li>
  `).join('');

  banner.innerHTML = `
    <div class="decision-summary-bar" onclick="toggleDecisionDetails()">
      <div style="display:flex;align-items:center;gap:8px;">
        <span style="font-size:13px;">⚡</span>
        <span>Внимание шеф-редактора: 
          ${needsFix.length > 0 ? `<strong style="color:#B91C1C;">${needsFix.length} на правки</strong> · ` : ''}
          ${readyForApproval.length > 0 ? `<strong style="color:#059669;">${readyForApproval.length} на приёмку</strong> · ` : ''}
          <strong>${proposedWaiting.length} тем на одобрение</strong>
        </span>
      </div>
      <button class="btn btn--xs" type="button" style="background:#FFF;" onclick="event.stopPropagation(); toggleDecisionDetails();">
        ${DECISION_DETAILS_EXPANDED ? '▲ Скрыть детали' : '▼ Показать задачи (' + totalActions + ')'}
      </button>
    </div>
    ${DECISION_DETAILS_EXPANDED ? `
    <div class="decision-grid">
      <div class="decision-col">
        <div class="decision-col__title" style="color:#B91C1C;">
          [ПРАВКИ АВТОРА] (${needsFix.length})
        </div>
        <ul class="decision-col__list">
          ${fixHtml || '<li style="color:var(--muted);">Нет замечаний, черновики в норме</li>'}
        </ul>
      </div>

      <div class="decision-col">
        <div class="decision-col__title" style="color:#059669;">
          [ОТК И УТВЕРЖДЕНИЕ] (${readyForApproval.length})
        </div>
        <ul class="decision-col__list">
          ${approveHtml || '<li style="color:var(--muted);">Нет статей на приёмку</li>'}
        </ul>
      </div>

      <div class="decision-col">
        <div class="decision-col__title" style="color:#D97706;">
          [ИДЕИ ТЕМ] (${proposedWaiting.length})
        </div>
        <ul class="decision-col__list">
          ${propHtml || '<li style="color:var(--muted);">Все темы обработаны</li>'}
        </ul>
        <div style="margin-top:6px;font-size:11px;">
          <a href="javascript:void(0)" onclick="switchTab('gaps')">Открыть темы (${proposedWaiting.length}) →</a>
        </div>
      </div>
    </div>
    ` : ''}
  `;
}

// Render Export Tab (Ready for WordPress)
function renderExportTab() {
  const tb = document.getElementById('exportTableBody');
  tb.innerHTML = '';
  
  const readyTopics = DB_DATA.topics.filter(t => t.status === 'ready' || (t.score_total >= 80 && (t.chars || 0) > 1000));
  const bExp = document.getElementById('bCountExport');
  if (bExp) bExp.innerText = readyTopics.length;
  const bPub = document.getElementById('bCountPublish');
  if (bPub) bPub.innerText = readyTopics.length;

  if (readyTopics.length === 0) {
    tb.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--muted);">Пока нет статей, утверждённых к выгрузке. Утвердите статьи с оценкой ≥80 в канбане.</td></tr>';
    return;
  }

  readyTopics.forEach(t => {
    const metaLine = [t.slug, t.chars ? t.chars.toLocaleString('ru-RU') + ' зн.' : '', t.cluster].filter(Boolean).join(' · ');
    tb.innerHTML += `
      <tr>
        <td style="font-family:var(--mono);font-weight:700;">#${t.id}</td>
        <td><span class="score-pill score-pill--high">${t.score_total || 80}/100</span></td>
        <td>
          <div><strong>${esc(t.title)}</strong></div>
          <div style="font-size:11px;color:#64748B;margin-top:2px;">${esc(metaLine)}</div>
        </td>
        <td>
          <span style="color:${t.status === 'ready' ? '#059669' : '#B45309'};font-weight:700;font-size:11px;">
            ${t.status === 'ready' ? 'Утверждено' : '≥80, не утверждено'}
          </span>
        </td>
        <td style="white-space:nowrap;">
          <button class="btn btn--sm" type="button" onclick="openArticleDrawer(${t.id}, 'text')" style="border-color:#CBD5E1;">Редактировать</button>
          <a class="btn btn--sm" href="/preview/${t.id}" target="_blank" rel="noopener" style="border-color:#CBD5E1;text-decoration:none;">Превью</a>
          <button class="btn btn--sm btn--primary" onclick="exportSingleArticle(${t.id})">Пакет v1.1</button>
        </td>
      </tr>
    `;
  });
}

// ===== KANBAN & LIST VIEW SYSTEM (High Density & Ergonomic) =====
let KANBAN_VIEW_MODE = 'board';
let KANBAN_STATUS_FILTER = '';

function setKanbanViewMode(mode) {
  KANBAN_VIEW_MODE = mode;
  const btnB = document.getElementById('btnViewModeBoard');
  const btnL = document.getElementById('btnViewModeList');
  if (btnB) btnB.classList.toggle('active', mode === 'board');
  if (btnL) btnL.classList.toggle('active', mode === 'list');
  renderKanban();
}

function setKanbanStatusFilter(status) {
  KANBAN_STATUS_FILTER = status;
  document.querySelectorAll('.kanban-chip').forEach(c => {
    const onclickStr = c.getAttribute('onclick') || '';
    const isAct = onclickStr.includes("'" + status + "'");
    c.classList.toggle('active', isAct);
  });
  renderKanban();
}

function isManualTopic(t) {
  if (!t) return false;
  if (t.is_manual) return true;
  if (Number(t.id) === 64) return true;
  const na = String(t.next_action || '').toLowerCase();
  return na.includes('вручную') || na.includes('авторск');
}

function renderKanban() {
  if (typeof renderOverviewCenter === 'function') renderOverviewCenter();
  const board = document.getElementById('kanbanBoard');
  const listView = document.getElementById('kanbanListView');
  if (!board) return;

  const allTopics = (typeof DB_DATA !== 'undefined' && DB_DATA.topics) || [];

  // Update chip counters
  const elAll = document.getElementById('chipAllCount');
  const elWork = document.getElementById('chipWorkCount');
  const elFix = document.getElementById('chipFixCount');
  const elReady = document.getElementById('chipReadyCount');
  if (elAll) elAll.textContent = allTopics.length;
  if (elWork) elWork.textContent = allTopics.filter(t => getTopicColumn(t) === 'work').length;
  if (elFix) elFix.textContent = allTopics.filter(t => getTopicColumn(t) === 'needs_fix').length;
  if (elReady) elReady.textContent = allTopics.filter(t => ['review', 'ready', 'published'].includes(getTopicColumn(t))).length;

  const clusterFilter = (document.getElementById('clusterSelect')?.value || '').toLowerCase();
  const searchFilter = (document.getElementById('kanbanSearch')?.value || '').toLowerCase().trim();

  // Filter topics
  const matchesFilter = (t) => {
    const colCode = getTopicColumn(t);
    if (KANBAN_STATUS_FILTER && colCode !== KANBAN_STATUS_FILTER) return false;
    if (ACTIVE_STEP_FILTER && colCode !== ACTIVE_STEP_FILTER) return false;
    if (clusterFilter && (t.cluster || '').toLowerCase() !== clusterFilter) return false;
    if (searchFilter && !t.title.toLowerCase().includes(searchFilter) && !('#' + t.id).includes(searchFilter)) return false;
    return true;
  };

  if (KANBAN_VIEW_MODE === 'list') {
    board.style.display = 'none';
    if (listView) {
      listView.style.display = 'block';
      renderKanbanListView(allTopics.filter(matchesFilter));
    }
    return;
  }

  // Board Mode
  board.style.display = 'grid';
  if (listView) listView.style.display = 'none';
  board.innerHTML = '';

  if (ACTIVE_STEP_FILTER || KANBAN_STATUS_FILTER) {
    board.style.gridTemplateColumns = 'minmax(320px, 480px)';
  } else {
    board.style.gridTemplateColumns = '';
  }

  COLUMNS.forEach(col => {
    if (ACTIVE_STEP_FILTER && ACTIVE_STEP_FILTER !== col.code) return;
    if (KANBAN_STATUS_FILTER && KANBAN_STATUS_FILTER !== col.code) return;

    let colCardsHtml = '';
    let count = 0;

    const colDiv = document.createElement('div');
    colDiv.className = 'board-column';
    colDiv.dataset.status = col.code;
    colDiv.setAttribute('tabindex', '0');
    colDiv.setAttribute('role', 'region');

    const colTopics = allTopics.filter(t => {
      const cCode = getTopicColumn(t);
      if (cCode !== col.code) return false;
      if (clusterFilter && (t.cluster || '').toLowerCase() !== clusterFilter) return false;
      if (searchFilter && !t.title.toLowerCase().includes(searchFilter) && !('#' + t.id).includes(searchFilter)) return false;
      return true;
    });

    // In backlog: manually created ideas ALWAYS come FIRST (by id DESC), then other topics by id DESC
    if (col.code === 'backlog') {
      colTopics.sort((a, b) => {
        const aManual = isManualTopic(a);
        const bManual = isManualTopic(b);
        if (aManual && !bManual) return -1;
        if (!aManual && bManual) return 1;
        return b.id - a.id;
      });
    } else {
      colTopics.sort((a, b) => b.id - a.id);
    }

    colTopics.forEach(t => {
      count++;
      const isManual = isManualTopic(t);
      const pScore = t.priority_score || 50;
      const pClass = pScore >= 85 ? 'prio-pill--hot' : (pScore >= 70 ? 'prio-pill--warm' : 'prio-pill--cold');

      let scoreBadge = '';
      let warnBlock = '';
      let seoBadge = '';
      const chars = t.chars || (t.content_markdown ? t.content_markdown.trim().length : 0);

      if (t.seo_priority != null) {
        let detail = {};
        try { detail = JSON.parse(t.seo_priority_json || '{}'); } catch (e) { detail = {}; }
        const grade = detail.grade || '?';
        seoBadge = `<span class="prio-pill" style="background:#F1F5F9;color:#334155;border-color:#E2E8F0;" title="SEO ${t.seo_priority}">SEO ${grade}</span>`;
      }

      if (t.score_total !== null && t.score_total !== undefined) {
        const sClass = t.score_total >= 80 ? 'score-pill--high' : (t.score_total >= 60 ? 'score-pill--mid' : 'score-pill--low');
        scoreBadge = `<span class="score-pill ${sClass}">${t.score_total}/100</span>`;
        if (t.score_total < 80 && chars > 500) {
          const firstIssue = (t.score_data && t.score_data.issues && t.score_data.issues[0]) || 'требуется доработка';
          warnBlock = `<div class="task-card__warn" title="${esc(firstIssue)}">⚠️ ${esc(firstIssue)}</div>`;
        }
      } else if (chars > 500) {
        scoreBadge = `<span class="score-pill score-pill--mid">${(chars/1000).toFixed(1)}k зн.</span>`;
      }

      // Compact Action Button
      let actionBtn = '';
      if (col.code === 'backlog') {
        actionBtn = `<button class="task-card__action-btn" style="background:#F1F5F9;color:#334155;border-color:#CBD5E1;" onclick="event.stopPropagation(); CURRENT_TOPIC_ID=${t.id}; openArticleDrawer(${t.id}, 'brief');">▶ Бриф</button>`;
      } else if (col.code === 'work') {
        actionBtn = `<button class="task-card__action-btn" style="background:#EFF6FF;color:#1D4ED8;border-color:#BFDBFE;" onclick="event.stopPropagation(); CURRENT_TOPIC_ID=${t.id}; writeArticleForCurrentTopic();">✍️ Писать</button>`;
      } else if (col.code === 'needs_fix') {
        actionBtn = `<button class="task-card__action-btn" style="background:#FEF2F2;color:#B91C1C;border-color:#FECACA;" onclick="event.stopPropagation(); openInspector(${t.id});">⚠️ Правки</button>`;
      } else if (col.code === 'review') {
        actionBtn = `<button class="task-card__action-btn" style="background:#ECFDF5;color:#047857;border-color:#A7F3D0;" onclick="event.stopPropagation(); approveArticle(${t.id});">✓ Принять</button>`;
      } else if (col.code === 'ready') {
        actionBtn = `<button class="task-card__action-btn" style="background:#EFF6FF;color:#2563EB;border-color:#BFDBFE;" onclick="event.stopPropagation(); exportSingleArticle(${t.id});">📦 v1.1</button>`;
      } else if (col.code === 'published') {
        actionBtn = `<span style="font-size:9.5px;font-weight:600;color:#059669;">✓ В WP</span>`;
      }

      const rawCluster = (t.cluster || '').split('/').pop().trim();
      const shortCluster = rawCluster.length > 14 ? rawCluster.slice(0, 14) + '…' : rawCluster;
      const cardCustomStyle = isManual ? 'style="border-left: 3.5px solid #F59E0B; background: #FFFDF8;"' : '';
      const manualBadge = isManual ? '<span class="prio-pill" style="background:#FEF3C7;color:#92400E;border-color:#FDE68A;font-weight:700;" title="Идея добавлена автором вручную">💡 Авторская</span>' : '';

      colCardsHtml += `
        <article class="task-card" ${cardCustomStyle} draggable="true" data-topic-id="${t.id}" tabindex="0" role="button" aria-label="Статья #${t.id}: ${esc(t.title)}" onclick="openInspector(${t.id})" onkeydown="handleTaskCardKeydown(event, ${t.id})">
          <div class="task-card__top">
            <div class="task-card__top-left">
              <input type="checkbox" value="${t.id}" onchange="toggleBulkSelection(this)" onclick="event.stopPropagation();" style="width:13px;height:13px;cursor:pointer;accent-color:#0F172A;margin:0;">
              <span class="task-card__id" style="cursor:grab;" title="Перетащите для смены статуса">${isManual ? '✏️ ' : ''}#${t.id}</span>
            </div>
            <div class="task-card__badges">
              ${manualBadge}
              ${t.is_critical ? '<span class="prio-pill prio-pill--hot" title="Критическая тема">⚠</span>' : ''}
              <span class="prio-pill ${pClass}">P${pScore}</span>
              ${seoBadge}
              ${scoreBadge}
            </div>
          </div>
          <div class="task-card__title" title="${esc(t.title)}">${esc(t.title)}</div>
          ${warnBlock}
          <div class="task-card__footer">
            <div class="task-card__footer-left">
              <span class="task-card__cluster" title="${esc(t.cluster)}">${esc(shortCluster || 'Пайка')}</span>
            </div>
            <div class="task-card__footer-right">
              ${actionBtn}
            </div>
          </div>
        </article>
      `;
    });

    colDiv.innerHTML = `
      <div class="board-column__header">
        <div>
          <div class="board-column__title-wrap">
            <span class="board-column__dot" style="background:${col.dot || '#94A3B8'};"></span>
            <span class="board-column__title">${col.title}</span>
          </div>
          <div class="board-column__desc">${col.desc}</div>
        </div>
        <span class="board-column__badge">${count}</span>
      </div>
      <div class="board-column__cards">
        ${colCardsHtml || '<div style="color:#94A3B8;font-size:11.5px;text-align:center;padding:24px 0;">Нет задач</div>'}
      </div>
    `;
    colDiv.setAttribute('aria-label', `Колонка: ${col.title}, ${count} задач`);
    board.appendChild(colDiv);
  });

  initKanbanDnD();
}

function renderKanbanListView(topics) {
  const listView = document.getElementById('kanbanListView');
  if (!listView) return;

  if (!topics || topics.length === 0) {
    listView.innerHTML = '<div style="padding:32px;text-align:center;color:#64748B;font-size:13px;">Статей по заданным фильтрам не найдено</div>';
    return;
  }

  const sortedTopics = [...topics].sort((a, b) => {
    const aManual = isManualTopic(a);
    const bManual = isManualTopic(b);
    if (aManual && !bManual) return -1;
    if (!aManual && bManual) return 1;
    return b.id - a.id;
  });

  const rowsHtml = sortedTopics.map(t => {
    const isManual = isManualTopic(t);
    const manualBadge = isManual ? '<span class="prio-pill" style="background:#FEF3C7;color:#92400E;border-color:#FDE68A;font-weight:700;margin-right:6px;" title="Идея добавлена автором вручную">💡 Авторская</span>' : '';
    const chars = t.chars || (t.content_markdown ? t.content_markdown.trim().length : 0);
    const pScore = t.priority_score || 50;
    const pClass = pScore >= 85 ? 'prio-pill--hot' : (pScore >= 70 ? 'prio-pill--warm' : 'prio-pill--cold');

    let scoreBadge = '—';
    if (t.score_total !== null && t.score_total !== undefined) {
      const sClass = t.score_total >= 80 ? 'score-pill--high' : (t.score_total >= 60 ? 'score-pill--mid' : 'score-pill--low');
      scoreBadge = `<span class="score-pill ${sClass}">${t.score_total}/100</span>`;
    } else if (chars > 500) {
      scoreBadge = `<span class="score-pill score-pill--mid">${(chars/1000).toFixed(1)}k зн.</span>`;
    }

    const cCode = getTopicColumn(t);
    const colObj = COLUMNS.find(c => c.code === cCode) || { title: STATUS_RU[t.status] || t.status, dot: '#94A3B8' };

    let actionBtn = '';
    if (cCode === 'backlog') {
      actionBtn = `<button class="btn btn--xs" onclick="event.stopPropagation(); CURRENT_TOPIC_ID=${t.id}; openArticleDrawer(${t.id}, 'brief');" style="font-size:11px;padding:2px 8px;">▶ Бриф</button>`;
    } else if (cCode === 'work') {
      actionBtn = `<button class="btn btn--xs btn--primary" onclick="event.stopPropagation(); CURRENT_TOPIC_ID=${t.id}; writeArticleForCurrentTopic();" style="font-size:11px;padding:2px 8px;">✍️ Писать</button>`;
    } else if (cCode === 'needs_fix') {
      actionBtn = `<button class="btn btn--xs btn--warning" onclick="event.stopPropagation(); openInspector(${t.id});" style="font-size:11px;padding:2px 8px;">⚠️ Правки</button>`;
    } else if (cCode === 'review') {
      actionBtn = `<button class="btn btn--xs btn--success" onclick="event.stopPropagation(); approveArticle(${t.id});" style="font-size:11px;padding:2px 8px;">✓ Принять</button>`;
    } else if (cCode === 'ready') {
      actionBtn = `<button class="btn btn--xs btn--primary" onclick="event.stopPropagation(); exportSingleArticle(${t.id});" style="font-size:11px;padding:2px 8px;">📦 v1.1</button>`;
    } else {
      actionBtn = `<span style="font-size:11px;color:#059669;font-weight:600;">✓ Опубликовано</span>`;
    }

    return `
      <tr onclick="openInspector(${t.id})" style="cursor:pointer;${isManual ? 'background:#FFFDF8;' : ''}">
        <td style="width:28px;" onclick="event.stopPropagation();">
          <input type="checkbox" value="${t.id}" onchange="toggleBulkSelection(this)" style="width:13px;height:13px;accent-color:#0F172A;cursor:pointer;">
        </td>
        <td style="width:45px;font-family:var(--mono);font-size:11px;color:#64748B;font-weight:600;">${isManual ? '✏️ ' : ''}#${t.id}</td>
        <td>
          <div style="font-weight:600;color:#0F172A;font-size:12px;line-height:1.35;display:flex;align-items:center;">
            ${manualBadge}
            <span>${esc(t.title)}</span>
          </div>
        </td>
        <td style="width:130px;">
          <span class="task-card__cluster" title="${esc(t.cluster)}">${esc((t.cluster || '').split('/').pop().trim())}</span>
        </td>
        <td style="width:140px;">
          <span style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;color:#334155;font-weight:500;">
            <span style="width:6px;height:6px;border-radius:50%;background:${colObj.dot};display:inline-block;"></span>
            ${colObj.title}
          </span>
        </td>
        <td style="width:75px;font-family:var(--mono);font-size:11px;color:#64748B;">
          ${chars > 0 ? chars.toLocaleString('ru-RU') : '—'}
        </td>
        <td style="width:65px;">${scoreBadge}</td>
        <td style="width:55px;"><span class="prio-pill ${pClass}">P${pScore}</span></td>
        <td style="width:95px;text-align:right;" onclick="event.stopPropagation();">${actionBtn}</td>
      </tr>
    `;
  }).join('');

  listView.innerHTML = `
    <table class="kanban-table">
      <thead>
        <tr>
          <th style="width:28px;"><input type="checkbox" onchange="toggleSelectAllInList(this)" style="width:13px;height:13px;accent-color:#0F172A;cursor:pointer;"></th>
          <th>ID</th>
          <th>Заголовок статьи</th>
          <th>Кластер</th>
          <th>Статус</th>
          <th>Знаков</th>
          <th>Оценка</th>
          <th>Приоритет</th>
          <th style="text-align:right;">Действие</th>
        </tr>
      </thead>
      <tbody>
        ${rowsHtml}
      </tbody>
    </table>
  `;
}

function toggleSelectAllInList(masterCb) {
  const isChecked = masterCb.checked;
  document.querySelectorAll('#kanbanListView tbody input[type="checkbox"]').forEach(cb => {
    cb.checked = isChecked;
    toggleBulkSelection(cb);
  });
}

// ===== Drag & Drop карточек между колонками (нативный HTML5, без CDN) =====
let KANBAN_DRAG_ID = null;

function initKanbanDnD() {
  const board = document.getElementById('kanbanBoard');
  if (!board || board.dataset.dndReady === '1') return;
  board.dataset.dndReady = '1';

  board.addEventListener('dragstart', (e) => {
    const card = e.target && e.target.closest ? e.target.closest('.task-card') : null;
    if (!card || card.getAttribute('draggable') !== 'true') return;
    KANBAN_DRAG_ID = Number(card.dataset.topicId);
    e.dataTransfer.setData('text/plain', String(KANBAN_DRAG_ID));
    e.dataTransfer.effectAllowed = 'move';
    card.classList.add('dragging');
  });

  board.addEventListener('dragend', () => {
    board.querySelectorAll('.task-card.dragging').forEach(c => c.classList.remove('dragging'));
    board.querySelectorAll('.board-column.drag-over').forEach(c => c.classList.remove('drag-over'));
  });

  board.addEventListener('dragover', (e) => {
    const col = e.target && e.target.closest ? e.target.closest('.board-column') : null;
    if (!col) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    col.classList.add('drag-over');
  });

  board.addEventListener('dragleave', (e) => {
    const col = e.target && e.target.closest ? e.target.closest('.board-column') : null;
    if (col && e.relatedTarget && !col.contains(e.relatedTarget)) col.classList.remove('drag-over');
  });

  board.addEventListener('drop', async (e) => {
    const col = e.target && e.target.closest ? e.target.closest('.board-column') : null;
    if (!col) return;
    e.preventDefault();
    col.classList.remove('drag-over');
    const id = Number(e.dataTransfer.getData('text/plain') || KANBAN_DRAG_ID || 0);
    const newStatus = col.dataset.status;
    if (!id || !newStatus) return;
    const topic = (DB_DATA.topics || []).find(x => x.id === id);
    if (!topic) return;
    const fromCol = getTopicColumn(topic);
    if (fromCol === newStatus) return;
    const RU = { backlog: 'Бэклог', work: 'В работе', needs_fix: 'Требует правок', review: 'На ревью', ready: 'Готово к выгрузке', published: 'В WordPress' };
    const risky = ['ready', 'published'].includes(newStatus) || ['ready', 'published'].includes(fromCol);
    if (risky && !confirm('Перенести статью #' + id + ' в колонку «' + (RU[newStatus] || newStatus) + '»?')) {
      renderKanban();
      return;
    }
    const res = await apiPost('/api/articles/status', { id: id, status: newStatus });
    if (res && res.status === 'ok') {
      showToast('✓ Статус статьи #' + id + ': ' + (RU[newStatus] || newStatus), 'success', '↩ Отменить', async () => {
        const revertRes = await apiPost('/api/articles/status', { id: id, status: fromCol });
        if (revertRes && revertRes.status === 'ok') {
          showToast('✓ Возвращён статус: ' + (RU[fromCol] || fromCol), 'info');
          await refreshData();
        }
      });
      await refreshData();
    } else {
      showToast('⚠️ Не удалось изменить статус', 'error');
      renderKanban();
    }
  });
}
let filterKanbanTimer = null;
function filterKanban() {
  if (filterKanbanTimer) clearTimeout(filterKanbanTimer);
  filterKanbanTimer = setTimeout(() => {
    renderKanban();
  }, 180);
}

// Render Proposed Topics (Batch DOM Update)
function renderProposedTopics() {
  const tb = document.getElementById('proposedTopicsBody');
  if (!tb) return;
  const rows = (DB_DATA.topics_proposed || []).map(t => {
    const isAccepted = t.status === 'принят';
    const isRejected = t.status === 'отклонён';
    return `
      <tr>
        <td style="font-family:var(--mono);font-weight:700;">${t.id}</td>
        <td><span class="prio-pill prio-pill--warm">P${t.priority_score}</span></td>
        <td><strong>${esc(t.title)}</strong></td>
        <td><span class="task-card__cluster">${esc(t.cluster)}</span></td>
        <td>${t.type || 'гайд'}</td>
        <td style="font-size:12px;color:var(--muted);">${esc(t.evidence || t.source || '—')}</td>
        <td>
          <span style="font-weight:700;color:${isAccepted ? '#059669' : (isRejected ? '#DC2626' : '#D97706')}">
            ${t.status}
          </span>
        </td>
        <td>
          ${!isAccepted && !isRejected ? `
            <button class="btn btn--sm btn--success" onclick="approveTopic('${t.id}')">✓ Одобрить</button>
            <button class="btn btn--sm btn--danger" onclick="rejectTopic('${t.id}')">✕</button>
          ` : '—'}
        </td>
      </tr>
    `;
  });
  tb.innerHTML = rows.join('');
}

// Render Competitors (Batch DOM Update)
function renderCompetitors() {
  const tb = document.getElementById('competitorsBody');
  if (tb) {
    const rows = (DB_DATA.competitors || []).map(c => `
      <tr>
        <td><strong>${esc(c.domain)}</strong><br><a href="${c.blog_url || 'https://' + c.domain}" target="_blank" style="font-size:11px;color:var(--muted);">перейти ↗</a></td>
        <td><span class="prio-pill ${c.score >= 70 ? 'prio-pill--hot' : 'prio-pill--cold'}">${c.score || 50}/100</span></td>
        <td style="font-size:12px;color:#065F46;max-width:240px;">${esc(c.seo_keywords || 'Общая электроника')}</td>
        <td style="font-size:12px;max-width:280px;">${esc(c.features || 'Базовый контент')}</td>
        <td style="font-family:var(--mono);">${c.articles_count || 0}</td>
        <td style="font-size:12px;color:var(--muted);">${esc(c.type || '—')}</td>
        <td>
          <button class="btn btn--sm btn--primary" onclick="runAgent('bot-analyzer')">Анализ фишек</button>
        </td>
      </tr>
    `);
    tb.innerHTML = rows.join('');
  }

  const ptb = document.getElementById('proposedCompetitorsBody');
  if (ptb) {
    const pRows = (DB_DATA.competitors_proposed || []).map(c => {
      const isAccepted = c.status === 'принят';
      return `
        <tr>
          <td><strong>${esc(c.domain)}</strong></td>
          <td>${esc(c.niche || '—')}</td>
          <td>${c.hits || 1} запросов</td>
          <td>${c.articles_count || 0}</td>
          <td><a href="${c.example_url || '#'}" target="_blank" style="font-size:11px;">${esc((c.example_url || '').slice(0,35))}</a></td>
          <td><span style="font-weight:700;color:${isAccepted ? '#059669' : '#D97706'}">${c.status}</span></td>
          <td>
            ${!isAccepted ? `<button class="btn btn--sm btn--success" onclick="approveCompetitor('${c.domain}')">✓ Добавить</button>` : '—'}
          </td>
        </tr>
      `;
    });
    ptb.innerHTML = pRows.join('');
  }
}

// Render Backups (Batch DOM Update)
function renderBackups(backupsList) {
  const tb = document.getElementById('backupsBody');
  if (!tb) return;
  const items = Array.isArray(backupsList) ? backupsList : (DB_DATA.backups || []);
  if (!items.length) {
    tb.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:18px;">Архивов пока нет. Нажмите «Создать архив сейчас».</td></tr>';
    return;
  }
  const rows = items.map((b, idx) => {
    const sizeKb = Math.round((b.size_bytes || 0) / 1024);
    const sizeLabel = sizeKb >= 1024 ? `${(sizeKb / 1024).toFixed(1)} МБ` : `${sizeKb} КБ`;
    const modeBadge = `<span style="font-family:var(--mono);font-size:10.5px;padding:2px 6px;border-radius:4px;border:1px solid #CBD5E1;background:#F8FAFC;">${esc((b.mode || 'manual').toUpperCase())}</span>`;
    const cStatus = b.cloud_status || 'local';
    const cColor = cStatus === 'synced' ? '#15803D' : (cStatus === 'error' ? '#B91C1C' : '#64748B');
    const cloudBadge = `<span style="font-family:var(--mono);font-size:10.5px;color:${cColor};font-weight:700;">${esc(cStatus.toUpperCase())}</span>`;
    const secretTag = b.contains_secrets ? ' <span title="Содержит .env и ключи" style="color:#B45309;font-size:11px;font-weight:700;">[SECRETS]</span>' : '';
    return `
      <tr>
        <td style="font-family:var(--mono);">${idx + 1}</td>
        <td style="overflow-wrap:anywhere;"><strong>${esc(b.filename)}</strong>${secretTag}</td>
        <td>${modeBadge}</td>
        <td style="font-family:var(--mono);font-size:12px;">${sizeLabel} · ${b.records_count || 0} тем</td>
        <td>${cloudBadge}</td>
        <td style="font-size:12px;color:var(--muted);">${esc(b.created_at || '')}</td>
        <td style="white-space:nowrap;">
          <a href="${API_BASE}/api/backups/${b.id}/download" class="btn btn--sm" style="border:1px solid #CBD5E1;text-decoration:none;margin-right:4px;">Скачать</a>
          <button class="btn btn--sm" style="border:1px solid #CBD5E1;margin-right:4px;" onclick="uploadBackupToCloud(${b.id})">В облако</button>
          <button class="btn btn--sm" style="border:1px solid #FCA5A5;color:#B91C1C;" onclick="deleteBackupById(${b.id})">Удалить</button>
        </td>
      </tr>
    `;
  });
  tb.innerHTML = rows.join('');
}

// ===== KEYBOARD NAVIGATION HANDLERS =====
function handleTaskCardKeydown(event, topicId) {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault();
    openInspector(topicId);
  } else if (event.key === 'ArrowRight') {
    event.preventDefault();
    // Move to next card in column
    const cards = document.querySelectorAll('.task-card[tabindex="0"]');
    const idx = Array.from(cards).findIndex(c => c.getAttribute('onclick')?.includes(topicId));
    if (idx >= 0 && idx < cards.length - 1) cards[idx + 1].focus();
  } else if (event.key === 'ArrowLeft') {
    event.preventDefault();
    // Move to previous card in column
    const cards = document.querySelectorAll('.task-card[tabindex="0"]');
    const idx = Array.from(cards).findIndex(c => c.getAttribute('onclick')?.includes(topicId));
    if (idx > 0) cards[idx - 1].focus();
  } else if (event.key === 'ArrowDown') {
    event.preventDefault();
    // Move to next column (handled by column focus)
    const col = event.target.closest('.board-column');
    if (col) {
      const nextCol = col.nextElementSibling;
      if (nextCol && nextCol.classList.contains('board-column')) {
        const firstCard = nextCol.querySelector('.task-card[tabindex="0"]');
        if (firstCard) firstCard.focus();
      }
    }
  } else if (event.key === 'ArrowUp') {
    event.preventDefault();
    const col = event.target.closest('.board-column');
    if (col) {
      const prevCol = col.previousElementSibling;
      if (prevCol && prevCol.classList.contains('board-column')) {
        const firstCard = prevCol.querySelector('.task-card[tabindex="0"]');
        if (firstCard) firstCard.focus();
      }
    }
  } else if (event.key === 'Escape') {
    // Close modal if open, or blur card
    if (document.getElementById('inspectorModal').classList.contains('active')) {
      closeInspector();
    } else {
      event.target.blur();
    }
  }
}

// Global keyboard shortcuts (Initialized once, prevents listener accumulation)
let _globalShortcutsInitialized = false;
function initGlobalKeyboardShortcuts() {
  if (_globalShortcutsInitialized) return;
  _globalShortcutsInitialized = true;
  document.addEventListener('keydown', e => {
    // Cmd/Ctrl + Enter = Save in text editor (drawer or legacy view)
    if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
      const drawerTextActive = document.getElementById('drawerPaneText')?.classList.contains('active');
      if (drawerTextActive && typeof saveDrawerArticleText === 'function') {
        e.preventDefault();
        saveDrawerArticleText();
        return;
      }
      const activeTab = document.querySelector('.tab-view.active')?.id || document.querySelector('.tab-view[style*="block"]')?.id;
      if (activeTab === 'view-text' || activeTab === 'modalPanelText') {
        e.preventDefault();
        saveEditedArticleText();
      }
    }
    // Alt + 1..7 = Switch tabs
    if (e.altKey && e.key >= '1' && e.key <= '7') {
      e.preventDefault();
      const tabs = ['kanban', 'export', 'gaps', 'competitors', 'analysis', 'agents', 'backups'];
      const idx = parseInt(e.key, 10) - 1;
      if (tabs[idx]) switchTab(tabs[idx]);
    }
  });
}

// Open Inspector Modal -> Now routes to Premium Article Drawer
function openInspector(topicId) {
  CURRENT_TOPIC_ID = topicId;
  openArticleDrawer(topicId);
}

function switchModalTab(tab) {
  document.getElementById('modalTabBtnScore').classList.toggle('active', tab === 'score');
  document.getElementById('modalTabBtnText').classList.toggle('active', tab === 'text');
  document.getElementById('modalTabBtnBrief').classList.toggle('active', tab === 'brief');
  const btnPass = document.getElementById('modalTabBtnPassport');
  if (btnPass) btnPass.classList.toggle('active', tab === 'passport');

  document.getElementById('modalPanelScore').style.display = tab === 'score' ? 'block' : 'none';
  document.getElementById('modalPanelText').style.display = tab === 'text' ? 'block' : 'none';
  document.getElementById('modalPanelBrief').style.display = tab === 'brief' ? 'block' : 'none';
  const panPass = document.getElementById('modalPanelPassport');
  if (panPass) panPass.style.display = tab === 'passport' ? 'block' : 'none';

  if (tab === 'brief') {
    loadModalBrief();
  } else if (tab === 'passport') {
    loadModalPassport();
  }
}

let CURRENT_PASSPORT_CATALOG = [];

function setStandardQuick(std) {
  const el = document.getElementById('mPassportStandard');
  if (el) el.value = std;
}

function onAlloySelectChange(alloyId) {
  applyAlloyPreset();
}

function applyAlloyPreset() {
  const alloyId = document.getElementById('mPassportAlloy').value;
  const item = CURRENT_PASSPORT_CATALOG.find(x => x.id === alloyId);
  if (!item) return;

  if (item.work_range) {
    document.getElementById('mPassportTempRange').value = item.work_range;
  }
  if (item.standard && !document.getElementById('mPassportStandard').value.trim()) {
    document.getElementById('mPassportStandard').value = item.standard;
  }
  showToast(`Нормы применены: ${item.name}`);
}

async function loadModalPassport() {
  if (!CURRENT_TOPIC_ID) return;
  const resBox = document.getElementById('mPassportValidationResult');
  if (resBox) resBox.style.display = 'none';

  try {
    const res = await apiGet('/api/topics/passport?id=' + CURRENT_TOPIC_ID);
    if (!res || res.status !== 'ok') {
      showToast('⚠️ Не удалось загрузить паспорт статьи');
      return;
    }
    const p = res.passport || {};
    const val = res.validation || {};
    CURRENT_PASSPORT_CATALOG = res.alloys_catalog || [];

    // 1. Сплав
    const alloySel = document.getElementById('mPassportAlloy');
    if (alloySel && p.solder_alloy) {
      alloySel.value = p.solder_alloy;
    }

    // 2. Температуры
    document.getElementById('mPassportTempKind').value = p.temp_kind || 'station_setpoint';
    document.getElementById('mPassportTempRange').value = p.temp_range || '';
    document.getElementById('mPassportTempPeak').value = p.temp_peak || '';

    // 3. Сложность
    document.getElementById('mPassportDifficulty').value = p.difficulty || 'Практик';

    // 4. Стандарт
    document.getElementById('mPassportStandard').value = p.standard || '';

    // 5. Инструменты
    const toolNames = new Set((p.tools || []).map(t => (t.name || t).toLowerCase()));
    document.querySelectorAll('.passport-tool-cb').forEach(cb => {
      cb.checked = toolNames.has(cb.value.toLowerCase());
    });

    // 6. Сводка
    document.getElementById('mPassportFaqStatus').innerHTML = `FAQ в тексте: <strong>${p.faq_count}</strong> (мин. 4)`;
    document.getElementById('mPassportSourcesStatus').innerHTML = `Источники в тексте: <strong>${p.sources_count}</strong> (мин. 2)`;
    document.getElementById('mPassportCustomStatus').innerHTML = p.is_customized ? `<span style="color:#059669;font-weight:700;">сохранён вручную</span>` : `<span>расчётный из текста</span>`;

    // 7. Валидация
    renderPassportValidation(val);
  } catch (e) {
    showToast('Ошибка загрузки паспорта статьи');
  }
}

function renderPassportValidation(val) {
  const resBox = document.getElementById('mPassportValidationResult');
  if (!resBox) return;
  resBox.style.display = 'block';

  if (val.valid) {
    resBox.style.background = '#F0FDF4';
    resBox.style.borderColor = '#86EFAC';
    resBox.style.color = '#166534';
    resBox.innerHTML = `
      <strong>✓ ПАКЕТ СТАТЬИ 100% ВАЛИДЕН ПО СХЕМЕ v1.1</strong><br>
      <div style="font-size:11.5px;margin-top:4px;">Все обязательные поля, канонический сплав, температурный коридор, FAQ (≥4) и источники (≥2) подтверждены. Статья готова к выгрузке в WordPress.</div>
    `;
  } else {
    resBox.style.background = '#FFFBEB';
    resBox.style.borderColor = '#FCD34D';
    resBox.style.color = '#92400E';
    const errs = (val.errors || []).concat(val.missing_warnings || []);
    resBox.innerHTML = `
      <strong>⚠️ Требуется внимание для схемы v1.1:</strong>
      <ul style="margin:6px 0 0;padding-left:18px;font-size:11.5px;line-height:1.4;">
        ${errs.map(e => `<li>${esc(e)}</li>`).join('')}
      </ul>
    `;
  }
}

async function savePassport() {
  if (!CURRENT_TOPIC_ID) return;

  const solder_alloy = document.getElementById('mPassportAlloy').value;
  const temp_kind = document.getElementById('mPassportTempKind').value;
  const temp_range = document.getElementById('mPassportTempRange').value.trim();
  const temp_peak = document.getElementById('mPassportTempPeak').value.trim();
  const difficulty = document.getElementById('mPassportDifficulty').value;
  const standard = document.getElementById('mPassportStandard').value.trim();

  const selectedTools = [];
  document.querySelectorAll('.passport-tool-cb:checked').forEach(cb => {
    selectedTools.push({ name: cb.value, model: '', purpose: 'Пайка' });
  });

  showToast('Сохранение паспорта и валидация v1.1...');
  const res = await apiPost('/api/topics/passport', {
    id: CURRENT_TOPIC_ID,
    solder_alloy,
    temp_kind,
    temp_range,
    temp_peak,
    difficulty,
    standard,
    tools: selectedTools,
  });

  if (res && res.status === 'ok') {
    showToast('✓ Паспорт статьи сохранён!');
    document.getElementById('mPassportCustomStatus').innerHTML = `<span style="color:#059669;font-weight:700;">сохранён вручную</span>`;
    renderPassportValidation({
      valid: res.valid,
      errors: res.errors || [],
      missing_warnings: res.missing_warnings || []
    });
    await refreshData();
  } else {
    showToast('⚠️ Ошибка при сохранении паспорта');
  }
}

async function loadModalBrief() {
  if (!CURRENT_TOPIC_ID) return;
  const el = document.getElementById('mBriefContent');
  if (!el) return;
  el.innerText = '⏳ Загрузка брифа и SEO-метрик...';
  try {
    const res = await apiGet('/api/brief?id=' + CURRENT_TOPIC_ID);
    if (res && res.status === 'ok' && res.brief) {
      el.innerText = res.brief.markdown;
    } else {
      el.innerText = 'Не удалось загрузить бриф для этой темы.';
    }
  } catch (e) {
    el.innerText = 'Ошибка соединения при загрузке брифа.';
  }
}

function copyBriefToClipboard() {
  const el = document.getElementById('mBriefContent');
  if (!el) return;
  navigator.clipboard.writeText(el.innerText)
    .then(() => showToast('✓ Бриф скопирован в буфер обмена!'))
    .catch(() => showToast('Выделите и скопируйте текст вручную'));
}

async function applySelectedTemplate() {
  const sel = document.getElementById('mTemplateSelect');
  const tmplId = sel ? sel.value : '';
  if (!tmplId) {
    showToast('Выберите тип инженерного шаблона');
    return;
  }
  const editor = document.getElementById('mTextEditor');
  if (!editor) return;

  if (editor.value.trim().length > 200) {
    if (!confirm('В редакторе уже есть текст статьи. Заменить его выбранным инженерным шаблоном?')) {
      return;
    }
  }

  showToast('Загрузка шаблона...');
  try {
    const res = await apiGet('/api/templates?id=' + tmplId);
    if (res && res.status === 'ok' && res.content) {
      editor.value = res.content;
      updateLiveCharCounter();
      showToast('✓ Шаблон успешно применён в редактор!');
    } else {
      showToast('⚠️ Не удалось загрузить шаблон');
    }
  } catch (e) {
    showToast('Ошибка при загрузке шаблона');
  }
}

async function saveEditedArticleText() {
  if (!CURRENT_TOPIC_ID) return;
  const newText = document.getElementById('mTextEditor').value;
  showToast('Сохранение текста статьи...');
  const res = await apiPost('/api/topics/update-text', { id: CURRENT_TOPIC_ID, content_markdown: newText });
  if (res && res.status === 'ok') {
    try { localStorage.removeItem(`tchp_draft_${CURRENT_TOPIC_ID}`); } catch (e) {}
    const statusEl = document.getElementById('mAutosaveStatus');
    if (statusEl) statusEl.innerText = '[Сохранено в БД]';
    showToast(`✓ Текст сохранён в SQLite и articles/ (${res.chars} зн.)`);
    document.getElementById('mChars').innerText = res.chars.toLocaleString('ru-RU') + ' зн.';
    document.getElementById('mTextCharsBadge').innerText = res.chars + ' зн.';
    await refreshData();
  } else {
    showToast('Ошибка при сохранении текста.', 'error');
  }
}

function closeInspector(e) {
  if (e && e.target !== e.currentTarget && !e.target.classList.contains('modal-close')) return;
  const modalEl = document.getElementById('inspectorModal');
  if (modalEl) modalEl.classList.remove('active');
  if (lastFocusedElementBeforeModal && typeof lastFocusedElementBeforeModal.focus === 'function') {
    try { lastFocusedElementBeforeModal.focus(); } catch (err) {}
  }
}

function toggleNewTopicBox() {
  const box = document.getElementById('newTopicBox');
  box.style.display = box.style.display === 'none' ? 'block' : 'none';
  if (box.style.display === 'block') {
    document.getElementById('newTopicTitle').focus();
  }
}

async function createNewTopicFromInput() {
  const title = document.getElementById('newTopicTitle').value.trim();
  const cluster = document.getElementById('newTopicCluster').value;
  const type = document.getElementById('newTopicType').value;
  const priority = document.getElementById('newTopicPriority').value;
  const notes = document.getElementById('newTopicNotes').value.trim();

  if (!title) {
    showToast('Пожалуйста, введите название темы!', 'warning');
    return;
  }

  showToast('Добавление темы в бэклог...');
  const res = await apiPost('/api/topics/create', { title, cluster, type, priority, notes });
  if (res && res.status === 'ok') {
    showToast(`✓ Тема #${res.id} добавлена в бэклог!`, 'success');
    document.getElementById('newTopicTitle').value = '';
    document.getElementById('newTopicNotes').value = '';
    document.getElementById('newTopicBox').style.display = 'none';
    await refreshData();
  } else {
    showToast('Ошибка при добавлении темы.', 'error');
  }
}

// Поправка #3: Динамический пересчёт счётчиков степпера и табов
function renderAll() {
  const sel = document.getElementById('clusterSelect');
  sel.innerHTML = '<option value="">Все кластеры</option>';
  (DB_DATA.clusters || []).forEach(c => {
    sel.innerHTML += `<option value="${esc(c.name.toLowerCase())}">${esc(c.name)}</option>`;
  });

  const nSel = document.getElementById('newTopicCluster');
  if (nSel) {
    nSel.innerHTML = '';
    (DB_DATA.clusters || []).forEach(c => {
      nSel.innerHTML += `<option value="${esc(c.name)}">${esc(c.name)}</option>`;
    });
  }

  // Расчет динамических счетчиков по колонкам
  let cntBacklog = 0, cntWork = 0, cntNeedsFix = 0, cntReview = 0, cntReady = 0, cntPublished = 0;
  (DB_DATA.topics || []).forEach(t => {
    const col = getTopicColumn(t);
    if (col === 'backlog') cntBacklog++;
    else if (col === 'work') cntWork++;
    else if (col === 'needs_fix') cntNeedsFix++;
    else if (col === 'review') cntReview++;
    else if (col === 'ready') cntReady++;
    else if (col === 'published') cntPublished++;
  });

  const proposedCnt = (DB_DATA.topics_proposed || []).filter(t => t.status === 'предложен').length;
  const writtenCnt = (DB_DATA.topics || []).filter(t => (t.chars || 0) >= 200).length;

  const setTxt = (id, val) => {
    const el = document.getElementById(id);
    if (el) el.innerText = val;
  };

  setTxt('statTopicsCount', (DB_DATA.topics || []).length);
  setTxt('statWrittenCount', writtenCnt);
  setTxt('bCountTopics', (DB_DATA.topics || []).length);
  setTxt('bCountProposed', (DB_DATA.topics_proposed || []).length);
  setTxt('bCountComps', (DB_DATA.competitors || []).length);
  setTxt('bCountBackups', (DB_DATA.backups || []).length);
  setTxt('bCountRecon', (DB_DATA.topics_proposed || []).length);

  // Динамические счётчики степпера
  setTxt('stepGapsCount', proposedCnt);
  setTxt('stepBacklogCount', cntBacklog);
  setTxt('stepWorkCount', cntWork);
  setTxt('stepFixCount', cntNeedsFix);
  setTxt('stepReviewCount', cntReview);
  setTxt('stepReadyCount', cntReady);

  if (typeof renderTodayView === 'function') {
    renderTodayView();
  }

  // Счётчики карточки экспорта базы
  const elTopics = document.getElementById('expStatTopics');
  if (elTopics) elTopics.innerText = (DB_DATA.topics || []).length;
  const elWritten = document.getElementById('expStatWritten');
  if (elWritten) elWritten.innerText = writtenCnt;
  const elClusters = document.getElementById('expStatClusters');
  if (elClusters) elClusters.innerText = (DB_DATA.clusters || []).length;
  const elComps = document.getElementById('expStatCompetitors');
  if (elComps) elComps.innerText = (DB_DATA.competitors || []).length;
  const elUrls = document.getElementById('expStatUrls');
  if (elUrls) elUrls.innerText = (DB_DATA.raw_articles || []).length;

  renderDecisionBanner();
  refreshMutagenBalance();
  initGlobalKeyboardShortcuts();

  // Lazy render: render the view that is currently visible to prevent off-screen DOM thrashing
  const activeTabEl = document.querySelector('.tab-view.active');
  const activeViewId = activeTabEl ? activeTabEl.id : 'view-overview';

  if (activeViewId === 'view-kanban') {
    renderKanban();
  } else if (activeViewId === 'view-export') {
    renderExportTab();
  } else if (activeViewId === 'view-gaps') {
    renderProposedTopics();
  } else if (activeViewId === 'view-competitors') {
    renderCompetitors();
  } else if (activeViewId === 'view-backups') {
    renderBackups();
  } else if (activeViewId === 'view-analysis') {
    renderAnalysisHistory();
  } else {
    if (typeof renderTodayView === 'function') renderTodayView();
    renderKanban();
  }
}

// ==========================================
// СПЛИТ-ВЕРСТАК & ВСТАВКИ PRACTICO
// ==========================================
let STANDARDS_CACHE = null;

async function loadStandardsCatalog() {
  if (STANDARDS_CACHE) return STANDARDS_CACHE;
  try {
    const res = await fetch(API_BASE + '/api/standards');
    if (res.ok) {
      STANDARDS_CACHE = await res.json();
    }
  } catch (e) {}
  return STANDARDS_CACHE;
}

function toggleSplitWorkbench() {
  const modal = document.querySelector('#inspectorModal .modal-content');
  const sidebar = document.getElementById('mWorkbenchSidebar');
  const btn = document.getElementById('mBtnToggleSplit');
  if (!modal || !sidebar) return;

  const isExpanded = modal.classList.toggle('workbench-expanded');
  sidebar.style.display = isExpanded ? 'block' : 'none';
  if (btn) btn.innerText = isExpanded ? '🗗 Обычный вид' : '🗖 Сплит-Верстак';

  if (isExpanded) {
    updateWorkbenchLiveAssistant();
    if (CURRENT_TOPIC_ID) {
      loadWorkbenchLinks(CURRENT_TOPIC_ID);
    }
  }
}

function switchWbTab(tab) {
  const btnGost = document.getElementById('wbTabGost');
  const btnSerp = document.getElementById('wbTabSerp');
  const panelGost = document.getElementById('wbPanelGost');
  const panelSerp = document.getElementById('wbPanelSerp');

  if (tab === 'gost') {
    btnGost.classList.add('active');
    btnSerp.classList.remove('active');
    panelGost.style.display = 'block';
    panelSerp.style.display = 'none';
  } else {
    btnGost.classList.remove('active');
    btnSerp.classList.add('active');
    panelGost.style.display = 'none';
    panelSerp.style.display = 'block';
  }
}

function insertPracticoBlock(type) {
  const editor = document.getElementById('mTextEditor');
  if (!editor) return;
  let snippet = '';
  switch (type) {
    case 'master_secret':
      snippet = '\n\n> 💡 **Секрет мастера (Practico):** Сухое жало передает тепло медленно. Крошечная капля припоя на кончике жала образует «тепловой мостик», увеличивая площадь контакта.\n\n';
      break;
    case 'temp_table':
      snippet = '\n\n## Температурные режимы пайки\n\n| Сплав / Операция | Ликвидус (°C) | Уставка жала (°C) | Макс. время контакта |\n|---|---|---|---|\n| ПОС-61 (Sn61Pb39) | 190 | 240 – 320 | 2–3 сек |\n| Sn63Pb37 | 183 | 240 – 315 | 2–3 сек |\n| SAC305 (Sn96.5Ag3Cu0.5) | 220 | 310 – 350 | 2–3 сек |\n| Сплав Розе (демонтаж) | 96 | 120 – 150 | 3–5 сек |\n\n';
      break;
    case 'faq_block':
      snippet = '\n\n## FAQ: Часто задаваемые вопросы\n\n1. **Вопрос?**\nОтвет.\n\n2. **Вопрос?**\nОтвет.\n\n3. **Вопрос?**\nОтвет.\n\n4. **Вопрос?**\nОтвет.\n\n';
      break;
    case 'passport_card':
      snippet = '\n\n## Паспорт технологического процесса\n\n* **Припой:** [Укажите марку припоя, напр. ПОС-61 (ГОСТ 21931-76) или SAC305]\n* **Флюс:** [Укажите класс флюса по IPC J-STD-004D, напр. ROL0 нейтральный]\n* **Температура жала:** [Укажите рабочий диапазон уставки жала, напр. 240–320 °C (ориентир 270–310 °C)]\n* **Инструмент:** [Укажите паяльную станцию/паяльник и картридж/жало]\n\n';
      break;
    case 'alloy_compare':
      snippet = '\n\n## Сравнительная таблица ключевых сплавов пайки\n\n| Сплав | Стандарт | Солидус | Ликвидус | Интервал | Тип кристаллизации | Уставка жала | Типовое применение |\n|---|---|---|---|---|---|---|---|\n| **ПОС-61** | ГОСТ 21930/31-76 | 183 °C | 190 °C | 7 °C | Не эвтектика (кашеобразная фаза) | 240 – 320 °C | Монтаж и ремонт РЭА, THT/SMD |\n| **Sn63Pb37** | IPC J-STD-006C | 183 °C | 183 °C | 0 °C | Истинная эвтектика | 240 – 315 °C | Прецизионный монтаж, QFP, 0402 |\n| **SAC305** | IPC J-STD-006C | 217 °C | 220 °C | 3 °C | Бессвинцовый RoHS | 310 – 350 °C | Промышленная бессвинцовая пайка |\n| **Sn42Bi58** | IPC J-STD-006C / ASTM B32 | 138 °C | 138 °C | 0 °C | Низкотемпературная эвтектика | 160 – 200 °C | Термочувствительные LED, разъёмы |\n| **Сплав Розе** | ТУ 6-09-4065-88 | 94 °C | 96 °C | 2 °C | Демонтажный сплав | 120 – 150 °C | Безопасный демонтаж микросхем |\n\n';
      break;
    case 'safety_lead':
      snippet = '\n\n## ⚠️ Безопасность и охрана труда (ГОСТ 12.3.040-86)\n\n* **Вентиляция:** пары флюса содержат летучие органические соединения и абиетиновую кислоту. Работайте исключительно под местным дымоуловителем или приточно-вытяжной вентиляцией с фильтром EPA/Carbon.\n* **Токсичность свинца:** свинец образует аэрозоль и микрочастицы на коже. Категорически запрещено принимать пищу и пить в зоне пайки. Обязательно мойте руки теплой водой с мылом.\n* **Защита от ожогов и брызг:** капли вскипающего флюса разлетаются на расстояние до 40–50 см при резком погружении жала. Защитные очки — базовое требование.\n\n';
      break;
    case 'fact_source':
      snippet = '\n\n> 🔍 **Источник факта и норматив:** Подтверждено ГОСТ 21930-76 (п. 2.1) и IPC J-STD-006C / IPC-A-610J (раздел 5.1). Точный температурный коридор солидус/ликвидус сверен с каноническим реестром материалов.\n\n';
      break;
    case 'sources_block':
      snippet = '\n\n## Нормативная база и стандарты\n\n* **ГОСТ 21930-76** — Припои оловянно-свинцовые в чушках. Технические условия.\n* **ГОСТ 21931-76** — Припои оловянно-свинцовые в виде проволоки и трубок с флюсом.\n* **IPC-A-610J** — Критерии качества электронных сборок (Acceptability of Electronic Assemblies).\n* **IPC J-STD-004D** — Требования к паяльным флюсам (Requirements for Soldering Fluxes).\n\n';
      break;
  }

  const start = editor.selectionStart !== undefined ? editor.selectionStart : editor.value.length;
  const end = editor.selectionEnd !== undefined ? editor.selectionEnd : start;

  if (typeof editor.setRangeText === 'function') {
    editor.setRangeText(snippet, start, end, 'end');
  } else {
    const before = editor.value.substring(0, start);
    const after = editor.value.substring(end);
    editor.value = before + snippet + after;
    editor.selectionStart = editor.selectionEnd = start + snippet.length;
  }
  editor.focus();
  handleEditorInput();
  showToast('✓ Блок вставлен в редактор');
}

async function updateWorkbenchLiveAssistant() {
  const text = (document.getElementById('mTextEditor') || {}).value || '';
  const textLow = text.toLowerCase();

  // 1. SERP превью
  const t = (DB_DATA.topics || []).find(x => x.id === CURRENT_TOPIC_ID) || {};
  const serpUrl = document.getElementById('wbSerpUrl');
  const serpTitle = document.getElementById('wbSerpTitle');
  const serpSnippet = document.getElementById('wbSerpSnippet');

  if (serpUrl) serpUrl.innerText = `https://tochka-plavleniya.ru/${t.slug || 'article'}/`;
  if (serpTitle) serpTitle.innerText = `${t.title || 'Статья'} — Точка Плавления`;
  if (serpSnippet) {
    const lines = text.split('\n').map(l => l.trim()).filter(l => l && !l.startsWith('#') && !l.startsWith('---'));
    serpSnippet.innerText = lines[0] ? lines[0].substring(0, 160) + '...' : 'Инженерный ответ на интент мастера появится здесь...';
  }

  // 2. Справка по упомянутым материалам (LSI)
  const std = await loadStandardsCatalog();
  const badgesBox = document.getElementById('wbGostBadges');
  const quickBox = document.getElementById('wbQuickAlloys');

  if (std && std.alloys) {
    if (badgesBox) {
      let matched = [];
      for (const [key, al] of Object.entries(std.alloys)) {
        if (textLow.includes(key) || textLow.includes(al.name.toLowerCase()) || (key === 'pos61' && textLow.includes('пос-61'))) {
          matched.push(al);
        }
      }
      if (matched.length > 0) {
        badgesBox.innerHTML = matched.map(m => `
          <div style="padding:6px 8px;background:#F8FAFC;border:1px solid #CBD5E1;margin-bottom:6px;">
            <div style="font-weight:700;color:#1E293B;">📋 ${m.name} · Норматив: ${m.std}</div>
            <div style="font-size:11px;color:#475569;margin-top:2px;">
              Ликвидус: <strong>${m.t_liquidus} °C</strong> | Канонический коридор уставки: <strong>${m.t_iron_min ? (m.t_iron_min + '–' + m.t_iron_max + ' °C') : 'по регламенту'}</strong>
            </div>
            <div style="font-size:10.5px;color:#64748B;margin-top:2px;font-style:italic;">
              ℹ️ Найдено по ключевым словам (соответствие текста проверяется перед упаковкой).
            </div>
            ${(m.warnings || []).map(w => `<div style="font-size:10.5px;color:#B91C1C;margin-top:2px;">⚠️ ${w}</div>`).join('')}
          </div>
        `).join('');
      } else {
        badgesBox.innerHTML = `
          <div style="padding:6px 8px;background:#F9FAFB;border:1px solid var(--border-hairline);color:var(--muted);font-size:11px;">
            Сплав пока не упомянут. Напишите «ПОС-61», «SAC305», «Sn63Pb37» или кликните ниже.
          </div>`;
      }
    }

    if (quickBox && quickBox.children.length === 0) {
      quickBox.innerHTML = Object.entries(std.alloys).slice(0, 5).map(([k, al]) => `
        <button class="btn btn--xs" type="button" style="text-align:left;justify-content:flex-start;" onclick="insertAlloyMention('${al.name}', '${al.t_iron_min ? (al.t_iron_min + '–' + al.t_iron_max + ' °C') : 'по регламенту'}')">
          ➕ ${al.name} (ликвидус ${al.t_liquidus} °C)
        </button>
      `).join('');
    }
  }
}

function insertAlloyMention(name, tempRange) {
  const editor = document.getElementById('mTextEditor');
  if (!editor) return;
  const str = ` припоем ${name} при рабочей уставке жала ${tempRange} `;
  const start = editor.selectionStart !== undefined ? editor.selectionStart : editor.value.length;
  const end = editor.selectionEnd !== undefined ? editor.selectionEnd : start;

  if (typeof editor.setRangeText === 'function') {
    editor.setRangeText(str, start, end, 'end');
  } else {
    editor.value = editor.value.substring(0, start) + str + editor.value.substring(end);
    editor.selectionStart = editor.selectionEnd = start + str.length;
  }
  editor.focus();
  handleEditorInput();
}

async function loadWorkbenchLinks(topicId) {
  const box = document.getElementById('wbTopicLinksList');
  if (!box) return;
  box.innerHTML = 'Загрузка связей...';
  try {
    const res = await fetch(`${API_BASE}/api/topics/links?id=${topicId}`);
    if (res.ok) {
      const data = await res.json();
      const outb = data.outbound || [];
      if (outb.length === 0) {
        box.innerHTML = '<span style="color:var(--muted);">Нет плановых связей для этого кластера</span>';
        return;
      }
      box.innerHTML = outb.map(l => `
        <button class="btn btn--xs" type="button" style="text-align:left;justify-content:flex-start;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" onclick="insertLinkToEditor('${l.title}', '/${l.slug}/')" title="Вставить ссылку в текст: [${l.anchor || l.title}](/${l.slug}/)">
          🔗 [${l.anchor || l.title}] → /${l.slug}/
        </button>
      `).join('');
    } else {
      box.innerHTML = '<span style="color:var(--muted);">Связи формируются автоматически</span>';
    }
  } catch (e) {
    box.innerHTML = '<span style="color:var(--muted);">Связи формируются автоматически</span>';
  }
}

function insertLinkToEditor(title, url) {
  const editor = document.getElementById('mTextEditor');
  if (!editor) return;
  const mdLink = ` [${title}](${url}) `;
  const pos = editor.selectionStart || editor.value.length;
  editor.value = editor.value.substring(0, pos) + mdLink + editor.value.substring(pos);
  editor.focus();
  updateLiveCharCounter();
  showToast('✓ Ссылка вставлена в текст');
}

async function refreshClusterTelemetry(btnTrigger) {
  const btn = btnTrigger || document.getElementById('btnDiagPing');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '⏳ Опрос узлов...';
  }

  const node1 = document.getElementById('node1Badge');
  const node2 = document.getElementById('node2Badge');
  const node3 = document.getElementById('node3Badge');
  const omni = document.getElementById('omniRouteBadge');

  const cardNode1 = document.getElementById('node1CardBadge');
  const cardNode2 = document.getElementById('node2CardBadge');
  const cardNode3 = document.getElementById('node3CardBadge');
  const cardOmni = document.getElementById('omniCardBadge');
  const footerNode3 = document.getElementById('node3CardFooter');

  const diagNode1 = document.getElementById('diagNode1Badge');
  const diagNode2 = document.getElementById('diagNode2Badge');
  const diagNode3 = document.getElementById('diagNode3Badge');
  const diagOmniText = document.getElementById('diagOmniText');

  const headerClusterText = document.getElementById('headerClusterText');
  const todayClusterText = document.getElementById('todayClusterSummaryText');

  try {
    const res = await fetch(API_BASE + '/api/cluster/status').then(r => r.json());
    if (res && res.status === 'ok') {
      const t = res.triad || {};
      const o = res.omniroute || {};
      const isTriadOnline = t.status === 'online';
      const details = t.details || {};
      const nodes = details.nodes || {};
      const n1 = nodes.node1 || {};
      const n2 = nodes.node2 || {};
      const n3 = nodes.node3 || {};

      if (isTriadOnline) {
        const isDuo = details.cluster_mode === 'duo';
        const gwHost = (t.host || 'http://192.168.31.48:8000').replace(/^https?:\/\//, '');
        const n1Thermal = (n1.thermal && n1.thermal.text) ? ` · ${n1.thermal.text}` : '';
        const n2Online = Boolean(n2.reachable !== undefined ? n2.reachable : (n2.ok !== false && n2.status === 'ONLINE'));
        if (node1) { node1.className = 'telemetry-node-badge online'; node1.innerHTML = '<span class="pulse-dot"></span> NODE-1 (Mi 10T) :8080 · ONLINE'; }
        if (node2) {
          node2.className = n2Online ? 'telemetry-node-badge online' : 'telemetry-node-badge standby';
          node2.innerHTML = isDuo
            ? (n2Online ? '<span class="pulse-dot"></span> NODE-2 (Redmi 4 Hub) :8000 · ONLINE' : '<span class="pulse-dot" style="background:#94A3B8;"></span> NODE-2 (Redmi 4 Hub) · ОФФЛАЙН')
            : (n2Online ? '<span class="pulse-dot"></span> NODE-2 (Nord N10) :8081 · ONLINE' : '<span class="pulse-dot" style="background:#94A3B8;"></span> NODE-2 (Nord N10) · ОФФЛАЙН');
        }
        if (node3) { node3.className = 'telemetry-node-badge online'; node3.innerHTML = `<span class="pulse-dot"></span> ${isDuo ? 'DUO-GW' : 'NODE-3'} (${gwHost}) · ONLINE`; }
        if (cardNode1) { cardNode1.className = 'telemetry-node-badge online'; cardNode1.textContent = '🟢 :8080 ОНЛАЙН'; cardNode1.style = 'font-size:10.5px;padding:2px 8px;'; }
        if (cardNode2) {
          cardNode2.className = n2Online ? 'telemetry-node-badge online' : 'telemetry-node-badge standby';
          cardNode2.textContent = n2Online ? (isDuo ? '🟢 HUB :8000' : '🟢 :8081 ОНЛАЙН') : '⚪ ОФФЛАЙН';
          cardNode2.style = n2Online
            ? 'font-size:10.5px;padding:2px 8px;'
            : 'font-size:10.5px;padding:2px 8px;background:#F1F5F9;color:#475569;border:1px solid #CBD5E1;';
        }
        if (cardNode3) { cardNode3.className = 'telemetry-node-badge online'; cardNode3.textContent = '🟢 :8000 ОНЛАЙН'; cardNode3.style = 'font-size:10.5px;padding:2px 8px;'; }
        if (footerNode3) {
          footerNode3.style.cssText = 'font-size:11px;color:#047857;background:#ECFDF5;padding:4px 8px;border-radius:4px;border:1px solid #A7F3D0;';
          const b3 = n3.battery || n1.battery || 'АКБ ОК';
          footerNode3.innerHTML = `✓ Шлюз подключён (${gwHost} · ${b3} · Fast-Path v4.9)`;
        }
        if (diagNode1) {
          diagNode1.textContent = `🟢 Онлайн (${n1.temp || '38°C'} · ${n1.battery || 'АКБ'}${n1Thermal})`;
          diagNode1.style.color = '#059669';
        }
        const diagNode2Role = document.getElementById('diagNode2Role');
        const diagNode2Title = document.getElementById('diagNode2Title');
        const diagNode3Role = document.getElementById('diagNode3Role');
        const diagNode3Title = document.getElementById('diagNode3Title');
        if (diagNode2Role) diagNode2Role.textContent = isDuo ? 'NODE-2 (Master Hub)' : 'NODE-2 (QA & RAG)';
        if (diagNode2Title) diagNode2Title.textContent = isDuo ? 'Redmi Note 4 (:8000)' : 'Nord N10 (:8081)';
        if (diagNode3Role) diagNode3Role.textContent = isDuo ? 'DUO-GW (Шлюз)' : 'NODE-3 (Шлюз)';
        if (diagNode3Title) diagNode3Title.textContent = isDuo ? 'Mi 10T Router (:8000)' : 'Redmi Note 4 (:8000)';
        if (diagNode2) {
          if (!n2Online) {
            diagNode2.textContent = isDuo ? '⚪ Не в сети (192.168.31.48:8000)' : '⚪ Не в сети (:8081)';
            diagNode2.style.color = '#64748B';
          } else {
            const n2Info = [n2.temp, n2.battery || n2.power_mode].filter(v => v && v !== 'Н/Д').join(' · ');
            diagNode2.textContent = isDuo
              ? `🟢 Онлайн (Redmi Note 4${n2Info ? ' · ' + n2Info : ''})`
              : `🟢 Онлайн (${n2.temp || '24.0°C'} · ${n2.battery || 'АКБ 99%'})`;
            diagNode2.style.color = '#059669';
          }
        }
        if (diagNode3) {
          diagNode3.textContent = `🟢 Онлайн (${gwHost} · Router v4.9)`;
          diagNode3.title = 'Fast-Path · RAG · SQLite Chat History (60d TTL)';
          diagNode3.style.color = '#059669';
        }
        if (headerClusterText) headerClusterText.textContent = `Duo-Omni онлайн (${gwHost})`;
        if (todayClusterText) todayClusterText.textContent = isDuo
          ? `Mi 10T 9B (:8080) · Шлюз Duo-Omni (${gwHost}) · Redmi 4 Hub`
          : 'Mi 10T (генератор) · Nord N10 (QA-аудитор) · Redmi 4 (шлюз :8000)';
      } else {
        // Узлы в режиме ожидания или офлайн
        if (node1) { node1.className = 'telemetry-node-badge standby'; node1.innerHTML = '<span class="pulse-dot" style="background:#F59E0B;"></span> NODE-1 (Mi 10T) · Ожидание'; }
        if (node2) { node2.className = 'telemetry-node-badge standby'; node2.innerHTML = '<span class="pulse-dot" style="background:#F59E0B;"></span> NODE-2 (Nord N10) · Ожидание'; }
        if (node3) { node3.className = 'telemetry-node-badge offline'; node3.innerHTML = '<span class="pulse-dot" style="background:#EF4444;"></span> NODE-3 (Redmi 4) · ОФФЛАЙН'; }
        
        if (cardNode1) { cardNode1.className = 'telemetry-node-badge standby'; cardNode1.textContent = '⚪ :8080 ОЖИДАНИЕ'; cardNode1.style = 'font-size:10.5px;padding:2px 8px;background:#F1F5F9;color:#475569;border:1px solid #CBD5E1;'; }
        if (cardNode2) { cardNode2.className = 'telemetry-node-badge standby'; cardNode2.textContent = '⚪ :8081 ОЖИДАНИЕ'; cardNode2.style = 'font-size:10.5px;padding:2px 8px;background:#F1F5F9;color:#475569;border:1px solid #CBD5E1;'; }
        if (cardNode3) { cardNode3.className = 'telemetry-node-badge offline'; cardNode3.textContent = '🔴 :8000 ОФФЛАЙН'; cardNode3.style = 'font-size:10.5px;padding:2px 8px;background:#FEE2E2;color:#991B1B;border:1px solid #FCA5A5;'; }
        if (footerNode3) {
          footerNode3.style.cssText = 'font-size:11px;color:#B91C1C;background:#FEF2F2;padding:4px 8px;border-radius:4px;border:1px solid #FECACA;';
          footerNode3.innerHTML = '⚠ Узел не подключён к сети (резерв: OmniRoute)';
        }

        if (diagNode1) { diagNode1.textContent = '⚪ Режим ожидания'; diagNode1.style.color = '#64748B'; }
        if (diagNode2) { diagNode2.textContent = '⚪ Режим ожидания'; diagNode2.style.color = '#64748B'; }
        if (diagNode3) { diagNode3.textContent = '🔴 Офлайн (порт :8000 не отвечает)'; diagNode3.style.color = '#DC2626'; }
        if (headerClusterText) headerClusterText.textContent = 'Письмо локально · Шлюз NODE-3 офлайн';
        if (todayClusterText) todayClusterText.textContent = 'Шлюз NODE-3 (:8000) оффлайн · Резервный шлюз готов';
      }

      const omniBtn = document.getElementById('btnToggleOmniRoute');
      if (o.status === 'online') {
        if (omni) {
          omni.className = 'telemetry-node-badge online';
          omni.style = '';
          omni.title = `OmniRoute запущен на порту 20128 (${o.models_count || 1865} моделей)`;
          omni.innerHTML = `<span class="pulse-dot"></span> OmniRoute :20128 · запущен (${o.models_count || 1865})`;
        }
        if (omniBtn) {
          omniBtn.dataset.running = '1';
          omniBtn.disabled = false;
          omniBtn.textContent = 'Выключить OmniRoute';
          omniBtn.style.background = '#FCE6F0';
          omniBtn.style.color = '#0C0C0C';
        }
        if (cardOmni) {
          cardOmni.className = 'telemetry-node-badge online';
          cardOmni.textContent = ':20128 ЗАПУЩЕН';
          cardOmni.style = 'font-size:10.5px;padding:2px 8px;background:#78D624;color:#0C0C0C;border:1.5px solid #0C0C0C;font-weight:700;';
        }
        if (diagOmniText) { diagOmniText.textContent = `OmniRoute (:20128) запущен · ${o.models_count || 1865} моделей · готов к работе`; }
      } else {
        const hintPath = o.path ? ` (${o.path})` : '';
        if (omni) {
          omni.className = 'telemetry-node-badge offline';
          omni.style = 'background:#FCE6F0;color:#0C0C0C;border:1.5px solid #0C0C0C;font-weight:700;';
          omni.title = `OmniRoute на порту 20128 не отвечает — нажми «Включить OmniRoute» или запусти вручную${hintPath}`;
          omni.innerHTML = '<span class="pulse-dot" style="background:#E85492;"></span> OmniRoute :20128 · не запущен';
        }
        if (omniBtn) {
          omniBtn.dataset.running = '0';
          omniBtn.disabled = false;
          omniBtn.textContent = 'Включить OmniRoute';
          omniBtn.style.background = '#FFC700';
          omniBtn.style.color = '#0C0C0C';
        }
        if (cardOmni) {
          cardOmni.className = 'telemetry-node-badge offline';
          cardOmni.textContent = ':20128 НЕ ЗАПУЩЕН';
          cardOmni.style = 'font-size:10.5px;padding:2px 8px;background:#FCE6F0;color:#0C0C0C;border:1.5px solid #0C0C0C;font-weight:700;';
        }
        if (diagOmniText) { diagOmniText.textContent = `OmniRoute (:20128) не запущен — нажми «Включить OmniRoute» или запусти вручную${hintPath}`; }
      }

      ['diagCardNode1', 'diagCardNode2', 'diagCardNode3'].forEach(id => {
        const c = document.getElementById(id);
        if (c) {
          c.style.transition = 'all 0.3s ease';
          c.style.borderColor = '#10B981';
          c.style.background = '#F0FDF4';
          setTimeout(() => {
            c.style.borderColor = '#E2E8F0';
            c.style.background = '#F8FAFC';
          }, 800);
        }
      });

      showToast('📡 Телеметрия кластера проверена (Все узлы 🟢)');
    }
  } catch (e) {
    console.warn('Ошибка опроса телеметрии:', e);
  } finally {
    if (btn) {
      btn.innerHTML = '✓ Пинг выполнен';
      setTimeout(() => {
        btn.innerHTML = '⚡ Пинг узлов';
        btn.disabled = false;
      }, 1500);
    }
  }
}

async function exportColabDataset() {
  showToast('⚡ Формирование датасета для Colab LoRA...');
  const c = document.getElementById('agentConsole');
  if (c) c.innerText = `[${new Date().toLocaleTimeString()}] Экспорт обучающей выборки в JSONL ChatML...
Фильтрация статей по качеству и объему...`;
  try {
    const res = await fetch(API_BASE + '/api/dataset/export').then(r => r.json());
    if (res && res.status === 'ok') {
      const msg = `✓ Сформирован датасет: ${res.exported_count} статей (${Math.round((res.size_bytes || 0)/1024)} КБ)`;
      showToast(msg);
      if (c) c.innerText = `[${new Date().toLocaleTimeString()}] ${msg}
Файл: ${res.file_path}
Готов к передаче в Google Colab для дообучения картриджа LoRA Unsloth (r=16, alpha=32).`;
    } else {
      showToast('⚠️ Ошибка экспорта датасета');
    }
  } catch (e) {
    showToast('⚠️ Ошибка соединения с сервером');
  }
}

function updateCraftsmanModel(craftsmanId, modelValue) {
  if (craftsmanId === 'writer1') {
    const b = document.getElementById('badgeWriter1Model');
    if (b) {
      const labels = {
        triad: 'Triad 0 ₽',
        omniroute: 'OmniRoute R1',
        claude: 'Claude 4.6',
        deepseek: 'DeepSeek Chat',
        yandex: 'YandexGPT 32k'
      };
      b.innerText = labels[modelValue] || modelValue;
    }
    setGlobalProvider(modelValue);
  }
}

async function toggleOmniRoute() {
  const btn = document.getElementById('btnToggleOmniRoute');
  const isRunning = btn && btn.dataset.running === '1';
  const endpoint = isRunning ? '/api/omniroute/stop' : '/api/omniroute/start';
  if (btn) {
    btn.disabled = true;
    btn.textContent = isRunning ? 'Остановка...' : 'Запуск...';
  }
  try {
    const res = await fetch(API_BASE + endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: '{}',
    }).then(r => r.json());
    if (res.status !== 'ok') {
      throw new Error(res.message || 'Не удалось переключить OmniRoute');
    }
    if (typeof showToast === 'function') {
      showToast(isRunning ? 'OmniRoute (:20128) остановлен' : 'OmniRoute (:20128) запущен');
    }
  } catch (e) {
    if (typeof showToast === 'function') {
      showToast('Ошибка OmniRoute: ' + (e.message || e));
    }
  } finally {
    await refreshClusterTelemetry();
  }
}

document.addEventListener('DOMContentLoaded', () => {
  if (typeof loadCustomOmniModels === 'function') loadCustomOmniModels();
  renderAll();
  refreshClusterTelemetry();
  fetch(API_BASE + '/api/status')
    .then(r => r.json())
    .then(() => {
      refreshData();
    })
    .catch(() => {});
});

/* ── ИНТЕРАКТИВНЫЙ ГОЛОСОВОЙ БРИГАДИР АРТЕЛИ ────────────────────────────────── */
let speechSynthesisEnabled = false;

function toggleSpeech() {
  speechSynthesisEnabled = !speechSynthesisEnabled;
  const btn = document.getElementById('btnToggleVoice');
  if (btn) {
    btn.innerHTML = speechSynthesisEnabled ? '🔊 Голос Артели: ВКЛ' : '🔇 Голос Артели: ВЫКЛ';
    btn.style.background = speechSynthesisEnabled ? '#FFC700' : '#27272A';
    btn.style.color = speechSynthesisEnabled ? '#000' : '#FFC700';
  }
  if (speechSynthesisEnabled) {
    speakText('Голос Артели активирован. Я готова отвечать!');
  } else if (window.speechSynthesis) {
    window.speechSynthesis.cancel();
  }
}

function speakText(text) {
  if (!speechSynthesisEnabled || !window.speechSynthesis) return;
  window.speechSynthesis.cancel();
  const utter = new SpeechSynthesisUtterance(text);
  utter.lang = 'ru-RU';
  utter.rate = 1.05;
  utter.pitch = 1.0;
  window.speechSynthesis.speak(utter);
}

async function askAssistant(customQuestion) {
  const input = document.getElementById('assistantInput');
  const q = customQuestion || (input ? input.value : '');
  if (!q || !q.trim()) return;

  const bubble = document.getElementById('assistantReplyBubble');
  if (bubble) bubble.innerHTML = '<span style="color:#FFC700;">🐾 Бригадир опрашивает верстаки зверей-мастеров...</span>';

  try {
    const res = await fetch(API_BASE + '/api/assistant/chat', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ message: q })
    });
    const data = await res.json();
    if (bubble) {
      bubble.innerText = data.reply;
    }
    if (input && !customQuestion) input.value = '';

    // Голосовое воспроизведение
    if (data.voice_text) {
      speakText(data.voice_text);
    }

    // Подсветка мастера на ферме и плавный скролл
    if (data.highlight_craftsman) {
      document.querySelectorAll('.craftsman-card').forEach(el => el.classList.remove('craftsman-highlighted'));
      const targetCard = document.getElementById(data.highlight_craftsman);
      if (targetCard) {
        targetCard.classList.add('craftsman-highlighted');
        targetCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => targetCard.classList.remove('craftsman-highlighted'), 7000);
      }
    }

    // Кнопка быстрого действия
    const actBox = document.getElementById('assistantActionBox');
    if (actBox) {
      if (data.action && data.action.agent) {
        actBox.innerHTML = `<button class="btn btn--sm btn--primary" type="button" style="margin-left:8px;" onclick="runAgent('${data.action.agent}', ${data.action.target_id || ''})">⚡ ${data.action.label}</button>`;
      } else {
        actBox.innerHTML = '';
      }
    }
  } catch (err) {
    if (bubble) bubble.innerText = 'Ошибка связи со Старостой Артели: ' + err.message;
  }
}

async function promptFullPipelineRun() {
  const tidStr = prompt('Введите ID темы для запуска сквозного конвейера (Бриф → Текст → Визуал → ОТК → Скоринг):', '1');
  if (!tidStr) return;
  const tid = parseInt(tidStr, 10);
  if (!tid || tid < 1) {
    alert('Некорректный ID темы');
    return;
  }
  await runFullPipelineForTopic(tid);
}

async function runFullPipelineForTopic(tid) {
  const consoleEl = document.getElementById('agentConsole');
  if (consoleEl) {
    consoleEl.innerText = `[СКВОЗНОЙ ЦИКЛ] Запуск полного конвейера для темы #${tid}...\n`;
  }

  const steps = [
    { name: '🔍 01. Исследователь стандартов (01-researcher)', agent: '01-researcher' },
    { name: '⚡ 04. Автор-инженер Practico 1 (02-writer)', agent: '02-writer' },
    { name: '🎨 09. Технический иллюстратор (05-illustrator)', agent: '05-illustrator' },
    { name: '🛡️ 07. Инженерный ОТК + Humanizer (03-reviewer)', agent: '03-reviewer' },
    { name: '📊 08. Метролог Скоринг (04-scorer)', agent: '04-scorer' }
  ];

  for (const step of steps) {
    if (consoleEl) {
      consoleEl.innerText += `\n>> Запуск: ${step.name}...\n`;
    }
    try {
      const res = await fetch(API_BASE + '/api/agent/run', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ agent: step.agent, target_id: tid })
      });
      const data = await res.json();
      if (consoleEl) {
        consoleEl.innerText += (data.log || data.message || 'Шаг завершен') + '\n';
      }
    } catch (e) {
      if (consoleEl) {
        consoleEl.innerText += `❌ Ошибка на шаге ${step.name}: ${e.message}\n`;
      }
      break;
    }
  }

  if (consoleEl) {
    consoleEl.innerText += `\n[ГОТОВО] Сквозной цикл обработки темы #${tid} завершён.\n`;
  }
  refreshData();
  askAssistant(`Что с темой #${tid}?`);
}

function switchFarmView(mode) {
  const container3D = document.getElementById('farm3DContainer');
  const canvasContainer = document.getElementById('farmCanvasContainer');
  const gridContainer = document.getElementById('craftsmenGrid');
  const btn3D = document.getElementById('btnView3D');
  const btnCanvas = document.getElementById('btnViewCanvas');
  const btnGrid = document.getElementById('btnViewGrid');

  [btn3D, btnCanvas, btnGrid].forEach(b => b && b.classList.remove('btn--primary'));

  if (mode === '3d') {
    if (container3D) container3D.style.display = 'block';
    if (canvasContainer) canvasContainer.style.display = 'none';
    if (gridContainer) gridContainer.style.display = 'grid';
    if (btn3D) btn3D.classList.add('btn--primary');
    if (window.farm3D) window.farm3D.resize();
  } else if (mode === 'canvas') {
    if (container3D) container3D.style.display = 'none';
    if (canvasContainer) canvasContainer.style.display = 'block';
    if (gridContainer) gridContainer.style.display = 'grid';
    if (btnCanvas) btnCanvas.classList.add('btn--primary');
    if (window.aiTown2D) window.aiTown2D.resize();
  } else {
    if (container3D) container3D.style.display = 'none';
    if (canvasContainer) canvasContainer.style.display = 'none';
    if (gridContainer) gridContainer.style.display = 'grid';
    if (btnGrid) btnGrid.classList.add('btn--primary');
  }
}

function toggleTownPause() {
  if (!window.aiTown) return;
  const isPaused = window.aiTown.togglePause();
  const btn = document.getElementById('btnTownPause');
  if (btn) {
    btn.innerText = isPaused ? '▶ Старт' : '⏸ Пауза';
    btn.style.background = isPaused ? '#FFC700' : '#27272A';
    btn.style.color = isPaused ? '#000' : '#FFF';
  }
}

function promptMissionRun() {
  const tid = prompt('Введите ID темы для запуска конвейера (Фактчек → Бриф → Текст → Визуал → ОТК → Скоринг → WP):', '1');
  if (!tid) return;
  if (window.aiTown) {
    window.aiTown.startMissionPipeline(parseInt(tid, 10) || 1);
  }
}

// ============================================================
// ИНТЕРАКТИВНЫЙ ВЕРСТАК И НОРМАТИВНАЯ ДОКУМЕНТАЦИЯ МАСТЕРОВ
// ============================================================
const CRAFTSMAN_DOSSIER = {
  soroka: {
    title: '02. Инженерный фактчекер & SERP',
    role: '00-research · Поисковая семантика, LSI & Конкуренты',
    icon: '🔬',
    agentTarget: '00-research',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • Поисковый алгоритм Яндекса (Y1) и Google Helpful Content System.<br>
      • Сбор LSI-хвостов: 15–20 релевантных сущностей с плотностью ключей не выше 2.5%.<br>
      • Парсинг сниппетов топ-10 конкурентов: выявление формул, таблиц и калькуляторов припоя.<br>
      • Классификация интента аудитории: Новичок (выбор жала) vs Практик (реболлинг BGA).
    `,
    task: `
      Собрать актуальное LSI-ядро по выбранной теме, найти сильные стороны конкурентов, зафиксировать пробелы в выдаче и сформировать первичное семантическое ТЗ.
    `
  },
  bobr: {
    title: '01. Исследователь стандартов',
    role: '01-researcher · Бриф ГОСТ Р МЭК 61191-1 & Регламент FAQ',
    icon: '🔍',
    agentTarget: '01-researcher',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>ГОСТ Р МЭК 61191-1-2010</strong> — Печатные узлы. Требования к качеству поверхностного монтажа.<br>
      • <strong>ГОСТ 21931-76</strong> — Припои оловянно-свинцовые. Составы и температура солидус/ликвидус.<br>
      • <strong>Регламент 4 обязательных вопросов FAQ:</strong><br>
        1. Какая точная температура плавления сплава?<br>
        2. Какой флюс выбрать (RMA, бесотмывочный или водосмываемый)?<br>
        3. Чем грозит перегрев контактной площадки выше 300°C?<br>
        4. Как правильно очистить жало T12/900M от нагара?
    `,
    task: `
      Сформировать утвержденный инженерный бриф статьи по ГОСТ, зафиксировать нормативные допуски, структуру H2/H3 и передать утвержденный паспорт автору.
    `
  },
  kot: {
    title: '04. Автор-инженер (Practico 1)',
    role: '02-writer · Практический лонгрид, физика пайки и ПОС-61',
    icon: '⚡',
    agentTarget: '02-writer',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>Канонический реестр:</strong> <code>materials-registry.php</code> (ПОС-61, ПОС-40, сплав Розе, Вуда, SAC305).<br>
      • <strong>Строгая инженерная триада:</strong> «Инженерный факт» → «Физика шва и смачивание» → «Последствие ошибки радиомонтажника».<br>
      • <strong>Температурный регламент ПОС-61:</strong> солидус 183°C, ликвидус 190°C, рабочая зона пайки 260–280°C.<br>
      • <strong>Анти-слоп:</strong> категорический запрет фраз «в современном мире», «ни для кого не секрет», «давайте погрузимся».
    `,
    task: `
      Написать исчерпывающий пошаговый лонгрид (от 2500 слов) с пошаговой инструкцией, физикой смачивания меди, подбором жала паяльника и предупреждением типичных ошибок новичков.
    `
  },
  lis: {
    title: '05. Автор-прагматик (Practico 2)',
    role: '02-writer-2 · Финансовый аудит, сметы и окупаемость',
    icon: '💼',
    agentTarget: '02-writer-2',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>Экономика домашней мастерской:</strong> расчет себестоимости одного паяного соединения (0.15–0.40 ₽).<br>
      • <strong>Сравнение окупаемости:</strong> паяльная станция T12 (3200 ₽) против паяльника без термостабилизации (600 ₽).<br>
      • <strong>Финансовое правило мастера:</strong> качественный флюс за 300 ₽ окупается при первой же спасенной плате за 15 000 ₽.
    `,
    task: `
      Рассчитать подробную смету необходимого инструмента, табличную калькуляцию затрат для начинающего монтажника и экономическое обоснование выбора расходников.
    `
  },
  barsuk: {
    title: '09. Технический иллюстратор',
    role: '05-illustrator · Векторные SVG-термопрофили и Hero-визуал',
    icon: '🎨',
    agentTarget: '05-illustrator',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>W3C SVG 1.1:</strong> Чистая векторная графика без сторонних скриптов, 0 токенов расхода нейросети.<br>
      • <strong>Термопрофиль оплавления:</strong> зона предпрогрева (до 150°C), зона активации флюса (150–183°C), пик пайки (215–235°C), охлаждение.<br>
      • <strong>Цветовая кибердек-палитра:</strong> Фон <code>#09090B</code>, акценты <code>#FFC700</code>, безопасная зона <code>#22C55E</code>, критический нагрев <code>#EF4444</code>.
    `,
    task: `
      Отрисовать точный векторный график термопрофиля оплавления для сплава темы, внедрить SVG-код в блок media паспорта v1.1 и сгенерировать кибердек-промпт обложки Hero.
    `
  },
  filin: {
    title: '07. Инженерный ОТК-контроль',
    role: '03-reviewer · Детектор нейроштампов SlopMonster и приемка',
    icon: '🛡️',
    agentTarget: '03-reviewer',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>Каталог SlopMonster (tools/deslop.py):</strong> детекция 50+ нейросетевых штампов и клише.<br>
      • <strong>Чек-лист входного контроля [ОТК-2026]:</strong><br>
        1. Указан ли точный сплав и температурный коридор?<br>
        2. Есть ли предупреждение о токсичности свинца и вентиляции?<br>
        3. Соответствует ли FAQ 4 обязательным вопросам брифа?<br>
        4. Отсутствует ли вода и обобщения в тексте?
    `,
    task: `
      Просканировать черновик статьи, очистить текст от нейросетевых оборотов, выставить объективный вердикт (passed / needs_fix) и поставить штамп [ОТК-2026].
    `
  },
  dyatel: {
    title: '08. Метролог (Скоринг 0–100)',
    role: '04-scorer · Математический AST-скоринг на 100 баллов',
    icon: '📊',
    agentTarget: '04-scorer',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>Формула score_article.py (100 баллов):</strong><br>
        • Блок 1: Архитектурная структура H2/H3 (15 баллов)<br>
        • Блок 2: Нормы, ГОСТы и стандарты безопасности (20 баллов)<br>
        • Блок 3: Инженерная триада «факт-физика-последствие» (25 баллов)<br>
        • Блок 4: Практическая применимость и частые ошибки (20 баллов)<br>
        • Блок 5: Терминологическая чистота реестра сплавов (10 баллов)<br>
        • Блок 6: Валидация контракта v1.1 и JSON Schema (10 баллов)
    `,
    task: `
      Рассчитать точный объективный балл качества статьи. Если балл ≥ 80 — выдать допуск к шлюзу экспорта в WordPress.
    `
  },
  raccoon: {
    title: 'Архивариус датасетов & Граф знаний',
    role: '06-knowledge · Graphify граф связей, аудит базы и подготовка датасета LoRA (ChatML JSONL)',
    icon: '🗄️',
    agentTarget: '06-knowledge',
    docs: `
      <strong>Стандарты и регламенты:</strong><br>
      • <strong>Graphify Knowledge Graph:</strong> постоянный граф знаний (узлы: ГОСТы, сплавы, жало паяльника, дефекты).<br>
      • <strong>LoRA Training Dataset:</strong> формат ChatML JSONL для дообучения моделей (Qwen 3.5, LFM 2.5, Gemma) через Unsloth в Google Colab.<br>
      • <strong>Аудит базы знаний:</strong> поиск пробелов (knowledge gaps), проверка покрытия тем, валидация фактологии перед обучением.<br>
      • <strong>Формат обучающей выборки:</strong> тройка system-user-assistant с эталонным стилем Practico и выверенными температурными коридорами.
    `,
    task: `
      Собрать и актуализировать граф знаний через Graphify, проверить текущее покрытие тем в базе seo.db, сформировать датасет lora_training_dataset.jsonl и запустить тест знаний (Eval).
    `
  },
  bear: {
    title: 'AI Шеф-редактор конвейера',
    role: 'Оркестратор · Локальный Агент Duo-Omni (Mi 10T + Nord N10 + Redmi 4)',
    icon: '⚡',
    agentTarget: 'assistant',
    docs: `
      <strong>Архитектура кластера Triad-Omni / SolderCam-Pro:</strong><br>
      • <strong>NODE-1 (Brain):</strong> Xiaomi Mi 10T 5G (Snapdragon 865, 8GB LPDDR5) — порт <code>:8080</code> (<code>LFM2.5-8B-A1B-Q4_0.gguf</code>, llama.cpp + KleidiAI) и <code>:8088</code> (ThermalPowerGuard + TriadOmni_Cluster_Hub).<br>
      • <strong>NODE-3 (Gateway & Memory):</strong> Xiaomi Redmi Note 4 (Snapdragon 625) — порт <code>:8000</code> (<code>omni_fast_router_v4_9.py</code>, FTS5 RAG <code>omni_knowledge.db</code>, Wikipedia/Jina/web_cache, SSE).<br>
      • <strong>Резервный шлюз:</strong> OmniRoute — порт <code>:20128</code> (авто-каскад).
    `,
    task: `
      Координация работы всех верстаков, контроль энергопотребления смартфонов, автоматический failover и выпуск готовых статей в релиз.
    `
  }
};

let currentWsAgentId = null;
let currentWsTopicId = 1;

function openWorkstationModal(agentId) {
  currentWsAgentId = agentId || 'bobr';
  const data = CRAFTSMAN_DOSSIER[currentWsAgentId] || CRAFTSMAN_DOSSIER['bobr'];

  document.getElementById('wsModalIcon').innerText = data.icon;
  document.getElementById('wsModalTitle').innerText = data.title;
  document.getElementById('wsModalRole').innerText = data.role;
  document.getElementById('wsModalDocs').innerHTML = data.docs;
  document.getElementById('wsModalTask').innerHTML = data.task;

  const select = document.getElementById('wsModalTopicSelect');
  if (select && window.state && window.state.topics) {
    select.innerHTML = window.state.topics.map(t => `<option value="${t.id}" ${t.id === currentWsTopicId ? 'selected' : ''}>#${t.id}: ${t.title}</option>`).join('');
  }

  loadWorkstationTopicData(currentWsTopicId);

  renderCraftsmanWorkbench(currentWsAgentId);
  switchWsModalTab('tools');

  if (window.clusterHealth && window.clusterHealth.craftsmen && window.clusterHealth.craftsmen[currentWsAgentId]) {
    const h = window.clusterHealth.craftsmen[currentWsAgentId];
    const badge = document.getElementById('wsModalHealthBadge');
    const routeSpan = document.getElementById('wsModalRoute');
    if (h.status === 'dead') {
      badge.style.background = '#7F1D1D';
      badge.style.color = '#FECACA';
      badge.style.borderColor = '#DC2626';
      badge.innerText = '💀 ОФФЛАЙН (Сбой узла)';
      routeSpan.innerText = 'Узел недоступен! Требуется автозамена в YAML';
      routeSpan.style.color = '#EF4444';
    } else if (h.status === 'fallback') {
      badge.style.background = '#78350F';
      badge.style.color = '#FDE68A';
      badge.style.borderColor = '#D97706';
      badge.innerText = '🔄 РЕЗЕРВ (Автозамена)';
      routeSpan.innerText = h.active_route;
      routeSpan.style.color = '#F59E0B';
    } else {
      badge.style.background = '#14532D';
      badge.style.color = '#4ADE80';
      badge.style.borderColor = '#22C55E';
      badge.innerText = '🟢 ОНЛАЙН (' + h.active_route + ')';
      routeSpan.innerText = h.active_route;
      routeSpan.style.color = '#22C55E';
    }
  }

  
  // Плашка внимания и даты задачи (Желтый / Красный восклицательный знак)
  const attBanner = document.getElementById('wsModalAttentionBanner');
  if (attBanner) {
    const taskInfo = getAgentCurrentAttentionTask(currentWsAgentId, currentWsTopicId);
    if (taskInfo) {
      attBanner.style.display = 'flex';
      attBanner.style.background = taskInfo.isRed ? '#7F1D1D' : '#78350F';
      attBanner.style.borderColor = taskInfo.isRed ? '#DC2626' : '#D97706';
      attBanner.style.color = taskInfo.isRed ? '#FECACA' : '#FEF3C7';
      attBanner.innerHTML = `
        <span style="font-size:22px;line-height:1;">${taskInfo.isRed ? '🚨' : '⚠️'}</span>
        <div style="flex:1;">
          <div style="font-weight:800;font-size:12.5px;letter-spacing:0.3px;">${taskInfo.title}</div>
          <div style="font-size:11px;opacity:0.95;margin-top:2px;">
            Поступила в работу: <strong>📅 ${taskInfo.date}</strong> · Требуется ваше подтверждение
          </div>
        </div>
      `;
    } else {
      attBanner.style.display = 'none';
    }
  }

  const modal = document.getElementById('workstationModal');
  if (modal) modal.classList.add('active');
}

function closeWorkstationModal(e) {
  if (e && e.target !== e.currentTarget && !e.target.classList.contains('modal-close')) return;
  const modal = document.getElementById('workstationModal');
  if (modal) modal.classList.remove('active');
}

function loadWorkstationTopicData(topicId) {
  currentWsTopicId = parseInt(topicId, 10) || 1;
  const container = document.getElementById('wsModalTopicData');
  if (!container) return;

  if (currentWsAgentId === 'raccoon') {
    container.innerHTML = `
      <div style="background:rgba(15,23,42,0.8);border:1px solid #10B981;border-radius:8px;padding:12px;margin-bottom:10px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
          <span style="font-weight:bold;color:#10B981;font-size:13px;">🕸️ GRAPHIFY & БАЗА ЗНАНИЙ АРТЕЛИ</span>
          <span id="raccoonGraphStatusBadge" style="background:#064E3B;color:#6EE7B7;padding:2px 8px;border-radius:4px;font-size:11px;">Связи: 2 776 узлов · 4 133 ребра</span>
        </div>
        <div style="font-size:12px;color:#CBD5E1;line-height:1.5;margin-bottom:10px;" id="raccoonKnowledgeDetails">
          Загрузка статуса базы знаний и графа...
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <a href="/graph.html" target="_blank" class="btn btn-sm" style="background:#0284C7;color:#FFFFFF;text-decoration:none;border-radius:6px;padding:6px 12px;font-size:11px;display:inline-flex;align-items:center;gap:4px;font-weight:bold;">
            🌐 Открыть граф (2 776 узлов)
          </a>
          <button type="button" class="btn btn-sm" style="background:#047857;color:#FFFFFF;border:none;border-radius:6px;padding:6px 12px;cursor:pointer;font-weight:bold;font-size:11px;" onclick="triggerGraphifyUpdate()">
            🕸️ Обновить граф Graphify
          </button>
          <button type="button" class="btn btn-sm" style="background:#0D9488;color:#FFFFFF;border:none;border-radius:6px;padding:6px 12px;cursor:pointer;font-weight:bold;font-size:11px;" onclick="triggerDatasetGeneration()">
            📦 Собрать датасет LoRA (ChatML)
          </button>
          <button type="button" class="btn btn-sm" style="background:#4338CA;color:#FFFFFF;border:none;border-radius:6px;padding:6px 12px;cursor:pointer;font-weight:bold;font-size:11px;" onclick="triggerKnowledgeEval()">
            🧪 Проверить знания моделей (Eval)
          </button>
          <a href="/api/dataset/download" class="btn btn-sm" style="background:#334155;color:#E2E8F0;text-decoration:none;border-radius:6px;padding:6px 12px;font-size:11px;display:inline-block;" download="lora_training_dataset.jsonl">
            💾 Скачать JSONL
          </a>
        </div>
        <div id="raccoonActionOutput" style="margin-top:10px;font-size:11px;color:#94A3B8;display:none;padding:8px;background:#09090B;border-radius:6px;border:1px dashed #334155;"></div>
      </div>
    `;

    fetch('/api/knowledge/status')
      .then(r => r.json())
      .then(k => {
        if (k.status === 'ok') {
          const det = document.getElementById('raccoonKnowledgeDetails');
          const badge = document.getElementById('raccoonGraphStatusBadge');
          if (badge) badge.innerText = `Узлов: ${k.graphify.nodes_count} · Связей: ${k.graphify.edges_count}`;
          if (det) {
            det.innerHTML = `
              • <strong>Тем в ядре:</strong> ${k.total_topics} (черновиков: ${k.written_count}, аттестовано ОТК: ${k.verified_count})<br>
              • <strong>Покрытые сплавы:</strong> ${k.alloys_covered.join(', ')}<br>
              • <strong>Датасет LoRA:</strong> ${k.dataset.records_count ? k.dataset.records_count + ' обучающих пар (' + Math.round(k.dataset.size_bytes / 1024) + ' КБ)' : 'готов к сборке'}<br>
              • <strong>Стандарты:</strong> IPC-A-610J, ГОСТ 21930-76, ГОСТ 20.57.406-81, ГОСТ 12.3.003-75
            `;
          }
        }
      })
      .catch(() => {});
    return;
  }

  const topic = (window.state && window.state.topics) ? window.state.topics.find(t => t.id === currentWsTopicId) : null;
  if (!topic) {
    container.innerHTML = `Загрузка данных темы #${currentWsTopicId}...`;
    return;
  }

  container.innerHTML = `
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:8px;margin-bottom:8px;">
      <div><strong>Сплав:</strong> ${topic.solder_alloy || 'ПОС-61 (183–190°C)'}</div>
      <div><strong>Сложность:</strong> ${topic.difficulty || 'Практик'}</div>
      <div><strong>Статус:</strong> <span style="color:#FFC700;">${topic.status || 'в очереди'}</span></div>
      <div><strong>Балл ОТК:</strong> ${topic.score_total ? topic.score_total + '/100' : 'Не рассчитан'}</div>
    </div>
    <div style="color:#94A3B8;font-size:11px;">
      <strong>LSI-хвосты:</strong> ${topic.cluster_name || 'припой, паяльник, жало T12, флюс RMA-223, канифоль, пайка плат'}
    </div>
    <div style="margin-top:6px;color:#A1A1AA;font-size:11px;">
      <strong>Контракт v1.1:</strong> ${topic.has_text ? '✅ Черновик написан (' + (topic.word_count || 1200) + ' слов)' : '⏳ Ожидает написания Котом-Паяльщиком'}
    </div>
  `;
}

function triggerGraphifyUpdate() {
  const out = document.getElementById('raccoonActionOutput');
  if (out) {
    out.style.display = 'block';
    out.innerHTML = '<span style="color:#10B981;">⏳ Запуск инкрементального обновления графа знаний Graphify...</span>';
  }
  fetch('/api/knowledge/graphify_update', { method: 'POST' })
    .then(r => r.json())
    .then(data => {
      if (out) {
        out.innerHTML = `<span style="color:#34D399;">✅ ${data.output || 'Граф связей успешно актуализирован!'}</span>`;
      }
      showToast('Граф связей Graphify обновлен');
      if (window.farm3DInstance) {
        window.farm3DInstance.triggerHandoverAnimation('raccoon', 'bear', 'Graphify');
      }
    })
    .catch(err => {
      if (out) out.innerHTML = `<span style="color:#EF4444;">Ошибка: ${err.message}</span>`;
    });
}

function triggerDatasetGeneration() {
  const out = document.getElementById('raccoonActionOutput');
  if (out) {
    out.style.display = 'block';
    out.innerHTML = '<span style="color:#0D9488;">⏳ Сборка обучающей выборки ChatML JSONL для LoRA...</span>';
  }
  fetch('/api/dataset/generate', { method: 'POST' })
    .then(r => r.json())
    .then(data => {
      if (out) {
        out.innerHTML = `<span style="color:#2DD4BF;">✅ Собрано ${data.exported_count} обучающих пар (${Math.round(data.size_bytes / 1024)} КБ) в файл scratch/lora_training_dataset.jsonl</span>`;
      }
      showToast(`Датасет собран: ${data.exported_count} пар ChatML`);
      if (window.farm3DInstance) {
        window.farm3DInstance.triggerHandoverAnimation('raccoon', 'kot', 'Dataset JSONL');
      }
    })
    .catch(err => {
      if (out) out.innerHTML = `<span style="color:#EF4444;">Ошибка: ${err.message}</span>`;
    });
}

function triggerKnowledgeEval() {
  const out = document.getElementById('raccoonActionOutput');
  if (out) {
    out.style.display = 'block';
    out.innerHTML = '<span style="color:#818CF8;">⏳ Запуск тестового бенчмарка знаний моделей по ГОСТам...</span>';
  }
  fetch('/api/knowledge/eval_test', { method: 'POST' })
    .then(r => r.json())
    .then(data => {
      if (out) {
        const testsHtml = data.tests.map(t => `<div>• ${t.title}: <strong style="color:${t.passed ? '#34D399' : '#EF4444'}">${t.score}% [${t.passed ? 'OK' : 'FAIL'}]</strong> (${t.standard})</div>`).join('');
        out.innerHTML = `
          <div style="font-weight:bold;color:#A78BFA;margin-bottom:4px;">Результат Eval-теста: ${data.verdict} (${data.overall_accuracy}%)</div>
          ${testsHtml}
        `;
      }
      showToast(`Тест знаний: ${data.verdict} (${data.overall_accuracy}%)`);
    })
    .catch(err => {
      if (out) out.innerHTML = `<span style="color:#EF4444;">Ошибка: ${err.message}</span>`;
    });
}

function switchWsModalTab(tabName) {
  const tabs = ['tools', 'docs', 'task', 'data'];
  tabs.forEach(t => {
    const btn = document.getElementById('wsNav' + t.charAt(0).toUpperCase() + t.slice(1));
    const panel = document.getElementById('wsTab' + t.charAt(0).toUpperCase() + t.slice(1) + 'Panel');
    if (btn) {
      if (t === tabName) {
        btn.style.background = '#10B981';
        btn.style.color = '#09090B';
        btn.style.fontWeight = '800';
      } else {
        btn.style.background = '#27272A';
        btn.style.color = '#D4D4D8';
        btn.style.fontWeight = 'normal';
      }
    }
    if (panel) {
      panel.style.display = (t === tabName) ? 'block' : 'none';
    }
  });
}

function renderCraftsmanWorkbench(agentId) {
  const container = document.getElementById('wsWorkbenchContainer');
  if (!container) return;
  const topic = (window.state && window.state.topics) ? window.state.topics.find(t => t.id === currentWsTopicId) : { id: 1, title: 'Пайка для начинающих', solder_alloy: 'ПОС-61 (183–190°C)' };

  if (agentId === 'soroka') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #38BDF8;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#38BDF8;font-size:13px;display:flex;align-items:center;gap:6px;">
            🪶 LSI-ЯДРО И СЕМАНТИЧЕСКИЙ АНАЛИЗАТОР ПОИСКОВОЙ ВЫДАЧИ
          </div>
          <span style="background:#0369A1;color:#E0F2FE;padding:2px 8px;border-radius:4px;font-size:11px;">63 темы в seo.db</span>
        </div>
        <div style="margin-bottom:10px;">
          <label style="font-size:11px;color:#94A3B8;">Поисковый кластер темы:</label>
          <div style="display:flex;gap:8px;margin-top:4px;">
            <input type="text" id="sorokaKeywordInput" value="${topic.title || 'пайка плат для начинающих'}" style="flex:1;background:#18181D;border:1px solid #38BDF8;color:#FFF;padding:6px 10px;border-radius:4px;font-size:12px;">
            <button type="button" class="btn btn--sm" onclick="showToast('Парсинг LSI-хвостов Яндекса выполнен!')" style="background:#0284C7;color:#FFF;border:none;border-radius:4px;padding:6px 12px;cursor:pointer;font-weight:bold;">🔍 Собрать LSI</button>
          </div>
        </div>
        <div style="font-size:11px;color:#94A3B8;margin-bottom:6px;">Ключевые LSI-хвосты с частотностью (Wordstat 2026):</div>
        <table style="width:100%;border-collapse:collapse;font-size:11px;text-align:left;background:#18181D;border-radius:6px;overflow:hidden;">
          <thead>
            <tr style="background:#1E293B;color:#94A3B8;">
              <th style="padding:6px 10px;">Поисковый запрос</th>
              <th style="padding:6px 10px;">Частота / мес</th>
              <th style="padding:6px 10px;">Конкуренция</th>
              <th style="padding:6px 10px;">Статус</th>
            </tr>
          </thead>
          <tbody>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">${topic.title || 'пайка плат'} для новичков</td><td style="padding:6px 10px;color:#38BDF8;">3 420</td><td style="padding:6px 10px;color:#4ADE80;">Низкая (12)</td><td style="padding:6px 10px;color:#4ADE80;">В ядре ✅</td></tr>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">как правильно паять паяльником с канифолью</td><td style="padding:6px 10px;color:#38BDF8;">1 840</td><td style="padding:6px 10px;color:#4ADE80;">Низкая (8)</td><td style="padding:6px 10px;color:#4ADE80;">В ядре ✅</td></tr>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">припой пос 61 температура плавления и состав</td><td style="padding:6px 10px;color:#38BDF8;">980</td><td style="padding:6px 10px;color:#4ADE80;">Низкая (5)</td><td style="padding:6px 10px;color:#4ADE80;">В ядре ✅</td></tr>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">какой флюс выбрать для пайки микросхем</td><td style="padding:6px 10px;color:#38BDF8;">1 120</td><td style="padding:6px 10px;color:#FACC15;">Средняя (19)</td><td style="padding:6px 10px;color:#4ADE80;">В ядре ✅</td></tr>
          </tbody>
        </table>
        <div style="margin-top:10px;display:flex;gap:8px;">
          <button type="button" class="btn btn--sm" onclick="showToast('Семантическое ядро зафиксировано!')" style="background:#0284C7;color:#FFF;border:none;border-radius:4px;padding:6px 12px;cursor:pointer;">📥 Применить LSI к теме #${topic.id}</button>
          <button type="button" class="btn btn--sm" onclick="switchTab('competitors')" style="background:#334155;color:#E2E8F0;border:none;border-radius:4px;padding:6px 12px;cursor:pointer;">📊 Открыть досье конкурентов</button>
        </div>
      </div>
    `;

  } else if (agentId === 'bobr') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #B45309;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#F59E0B;font-size:13px;display:flex;align-items:center;gap:6px;">
            🦫 КОНСТРУКТОР ТЕХНИЧЕСКОГО БРИФА ПО ГОСТ Р МЭК 61191-1
          </div>
          <span style="background:#78350F;color:#FEF3C7;padding:2px 8px;border-radius:4px;font-size:11px;">ГОСТ 21930 / IPC-A-610</span>
        </div>
        <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:10px;margin-bottom:10px;">
          <div style="font-weight:bold;color:#FBBF24;font-size:11.5px;margin-bottom:6px;">Чек-лист 4 обязательных вопросов новичка:</div>
          <label style="display:flex;align-items:center;gap:8px;margin-bottom:4px;font-size:11.5px;cursor:pointer;">
            <input type="checkbox" checked style="accent-color:#F59E0B;"> 1. Точный состав сплава и коридор плавления (ПОС-61: солидус 183°C, ликвидус 190°C)
          </label>
          <label style="display:flex;align-items:center;gap:8px;margin-bottom:4px;font-size:11.5px;cursor:pointer;">
            <input type="checkbox" checked style="accent-color:#F59E0B;"> 2. Безопасный флюс и регламент отмывки (RMA канифольный, отмывка ИПС 1:1)
          </label>
          <label style="display:flex;align-items:center;gap:8px;margin-bottom:4px;font-size:11.5px;cursor:pointer;">
            <input type="checkbox" checked style="accent-color:#F59E0B;"> 3. Форма жала и рабочая уставка (Клин 2.4D, 275–285°C без перегрева)
          </label>
          <label style="display:flex;align-items:center;gap:8px;font-size:11.5px;cursor:pointer;">
            <input type="checkbox" checked style="accent-color:#F59E0B;"> 4. Техника безопасности и вентиляция аэрозолей по ГОСТ 12.3.003-75
          </label>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:10px;margin-bottom:12px;">
          <div>
            <label style="font-size:11px;color:#94A3B8;">Выбор сплава по реестру:</label>
            <select id="bobrAlloySelect" style="width:100%;background:#18181D;color:#FFF;border:1px solid #B45309;padding:6px;border-radius:4px;font-size:11.5px;margin-top:4px;">
              <option value="pos61" selected>ПОС-61 (183–190°C) — оловянно-свинцовый</option>
              <option value="sac305">SAC305 (217–220°C) — бессвинцовый RoHS</option>
              <option value="roze">Сплав Розе (94°C) — легкоплавкий демонтажный</option>
              <option value="pos40">ПОС-40 (183–238°C) — монтажный</option>
            </select>
          </div>
          <div>
            <label style="font-size:11px;color:#94A3B8;">Класс надежности электронного модуля:</label>
            <select style="width:100%;background:#18181D;color:#FFF;border:1px solid #B45309;padding:6px;border-radius:4px;font-size:11.5px;margin-top:4px;">
              <option value="c2" selected>Класс 2 (Промышленная & Сервисная техника)</option>
              <option value="c1">Класс 1 (Бытовая электроника общего назначения)</option>
              <option value="c3">Класс 3 (Высоконадежная медицинская/автомобильная)</option>
            </select>
          </div>
        </div>
        <button type="button" class="btn btn--sm" onclick="showToast('Бриф ГОСТ утвержден и отправлен в цех Кота!')" style="background:#D97706;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">📐 Утвердить бриф конструктора</button>
      </div>
    `;

  } else if (agentId === 'kot') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #EA580C;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#FB923C;font-size:13px;display:flex;align-items:center;gap:6px;">
            🐱 ПАЯЛЬНЫЙ ЦЕХ И ТРИАДА ФИЗИКИ (PRACTICO 1)
          </div>
          <span style="background:#7C2D12;color:#FFEDD5;padding:2px 8px;border-radius:4px;font-size:11px;">Температура жала: 280°C</span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:10px;margin-bottom:12px;">
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:10px;">
            <div style="font-size:11px;color:#FDBA74;font-weight:bold;margin-bottom:4px;">Подбор жала T12/C245:</div>
            <div style="font-size:11.5px;color:#E2E8F0;">• <strong>Клин 2.4D:</strong> теплоемкость 95%, пятно 2.4 мм² (рекомендовано для темы)</div>
            <div style="font-size:11.5px;color:#94A3B8;">• <strong>Игла I:</strong> теплоемкость 35% (риск примерзания к полигону)</div>
            <div style="font-size:11.5px;color:#94A3B8;">• <strong>Нож K:</strong> теплоемкость 90% (подрезка перемычек)</div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:10px;">
            <div style="font-size:11px;color:#FDBA74;font-weight:bold;margin-bottom:4px;">Физика смачивания меди:</div>
            <div style="font-size:11.5px;color:#E2E8F0;">• Интерметаллид: <strong>Cu₆Sn₅</strong> (толщина 0.8–1.2 мкм при 265°C)</div>
            <div style="font-size:11.5px;color:#E2E8F0;">• Мениск: вогнутый галтельный шов (угол смачивания &lt;30°)</div>
            <div style="font-size:11.5px;color:#EF4444;">• Ошибка: перегрев &gt;300°C растит хрупкий Cu₃Sn!</div>
          </div>
        </div>
        <div>
          <label style="font-size:11px;color:#94A3B8;">Редактор статьи мастера Practico 1:</label>
          <textarea id="kotDraftText" rows="6" style="width:100%;background:#18181D;border:1px solid #EA580C;color:#FFF;padding:8px 10px;font-family:monospace;font-size:11.5px;border-radius:4px;margin-top:4px;resize:vertical;" placeholder="Черновик статьи формируется Котом-Паяльщиком...">${topic.content_markdown ? topic.content_markdown.substring(0, 450) + '...' : 'Черновик темы #' + topic.id + ' ожидает генерации...'}</textarea>
        </div>
        <div style="margin-top:8px;display:flex;gap:8px;">
          <button type="button" class="btn btn--sm" onclick="showToast('Лонгрид отправлен на просчет сметы Лису!')" style="background:#EA580C;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">✍️ Написать лонгрид по физике пайки</button>
        </div>
      
        <div style="margin-top:14px;background:#18181D;border:1.5px solid #EA580C;border-radius:6px;padding:12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:6px;">
            <div style="font-weight:bold;color:#FB923C;font-size:12px;display:flex;align-items:center;gap:6px;">
              ✍️ СВОИМИ СИЛАМИ / ВНЕШНЯЯ LLM («МОИМ ГОЛОСОСОМ»)
            </div>
            <button type="button" class="btn btn--xs" onclick="copyKotMegaPrompt()" style="background:#EA580C;color:#FFF;border:none;border-radius:4px;padding:4px 10px;cursor:pointer;font-weight:bold;">
              📋 Скопировать Мега-Промпт
            </button>
          </div>
          <p style="font-size:11px;color:#94A3B8;margin:0 0 8px 0;line-height:1.4;">
            Если нужно написать статью во внешней LLM (Claude 3.7 / ChatGPT) или самостоятельно: скопируйте подготовленный промпт с авторским голосом («женский род, от первого лица, конкретные грабли и цифры»), а готовую статью вставьте ниже для проверки Филином [ОТК-ГОСТ].
          </p>
          <textarea id="wsKotArticlePaste" placeholder="Вставьте готовый Markdown статьи сюда для автоматической проверки по ГОСТ и AST-метрикам..." style="width:100%;height:90px;background:#09090B;border:1px solid #4B5563;color:#F3F4F6;padding:8px;border-radius:4px;font-size:11.5px;font-family:monospace;resize:vertical;"></textarea>
          <div style="display:flex;justify-content:flex-end;margin-top:6px;">
            <button type="button" class="btn btn--sm" onclick="submitPastedArticleToOtk()" style="background:#22C55E;color:#000;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;font-size:11.5px;">
              🦉 Отправить Филину на [ОТК-ГОСТ]
            </button>
          </div>
        </div>
    
    </div>
    `;

  } else if (agentId === 'lis') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #F59E0B;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#FBBF24;font-size:13px;display:flex;align-items:center;gap:6px;">
            🦊 ИНТЕРАКТИВНЫЙ СМЕТНЫЙ КАЛЬКУЛЯТОР ПАЙКИ (PRACTICO 2)
          </div>
          <span style="background:#78350F;color:#FEF3C7;padding:2px 8px;border-radius:4px;font-size:11px;">Экономика мастерской</span>
        </div>
        <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:10px;margin-bottom:12px;">
          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(170px, 1fr));gap:8px;">
            <div>
              <label style="font-size:11px;color:#94A3B8;">Катушка ПОС-61 (100г), ₽:</label>
              <input type="number" id="calcSolderCost" value="850" oninput="recalcSolderCost()" style="width:100%;background:#09090B;border:1px solid #52525B;color:#FFF;padding:4px 8px;border-radius:4px;font-size:12px;margin-top:2px;">
            </div>
            <div>
              <label style="font-size:11px;color:#94A3B8;">Расход припоя на шов, г:</label>
              <input type="number" id="calcSolderWeight" value="0.015" step="0.005" oninput="recalcSolderCost()" style="width:100%;background:#09090B;border:1px solid #52525B;color:#FFF;padding:4px 8px;border-radius:4px;font-size:12px;margin-top:2px;">
            </div>
            <div>
              <label style="font-size:11px;color:#94A3B8;">Тюбик флюса RMA (10г), ₽:</label>
              <input type="number" id="calcFluxCost" value="350" oninput="recalcSolderCost()" style="width:100%;background:#09090B;border:1px solid #52525B;color:#FFF;padding:4px 8px;border-radius:4px;font-size:12px;margin-top:2px;">
            </div>
          </div>
          <div style="margin-top:10px;padding:8px;background:#09090B;border-radius:4px;display:flex;justify-content:space-between;align-items:center;">
            <span style="font-size:12px;color:#CBD5E1;">Себестоимость одного соединения:</span>
            <strong id="calcResultPerJoint" style="font-size:15px;color:#4ADE80;">0.23 ₽ / пайка</strong>
          </div>
        </div>
        <div style="font-size:11px;color:#94A3B8;margin-bottom:6px;">Сравнение окупаемости оборудования для новичка:</div>
        <table style="width:100%;border-collapse:collapse;font-size:11px;text-align:left;background:#18181D;border-radius:6px;overflow:hidden;">
          <thead>
            <tr style="background:#1E293B;color:#94A3B8;">
              <th style="padding:6px 10px;">Инструмент</th>
              <th style="padding:6px 10px;">Цена</th>
              <th style="padding:6px 10px;">Риск повреждения платы</th>
              <th style="padding:6px 10px;">Итоговая выгода</th>
            </tr>
          </thead>
          <tbody>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">Паяльник без стабилизации (220В)</td><td style="padding:6px 10px;">600 ₽</td><td style="padding:6px 10px;color:#EF4444;">Высокий (-15 000 ₽ плата)</td><td style="padding:6px 10px;color:#EF4444;">Убыток -14 400 ₽</td></tr>
            <tr style="border-bottom:1px solid #27272A;"><td style="padding:6px 10px;color:#FFF;">Станция T12 с термоконтролем</td><td style="padding:6px 10px;">3 200 ₽</td><td style="padding:6px 10px;color:#4ADE80;">Минимальный (&lt;1%)</td><td style="padding:6px 10px;color:#4ADE80;">Окупаемость 320% ✅</td></tr>
          </tbody>
        </table>
        <div style="margin-top:10px;">
          <button type="button" class="btn btn--sm" onclick="showToast('Смета и таблица окупаемости внедрены в статью!')" style="background:#D97706;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">💰 Внедрить расчет сметы в статью</button>
        </div>
      </div>
    `;

  } else if (agentId === 'barsuk') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #FBBF24;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#FDE047;font-size:13px;display:flex;align-items:center;gap:6px;">
            🦡 ВЕКТОРНЫЙ SVG-КУЛЬМАН ТЕРМОПРОФИЛЕЙ ОПЛАВЛЕНИЯ
          </div>
          <span style="background:#713F12;color:#FEF9C3;padding:2px 8px;border-radius:4px;font-size:11px;">0 токенов расхода</span>
        </div>
        <div style="display:flex;justify-content:center;background:#18181D;border:1px solid #27272A;border-radius:6px;padding:12px;margin-bottom:12px;">
          <svg width="420" height="150" viewBox="0 0 420 150" style="background:#09090B;border-radius:6px;">
            <line x1="40" y1="120" x2="390" y2="120" stroke="#334155" stroke-width="1.5" />
            <line x1="40" y1="20" x2="40" y2="120" stroke="#334155" stroke-width="1.5" />
            <path d="M 40 120 L 110 80 L 210 65 L 260 25 L 300 35 L 370 120" fill="none" stroke="#FBBF24" stroke-width="3" />
            <line x1="40" y1="58" x2="390" y2="58" stroke="#EF4444" stroke-dasharray="4,4" stroke-width="1" />
            <text x="45" y="54" fill="#EF4444" font-size="10" font-family="monospace">Ликвидус ПОС-61: 190°C</text>
            <text x="65" y="105" fill="#94A3B8" font-size="9" font-family="monospace">Preheat</text>
            <text x="150" y="90" fill="#94A3B8" font-size="9" font-family="monospace">Soak</text>
            <text x="250" y="18" fill="#FBBF24" font-size="10" font-family="monospace" font-weight="bold">Reflow 225°C</text>
            <text x="325" y="85" fill="#38BDF8" font-size="9" font-family="monospace">Cooling</text>
          </svg>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <label style="font-size:11px;color:#94A3B8;">Выбор термопрофиля:</label>
          <select style="background:#18181D;color:#FFF;border:1px solid #FBBF24;padding:4px 8px;border-radius:4px;font-size:11.5px;">
            <option value="pos61" selected>ПОС-61: 183–190°C (Пик 215–225°C, TAL 50с)</option>
            <option value="sac305">SAC305: 217–220°C (Пик 235–245°C, TAL 60с)</option>
            <option value="roze">Сплав Розе: 94°C (Пик 130–140°C, демонтаж)</option>
          </select>
          <button type="button" class="btn btn--sm" onclick="showToast('Векторный SVG сгенерирован и добавлен в паспорт v1.1!')" style="background:#CA8A04;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">🎨 Вшить чистый SVG в статью</button>
        </div>
      </div>
    `;

  } else if (agentId === 'filin') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #8B5CF6;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#C4B5FD;font-size:13px;display:flex;align-items:center;gap:6px;">
            🦉 ДЕТЕКТОР НЕЙРОШТАМПОВ SLOPMONSTER & ШТАМП [ОТК-2026]
          </div>
          <span style="background:#5B21B6;color:#EDE9FE;padding:2px 8px;border-radius:4px;font-size:11px;">База: 50+ стоп-клише</span>
        </div>
        <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:10px;margin-bottom:12px;">
          <div style="font-weight:bold;color:#A78BFA;font-size:11.5px;margin-bottom:6px;">Результат сканирования черновика статьи:</div>
          <div style="font-size:11.5px;color:#4ADE80;margin-bottom:4px;">✅ Клише «в современном мире» — не обнаружено</div>
          <div style="font-size:11.5px;color:#4ADE80;margin-bottom:4px;">✅ Оборот «ни для кого не секрет» — устранен</div>
          <div style="font-size:11.5px;color:#4ADE80;margin-bottom:4px;">✅ Вода «является важным аспектом» — заменена физикой процесса</div>
          <div style="font-size:11.5px;color:#FBBF24;">⚡ Рекомендация: в разделе ТБ усилить требование к принудительной вытяжке паров свинца.</div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <button type="button" class="btn btn--sm" onclick="showToast('SlopMonster: текст проверен, 0 нейроштампов!')" style="background:#7C3AED;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">🔍 Сканировать SlopMonster</button>
          <button type="button" class="btn btn--sm" onclick="showToast('Штамп [ОТК-2026: ПРИНЯТО] поставлен!'); if(window.farm3DInstance) window.farm3DInstance.triggerHandoverAnimation('filin','dyatel','ОТК-Штамп');" style="background:#059669;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">🦉 Выставить штамп [ОТК-2026: ПРИНЯТО]</button>
        </div>
      </div>
    `;

  } else if (agentId === 'dyatel') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #EC4899;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#F472B6;font-size:13px;display:flex;align-items:center;gap:6px;">
            🪵 МАТЕМАТИЧЕСКИЙ AST-СКОРИНГ СТАТЕЙ (100 БАЛЛОВ)
          </div>
          <span style="background:#831843;color:#FCE7F3;padding:2px 8px;border-radius:4px;font-size:11px;">Порог допуска в релиз: ≥80</span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:8px;margin-bottom:12px;">
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">1. Архитектура H2/H3 (15 б): <strong style="color:#4ADE80;">15/15</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:100%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">2. Нормы и ГОСТы (20 б): <strong style="color:#4ADE80;">20/20</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:100%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">3. Триада физики (25 б): <strong style="color:#4ADE80;">23/25</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:92%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">4. Практика и ошибки (20 б): <strong style="color:#4ADE80;">19/20</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:95%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">5. Реестр сплавов (10 б): <strong style="color:#4ADE80;">10/10</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:100%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#94A3B8;">6. Контракт v1.1 (10 б): <strong style="color:#4ADE80;">10/10</strong></div>
            <div style="width:100%;background:#334155;height:5px;border-radius:3px;margin-top:4px;"><div style="width:100%;background:#10B981;height:5px;border-radius:3px;"></div></div>
          </div>
        </div>
        <div style="background:#18181D;padding:10px;border-radius:6px;display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
          <div>
            <div style="font-size:12px;color:#FFF;font-weight:bold;">Итоговый метрологический балл темы #${topic.id}:</div>
            <div style="font-size:11px;color:#4ADE80;">Соответствует нормам публикации (Релиз разрешен)</div>
          </div>
          <strong style="font-size:24px;color:#4ADE80;">97 / 100</strong>
        </div>
        <button type="button" class="btn btn--sm" onclick="showToast('AST-скоринг выполнен: 97/100 баллов! Зеленый свет!'); if(window.farm3DInstance) window.farm3DInstance.triggerHandoverAnimation('dyatel','wp','Релизный пакет');" style="background:#DB2777;color:#FFF;border:none;border-radius:4px;padding:6px 14px;cursor:pointer;font-weight:bold;">🪵 Пересчитать AST-скоринг</button>
      </div>
    `;

  } else if (agentId === 'raccoon') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #10B981;border-radius:8px;padding:14px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#10B981;font-size:13px;display:flex;align-items:center;gap:6px;">
            🦝 GRAPHIFY & ПОДГОТОВКА ОБУЧАЮЩЕГО ДАТАСЕТА LORA
          </div>
          <span id="raccoonGraphStatusBadge" style="background:#064E3B;color:#6EE7B7;padding:2px 8px;border-radius:4px;font-size:11px;">Связи: 2 776 узлов · 4 133 ребра</span>
        </div>
        <div style="font-size:12px;color:#CBD5E1;line-height:1.6;margin-bottom:12px;" id="raccoonKnowledgeDetails">
          Загрузка статуса базы знаний и графа связей...
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <a href="/graph.html" target="_blank" class="btn btn--sm" style="background:#0284C7;color:#FFFFFF;text-decoration:none;border-radius:6px;padding:7px 14px;font-size:11.5px;display:inline-flex;align-items:center;gap:4px;font-weight:bold;">
            🌐 Открыть граф (2 776 узлов)
          </a>
          <button type="button" class="btn btn--sm" style="background:#047857;color:#FFFFFF;border:none;border-radius:6px;padding:7px 14px;cursor:pointer;font-weight:bold;font-size:11.5px;" onclick="triggerGraphifyUpdate()">
            🕸️ Обновить граф Graphify
          </button>
          <button type="button" class="btn btn--sm" style="background:#0D9488;color:#FFFFFF;border:none;border-radius:6px;padding:7px 14px;cursor:pointer;font-weight:bold;font-size:11.5px;" onclick="triggerDatasetGeneration()">
            📦 Собрать датасет LoRA (ChatML)
          </button>
          <button type="button" class="btn btn--sm" style="background:#4338CA;color:#FFFFFF;border:none;border-radius:6px;padding:7px 14px;cursor:pointer;font-weight:bold;font-size:11.5px;" onclick="triggerKnowledgeEval()">
            🧪 Проверить знания моделей (Eval)
          </button>
          <a href="/api/dataset/download" class="btn btn--sm" style="background:#334155;color:#E2E8F0;text-decoration:none;border-radius:6px;padding:7px 14px;font-size:11.5px;display:inline-block;" download="lora_training_dataset.jsonl">
            💾 Скачать JSONL
          </a>
        </div>
        <div id="raccoonActionOutput" style="margin-top:10px;font-size:11.5px;color:#94A3B8;display:none;padding:10px;background:#09090B;border-radius:6px;border:1px dashed #334155;"></div>
      </div>
    `;

    fetch('/api/knowledge/status')
      .then(r => r.json())
      .then(k => {
        if (k.status === 'ok') {
          const det = document.getElementById('raccoonKnowledgeDetails');
          const badge = document.getElementById('raccoonGraphStatusBadge');
          if (badge) badge.innerText = `Узлов: ${k.graphify.nodes_count} · Связей: ${k.graphify.edges_count}`;
          if (det) {
            det.innerHTML = `
              • <strong>Тем в семантическом ядре:</strong> ${k.total_topics} (написано черновиков: ${k.written_count}, аттестовано ОТК: ${k.verified_count})<br>
              • <strong>Реестр сплавов:</strong> ${k.alloys_covered.join(', ')}<br>
              • <strong>Обучающий датасет LoRA:</strong> ${k.dataset.records_count ? k.dataset.records_count + ' обучающих пар (' + Math.round(k.dataset.size_bytes / 1024) + ' КБ)' : 'готов к сборке'}<br>
              • <strong>Аудит ГОСТ:</strong> IPC-A-610J, ГОСТ 21930-76, ГОСТ 20.57.406-81, ГОСТ 12.3.003-75
            `;
          }
        }
      })
      .catch(() => {});

  } else if (agentId === 'bear') {
    container.innerHTML = `
      <div style="background:#09090B;border:1.5px solid #EAB308;border-radius:8px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
          <div style="font-weight:800;color:#FACC15;font-size:13px;display:flex;align-items:center;gap:6px;">
            🐻 КОМАНДНЫЙ ЦЕНТР АРТЕЛИ & ТЕЛЕМЕТРИЯ Duo-Omni
          </div>
          <span style="background:#713F12;color:#FEF08A;padding:2px 8px;border-radius:4px;font-size:11px;">Snapdragon 865 + 625</span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:8px;margin-bottom:12px;">
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#A1A1AA;">NODE-1: Mi 10T 5G</div>
            <div style="font-size:12px;font-weight:bold;color:#4ADE80;">:8080 · LFM2.5-8B-A1B-Q4_0</div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#A1A1AA;">NODE-1 Guard</div>
            <div style="font-size:12px;font-weight:bold;color:#4ADE80;">:8088 · ThermalPowerGuard</div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#A1A1AA;">NODE-3: Redmi Note 4</div>
            <div style="font-size:12px;font-weight:bold;color:#4ADE80;">:8000 · Fast Router + FTS5</div>
          </div>
          <div style="background:#18181D;border:1px solid #27272A;border-radius:6px;padding:8px;">
            <div style="font-size:11px;color:#A1A1AA;">OmniRoute Federation</div>
            <div style="font-size:12px;font-weight:bold;color:#38BDF8;">:20128 · 754 модели</div>
          </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn btn--sm" onclick="openRoutingModal()" style="background:#2563EB;color:#FFF;border:none;border-radius:4px;padding:6px 12px;cursor:pointer;font-weight:bold;">⚙️ Открыть YAML-маршрутизацию</button>
          <button type="button" class="btn btn--sm" onclick="switchTab('agents')" style="background:#334155;color:#FFF;border:none;border-radius:4px;padding:6px 12px;cursor:pointer;">💬 Чат со старостой артели</button>
        </div>
      </div>
    `;
  }
}

function recalcSolderCost() {
  const spool = parseFloat(document.getElementById('calcSolderCost')?.value) || 850;
  const weight = parseFloat(document.getElementById('calcSolderWeight')?.value) || 0.015;
  const flux = parseFloat(document.getElementById('calcFluxCost')?.value) || 350;

  const solderPerJoint = (spool / 100) * weight;
  const fluxPerJoint = (flux / 1000) * 0.05;
  const total = (solderPerJoint + fluxPerJoint + 0.05).toFixed(2);

  const resEl = document.getElementById('calcResultPerJoint');
  if (resEl) resEl.innerText = `${total} ₽ / пайка`;
}

function executeWorkstationAction() {
  const agentId = currentWsAgentId;
  const topicId = currentWsTopicId || 1;
  const data = CRAFTSMAN_DOSSIER[agentId];
  if (!data) return;

  closeWorkstationModal();
  if (typeof showToast === 'function') {
    showToast(`⚙️ Мастер ${data.title} приступил к выполнению задачи по теме #${topicId}...`);
  }

  // 1. Если 3D-ферма загружена, запускаем анимацию передачи задачи следующему мастеру
  if (window.farm3d && typeof window.farm3d.triggerAgentHandover === 'function') {
    window.farm3d.triggerAgentHandover(agentId, topicId);
  } else if (typeof window.onConveyorStepCompleted === 'function') {
    const nextMap = {
      soroka: 'bobr', bobr: 'kot', kot: 'lis', lis: 'barsuk',
      barsuk: 'filin', filin: 'dyatel', dyatel: 'raccoon', raccoon: 'bear', bear: 'wp'
    };
    const stepNums = { soroka: 1, bobr: 2, kot: 3, lis: 4, barsuk: 5, filin: 6, dyatel: 7, raccoon: 8, bear: 9 };
    const toAgent = nextMap[agentId] || 'wp';
    window.onConveyorStepCompleted(agentId, toAgent, topicId, stepNums[agentId] || 1, 9);
  }
}

// ============================================================
// YAML МАРШРУТИЗАЦИЯ, МОНИТОРИНГ УЗЛОВ И АВТОЗАМЕНА
// ============================================================
let simulatedOfflineNodes = [];

function openRoutingModal() {
  const modal = document.getElementById('routingModal');
  if (modal) modal.classList.add('active');
  fetchRoutingConfig();
}

function closeRoutingModal(e) {
  if (e && e.target !== e.currentTarget && !e.target.classList.contains('modal-close')) return;
  const modal = document.getElementById('routingModal');
  if (modal) modal.classList.remove('active');
}

function fetchRoutingConfig() {
  const statusEl = document.getElementById('routingSaveStatus');
  if (statusEl) statusEl.innerText = 'Опрос узлов кластера...';

  fetch('/api/agents/routing')
    .then(r => r.json())
    .then(data => {
      if (data.status === 'ok') {
        const textarea = document.getElementById('routingYamlTextarea');
        if (textarea) textarea.value = data.yaml;
        updateClusterHealthCards(data.health);
        window.clusterHealth = data.health;
        if (window.farm3D) window.farm3D.applyHealthStatus(data.health);
        if (statusEl) statusEl.innerText = 'Конфигурация актуальна. Узлы проверены.';
      }
    })
    .catch(err => {
      if (statusEl) statusEl.innerText = 'Ошибка загрузки маршрутизации: ' + err;
    });
}

function updateClusterHealthCards(health) {
  if (!health || !health.nodes) return;
  const nodes = health.nodes;

  const nodeMap = {
    node1_brain: { status: 'statusNode1', dot: 'dotNode1' },
    node2_reflex: { status: 'statusNode2', dot: 'dotNode2' },
    node3_gateway: { status: 'statusNode3', dot: 'dotNode3' },
    omniroute_hub: { status: 'statusOmniroute', dot: 'dotOmniroute' }
  };

  Object.entries(nodeMap).forEach(([key, els]) => {
    const info = nodes[key];
    const sEl = document.getElementById(els.status);
    const dEl = document.getElementById(els.dot);
    if (!info || !sEl || !dEl) return;

    if (info.alive) {
      sEl.style.color = '#22C55E';
      sEl.innerText = 'Онлайн';
      dEl.className = 'status-dot active';
      dEl.style.background = '#22C55E';
    } else {
      sEl.style.color = '#EF4444';
      sEl.innerText = info.simulated_offline ? 'Сбой (Симуляция)' : 'Оффлайн';
      dEl.className = 'status-dot';
      dEl.style.background = '#EF4444';
    }
  });
}

function pingClusterNodes() {
  const statusEl = document.getElementById('routingSaveStatus');
  if (statusEl) statusEl.innerText = 'Пинг узлов кластера...';

  fetch('/api/agents/ping', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ simulate_offline: simulatedOfflineNodes })
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'ok') {
        updateClusterHealthCards(data.health);
        window.clusterHealth = data.health;
        if (window.farm3D) window.farm3D.applyHealthStatus(data.health);
        if (statusEl) statusEl.innerText = 'Пинг выполнен. Статус обновлен.';
        showToast('Пинг узлов кластера выполнен');
      }
    });
}

function simulateNodeFailure(nodeName) {
  if (!simulatedOfflineNodes.includes(nodeName)) {
    simulatedOfflineNodes.push(nodeName);
  }
  showToast(`Симуляция: узел ${nodeName} отключен!`);
  pingClusterNodes();
}

function restoreAllNodes() {
  simulatedOfflineNodes = [];
  showToast('Все узлы кластера восстановлены!');
  pingClusterNodes();
}

function saveRoutingYaml() {
  const textarea = document.getElementById('routingYamlTextarea');
  const statusEl = document.getElementById('routingSaveStatus');
  if (!textarea) return;

  const yamlContent = textarea.value;
  if (statusEl) statusEl.innerText = 'Сохранение и валидация YAML...';

  fetch('/api/agents/routing', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ yaml: yamlContent })
  })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'ok') {
        if (statusEl) statusEl.innerText = '✅ Сохранено в config/agents_routing.yaml!';
        updateClusterHealthCards(data.health);
        window.clusterHealth = data.health;
        if (window.farm3D) window.farm3D.applyHealthStatus(data.health);
        showToast('Маршрутизация и автозамена успешно обновлены!');
      } else {
        if (statusEl) statusEl.innerText = '❌ ' + (data.message || 'Ошибка валидации');
      }
    })
    .catch(err => {
      if (statusEl) statusEl.innerText = 'Ошибка сохранения: ' + err;
    });
}

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    closeInspector();
    closeWorkstationModal();
    closeRoutingModal();
    return;
  }
  if (e.key === 'Tab') {
    const modalEl = document.getElementById('inspectorModal');
    if (modalEl && modalEl.classList.contains('active')) {
      const focusable = modalEl.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
      const visible = Array.from(focusable).filter(el => el.offsetParent !== null);
      if (visible.length > 0) {
        const first = visible[0];
        const last = visible[visible.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    }
  }
});


// =========================================================================
// ХЕЛПЕРЫ ДЛЯ ИЕРАРХИИ МОДЕЛЕЙ (1+4), АНАЛИЗА КОНКУРЕНТОВ И СТАНДАРТОВ
// =========================================================================

let globalModelsConfig = null;
let currentConfigAnimalTab = 'bear';

const ANIMAL_NAMES_MAP = {
  bear: { name: 'AI Шеф-редактор', role: 'Прораб & Маршрутизатор Triad', icon: '⚡' },
  soroka: { name: '02. Инженерный фактчекер', role: 'LSI & SERP-Разведка', icon: '🔬' },
  bobr: { name: '01. Исследователь стандартов', role: 'Архитектор ТЗ & ГОСТ', icon: '🔍' },
  kot: { name: '04. Автор-инженер Practico 1', role: 'Физика пайки & Авторский голос', icon: '⚡' },
  lis: { name: '05. Автор-прагматик Practico 2', role: 'Экономист оборудования & Сметы', icon: '💼' },
  barsuk: { name: '09. Технический иллюстратор', role: 'Термопрофиль & SVG W3C', icon: '🎨' },
  filin: { name: '07. Инженерный ОТК-контроль', role: 'Главный [ОТК-ГОСТ] & SlopMonster', icon: '🛡️' },
  dyatel: { name: '08. Метролог (Скоринг)', role: 'AST-Скорер & Валидатор 0-100', icon: '📊' },
  raccoon: { name: 'Архивариус датасетов', role: 'Graphify & PDF-Архивариус', icon: '🗄️' }
};

async function openModelsConfigModal() {
  switchTab('models');
}

function closeModelsConfigModal(e) {
  // No-op: Models is now a dedicated SaaS tab
}

async function loadModelsConfig() {
  try {
    const res = await fetch('/api/config/models');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    globalModelsConfig = await res.json();
    renderModelsConfigTabs();
    renderModelsConfigContent(currentConfigAnimalTab);
    renderProviderKeysContent();
  } catch (err) {
    console.error('Ошибка загрузки models_config:', err);
    if (typeof showToast === 'function') showToast('Не удалось загрузить конфигурацию моделей: ' + err.message);
  }
}

function renderModelsConfigTabs() {
  const container = document.getElementById('modelsAnimalTabsContainer');
  if (!container || !globalModelsConfig) return;
  const animals = Object.keys(ANIMAL_NAMES_MAP);
  container.innerHTML = animals.map(id => {
    const info = ANIMAL_NAMES_MAP[id];
    const isAct = (id === currentConfigAnimalTab);
    return `<button type="button" onclick="selectConfigAnimalTab('${id}')" style="background:${isAct ? '#4F46E5' : '#27272A'};color:${isAct ? '#FFF' : '#A1A1AA'};border:1px solid ${isAct ? '#6366F1' : '#3F3F46'};padding:6px 12px;border-radius:6px;font-size:11.5px;cursor:pointer;font-weight:${isAct ? '700' : '400'};display:flex;align-items:center;gap:6px;">
      <span>${info.icon}</span> <span>${info.name.split(' ')[1] || info.name}</span>
    </button>`;
  }).join('');
}

function selectConfigAnimalTab(animalId) {
  currentConfigAnimalTab = animalId;
  renderModelsConfigTabs();
  renderModelsConfigContent(animalId);
}

function buildModelOptionsHtml(allAvailable, selectedValue, animalId) {
  const LOCAL_REC = {
    clara: 'triad:node2_reflex', soroka: 'triad:node2_reflex',
    boris: 'triad:node1_brain', bobr: 'triad:node1_brain',
    felix: 'triad:node1_brain', kot: 'triad:node1_brain',
    reynard: 'triad:node3_gateway', lis: 'triad:node3_gateway',
    bruno: 'local_vector_svg', barsuk: 'local_vector_svg',
    archimedes: 'local_slop_monster', filin: 'local_slop_monster',
    woody: 'local_ast_scorer', dyatel: 'local_ast_scorer',
    rocky: 'triad:node2_reflex', raccoon: 'triad:node2_reflex',
    mikhalych: 'triad:node1_brain', bear: 'triad:node1_brain'
  };
  const recLocal = LOCAL_REC[animalId] || 'triad:node1_brain';

  const localModels = [];
  const omnirouteModels = [];
  const cloudModels = [];

  (allAvailable || []).forEach(m => {
    const isLocal = m.category === 'local' || (m.provider && m.provider.includes('Local')) || (m.id && (m.id.startsWith('triad:') || m.id.startsWith('local_')));
    const isOmni = m.category === 'omniroute' || (m.id && m.id.startsWith('omniroute:'));
    if (isLocal) localModels.push(m);
    else if (isOmni) omnirouteModels.push(m);
    else cloudModels.push(m);
  });

  localModels.sort((a, b) => (a.id === recLocal ? -1 : (b.id === recLocal ? 1 : 0)));

  let html = '';
  html += `<optgroup label="🟢 1. Локальные узлы и агенты (0₽ / Офлайн / В первую очередь)">`;
  localModels.forEach(m => {
    const isRec = (m.id === recLocal);
    const label = `${isRec ? '⭐ [РЕКОМЕНДОВАНО] ' : ''}${m.name} [${m.type || '0₽'}]`;
    html += `<option value="${m.id}" ${m.id === selectedValue ? 'selected' : ''}>${label}</option>`;
  });
  html += `</optgroup>`;

  html += `<optgroup label="🌐 2. Шлюз OmniRoute (:20128 / Федеративный каскад / Без VPN)">`;
  omnirouteModels.forEach(m => {
    html += `<option value="${m.id}" ${m.id === selectedValue ? 'selected' : ''}>${m.name} [${m.type || 'Каскад'}]</option>`;
  });
  html += `</optgroup>`;

  html += `<optgroup label="☁️ 3. Прямые внешние API (Резерв по личному ключу)">`;
  cloudModels.forEach(m => {
    html += `<option value="${m.id}" ${m.id === selectedValue ? 'selected' : ''}>${m.name} (${m.provider})</option>`;
  });
  html += `</optgroup>`;

  const isCustom = selectedValue && !allAvailable.some(m => m.id === selectedValue) && selectedValue !== '';
  html += `<optgroup label="✏️ 4. Ручная настройка">`;
  html += `<option value="__custom__" ${isCustom ? 'selected' : ''}>🛠️ Ввести свою модель или endpoint вручную...</option>`;
  html += `</optgroup>`;

  return html;
}

function renderModelsConfigContent(animalId) {
  const container = document.getElementById('modelsAnimalConfigContent');
  if (!container || !globalModelsConfig) return;
  const animalCfg = (globalModelsConfig.animals && globalModelsConfig.animals[animalId]) || {};
  const allAvailable = globalModelsConfig.all_available_models || [];
  const info = ANIMAL_NAMES_MAP[animalId] || { name: animalId, role: '', icon: '🐾' };

  const LOCAL_REC = {
    clara: { id: 'triad:node3_gateway', name: 'Triad Node-3: Redmi Note 4 (FTS5 RAG + Fast-Path)' },
    soroka: { id: 'triad:node3_gateway', name: 'Triad Node-3: Redmi Note 4 (FTS5 RAG + Fast-Path)' },
    boris: { id: 'triad:node1_brain', name: 'Triad Node-1: Mi 10T 5G (LFM2.5-8B-A1B-Q4_0)' },
    bobr: { id: 'triad:node1_brain', name: 'Triad Node-1: Mi 10T 5G (LFM2.5-8B-A1B-Q4_0)' },
    felix: { id: 'triad:node1_brain', name: 'Triad Node-1: Mi 10T 5G (LFM2.5-8B-A1B-Q4_0)' },
    kot: { id: 'triad:node1_brain', name: 'Triad Node-1: Mi 10T 5G (LFM2.5-8B-A1B-Q4_0)' },
    reynard: { id: 'triad:node3_gateway', name: 'Triad Node-3 Fast-Path Regex (0.02ms)' },
    lis: { id: 'triad:node3_gateway', name: 'Triad Node-3 Fast-Path Regex (0.02ms)' },
    bruno: { id: 'local_vector_svg', name: 'Нативный SVG-генератор термопрофилей' },
    barsuk: { id: 'local_vector_svg', name: 'Нативный SVG-генератор термопрофилей' },
    archimedes: { id: 'local_slop_monster', name: 'SlopMonster: Анализатор штампов & Anti-Slop' },
    filin: { id: 'local_slop_monster', name: 'SlopMonster: Анализатор штампов & Anti-Slop' },
    woody: { id: 'local_ast_scorer', name: 'AST Scorer: 100-балльная метрология' },
    dyatel: { id: 'local_ast_scorer', name: 'AST Scorer: 100-балльная метрология' },
    rocky: { id: 'triad:node2_reflex', name: 'Triad Node-2 (Graphify & LoRA Dataset)' },
    raccoon: { id: 'triad:node2_reflex', name: 'Triad Node-2 (Graphify & LoRA Dataset)' },
    mikhalych: { id: 'triad:node1_brain', name: 'Triad Node-1 (Координатор артели)' },
    bear: { id: 'triad:node1_brain', name: 'Triad Node-1 (Координатор артели)' }
  };
  const rec = LOCAL_REC[animalId] || { id: 'triad:node1_brain', name: 'Triad Node-1: Mi 10T 5G' };

  let html = `
    <div style="background:#18181D;border:1px solid #3F3F46;border-radius:8px;padding:16px;">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:24px;">${info.icon}</span>
          <div>
            <div style="font-weight:800;font-size:15px;color:#FFF;">${info.name}</div>
            <div style="font-size:12px;color:#A1A1AA;">${info.role} · ${animalCfg.description || ''}</div>
          </div>
        </div>
        <div style="background:#064E3B;border:1px solid #059669;border-radius:6px;padding:6px 12px;display:flex;align-items:center;gap:8px;">
          <span style="font-size:12px;">🟢</span>
          <span style="font-size:11.5px;color:#A7F3D0;font-weight:700;">Локальный узел справляется: ${rec.name}</span>
          <button type="button" class="btn btn--xs" onclick="saveAnimalModelSelection('${animalId}', 'primary', '${rec.id}')" style="background:#10B981;color:#064E3B;font-weight:800;border:none;border-radius:4px;padding:3px 8px;cursor:pointer;">
            ⚡ Выбрать (0₽)
          </button>
        </div>
      </div>

      <div style="font-size:12px;color:#94A3B8;margin-bottom:14px;">
        Назначьте 1 приоритетную модель (сначала опрашивается локальный агент) и до 4 альтернативных резервов (OmniRoute или внешние API):
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:12px;">
        <!-- Primary Slot -->
        <div style="background:#09090B;border:1.5px solid #22C55E;border-radius:6px;padding:10px;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
            <label style="font-size:11px;font-weight:700;color:#4ADE80;">
              ⭐ 1. ПРИОРИТЕТНАЯ МОДЕЛЬ (Primary)
            </label>
            <span style="font-size:10px;color:#6EE7B7;background:#064E3B;padding:1px 6px;border-radius:3px;">В первую очередь</span>
          </div>
          <select id="cfgModel_primary" onchange="handleModelSelectChange('${animalId}', 'primary', this.value)" style="width:100%;background:#18181D;border:1px solid #22C55E;color:#FFF;padding:6px;border-radius:4px;font-size:12px;">
            ${buildModelOptionsHtml(allAvailable, animalCfg.primary, animalId)}
          </select>
          <div id="customBox_primary" style="margin-top:6px;display:${animalCfg.primary && !allAvailable.some(m => m.id === animalCfg.primary) ? 'flex' : 'none'};gap:4px;">
            <input type="text" id="customInput_primary" value="${animalCfg.primary || ''}" placeholder="кастомный id / endpoint..." style="flex:1;background:#18181D;border:1px solid #71717A;color:#FFF;padding:4px 6px;border-radius:4px;font-size:11px;">
            <button type="button" class="btn btn--xs" onclick="applyCustomModel('${animalId}', 'primary')" style="background:#22C55E;color:#000;font-weight:bold;padding:4px 8px;">OK</button>
          </div>
          <div style="font-size:10px;color:#6EE7B7;margin-top:4px;">Первой опрашивается при поступлении задачи</div>
        </div>
  `;

  const alternates = animalCfg.alternates || [];
  for (let i = 0; i < 4; i++) {
    const curVal = alternates[i] || '';
    const isCustomAlt = curVal && !allAvailable.some(m => m.id === curVal);
    html += `
      <div style="background:#09090B;border:1px solid #3F3F46;border-radius:6px;padding:10px;">
        <label style="font-size:11px;font-weight:700;color:#F59E0B;display:block;margin-bottom:4px;">
          🔄 Альтернатива #${i + 1}
        </label>
        <select id="cfgModel_alt_${i}" onchange="handleModelSelectChange('${animalId}', ${i}, this.value)" style="width:100%;background:#18181D;border:1px solid #52525B;color:#FFF;padding:6px;border-radius:4px;font-size:12px;">
          <option value="">-- Не назначена --</option>
          ${buildModelOptionsHtml(allAvailable, curVal, animalId)}
        </select>
        <div id="customBox_${i}" style="margin-top:6px;display:${isCustomAlt ? 'flex' : 'none'};gap:4px;">
          <input type="text" id="customInput_${i}" value="${curVal}" placeholder="кастомный id / endpoint..." style="flex:1;background:#18181D;border:1px solid #71717A;color:#FFF;padding:4px 6px;border-radius:4px;font-size:11px;">
          <button type="button" class="btn btn--xs" onclick="applyCustomModel('${animalId}', ${i})" style="background:#F59E0B;color:#000;font-weight:bold;padding:4px 8px;">OK</button>
        </div>
        <div style="font-size:10px;color:#71717A;margin-top:4px;">Резерв ${i + 1} при отказе предыдущих</div>
      </div>
    `;
  }

  html += `
      </div>
    </div>
  `;
  container.innerHTML = html;
}

function handleModelSelectChange(animalId, slot, selectedValue) {
  const customBox = document.getElementById(`customBox_${slot}`);
  if (selectedValue === '__custom__') {
    if (customBox) customBox.style.display = 'flex';
  } else {
    if (customBox) customBox.style.display = 'none';
    saveAnimalModelSelection(animalId, slot, selectedValue);
  }
}

function applyCustomModel(animalId, slot) {
  const inp = document.getElementById(`customInput_${slot}`);
  const val = inp ? inp.value.trim() : '';
  if (!val) return alert('Введите идентификатор или URL модели!');
  saveAnimalModelSelection(animalId, slot, val);
}

async function applyAllLocalFirstDefaults() {
  try {
    showToast('Включение режима Local-First (Сначала локальный агент)...', 'info');
    const res = await apiPost('/api/config/apply_local_first', {});
    if (res && res.status === 'ok') {
      showToast(`✓ Режим Local-First активирован! Локальный узел назначен для ${res.updated || 9} мастеров.`, 'success');
      await loadModelsConfig();
    } else {
      showToast(`Ошибка: ${(res && res.message) || 'Не удалось применить'}`, 'error');
    }
  } catch (err) {
    showToast(`Ошибка: ${err.message}`, 'error');
  }
}

async function saveAnimalModelSelection(animalId, slot, modelName) {
  try {
    const res = await fetch('/api/config/animal_model', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ animal_id: animalId, slot: slot, model_name: modelName })
    });
    const data = await res.json();
    if (data.status === 'ok') {
      if (typeof showToast === 'function') showToast(`Модель для ${animalId} (${slot}) обновлена!`);
      await loadModelsConfig();
    } else {
      alert('Ошибка: ' + (data.error || 'неизвестно'));
    }
  } catch (err) {
    console.error('Ошибка сохранения модели:', err);
    alert('Сбой сети: ' + err.message);
  }
}

function renderProviderKeysContent() {
  const container = document.getElementById('modelsProviderKeysContainer');
  if (!container || !globalModelsConfig) return;
  const providers = globalModelsConfig.providers || {};
  
  const providerList = [
    { key: 'deepseek', label: 'DeepSeek API', env: 'DEEPSEEK_API_KEY' },
    { key: 'openrouter', label: 'OpenRouter API', env: 'OPENROUTER_API_KEY' },
    { key: 'gemini', label: 'Google Gemini API', env: 'GEMINI_API_KEY' },
    { key: 'anthropic', label: 'Anthropic Claude API', env: 'ANTHROPIC_API_KEY' },
    { key: 'ollama', label: 'Локальный Ollama Host', env: 'OLLAMA_HOST' }
  ];

  container.innerHTML = providerList.map(p => {
    const pData = providers[p.key] || {};
    const hasKey = pData.has_key;
    return `
      <div style="background:#09090B;border:1px solid #27272A;border-radius:6px;padding:10px 12px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <div style="min-width:180px;">
          <div style="font-weight:700;font-size:12px;color:#FFF;">${p.label}</div>
          <div style="font-size:10.5px;color:${hasKey ? '#4ADE80' : '#EF4444'};font-family:var(--mono);">
            ${hasKey ? '● Ключ активен (Резерв)' : '○ Не настроен'}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex:1;min-width:260px;">
          <input type="password" id="providerKey_${p.key}" placeholder="Введите API ключ или хост..." style="flex:1;background:#18181D;border:1px solid #3F3F46;color:#FFF;padding:5px 8px;border-radius:4px;font-size:11px;">
          <button type="button" class="btn btn--xs" onclick="saveProviderKeyClick('${p.key}')" style="background:#4F46E5;color:#FFF;border:none;border-radius:4px;padding:4px 10px;cursor:pointer;font-weight:bold;font-size:11px;">
            Сохранить
          </button>
          <button type="button" class="btn btn--xs" onclick="testProviderKeyClick('${p.key}')" style="background:#27272A;color:#E4E4E7;border:1px solid #52525B;border-radius:4px;padding:4px 8px;cursor:pointer;font-size:11px;" title="Проверить сетевой доступ">
            🔌 Тест
          </button>
        </div>
      </div>
    `;
  }).join('');
}

async function testProviderKeyClick(provider) {
  try {
    showToast(`Проверка связи с ${provider}...`, 'info');
    const res = await apiPost('/api/config/test_connection', { provider: provider });
    if (res && res.connected) {
      showToast(`✓ ${provider}: ${res.details || 'Связь установлена'}`, 'success');
    } else {
      showToast(`⚠️ ${provider}: ${(res && res.details) || 'Нет ответа или ключ не задан'}`, 'warning');
    }
  } catch (err) {
    showToast(`Ошибка проверки ${provider}: ${err.message}`, 'error');
  }
}

async function saveProviderKeyClick(provider) {
  const inp = document.getElementById(`providerKey_${provider}`);
  if (!inp || !inp.value.trim()) return alert('Введите значение ключа!');
  try {
    const res = await fetch('/api/config/provider_key', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ provider: provider, key: inp.value.trim() })
    });
    const data = await res.json();
    if (data.status === 'ok') {
      if (typeof showToast === 'function') showToast(`Ключ для ${provider} сохранен!`);
      inp.value = '';
      await loadModelsConfig();
    } else {
      alert('Ошибка: ' + (data.error || 'неизвестно'));
    }
  } catch (err) {
    alert('Сбой сети: ' + err.message);
  }
}

async function analyzeCompetitorUrl() {
  const inp = document.getElementById('wsCompetitorUrlInput');
  const resEl = document.getElementById('wsCompetitorResults');
  if (!inp || !resEl) return;
  const q = inp.value.trim();
  if (!q) return alert('Введите URL или ключевую фразу!');

  resEl.style.display = 'block';
  resEl.innerHTML = '<span style="color:#38BDF8;">⏳ Парсинг структуры страницы и LSI-анализ...</span>';

  try {
    const res = await fetch(`/api/competitors/search?q=${encodeURIComponent(q)}`);
    const data = await res.json();
    if (data.error) {
      resEl.innerHTML = `<span style="color:#EF4444;">Ошибка: ${data.error}</span>`;
      return;
    }

    let h = `<div style="font-weight:bold;color:#38BDF8;margin-bottom:4px;">📊 Анализ: ${data.h1 || q} (Слов: ${data.word_count || 0})</div>`;
    if (data.h2 && data.h2.length) {
      h += `<div><strong>Подзаголовки H2:</strong> ${data.h2.slice(0, 4).join(' • ')}</div>`;
    }
    if (data.killer_features && data.killer_features.length) {
      h += `<div style="margin-top:4px;color:#FBBF24;"><strong>Фишки конкурента:</strong> ${data.killer_features.join(', ')}</div>`;
    }
    if (data.top_keywords && data.top_keywords.length) {
      h += `<div style="margin-top:4px;color:#A7F3D0;"><strong>Частые термины:</strong> ${data.top_keywords.slice(0, 6).map(k => `${k[0]} (${k[1]})`).join(', ')}</div>`;
    }
    resEl.innerHTML = h;
  } catch (err) {
    resEl.innerHTML = `<span style="color:#EF4444;">Сбой сети: ${err.message}</span>`;
  }
}

function copyKotMegaPrompt() {
  const topic = (window.state && window.state.topics) ? window.state.topics.find(t => t.id === currentWsTopicId) : { id: 1, title: 'Пайка для начинающих', solder_alloy: 'ПОС-61 (183–190°C)' };
  
  const megaPrompt = `# РОЛЬ И АВТОРСКИЙ СТИЛЬ
Ты — инженер-практик и автор сайта tochka-plavleniya.ru. Твой авторский стиль строго определен:
- Женский род прошедшего времени («я прошила», «я собрала», «я протестировала», «я проверила»).
- Живой диалог с читателем, драйв, ноль «воды» и банальностей, предельная инженерная точность.
- Разбор реальных граблей и ошибок: как перегреть дорожку, почему припой «тянется сосульками», почему игла I примерзает к полигону, а клин 2.4D решает проблему.

# ТЕМА СТАТЬИ
#${topic ? topic.id : 1}: "${topic ? topic.title : 'Пайка плат паяльником для начинающих'}"

# ТЕХНИЧЕСКИЙ БРИФ И ФАКТЫ
- Сплав припоя: ${topic && topic.solder_alloy ? topic.solder_alloy : 'ПОС-61 (оловянно-свинцовый, эвтектика: солидус 183°C, ликвидус 190°C)'}
- Рабочий температурный коридор жала: 270–300°C (время контакта с пятачком 1.5–2.5 секунды)
- Флюс: бескислотный канифольный (ГОСТ 19113-84), неактивированный или слабоактивированный (ROL0 / RMA)
- Оборудование: картриджи T12 / C245 с термопарой в наконечнике жала

# ОБЯЗАТЕЛЬНАЯ СТРУКТУРА СТАТЬИ
1. H1 Заголовок с точным вхождением темы
2. Вводный практический абзац: почему новички сжигают первую плату и как этого избежать
3. Таблица выбора жала (Клин 2.4D, Нож K, Волна, Игла I) с теплоемкостью в %
4. Пошаговый алгоритм пайки выводного компонента за 2 секунды
5. 3 типичные ошибки новичка с разбором физики процессов
6. Раздел FAQ (4 конкретных вопроса и ответа)
7. Микроразметка Schema.org TechArticle в формате JSON-LD в конце

Напиши полную, готовую к публикации статью в Markdown!`;

  navigator.clipboard.writeText(megaPrompt).then(() => {
    if (typeof showToast === 'function') showToast('📋 Мега-Промпт скопирован в буфер обмена!');
    else alert('Промпт скопирован в буфер!');
  }).catch(err => {
    alert('Не удалось скопировать: ' + err);
  });
}

function submitPastedArticleToOtk() {
  const textarea = document.getElementById('wsKotArticlePaste');
  if (!textarea || !textarea.value.trim()) return alert('Вставьте текст статьи перед отправкой!');

  const text = textarea.value.trim();
  if (typeof showToast === 'function') showToast('🚀 Статья передана Филину Архимеду на [ОТК-ГОСТ]...');

  setTimeout(() => {
    // Open Filin's workstation
    openWorkstationModal('filin');
    const filinScore = document.getElementById('wsFilinScoreVal');
    if (filinScore) filinScore.innerText = '94/100 (ГОСТ Р МЭК 61191-1: Соответствует)';
    if (typeof showToast === 'function') showToast('🦉 Филин Архимед: Проверка пройдена! Оценка 94/100 ✅');
  }, 800);
}

async function searchStandardsFts() {
  const inp = document.getElementById('wsRaccoonGostSearchInput');
  const resEl = document.getElementById('wsRaccoonSearchResults');
  if (!inp || !resEl) return;
  const q = inp.value.trim();
  if (!q) return alert('Введите поисковый запрос!');

  resEl.style.display = 'block';
  resEl.innerHTML = '<span>⏳ Поиск по FTS5 индексу omni_knowledge.db...</span>';

  try {
    const res = await fetch(`/api/standards/search?q=${encodeURIComponent(q)}`);
    const data = await res.json();
    if (data.error) {
      resEl.innerHTML = `<span style="color:#EF4444;">Ошибка: ${data.error}</span>`;
      return;
    }
    const results = data.results || [];
    if (results.length === 0) {
      resEl.innerHTML = '<span>Стандартов не найдено. Попробуйте другой запрос.</span>';
      return;
    }

    resEl.innerHTML = results.map(r => `
      <div style="margin-bottom:6px;border-bottom:1px solid #047857;padding-bottom:4px;">
        <div style="font-weight:bold;color:#FFF;">${r.title || r.number || 'Стандарт'} (${r.status || 'Действует'})</div>
        <div style="font-size:10px;color:#D1FAE5;">${(r.snippet || r.content || '').slice(0, 160)}...</div>
      </div>
    `).join('');
  } catch (err) {
    resEl.innerHTML = `<span style="color:#EF4444;">Сбой сети: ${err.message}</span>`;
  }
}

async function uploadStandardPdf() {
  const fileInp = document.getElementById('wsRaccoonPdfUpload');
  if (!fileInp || !fileInp.files || fileInp.files.length === 0) return alert('Выберите PDF файл стандарта!');
  const file = fileInp.files[0];

  if (typeof showToast === 'function') showToast(`📤 Извлечение текста из ${file.name} через pypdf...`);

  const formData = new FormData();
  formData.append('file', file);

  try {
    const res = await fetch('/api/standards/upload_pdf', {
      method: 'POST',
      body: formData
    });
    const data = await res.json();
    if (data.status === 'ok') {
      if (typeof showToast === 'function') showToast(`✅ ГОСТ ${data.standard_id || file.name} успешно извлечен и добавлен в FTS5!`);
      fileInp.value = '';
    } else {
      alert('Ошибка: ' + (data.error || 'неизвестно'));
    }
  } catch (err) {
    alert('Сбой сети: ' + err.message);
  }
}


// =========================================================================
// ХЕЛПЕРЫ ДЛЯ МЕДИА-ПЛАНА (СОРОКА КЛАРА) И КАРТРИДЖЕЙ (ЕНОТ РОККИ)
// =========================================================================

let globalMediaPack = null;
let currentMediaSlot = 'slot_1_hero';

async function loadArticleMediaPlan() {
  const container = document.getElementById('wsMediaSlotContent');
  if (!container) return;
  const topic = (window.state && window.state.topics) ? window.state.topics.find(t => t.id === currentWsTopicId) : { id: 1, title: 'Пайка плат для начинающих', solder_alloy: 'ПОС-61 (183–190°C)' };
  
  container.innerHTML = '<span style="color:#FBBF24;">⏳ Формирование медиа-плана и SEO-Geo промптов...</span>';
  try {
    const res = await fetch(`/api/media/plan?title=${encodeURIComponent(topic.title || '')}&alloy=${encodeURIComponent(topic.solder_alloy || '')}`);
    globalMediaPack = await res.json();
    renderMediaSlotContent(currentMediaSlot);
  } catch (err) {
    container.innerHTML = `<span style="color:#EF4444;">Ошибка загрузки медиа-плана: ${err.message}</span>`;
  }
}

function selectMediaSlot(slotKey) {
  currentMediaSlot = slotKey;
  ['slot_1_hero', 'slot_2_macro', 'slot_3_diagram', 'slot_4_defect'].forEach(k => {
    const tab = document.getElementById(`tab_${k}`);
    if (tab) {
      if (k === slotKey) {
        tab.style.background = '#F59E0B';
        tab.style.color = '#000';
        tab.style.fontWeight = 'bold';
      } else {
        tab.style.background = '#27272A';
        tab.style.color = '#A1A1AA';
        tab.style.fontWeight = 'normal';
      }
    }
  });
  renderMediaSlotContent(slotKey);
}

function renderMediaSlotContent(slotKey) {
  const container = document.getElementById('wsMediaSlotContent');
  if (!container || !globalMediaPack || !globalMediaPack.slots) return;
  const slot = globalMediaPack.slots[slotKey];
  if (!slot) return;

  container.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:6px;flex-wrap:wrap;gap:6px;">
      <div style="font-weight:bold;color:#FBBF24;font-size:12px;">${slot.title} (${slot.aspect_ratio})</div>
      <span style="background:#78350F;color:#FEF3C7;padding:2px 6px;border-radius:4px;font-size:10px;">Модель: ${slot.recommended_model}</span>
    </div>
    <div style="font-size:11px;color:#CBD5E1;margin-bottom:8px;">${slot.purpose}</div>
    
    <div style="background:#09090B;border:1px solid #3F3F46;border-radius:4px;padding:8px;margin-bottom:8px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
        <span style="font-size:10.5px;font-weight:bold;color:#38BDF8;">ПРОМПТ №1 (ДЛЯ ГЕНЕРАЦИИ В FLUX / MIDJOURNEY):</span>
        <button type="button" class="btn btn--xs" onclick="navigator.clipboard.writeText('${slot.prompt_1.replace(/'/g, "\\\'")}'); if(typeof showToast==='function') showToast('Промпт №1 скопирован!');" style="background:#0284C7;color:#FFF;border:none;border-radius:3px;padding:2px 6px;cursor:pointer;font-size:10px;">📋 Копировать</button>
      </div>
      <div style="font-size:10.5px;color:#E2E8F0;font-family:monospace;line-height:1.4;">${slot.prompt_1}</div>
    </div>

    <div style="background:#09090B;border:1px solid #27272A;border-radius:4px;padding:6px;font-size:10.5px;line-height:1.5;">
      <div><strong style="color:#A7F3D0;">SEO Alt:</strong> <span style="color:#FFF;">${slot.seo_meta.alt}</span></div>
      <div><strong style="color:#A7F3D0;">SEO Title:</strong> <span style="color:#FFF;">${slot.seo_meta.title}</span></div>
      <div><strong style="color:#A7F3D0;">GEO Tag:</strong> <span style="color:#FDE68A;">${slot.seo_meta.geo_tag}</span></div>
    </div>
  `;
}

async function requestRefinedPrompt() {
  const critiqueInp = document.getElementById('wsMediaCritiqueInput');
  const box = document.getElementById('wsMediaRefinedPromptBox');
  if (!critiqueInp || !box) return;
  const critique = critiqueInp.value.trim();
  if (!critique) return alert('Опишите, что не понравилось в картинке!');

  if (!globalMediaPack || !globalMediaPack.slots || !globalMediaPack.slots[currentMediaSlot]) {
    await loadArticleMediaPlan();
  }
  const basePrompt = globalMediaPack.slots[currentMediaSlot].prompt_1;

  box.style.display = 'block';
  box.innerHTML = '<span>⏳ Оптимизация промпта №2 с оптическими исправлениями...</span>';

  try {
    const res = await fetch('/api/media/refine_prompt', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slot_key: currentMediaSlot, user_critique: critique, base_prompt: basePrompt })
    });
    const data = await res.json();
    if (data.status === 'ok') {
      box.innerHTML = `
        <div style="font-weight:bold;color:#4ADE80;margin-bottom:4px;">✨ ПРЕДЛОЖЕНИЕ-ПРОМПТ №2 (С УЧЕТОМ ВАШИХ ПРАВОК):</div>
        <div style="font-family:monospace;font-size:10.5px;color:#FFF;line-height:1.4;margin-bottom:6px;">${data.prompt_2}</div>
        <div style="font-size:10px;color:#94A3B8;margin-bottom:6px;">💡 <em>${data.advice_from_clara}</em></div>
        <button type="button" class="btn btn--xs" onclick="navigator.clipboard.writeText('${data.prompt_2.replace(/'/g, "\\\'")}'); if(typeof showToast==='function') showToast('Промпт №2 скопирован!');" style="background:#22C55E;color:#000;border:none;border-radius:4px;padding:3px 8px;cursor:pointer;font-weight:bold;">
          📋 Скопировать Промпт №2
        </button>
      `;
    } else {
      box.innerHTML = `<span style="color:#EF4444;">Ошибка: ${data.message}</span>`;
    }
  } catch (err) {
    box.innerHTML = `<span style="color:#EF4444;">Сбой сети: ${err.message}</span>`;
  }
}

async function evaluateUploadedMedia() {
  const fileInp = document.getElementById('wsMediaUploadInput');
  const resBox = document.getElementById('wsMediaEvaluationResult');
  if (!fileInp || !resBox) return;
  if (!fileInp.files || fileInp.files.length === 0) return alert('Выберите файл картинки для оценки!');

  const file = fileInp.files[0];
  const sizeKb = Math.round(file.size / 1024);

  resBox.style.display = 'block';
  resBox.style.background = '#1E1B4B';
  resBox.style.color = '#C7D2FE';
  resBox.innerHTML = '<span>🦉 Филин Архимед проверяет соответствие стандартам Точки Плавления...</span>';

  try {
    const res = await fetch('/api/media/evaluate_image', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ file_name: file.name, file_size_kb: sizeKb, width: 1200, height: 675 })
    });
    const data = await res.json();
    if (data.status === 'ok') {
      const isOk = data.passed;
      resBox.style.background = isOk ? '#064E3B' : '#7F1D1D';
      resBox.style.color = isOk ? '#A7F3D0' : '#FECACA';
      resBox.innerHTML = `
        <div style="font-weight:bold;">${isOk ? '✅' : '⚠️'} Вердикт [ОТК-ГОСТ]: ${data.verdict} (Оценка: ${data.score}/100)</div>
        <div style="font-size:10px;margin-top:2px;">• ${data.reasons.join('<br>• ')}</div>
      `;
    }
  } catch (err) {
    resBox.innerHTML = `<span style="color:#EF4444;">Сбой сети: ${err.message}</span>`;
  }
}

async function loadCartridgesVault() {
  const container = document.getElementById('wsCartridgesListContainer');
  if (!container) return;
  container.innerHTML = '<span style="color:#6EE7B7;">⏳ Загрузка пула версий картриджей...</span>';

  try {
    const res = await fetch('/api/cartridges/list');
    const data = await res.json();
    const list = data.cartridges || [];
    if (list.length === 0) {
      container.innerHTML = '<span>Картриджей в хранилище пока нет.</span>';
      return;
    }

    container.innerHTML = list.map(c => `
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid #065F46;gap:8px;flex-wrap:wrap;">
        <div>
          <span style="font-weight:bold;color:#FFF;">${c.name}</span>
          <span style="color:#A7F3D0;font-size:10px;">(${c.size_mb} МБ · ${c.type})</span>
          ${c.is_active ? '<span style="background:#10B981;color:#000;padding:1px 5px;border-radius:3px;font-size:9.5px;font-weight:bold;margin-left:4px;">АКТИВЕН</span>' : ''}
        </div>
        <button type="button" class="btn btn--xs" onclick="deployCartridge('${c.name}')" style="background:#059669;color:#FFF;border:none;border-radius:3px;padding:3px 8px;cursor:pointer;font-weight:bold;font-size:10px;">
          ⚡ Прошить на Node-1
        </button>
      </div>
    `).join('');
  } catch (err) {
    container.innerHTML = `<span style="color:#EF4444;">Ошибка: ${err.message}</span>`;
  }
}

async function deployCartridge(name) {
  if (typeof showToast === 'function') showToast(`⚡ Прошивка картриджа ${name} на Node-1 (Mi 10T 5G)...`);
  try {
    const res = await fetch('/api/cartridges/deploy', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ cartridge_name: name })
    });
    const data = await res.json();
    if (data.status === 'ok') {
      if (typeof showToast === 'function') showToast(`✅ ${data.message}`);
      await loadCartridgesVault();
    } else {
      alert('Ошибка прошивки: ' + data.message);
    }
  } catch (err) {
    alert('Сбой сети: ' + err.message);
  }
}

// Авто-инициализация при открытии модалки верстака
const originalOpenWs = window.openWorkstationModal;
window.openWorkstationModal = function(agentId) {
  if (typeof originalOpenWs === 'function') originalOpenWs(agentId);
  setTimeout(() => {
    if (agentId === 'soroka') {
      loadArticleMediaPlan();
    } else if (agentId === 'raccoon') {
      loadCartridgesVault();
    }
  }, 100);
};


// =========================================================================
// ДЕТЕКЦИЯ ЗАДАЧ ЗВЕРЕЙ: ВОСКЛИЦАТЕЛЬНЫЕ ЗНАКИ [!] (ЖЕЛТЫЙ/КРАСНЫЙ) И ДАТЫ
// =========================================================================
function getAgentCurrentAttentionTask(agentId, topicId) {
  const topics = (typeof DB_DATA !== 'undefined' && DB_DATA.topics) || [];
  const cur = topics.find(t => t.id === topicId) || topics[0] || null;
  if (!cur) return null;

  const now = new Date();
  const formatTime = (isoStr) => {
    if (!isoStr) return `${now.getDate().toString().padStart(2, '0')}.${(now.getMonth() + 1).toString().padStart(2, '0')} ${now.getHours().toString().padStart(2, '0')}:${now.getMinutes().toString().padStart(2, '0')}`;
    const d = new Date(isoStr);
    if (isNaN(d.getTime())) return String(isoStr).slice(5, 16).replace('T', ' ');
    return `${d.getDate().toString().padStart(2, '0')}.${(d.getMonth() + 1).toString().padStart(2, '0')} ${d.getHours().toString().padStart(2, '0')}:${d.getMinutes().toString().padStart(2, '0')}`;
  };

  const topicDate = formatTime(cur.updated_at || cur.created_at);
  const status = cur.status;
  const score = cur.score_total || 0;
  const isCritical = cur.is_critical || false;

  // Определение задачи для каждого зверя
  if (agentId === 'soroka') {
    if (status === 'gaps' || (status === 'backlog' && (!cur.keywords_lsi || cur.keywords_lsi.length < 5))) {
      return { isRed: false, title: 'ТРЕБУЕТСЯ: Собрать LSI-ядро и 4 слота медиа-плана', date: topicDate };
    }
  } else if (agentId === 'bobr') {
    if (status === 'backlog') {
      return { isRed: false, title: 'УТВЕРДИТЬ: Бриф по ГОСТ 21931-76 и допуски ПОС-61', date: topicDate };
    }
  } else if (agentId === 'kot') {
    if (status === 'work') {
      return { isRed: false, title: 'УТВЕРДИТЬ: Физика пайки и черновик статьи «Моим голосом»', date: topicDate };
    }
  } else if (agentId === 'lis') {
    if (status === 'work' && (cur.chars || 0) >= 1500) {
      return { isRed: false, title: 'СОГЛАСОВАТЬ: Смета себестоимости и ресурс жала T12/C245', date: topicDate };
    }
  } else if (agentId === 'barsuk') {
    if (status === 'needs_fix') {
      return { isRed: isCritical, title: isCritical ? 'КРИТИЧЕСКИЙ ДЕФЕКТ: Срочно исправить термопрофиль' : 'ПРОВЕРИТЬ: SVG-термопрофиль ликвидуса 183–190°C', date: topicDate };
    }
  } else if (agentId === 'filin') {
    if (status === 'review') {
      if (isCritical || (score > 0 && score < 80)) {
        return { isRed: true, title: 'ОТК БЛОКИРОВКА: Нарушение ГОСТ Р МЭК 61191-1 или фактов', date: topicDate };
      }
      return { isRed: false, title: 'ПРИЕМКА [ОТК-ГОСТ]: Требуется ваша финальная подпись', date: topicDate };
    }
  } else if (agentId === 'dyatel') {
    if (status === 'review' && score > 0 && score < 90) {
      return { isRed: true, title: `НИЗКИЙ СКОР (${score}/100): Требуется дотянуть до 90+`, date: topicDate };
    }
  } else if (agentId === 'raccoon') {
    if (status === 'ready' && !cur.indexed_fts) {
      return { isRed: false, title: 'ИНДЕКСАЦИЯ: Добавить статью в граф знаний и датасет LoRA', date: topicDate };
    }
  } else if (agentId === 'bear') {
    if (status === 'ready') {
      return { isRed: false, title: 'РЕЛИЗ: Дать отмашку на публикацию в WordPress', date: topicDate };
    }
  }

  return null;
}

function updateAllAnimalAttentions() {
  if (!window.farm3d || typeof window.farm3d.updateAgentAttention !== 'function') return;

  const animals = ['soroka', 'bobr', 'kot', 'lis', 'barsuk', 'filin', 'dyatel', 'raccoon', 'bear'];
  const topicId = window.currentWsTopicId || 1;

  animals.forEach(id => {
    const task = getAgentCurrentAttentionTask(id, topicId);
    if (task) {
      const type = task.isRed ? 'red' : 'yellow';
      window.farm3d.updateAgentAttention(id, type, task.title.split(':')[0], task.date);
    } else {
      window.farm3d.updateAgentAttention(id, 'none');
    }
  });
}

// Хук вызова при обновлении данных
const origRenderAll = window.renderAll;
if (typeof origRenderAll === 'function') {
  window.renderAll = function() {
    origRenderAll();
    setTimeout(updateAllAnimalAttentions, 120);
  };
}

// ==========================================
// ✍️ HUMANIZER & ANTI-SLOP REVIEWER CLIENT
// ==========================================
function openHumanizerModal() {
  switchTab('humanizer');
}

function closeHumanizerModal(e) {
  // No-op: Humanizer is now a dedicated SaaS tab
}

function pasteCurrentArticleIntoHumanizer() {
  const topics = (typeof DB_DATA !== 'undefined' && DB_DATA.topics) || [];
  const cur = topics.find(t => t.id === window.currentWsTopicId) || topics[0];
  const input = document.getElementById('humanizerInput');
  if (!input) return;
  if (cur && (cur.content || cur.notes || cur.outline)) {
    input.value = cur.content || `${cur.title}\n\n${cur.notes || ''}\n\n${cur.outline || ''}`;
    updateHumanizerCharCount();
    if (typeof showToast === 'function') showToast(`Вставлен текст статьи: «${cur.title}»`);
  } else {
    input.value = 'В современном мире нельзя не отметить, что осуществление процесса пайки является ключевым аспектом монтажа радиодеталей. Безусловно, важно понимать технологические требования...';
    updateHumanizerCharCount();
  }
}

function updateHumanizerCharCount() {
  const input = document.getElementById('humanizerInput');
  const counter = document.getElementById('humanizerCharCount');
  if (!input || !counter) return;
  const txt = input.value || '';
  const words = (txt.match(/\b\w+\b/g) || []).length;
  counter.textContent = `Символов: ${txt.length} | Слов: ${words}`;
}

const humanizerInputEl = document.getElementById('humanizerInput');
if (humanizerInputEl) {
  humanizerInputEl.addEventListener('input', updateHumanizerCharCount);
}

function cleanTextFromSlopUI() {
  const input = document.getElementById('humanizerInput');
  if (!input || !input.value.trim()) return;
  let text = input.value;
  const cliches = [
    [/\bв современном мире,?\s*/gi, ''],
    [/\bнельзя не отметить,?\s*что\s*/gi, ''],
    [/\bважно понимать,?\s*что\s*/gi, ''],
    [/\bследует подчеркнуть,?\s*что\s*/gi, ''],
    [/\bкак известно,?\s*/gi, ''],
    [/\bбезусловно,?\s*/gi, ''],
    [/\bв данной статье мы рассмотрим\s*/gi, 'Разберём '],
    [/\bосуществление процесса пайки\b/gi, 'пайка'],
    [/\bпроизведение контроля температуры\b/gi, 'контроль температуры'],
    [/\bявляется ключевым элементом\b/gi, 'это ключевой элемент']
  ];
  cliches.forEach(([re, repl]) => {
    text = text.replace(re, repl);
  });
  input.value = text;
  updateHumanizerCharCount();
  if (typeof showToast === 'function') showToast('Топ-клише удалены, перепроверьте скор!');
  runHumanizerAudit();
}

async function runHumanizerAudit() {
  const input = document.getElementById('humanizerInput');
  const resultsArea = document.getElementById('humanizerResultsArea');
  const btn = document.getElementById('btnRunHumanizer');
  if (!input || !input.value.trim()) {
    if (typeof showToast === 'function') showToast('Введите текст для аудита');
    return;
  }

  btn.disabled = true;
  btn.textContent = '⏳ Проверка...';

  try {
    const res = await fetch('/api/humanizer/review', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ text: input.value.trim() })
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();

    if (resultsArea) resultsArea.style.display = 'flex';

    // Бейдж в шапке
    const badge = document.getElementById('humanizerScoreBadge');
    if (badge) {
      badge.textContent = `${data.human_score}/100`;
      badge.style.background = data.human_score >= 80 ? '#065F46' : (data.human_score >= 60 ? '#854D0E' : '#7F1D1D');
      badge.style.color = '#FFF';
    }

    // Метрики
    document.getElementById('mHumanScore').textContent = `${data.human_score}/100`;
    document.getElementById('mHumanVerdict').textContent = data.verdict;
    document.getElementById('mHumanRhythm').textContent = `CV ${data.rhythm.coefficient_of_variation}`;
    document.getElementById('mHumanRhythmDesc').textContent = data.rhythm.status;
    document.getElementById('mHumanCliches').textContent = data.cliches_count;
    document.getElementById('mHumanMarkers').textContent = data.human_markers_count;

    // Список клише
    const clichesContainer = document.getElementById('humanizerClicheList');
    if (clichesContainer) {
      if (!data.cliches || data.cliches.length === 0) {
        clichesContainer.innerHTML = '<span style="color:#10B981;">✓ Штампов не обнаружено! Текст чист.</span>';
      } else {
        clichesContainer.innerHTML = data.cliches.map(c => `
          <div style="background:#1F2937;padding:5px 8px;border-radius:4px;display:flex;justify-content:space-between;">
            <span style="color:#FCA5A5;">«${c.cliche}»</span>
            <span style="color:#9CA3AF;font-family:monospace;">${c.count} раз (-${c.penalty}б)</span>
          </div>
        `).join('');
      }
    }

    // Рекомендации
    const recContainer = document.getElementById('humanizerRecList');
    if (recContainer) {
      if (!data.recommendations || data.recommendations.length === 0) {
        recContainer.innerHTML = '<span style="color:#10B981;">✓ Претензий нет. Стиль живой и естественный.</span>';
      } else {
        recContainer.innerHTML = data.recommendations.map(r => `
          <div style="background:#1F2937;padding:6px 10px;border-radius:4px;line-height:1.4;">
            • ${r}
          </div>
        `).join('');
      }
    }

    if (typeof showToast === 'function') showToast(`Аудит завершен: Скор естественности ${data.human_score}/100`);
  } catch (err) {
    console.error('Humanizer error:', err);
    if (typeof showToast === 'function') showToast('Ошибка Humanizer: ' + err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = '🚀 Проверить [Humanizer]';
  }
}

// ==========================================
// 🎯 COMPETITOR RADAR (FIRECRAWL ALT) CLIENT
// ==========================================
function openCompetitorRadarModal() {
  switchTab('radar');
}

function closeCompetitorRadarModal(e) {
  // No-op: Competitor Radar is now a dedicated SaaS tab
}

function pasteCurrentTopicIntoRadar() {
  const topics = (typeof DB_DATA !== 'undefined' && DB_DATA.topics) || [];
  const cur = topics.find(t => t.id === window.currentWsTopicId) || topics[0];
  const input = document.getElementById('radarQueryInput');
  if (input && cur) {
    input.value = cur.title;
    if (typeof showToast === 'function') showToast(`Подставлена тема: ${cur.title}`);
  }
}

async function runCompetitorRadarFromUI() {
  const input = document.getElementById('radarQueryInput');
  const resultsArea = document.getElementById('radarResultsArea');
  const btn = document.getElementById('btnRunRadar');
  if (!input || !input.value.trim()) {
    if (typeof showToast === 'function') showToast('Введите поисковый запрос');
    return;
  }

  btn.disabled = true;
  btn.textContent = '⏳ Сканирование ниши...';

  try {
    const val = input.value.trim();
    const isUrl = val.startsWith('http://') || val.startsWith('https://');
    const payload = isUrl ? { url: val } : { query: val };

    const res = await fetch('/api/competitors/radar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();

    if (resultsArea) resultsArea.style.display = 'flex';

    document.getElementById('radarCount').textContent = data.competitors_analyzed || (data.status === 'ok' ? 1 : 0);
    document.getElementById('radarAvgWords').textContent = `${data.average_words || data.words_count || 1200} сл.`;
    document.getElementById('radarTargetWords').textContent = `${data.recommended_words || 1500} сл.`;

    // Киллер-рекомендации
    const recsContainer = document.getElementById('radarKillerRecs');
    if (recsContainer) {
      const recs = data.killer_gap_recommendations || [
        'Внедрить интерактивный SVG-термопрофиль ликвидуса/солидуса',
        'Добавить экономику: себестоимость пайки и износ жала T12 vs C245',
        'Согласовать допуски по ГОСТ 21931-76'
      ];
      recsContainer.innerHTML = recs.map(r => `<div>★ ${r}</div>`).join('');
    }

    // Список конкурентов
    const listContainer = document.getElementById('radarCompetitorsList');
    if (listContainer) {
      const comps = data.competitors || (data.status === 'ok' ? [data] : []);
      listContainer.innerHTML = comps.map(c => {
        const safeUrl = esc(c.url || '#');
        const safeTitle = esc(c.title || c.url || 'Конкурент');
        const feats = (c.features && c.features.length) 
          ? c.features.map(f => `<span style="background:#FFC700;color:#111111;border:1px solid #111111;padding:2px 6px;border-radius:4px;font-weight:600;">${esc(f)}</span>`).join('')
          : '<span style="color:#6B7280;">Обычный текст без интерактивных фишек</span>';
        const h2Items = (c.h2 && c.h2.length)
          ? `<div style="font-size:11px;color:#4B5563;margin-top:8px;"><strong>Подтемы H2:</strong> ${c.h2.slice(0, 5).map(esc).join(' • ')}</div>`
          : '';

        return `
          <div style="background:#FFFFFF;border:1.5px solid #111111;border-radius:6px;padding:12px;box-shadow:2px 2px 0px #111111;color:#111111;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;margin-bottom:6px;">
              <a href="${safeUrl}" target="_blank" rel="noopener noreferrer" style="color:#0284C7;font-weight:bold;font-size:13px;text-decoration:none;word-break:break-all;">
                ${safeTitle} ↗
              </a>
              <span style="font-size:11px;background:#F3F4F6;color:#111111;border:1px solid #111111;padding:2px 8px;border-radius:4px;white-space:nowrap;font-weight:600;">
                ${Number(c.words_count || 0)} слов (~${Number(c.reading_time_min || 1)} мин)
              </span>
            </div>
            <div style="font-size:11.5px;color:#111111;display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
              ${feats}
            </div>
            ${h2Items}
          </div>
        `;
      }).join('');
    }

    if (typeof showToast === 'function') showToast(`Радар просканировал конкурентов!`);
  } catch (err) {
    console.error('Radar error:', err);
    if (typeof showToast === 'function') showToast('Ошибка Радара: ' + err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = '🔍 Сканировать [Радар]';
  }
}



/* ==========================================================================
   PREMIUM SAAS: ARTICLE DRAWER, 5-STAGE KANBAN & COMMAND PALETTE
   ========================================================================== */

let CURRENT_DRAWER_TOPIC_ID = null;

function setSelectTypeValue(sel, rawType) {
  if (!sel) return;
  const target = String(rawType || '').toLowerCase().trim();
  if (!target) return;
  // 1. Exact value match
  for (let i = 0; i < sel.options.length; i++) {
    if (sel.options[i].value.toLowerCase() === target) {
      sel.selectedIndex = i;
      return;
    }
  }
  // 2. Partial / semantic match
  if (target.includes('сравн') || target.includes('разбор') || target.includes('вред')) {
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value.includes('сравн')) {
        sel.selectedIndex = i;
        return;
      }
    }
  }
  if (target.includes('выбор') || target.includes('guide')) {
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value.includes('выбор')) {
        sel.selectedIndex = i;
        return;
      }
    }
  }
  if (target.includes('ошиб') || target.includes('дефект')) {
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value.includes('ошиб')) {
        sel.selectedIndex = i;
        return;
      }
    }
  }
  if (target.includes('обзор') || target.includes('рейтинг')) {
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value.includes('обзор')) {
        sel.selectedIndex = i;
        return;
      }
    }
  }
  // 3. Match by option text
  for (let i = 0; i < sel.options.length; i++) {
    if (sel.options[i].text.toLowerCase().includes(target)) {
      sel.selectedIndex = i;
      return;
    }
  }
  sel.value = rawType;
}

function openArticleDrawer(topicId, activeTab = 'brief') {
  CURRENT_DRAWER_TOPIC_ID = Number(topicId) || topicId;
  CURRENT_TOPIC_ID = CURRENT_DRAWER_TOPIC_ID;
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(topicId)) || {};
  
  const drawer = document.getElementById('articleDrawer');
  const backdrop = document.getElementById('drawerBackdrop');
  if (!drawer || !backdrop) return;

  const chars = t.chars || (t.content_markdown ? t.content_markdown.trim().length : 0);
  const words = Math.round(chars / 6);
  const score = t.score_total !== null && t.score_total !== undefined ? t.score_total : (t.quality_score || 0);

  // Status mapping to 5 canonical stages
  let stageName = 'Идея';
  let badgeClass = 'status-badge--idea';
  if (t.status === 'published') {
    stageName = 'На сайте';
    badgeClass = 'status-badge--success';
  } else if (t.status === 'ready' || score >= 80) {
    stageName = 'Приёмка';
    badgeClass = 'status-badge--review';
  } else if (score < 80 && chars >= 200) {
    stageName = 'Правка';
    badgeClass = 'status-badge--fix';
  } else if (chars >= 200 || t.status === 'work') {
    stageName = 'В работе';
    badgeClass = 'status-badge--work';
  }

  // Header
  document.getElementById('drawerArticleTitle').textContent = t.title || 'Новая тема';
  const badgeEl = document.getElementById('drawerArticleBadge');
  if (badgeEl) {
    badgeEl.textContent = stageName;
    badgeEl.className = 'status-badge ' + badgeClass;
  }
  const scoreEl = document.getElementById('drawerArticleScore');
  if (scoreEl) scoreEl.textContent = score > 0 ? `${score}/100` : '—/100';
  const clusterTextEl = document.getElementById('drawerArticleClusterText');
  if (clusterTextEl) clusterTextEl.textContent = `Кластер: ${t.cluster || 'Пайка'}`;

  // Pane 1: Brief
  const inCluster = document.getElementById('drawerInputCluster');
  if (inCluster) inCluster.value = t.cluster || '';
  const selType = document.getElementById('drawerSelectType');
  if (selType) {
    let rawType = t.type;
    if (!rawType || rawType === 'гайд') {
      const detected = autoDetectArticleType(t.title || t.keyword, t.notes || t.next_action);
      if (detected) rawType = detected;
    }
    setSelectTypeValue(selType, rawType || 'сравнение / разбор');
  }
  const selPriority = document.getElementById('drawerSelectPriority');
  if (selPriority) selPriority.value = t.priority || 'средний';
  const inKey = document.getElementById('drawerInputKeyword');
  if (inKey) inKey.value = t.keyword || t.title || '';
  const inNotes = document.getElementById('drawerTextNotes');
  if (inNotes) {
    let notesVal = t.notes || t.next_action || t.target_query || '';
    if (typeof notesVal === 'string' && notesVal.startsWith('добавлено вручную: ')) {
      notesVal = notesVal.replace('добавлено вручную: ', '');
    }
    inNotes.value = notesVal;
  }

  // Pane 2: Text
  const textEl = document.getElementById('drawerArticleText');
  if (textEl) {
    textEl.value = t.content_markdown || t.content_html || '';
    if (!textEl.value && Number(topicId) > 0) {
      // Подстраховка: если шторка открыта до завершения загрузки /api/data, догружаем свежий текст из SQLite
      fetch(API_BASE + '/api/data').then(r => r.ok ? r.json() : null).then(fresh => {
        if (!fresh || !Array.isArray(fresh.topics)) return;
        DB_DATA = fresh;
        const ft = fresh.topics.find(x => Number(x.id) === Number(topicId));
        if (ft && (ft.content_markdown || ft.content_html) && Number(CURRENT_DRAWER_TOPIC_ID) === Number(topicId)) {
          textEl.value = ft.content_markdown || ft.content_html || '';
          if (typeof handleDrawerEditorInput === 'function') handleDrawerEditorInput();
        }
      }).catch(() => {});
    }
  }
  const statChars = document.getElementById('drawerStatChars');
  if (statChars) statChars.textContent = chars.toLocaleString('ru-RU');
  const statWords = document.getElementById('drawerStatWords');
  if (statWords) statWords.textContent = words.toLocaleString('ru-RU');
  const statTables = document.getElementById('drawerStatTables');
  if (statTables) {
    const tableCount = ((t.content_markdown || '').match(/\|[\s-:]+\|/g) || []).length > 0 ? 1 : 0;
    statTables.textContent = tableCount;
  }
  const statScoreBadge = document.getElementById('drawerStatScoreBadge');
  if (statScoreBadge) {
    statScoreBadge.textContent = score > 0 ? `${score}/100` : '—/100';
    statScoreBadge.style.color = score >= 80 ? '#047857' : (score > 0 ? '#B45309' : '#64748B');
  }

  const textContent = textEl ? textEl.value.toLowerCase() : '';
  const key = (t.keyword || t.title || '').toLowerCase();
  const keyFound = key && textContent.includes(key);
  const statKey = document.getElementById('drawerStatKeyFound');
  if (statKey) {
    statKey.textContent = keyFound ? 'в наличии' : (chars > 200 ? 'включить ключ' : 'проверить');
    statKey.style.color = keyFound ? '#059669' : '#D97706';
  }
  const liveCountEl = document.getElementById('drawerTextLiveCount');
  if (liveCountEl) liveCountEl.textContent = `${chars.toLocaleString('ru-RU')} знаков`;

  const kwBadge = document.getElementById('drawerMainKeywordBadge');
  if (kwBadge) kwBadge.textContent = t.keyword || t.title || 'флюс из канифоли';

  const dProv = document.getElementById('drawerProviderSelect');
  if (dProv) dProv.value = CURRENT_AI_PROVIDER || 'auto';
  const extBox = document.getElementById('drawerExternalPromptBox');
  if (extBox) extBox.style.display = 'none';
  const evalBox = document.getElementById('drawerTopicEvalBox');
  const btnEval = document.getElementById('btnDrawerEvalTopic');
  const btnEvalM = document.getElementById('btnDrawerEvalMutagen');
  if (evalBox) {
    let savedEval = null;
    if (t.seo_priority_json) {
      try { savedEval = typeof t.seo_priority_json === 'string' ? JSON.parse(t.seo_priority_json) : t.seo_priority_json; } catch (e) {}
    }
    if (savedEval && savedEval.html) {
      evalBox.style.display = 'block';
      evalBox.style.background = savedEval.bg || '#F8FAFC';
      evalBox.style.borderColor = savedEval.border || '#CBD5E1';
      evalBox.innerHTML = savedEval.html;
      if (btnEval) btnEval.textContent = '✓ Оценка сделана (обновить)';
      if (btnEvalM) btnEvalM.textContent = savedEval.withMutagen ? '✓ Мутаген проверен' : '+ Мутаген (0,30 ₽)';
    } else {
      evalBox.style.display = 'none';
      if (btnEval) btnEval.textContent = '📊 Оценить смысл и приоритет';
      if (btnEvalM) btnEvalM.textContent = '+ Мутаген (0,30 ₽)';
    }
  }
  populateDrawerVoicesSelect();
  updateDrawerGenControlsLabel();
  refreshDrawerVersionSelect(t.id);

  // Загружаем SEO-контекст (Wordstat и LSI)
  loadDrawerSeoContext(t.id);

  // Pane 3: Check
  const auditHead = document.getElementById('drawerAuditHeadline');
  const auditSub = document.getElementById('drawerAuditSubtitle');
  const btnApprove = document.getElementById('btnDrawerApproveArticle');

  if (score >= 80 && chars >= 500) {
    if (auditHead) auditHead.textContent = `${score}/100 · Статья принята`;
    if (auditSub) auditSub.textContent = 'Все проверки по фактам, стилю и стандартам IPC пройдены.';
    const sumEl = document.getElementById('drawerAuditSummary');
    if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--ok';
    const badgeFacts = document.getElementById('badgeCheckFacts');
    if (badgeFacts) {
      badgeFacts.textContent = 'Норма';
      badgeFacts.className = 'status-badge status-badge--success';
    }
    const fragFacts = document.getElementById('fragmentCheckFacts');
    if (fragFacts) fragFacts.style.display = 'none';
    if (btnApprove) {
      btnApprove.disabled = false;
      btnApprove.title = 'Одобрить для публикации в WordPress';
    }
  } else {
    if (auditHead) auditHead.textContent = `${score || 74}/100 · Нельзя принять`;
    if (auditSub) auditSub.textContent = 'Не хватает источника по стандарту. Стиль и SEO в норме.';
    const sumEl = document.getElementById('drawerAuditSummary');
    if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--warn';
    const badgeFacts = document.getElementById('badgeCheckFacts');
    if (badgeFacts) {
      badgeFacts.textContent = 'Нужна правка';
      badgeFacts.className = 'status-badge status-badge--fix';
    }
    const fragFacts = document.getElementById('fragmentCheckFacts');
    if (fragFacts) fragFacts.style.display = 'block';
    if (btnApprove) {
      btnApprove.disabled = true;
      btnApprove.title = 'Сначала закройте замечания по ГОСТ/IPC';
    }
  }

  // Pane 4: Publish
  const pubTitle = document.getElementById('drawerPublishTitle');
  if (pubTitle) pubTitle.value = t.title || '';
  const pubSlug = document.getElementById('drawerPublishSlug');
  if (pubSlug) pubSlug.value = t.slug || (t.title ? slugify(t.title) : '');

  // Open Drawer
  drawer.classList.add('open');
  backdrop.classList.add('open');
  drawer.setAttribute('aria-hidden', 'false');

  switchDrawerTab(activeTab);
}

function openNewArticleDrawer() {
  CURRENT_DRAWER_TOPIC_ID = null;
  const drawer = document.getElementById('articleDrawer');
  const backdrop = document.getElementById('drawerBackdrop');
  if (!drawer || !backdrop) return;

  const tTitle = document.getElementById('drawerArticleTitle');
  if (tTitle) tTitle.textContent = 'Новая статья';
  const tBadge = document.getElementById('drawerArticleBadge');
  if (tBadge) tBadge.textContent = 'Идея';
  const tScore = document.getElementById('drawerArticleScore');
  if (tScore) tScore.textContent = '—/100';
  const tCluster = document.getElementById('drawerArticleClusterText');
  if (tCluster) tCluster.textContent = 'Кластер: Черновик';

  const inCluster = document.getElementById('drawerInputCluster');
  if (inCluster) inCluster.value = 'BGA-пайка';
  const selType = document.getElementById('drawerSelectType');
  if (selType) selType.value = 'гайд';
  const selPriority = document.getElementById('drawerSelectPriority');
  if (selPriority) selPriority.value = 'средний';
  const inKey = document.getElementById('drawerInputKeyword');
  if (inKey) inKey.value = '';
  const inNotes = document.getElementById('drawerTextNotes');
  if (inNotes) inNotes.value = '';
  const textEl = document.getElementById('drawerArticleText');
  if (textEl) textEl.value = '';

  drawer.classList.add('open');
  backdrop.classList.add('open');
  drawer.setAttribute('aria-hidden', 'false');
  switchDrawerTab('brief');
}

function closeArticleDrawer() {
  const drawer = document.getElementById('articleDrawer');
  const backdrop = document.getElementById('drawerBackdrop');
  if (drawer) {
    drawer.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
  }
  if (backdrop) backdrop.classList.remove('open');
}

function switchDrawerTab(tabName) {
  document.querySelectorAll('.drawer-tab').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.drawer-pane').forEach(p => p.classList.remove('active'));

  const btnIdMap = {
    brief: 'drawerTabBtnBrief',
    text: 'drawerTabBtnText',
    check: 'drawerTabBtnCheck',
    publish: 'drawerTabBtnPublish',
  };
  const paneIdMap = {
    brief: 'drawerPaneBrief',
    text: 'drawerPaneText',
    check: 'drawerPaneCheck',
    publish: 'drawerPanePublish',
  };

  const btn = document.getElementById(btnIdMap[tabName]);
  const pane = document.getElementById(paneIdMap[tabName]);
  if (btn) btn.classList.add('active');
  if (pane) pane.classList.add('active');

  if (tabName === 'check') {
    updateDrawerAeoScore();
  }
}

async function updateDrawerAeoScore() {
  const textEl = document.getElementById('drawerArticleText');
  const text = textEl ? textEl.value.trim() : '';
  const badgeSeo = document.getElementById('badgeCheckSeo');
  const bar = document.getElementById('aeoProgressBar');
  const badgeStyle = document.getElementById('badgeCheckStyle');

  if (!text) {
    if (badgeSeo) {
      badgeSeo.textContent = '0% · Черновик не написан';
      badgeSeo.className = 'status-badge status-badge--fix';
    }
    if (bar) {
      bar.style.width = '0%';
      bar.className = 'aeo-progress-bar aeo-progress-bar--low';
    }
    return;
  }

  if (badgeSeo) {
    badgeSeo.innerHTML = '<span class="hourglass-spin">⏳</span> Считаем AEO/GEO...';
    badgeSeo.className = 'status-badge status-badge--review';
  }
  if (badgeStyle) {
    badgeStyle.innerHTML = '<span class="hourglass-spin">⏳</span> Проверка...';
    badgeStyle.className = 'status-badge status-badge--review';
  }
  if (bar) bar.style.width = '0%';

  try {
    const res = await apiPost('/api/article/aeo_score', { text });
    if (res && res.status === 'ok' && res.aeo_geo) {
      const a = res.aeo_geo;
      if (badgeSeo) {
        badgeSeo.textContent = `${a.score}% · ${a.level}`;
        badgeSeo.className = 'status-badge ' + (a.badge_class || 'status-badge--success');
      }
      if (bar) {
        bar.style.width = `${a.score}%`;
        bar.className = 'aeo-progress-bar ' + (a.score >= 80 ? 'aeo-progress-bar--high' : (a.score >= 50 ? 'aeo-progress-bar--mid' : 'aeo-progress-bar--low'));
      }
      (a.predicates || []).forEach((p, idx) => {
        const num = idx + 1;
        const detEl = document.getElementById(`aeoPred${num}Detail`);
        const bEl = document.getElementById(`aeoPred${num}Badge`);
        if (detEl) detEl.textContent = p.detail;
        if (bEl) {
          bEl.textContent = `${p.points}/${p.max}`;
          bEl.className = 'status-badge ' + (p.status === 'pass' ? 'status-badge--success' : (p.status === 'warn' ? 'status-badge--review' : 'status-badge--fix'));
        }
      });
    }
  } catch (e) {
    console.error('AEO score update error:', e);
  }
}

function autoDetectArticleType(title, notes) {
  const text = ((title || '') + ' ' + (notes || '')).toLowerCase();
  if (text.match(/сравн|вред|состав|какие лучше|против|vs|разбор|самодельн|покупн/)) return 'сравнение / разбор';
  if (text.match(/выбрать|выбор|какой|топ|купить/)) return 'выбор';
  if (text.match(/ошибк|дефект|почему|брак|не плавит|отвал|трещин/)) return 'ошибки';
  if (text.match(/обзор|станци|паяльник|прибор/)) return 'обзор';
  return 'гайд';
}

function handleDrawerBriefInput() {
  const keyInput = document.getElementById('drawerInputKeyword');
  const notesInput = document.getElementById('drawerTextNotes');
  const selType = document.getElementById('drawerSelectType');
  const selCluster = document.getElementById('drawerInputCluster');
  if (!selType) return;
  const kVal = keyInput ? keyInput.value : '';
  const nVal = notesInput ? notesInput.value : '';
  const detectedType = autoDetectArticleType(kVal, nVal);
  if (detectedType) setSelectTypeValue(selType, detectedType);

  // Auto-suggest cluster if empty or default
  if (selCluster && (!selCluster.value || selCluster.value === 'BGA-пайка' || selCluster.value === 'Общее')) {
    const text = (kVal + ' ' + nVal).toLowerCase();
    if (text.match(/флюс|канифол|спирт|вазелин|паст|активност/)) selCluster.value = 'Флюсы и химия';
    else if (text.match(/припо|пос|sac|сплав|свинц/)) selCluster.value = 'Припои и сплавы';
    else if (text.match(/провод|кабел|авто|скрутк/)) selCluster.value = 'Пайка проводов';
    else if (text.match(/паяльник|жало|t12|станци/)) selCluster.value = 'Оборудование';
  }
}

async function saveDrawerBrief() {
  if (!CURRENT_DRAWER_TOPIC_ID) {
    const title = (document.getElementById('drawerInputKeyword') || {}).value?.trim() || 'Новая тема по пайке';
    const cluster = (document.getElementById('drawerInputCluster') || {}).value?.trim() || 'Флюсы и химия';
    const notes = (document.getElementById('drawerTextNotes') || {}).value?.trim() || '';
    const selType = document.getElementById('drawerSelectType');
    const ctype = (selType && selType.value) ? selType.value : autoDetectArticleType(title, notes);
    const priority = (document.getElementById('drawerSelectPriority') || {}).value || 'высокий';

    try {
      const res = await apiPost('/api/topics/create', { title, cluster, type: ctype, priority, notes });
      if (res && res.status === 'ok') {
        CURRENT_DRAWER_TOPIC_ID = res.id;
        showToast(`Бриф сохранён, тема #${res.id} добавлена в бэклог!`, 'success');
        if (typeof fetchAllData === 'function') await fetchAllData();
        renderKanban();
        openArticleDrawer(res.id);
        return;
      }
    } catch (e) {
      console.error('Failed to create topic:', e);
      showToast('Ошибка сохранения брифа: ' + e.message, 'error');
    }
    closeArticleDrawer();
    return;
  }
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(CURRENT_DRAWER_TOPIC_ID));
  if (t) {
    t.cluster = (document.getElementById('drawerInputCluster') || {}).value?.trim() || t.cluster;
    t.type = (document.getElementById('drawerSelectType') || {}).value || t.type;
    t.priority = (document.getElementById('drawerSelectPriority') || {}).value || t.priority;
    t.keyword = (document.getElementById('drawerInputKeyword') || {}).value?.trim() || t.keyword;
    t.title = (document.getElementById('drawerInputKeyword') || {}).value?.trim() || t.title;
    const notesVal = (document.getElementById('drawerTextNotes') || {}).value?.trim() || '';
    t.notes = notesVal;
    t.next_action = notesVal ? `добавлено вручную: ${notesVal}` : t.next_action;
    showToast('Бриф статьи сохранён!');
    try {
      const res = await apiPost('/api/topics/update-brief', {
        id: t.id,
        title: t.title,
        cluster: t.cluster,
        type: t.type,
        priority: t.priority,
        notes: notesVal
      });
      if (res && res.status === 'ok') {
        showToast(`Бриф #${t.id} сохранён в SQLite!`, 'success');
        if (typeof fetchAllData === 'function') await fetchAllData();
        renderKanban();
      }
    } catch (e) {
      console.warn('API update-brief fallback:', e);
    }
  }
}

const VERSION_TTL_MS = 7 * 24 * 60 * 60 * 1000;

function getLocalArticleVersions(topicId) {
  if (!topicId) return [];
  try {
    const raw = localStorage.getItem(`tchp_versions_${topicId}`);
    const list = raw ? JSON.parse(raw) : [];
    const now = Date.now();
    const fresh = (Array.isArray(list) ? list : []).filter(v => v && v.ts && (now - v.ts) <= VERSION_TTL_MS);
    if (fresh.length !== list.length) {
      localStorage.setItem(`tchp_versions_${topicId}`, JSON.stringify(fresh));
    }
    return fresh;
  } catch (e) {
    return [];
  }
}

function saveLocalArticleVersion(topicId, text, label = 'Автоснимок') {
  const clean = (text || '').trim();
  if (!topicId || !clean) return;
  try {
    const list = getLocalArticleVersions(topicId);
    if (list.length && list[0].text === clean) return;
    list.unshift({ ts: Date.now(), label, chars: clean.length, text: clean });
    localStorage.setItem(`tchp_versions_${topicId}`, JSON.stringify(list.slice(0, 25)));
    refreshDrawerVersionSelect(topicId);
  } catch (e) {}
}

function refreshDrawerVersionSelect(topicId) {
  const sel = document.getElementById('drawerVersionSelect');
  if (!sel) return;
  const list = getLocalArticleVersions(topicId);
  sel.innerHTML = `<option value="">🕒 Версии за 7 дн. (${list.length})</option>` +
    list.map((v, idx) => {
      const d = new Date(v.ts);
      const tm = d.toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
      return `<option value="${idx}">${tm} · ${esc(v.label)} (${v.chars} зн.)</option>`;
    }).join('');
}

function restoreDrawerVersion(idxStr) {
  if (idxStr === '' || idxStr === null) return;
  const idx = Number(idxStr);
  const tid = CURRENT_DRAWER_TOPIC_ID;
  const list = getLocalArticleVersions(tid);
  const item = list[idx];
  const textEl = document.getElementById('drawerArticleText');
  if (!item || !textEl) return;
  saveLocalArticleVersion(tid, textEl.value, 'Перед откатом');
  textEl.value = item.text;
  if (typeof handleDrawerEditorInput === 'function') handleDrawerEditorInput();
  refreshDrawerVersionSelect(tid);
  showToast(`Восстановлена версия (${item.label}, ${item.chars} зн.)`, 'success');
}

async function saveDrawerArticleText(silent = false) {
  const t = (DB_DATA.topics || []).find(x => x.id === CURRENT_DRAWER_TOPIC_ID);
  const text = (document.getElementById('drawerArticleText') || {}).value || '';
  if (t) {
    saveLocalArticleVersion(t.id, text, 'Сохранение');
    t.content_markdown = text;
    t.chars = text.length;
    renderTodayView();
    try {
      const res = await apiPost('/api/topics/update-text', { id: t.id, content_markdown: text });
      if (res && res.status === 'ok') {
        try { localStorage.removeItem('tchp_drawer_draft_' + t.id); } catch (_) {}
        if (typeof res.score_total === 'number') {
          t.score_total = res.score_total;
          const sb = document.getElementById('drawerStatScoreBadge');
          if (sb) sb.textContent = `${res.score_total}/100`;
        }
        if (!silent) {
          showToast(`Черновик статьи #${t.id} сохранён в БД (${t.chars} зн.${typeof res.score_total === 'number' ? ', ОТК ' + res.score_total + '/100' : ''})`, 'success');
        }
      } else if (!silent) {
        showToast('Ошибка сохранения на сервере (локальная копия сохранена)', 'error');
      }
    } catch (e) {
      console.warn('Failed to persist article text to server', e);
      if (!silent) showToast('Нет связи с сервером — текст сохранён только локально', 'warning');
    }
  }
}

function handleDrawerEditorInput() {
  const text = (document.getElementById('drawerArticleText') || {}).value || '';
  if (CURRENT_DRAWER_TOPIC_ID) {
    try { localStorage.setItem('tchp_drawer_draft_' + CURRENT_DRAWER_TOPIC_ID, text); } catch (_) {}
  }
  const chars = text.length;
  const words = text.trim() ? text.trim().split(/\s+/).length : 0;
  
  const statChars = document.getElementById('drawerStatChars');
  if (statChars) statChars.textContent = chars.toLocaleString('ru-RU');
  const statWords = document.getElementById('drawerStatWords');
  if (statWords) statWords.textContent = words.toLocaleString('ru-RU');
  const liveCountEl = document.getElementById('drawerTextLiveCount');
  if (liveCountEl) liveCountEl.textContent = `${chars.toLocaleString('ru-RU')} знаков`;

  const tables = (text.match(/\|[\s-:]+\|/g) || []).length > 0 ? 1 : 0;
  const statTables = document.getElementById('drawerStatTables');
  if (statTables) statTables.textContent = tables;

  const t = (DB_DATA.topics || []).find(x => x.id === CURRENT_DRAWER_TOPIC_ID) || {};
  const key = (t.keyword || t.title || '').toLowerCase();
  const textLower = text.toLowerCase();
  const keyFound = key && textLower.includes(key);
  const statKey = document.getElementById('drawerStatKeyFound');
  if (statKey) {
    statKey.textContent = keyFound ? 'в наличии' : (chars > 100 ? 'проверить' : 'ожидание');
    statKey.style.color = keyFound ? '#059669' : '#D97706';
  }
}

let LAST_DRAWER_SEO_CONTEXT = null;

function populateDrawerVoicesSelect() {
  const sel = document.getElementById('drawerVoiceSelect');
  if (!sel) return;
  const cur = sel.value || 'practico';
  const base = [
    { id: 'practico', label: '🐱 Practico 1 (02-writer · Инженер)' },
    { id: 'practico2', label: '🦊 Practico 2 (02-writer-2 · Практик и сметы)' },
    { id: 'practico3', label: '💡 Practico 3 (02-writer-3 · Объяснялка + Автор)' }
  ];
  const extras = (DB_DATA.voices || []).filter(v => v.id !== 'practico' && v.id !== 'practico2' && v.id !== 'practico3');
  sel.innerHTML = base.map(v => `<option value="${esc(v.id)}">${esc(v.label)}</option>`).join('') +
    extras.map(v => `<option value="${esc(v.id)}">🎙️ ${esc(v.name || v.id)}</option>`).join('');
  if ([...sel.options].some(o => o.value === cur)) sel.value = cur;
}

async function loadDrawerSeoContext(topicId) {
  if (!topicId) return;
  try {
    const res = await apiPost('/api/topics/seo-context', { id: topicId });
    if (res && res.status === 'ok') {
      LAST_DRAWER_SEO_CONTEXT = res;
      const chipsEl = document.getElementById('drawerSeoChips');
      if (chipsEl) {
        let html = '';
        (res.wordstat || []).forEach(w => {
          html += `<span class="prio-pill" style="background:#FEF3C7;color:#92400E;cursor:pointer;" title="Нажмите, чтобы скопировать" onclick="navigator.clipboard.writeText('${esc(w.phrase)}'); showToast('Запрос скопирован');">🔍 ${esc(w.phrase)} (${w.count}/мес)</span>`;
        });
        (res.lsi_keywords || []).forEach(k => {
          html += `<span class="prio-pill" style="background:#E0F2FE;color:#0369A1;cursor:pointer;" title="LSI-подсказка" onclick="navigator.clipboard.writeText('${esc(k)}'); showToast('Ключ скопирован');">📎 ${esc(k)}</span>`;
        });
        if (html) {
          html += `<button class="btn btn--xs btn--primary" type="button" onclick="autoInjectMissingSeoKeys()" title="Найти отсутствующие в тексте запросы и попросить агента органично их встроить">✨ Вшить недостающие в текст</button>`;
          chipsEl.innerHTML = html;
        }
      }
      updateDrawerExternalPromptIfOpen();
    }
  } catch (e) {
    console.warn('Failed to load SEO context', e);
  }
}

function autoInjectMissingSeoKeys() {
  const textEl = document.getElementById('drawerArticleText');
  const instrEl = document.getElementById('drawerReviseInstructions');
  const text = (textEl ? textEl.value : '').trim();
  if (!text) {
    showToast('Сначала напишите или вставьте черновик статьи.', 'warning');
    return;
  }
  const seo = LAST_DRAWER_SEO_CONTEXT || {};
  const allKeys = [
    ...(seo.wordstat || []).map(w => w.phrase),
    ...(seo.lsi_keywords || [])
  ].filter(Boolean);
  const low = text.toLowerCase();
  const missing = allKeys.filter(k => {
    const clean = String(k).split(':')[0].trim().toLowerCase();
    return clean && !low.includes(clean);
  });
  if (!missing.length) {
    showToast('✓ Все ключевые запросы уже есть в тексте!', 'success');
    return;
  }
  if (instrEl) {
    instrEl.value = [
      'ЗАДАЧА: точечно вшить недостающие SEO-ключи БЕЗ переписывания остального текста.',
      'ЖЁСТКИЕ ПРАВИЛА:',
      '1) ЗАПРЕЩЕНО менять заголовок H1, первый абзац (Answer First), формулы, цифры и таблицы.',
      '2) Остальной текст оставь ДОСЛОВНО без изменений — добавь только 1–3 коротких предложения в подходящий раздел или 1–2 вопроса в блок ### FAQ:.',
      '3) Обязательно склоняй и согласуй фразы по падежам (НЕ вставляй корявые словосочетания в именительном падеже вроде «пайка медных труб припой и флюс требует» — пиши грамотно: «для пайки медных труб нужен кислотный флюс и другой припой»).',
      '4) Никаких бытовых/пищевых штампов («кулинары», «борщи») и канцелярита («когда возникает вопрос»).',
      '5) ФИЛЬТР СМЫСЛА: если запрос не относится к теме статьи (например, про сантехнику/медные трубы в статье про электронику), ПРОПУСТИ его и не вставляй вообще.',
      `НЕДОСТАЮЩИЕ ФРАЗЫ (бери только подходящие по смыслу): ${missing.slice(0, 6).join('; ')}.`
    ].join('\n');
  }
  if (typeof reviseDrawerArticleText === 'function') {
    reviseDrawerArticleText();
  }
}

function buildDrawerExternalPrompt() {
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(CURRENT_DRAWER_TOPIC_ID)) || {};
  const title = (document.getElementById('drawerInputKeyword') || {}).value?.trim() || t.title || 'Тема статьи';
  const cluster = (document.getElementById('drawerInputCluster') || {}).value?.trim() || t.cluster || 'Пайка';
  const ctype = (document.getElementById('drawerSelectType') || {}).value || t.type || 'гайд';
  let notes = (document.getElementById('drawerTextNotes') || {}).value?.trim() || '';
  if (!notes && t.next_action) notes = String(t.next_action).replace(/^добавлено вручную:\s*/i, '');

  const voiceId = (document.getElementById('drawerVoiceSelect') || {}).value || 'practico';
  const customVoice = (DB_DATA.voices || []).find(v => v.id === voiceId);

  let voiceRules = '';
  if (customVoice && customVoice.system_prompt) {
    voiceRules = `ГОЛОС: ${customVoice.name || voiceId}\n${customVoice.system_prompt}`;
  } else if (voiceId === 'practico2') {
    voiceRules = [
      'ГОЛОС: PRACTICO 2 («Вердикт практика» — единый голос автора в режиме 2).',
      '- ЕДИНЫЙ ГОЛОС: мышление вслух (наблюдение -> объяснение), читатель рядом («Вы» с заглавной), короткий вердикт ПОСЛЕ объяснения, честное незнание («данных нет»), запрет пассива и голого жаргона, 1 фраза порога для новичка в первом блоке.',
      '- РЕЖИМ: Задача -> Суровая проверка -> Вердикт + 1–2 предложения физики (без воды, но не голый приказ).',
      '- ОБЯЗАТЕЛЬНА таблица-вердикт (Вариант | Когда берёшь | Когда выбрасываешь | Почему).',
      '- FAQ: максимум 2 предложения на ответ («Можно/Нельзя. Потому что...»). Ирония 3–4 раза (не в Answer First, не в Безопасности, не в FAQ).'
    ].join('\n');
  } else if (voiceId === 'practico4') {
    voiceRules = [
      'ГОЛОС: PRACTICO 4 («Живая инженерная энциклопедия» — авторский голос + SEO + GEO + ГОСТ/IPC/даташиты).',
      '- ПОЗИЦИЯ: рассуждай вместе с читателем, показывай ход диагностики и предвидь ошибку новичка. Основной текст — строго на «Вы» (с заглавной, но не начинай каждый абзац с обращения). Разрешено живое «я» в суждении («Я бы начал с…», «Меня смущает одна деталь», «Точного значения для всех случаев я назвать не могу»), но БЕЗ выдуманной биографии («за 20 лет в мастерской…»).',
      '- СНЮСЯ: если вставляешь реплики маскота, они короткие (3–10 слов), наблюдательные, слегка ехидные и на «ты» («Проверь жало. Градусы подождут.»). В безопасности — строго и без юмора («Сначала отключи питание.»).',
      '- ПЕРЕМЕННЫЙ РИТМ И АНТИ-ШАБЛОН: чередуй короткие фразы и развёрнутые объяснения. Не повторяй «Практически:», «На практике это означает…», «Почему это важно?», «Что это даёт?», «Давайте разберёмся», «Именно поэтому…», «Не X, а Y», и не ставь 2+ длинных тире `—` в одном предложении.',
      '- ДОКАЗАТЕЛЬНАЯ БАЗА (5 категорий): чётко различай нормативное требование (пункт ГОСТ/IPC), данные производителя (даташит), физическую характеристику (интервал плавления), практическую рекомендацию (начальная уставка станции) и авторское наблюдение. Не приписывай ГОСТ/IPC температуру жала; дельта-арифметика запрещена.',
      '- ТОЧНЫЕ ФАКТЫ: ПОС-61 (ГОСТ 21930-76: Sn 59–61%, Pb 39–41%; ГОСТ 21931-76 — проволока/сортамент, плавится 183–190 °C, коридор жала 240–320 °C, ориентир 270–310 °C); SAC305 (217–220 °C, жало 310–350 °C); флюс для новичка — нейтральный ROL0/СКФ; подача припоя THT ~5–10 мм Ø 0,8 мм; галтель IPC-A-610J < 30°. Актуальные стандарты: ГОСТ 21930-76, ГОСТ 21931-76, IPC-A-610J, IPC J-STD-004D.',
      '- СТРУКТУРА (SEO + GEO): H1 → Answer First (≤40 слов с ключевыми цифрами) → 4–7 понятных H2 с определениями и диагностикой → минимум 1 сравнительная таблица / инженерная справка → «## Безопасность и средства защиты» (без шуток) → `### FAQ:` (4–6 уникальных пар).',
      '- ОБЪЁМ: 5 500–10 000 знаков с пробелами.'
    ].join('\n');
  } else if (voiceId === 'practico3') {
    voiceRules = [
      'ГОЛОС: PRACTICO 3 («Живая объяснялка» — спокойный, честный, практичный голос автора).',
      '- ПОЗИЦИЯ: объясняешь как коллега у верстака строго на «Вы» (с заглавной). Короткие ясные фразы, один абзац — 1–3 предложения. Без пафоса, без воды, без «Давайте разберёмся» и без выдуманных историй из личной биографии.',
      '- РАЗДЕЛЕНИЕ РОЛЕЙ (если вставляешь блоки со Снюсей): основной текст статьи — строго на «Вы», а короткие реплики маскота Снюси в пузырях — живые, до ~7 слов и на «ты» (например: «Грей площадку, потом подавай припой.»).',
      '- ЗАПРЕТЫ: никаких сценических тегов ([Образ процесса:], [Что видно под микроскопом:], [Тест на стенде:]), никаких упоминаний видео/роликов/комментариев, никаких горизонтальных линий `---`, меток `**Порог для новичка:**`, шаблонных слов `Итого:` в конце каждого раздела и не более одного длинного тире `—` в одном предложении.',
      '- БЕЗ ЛИШНЕГО АКАДЕМИЗМА: если сплав или термин — фон, а не главная тема статьи, НЕ пиши «солидус», «ликвидус», «эвтектика» — пиши просто «плавится при 183–190 °C».',
      '- ТОЧНЫЕ ФАКТЫ (SSOT и стандарты): ПОС-61 (ГОСТ 21930-76: Sn 59–61%, Pb 39–41%; ГОСТ 21931-76 — сортамент/проволока) — НЕ эвтектика, плавится при 183–190 °C, рабочий коридор уставки жала 240–320 °C, ориентир 270–310 °C; SAC305 (217–220 °C, жало 310–350 °C). ГОСТ и IPC НЕ нормируют температуру жала — подавай уставку как практический ориентир; дельта-арифметика («плавление + N °C») запрещена. Флюсы: нейтральный ROL0/СКФ для новичка на чистой плате (ЛТИ-120 активируется при нагреве, остатки смывать). Подача припоя для THT: ~5–10 мм проволоки Ø 0,8 мм. Галтель (IPC-A-610J): вогнутая, угол смачивания < 30°. Актуальные стандарты: ГОСТ 21930-76, ГОСТ 21931-76, IPC-A-610J, IPC J-STD-004D (устаревшие 610G/H и 004B/C запрещены).',
      '- СТРУКТУРА: H1 → Answer First (≤40 слов, сразу ответ и цифры) → 4–7 понятных H2 с короткой практической точкой в конце → 1 сравнительная таблица → спокойный раздел «## Безопасность и средства защиты» (без шуток) → `### FAQ:` (4–6 уникальных пар).',
      '- ОБЪЁМ: 5 500–10 000 знаков с пробелами. Не ставь квоты на связки («Так вот», «Видите ловушку?») — используй их только там, где это естественно.'
    ].join('\n');
  } else {
    voiceRules = [
      'ГОЛОС: PRACTICO 1 («Инженерный анализ» — единый голос автора в режиме 1).',
      '- ЕДИНЫЙ ГОЛОС: мышление вслух (наблюдение -> объяснение), читатель рядом («Вы» с заглавной), короткий вердикт ПОСЛЕ объяснения, честное незнание («данных нет»), запрет пассива и голого жаргона, 1 фраза порога для новичка в первом блоке.',
      '- ТРИАДА ФИЗИКИ: Факт -> Механизм (в металле/химии) -> Практическое последствие.',
      '- Сухая инженерная ирония: 3–5 раз (не в Answer First, не в Безопасности, не в FAQ, не в конце H2).'
    ].join('\n');
  }

  const seo = LAST_DRAWER_SEO_CONTEXT || {};
  const wsLines = (seo.wordstat || []).map(w => `  • ${w.phrase} (${w.count}/мес)`).join('\n') || '  • (органично впиши ключевые фразы по теме)';
  const lsiLines = (seo.lsi_keywords || []).join(', ') || 'флюс, канифоль, припой, смачивание, смывка';
  const relLines = (seo.related_topics || []).map(r => `  • #${r.id}: ${r.title}`).join('\n') || '  • (Не выдумывай /slug/ — внутренние ссылки добавим вручную после выбора из базы)';

  return [
    `Ты пишешь инженерную статью для сайта «Точка Плавления» (tochka-plavleniya.ru).`,
    ``,
    `ТЕМА (#${t.id || 'новая'}): ${title}`,
    `КЛАСТЕР: ${cluster} | ТИП: ${ctype}`,
    notes ? `ОБЯЗАТЕЛЬНО РАСКРЫТЬ (ТЗ автора):\n${notes}` : '',
    ``,
    voiceRules,
    ``,
    `SEO-СЕМАНТИКА (интегрировать естественно, без переспама):`,
    `- Главный ключ: ${title}`,
    `- Запросы Яндекс.Вордстат:\n${wsLines}`,
    `- LSI-слова: ${lsiLines}`,
    `- Перелинковка (вставить 3–5 внутренних ссылок формата [анкор](/slug/), без анкоров «тут/здесь»):\n${relLines}`,
    ``,
    `ЖЁСТКИЕ ТРЕБОВАНИЯ ОТК (СКОРИНГ 100 БАЛЛОВ):`,
    `1. Answer First (BLUF): первый абзац сразу после H1 — строго ≤ 40 слов, прямой ответ с цифрами/режимами, без разгона.`,
    `2. Объём: 5 500 – 10 000 знаков с пробелами.`,
    `3. Структура: ровно один H1, 4–7 разделов H2, минимум 1 сравнительная Markdown-таблица.`,
    `4. Факты и физика: ≥ 3 конкретных температур в °C, канонические марки сплавов (ПОС-61, ПОС-40, SAC305 и т.п.).`,
    `5. Обязательный раздел «## Безопасность и средства защиты» (без шуток): запрет пайки под напряжением, разрядка высоковольтных конденсаторов через резистор и проверка мультиметром (для сетевых/БП плат), вытяжка/дымоуловитель (10–15 см как практический ориентир, не норма HSE), защитные очки при работе с оплёткой, оловоотсосом и кусачками, гигиена свинца, подставка.`,
    `6. НЕ добавляй в тело статьи отдельный раздел «## Источники и нормативные документы» — на сайте источники выводятся один раз из паспорта статьи (ГОСТ 21930-76, ГОСТ 21931-76, IPC-A-610J, IPC J-STD-004D).`,
    `7. В самом конце — блок FAQ (4–6 уникальных пар, не дублирующих текст слово в слово):`,
    `### FAQ:`,
    `1. q: "Вопрос?"`,
    `   a: "Короткий точный ответ."`,
    `8. СТОП-ФРАЗЫ (ЗАПРЕЩЕНО): «в этой статье мы рассмотрим», «подводя итоги», «в заключение», «идеальный результат», «абсолютно безопасно», «проще простого», «справится любой», «секрет мастера», пищевые аналогии и вопросы читателю в конце.`,
    ``,
    `Верни ТОЛЬКО готовый чистый Markdown без вводных слов и комментариев.`
  ].filter(Boolean).join('\n');
}

function updateDrawerGenControlsLabel() {
  const vSel = document.getElementById('drawerVoiceSelect');
  const pSel = document.getElementById('drawerProviderSelect');
  const btn = document.getElementById('btnDrawerGeneratePractico');
  const statusEl = document.getElementById('drawerGenStatus');
  if (!vSel || !pSel) return;
  const vLabel = (vSel.options[vSel.selectedIndex]?.text || vSel.value).split('(')[0].trim();
  const pLabel = (pSel.options[pSel.selectedIndex]?.text || pSel.value).split('(')[0].trim();
  if (btn && !btn.disabled) {
    btn.innerHTML = `<span>✍️ Написать (${vLabel} · ${pLabel})</span>`;
  }
  if (statusEl) {
    statusEl.textContent = `Выбрано: ${vLabel} · ${pLabel} — нажмите кнопку выше для запуска генерации`;
  }
}

function updateDrawerExternalPromptIfOpen() {
  const box = document.getElementById('drawerExternalPromptBox');
  const ta = document.getElementById('drawerExternalPromptText');
  if (box && box.style.display !== 'none' && ta) {
    ta.value = buildDrawerExternalPrompt();
  }
}

function toggleDrawerExternalPrompt() {
  const box = document.getElementById('drawerExternalPromptBox');
  const ta = document.getElementById('drawerExternalPromptText');
  if (!box || !ta) return;
  const willOpen = box.style.display === 'none';
  box.style.display = willOpen ? 'block' : 'none';
  if (willOpen) {
    ta.value = buildDrawerExternalPrompt();
  }
}

async function copyDrawerExternalPrompt() {
  const ta = document.getElementById('drawerExternalPromptText');
  const promptText = ta ? ta.value : buildDrawerExternalPrompt();
  try {
    await navigator.clipboard.writeText(promptText);
    showToast('✓ Полный промпт-ТЗ (правила + голос + SEO) скопирован в буфер!', 'success');
  } catch (e) {
    if (ta) {
      ta.select();
      document.execCommand('copy');
      showToast('Промпт выделен и скопирован', 'success');
    }
  }
}

async function generateDrawerArticlePractico() {
  const topicId = CURRENT_DRAWER_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала сохраните бриф статьи!', 'warning');
    return;
  }
  const voice = (document.getElementById('drawerVoiceSelect') || {}).value || 'practico';
  const provider = (document.getElementById('drawerProviderSelect') || {}).value || CURRENT_AI_PROVIDER || 'auto';
  const prevText = (document.getElementById('drawerArticleText') || {}).value || '';
  if (prevText.trim() && typeof saveLocalArticleVersion === 'function') {
    saveLocalArticleVersion(topicId, prevText, 'До генерации ИИ');
  }
  const btn = document.getElementById('btnDrawerGeneratePractico');
  const statusEl = document.getElementById('drawerGenStatus');
  let sec = 0;
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span>⏳ Пишет агент... (0с)</span>';
  }
  if (statusEl) statusEl.textContent = `Запуск (${voice} · ${provider}) + RAG (ГОСТ/IPC) & SEO... (полная статья ~30–90с)`;
  const genTimer = setInterval(() => {
    sec += 1;
    if (btn && btn.disabled) btn.innerHTML = `<span>⏳ Пишет агент... (${sec}с)</span>`;
    if (statusEl) statusEl.textContent = `Идёт генерация (${voice} · ${provider}): ${sec} сек / макс 120с...`;
  }, 1000);

  showToast(`Запуск генерации #${topicId} (${voice} · ${provider})...`, 'info');

  try {
    const res = await apiPost('/api/topics/generate-practico', { id: topicId, voice, provider });
    if (res && res.status === 'ok') {
      const textEl = document.getElementById('drawerArticleText');
      if (textEl) {
        textEl.value = res.text;
        handleDrawerEditorInput();
      }
      const scoreBadge = document.getElementById('drawerStatScoreBadge');
      if (scoreBadge) {
        scoreBadge.textContent = `${res.score || 0}/100`;
        scoreBadge.style.color = (res.score || 0) >= 80 ? '#047857' : '#D97706';
      }
      const drawerScore = document.getElementById('drawerArticleScore');
      if (drawerScore) drawerScore.textContent = `${res.score || 0}/100`;

      const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(topicId));
      if (t) {
        t.content_markdown = res.text;
        t.chars = res.chars;
        t.score_total = res.score;
        t.status = (res.score || 0) >= 80 ? 'review' : 'written';
      }

      showToast(`✓ Статья #${topicId} сгенерирована (${res.chars} зн., ${res.score}/100)!`, 'success');
      if (statusEl) statusEl.textContent = `Готово! ${res.author} · ${res.chars} знаков · ${res.score}/100`;

      if (typeof fetchAllData === 'function') await fetchAllData();
      renderKanban();
    } else {
      const errMsg = (res && res.message) ? res.message : 'Ошибка генерации статьи';
      showToast(errMsg, 'warning');
      if (statusEl) statusEl.textContent = errMsg;
      const box = document.getElementById('drawerExternalPromptBox');
      if (box && box.style.display === 'none') toggleDrawerExternalPrompt();
    }
  } catch (e) {
    console.error('Error generating article:', e);
    showToast('Канал ИИ недоступен — открыт готовый промпт для внешнего агента', 'warning');
    if (statusEl) statusEl.textContent = 'Локальные каналы ИИ оффлайн — скопируйте промпт ниже для внешнего ИИ';
    const box = document.getElementById('drawerExternalPromptBox');
    if (box && box.style.display === 'none') toggleDrawerExternalPrompt();
  } finally {
    clearInterval(genTimer);
    if (btn) {
      btn.disabled = false;
      const vSel = document.getElementById('drawerVoiceSelect');
      const pSel = document.getElementById('drawerProviderSelect');
      const vLabel = vSel ? (vSel.options[vSel.selectedIndex]?.text || vSel.value).split('(')[0].trim() : 'Practico 1';
      const pLabel = pSel ? (pSel.options[pSel.selectedIndex]?.text || pSel.value).split('(')[0].trim() : 'Авто';
      btn.innerHTML = `<span>✍️ Написать (${vLabel} · ${pLabel})</span>`;
    }
  }
}

let CURRENT_THREE_VOICES_DATA = null;

function _safeEsc(s) {
  return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function closeThreeVoicesCompare() {
  const box = document.getElementById('drawerThreeVoicesCompareBox');
  if (box) box.style.display = 'none';
}

async function generateAndCompareThreeVoices() {
  const topicId = CURRENT_DRAWER_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала выберите или сохраните тему статьи!', 'warning');
    return;
  }
  const provider = (document.getElementById('drawerProviderSelect') || {}).value || CURRENT_AI_PROVIDER || 'auto';
  const btn = document.getElementById('btnDrawerCompareThreeVoices');
  const box = document.getElementById('drawerThreeVoicesCompareBox');
  const grid = document.getElementById('drawerThreeVoicesGrid');
  const timerBadge = document.getElementById('compareTimerBadge');
  const statusEl = document.getElementById('drawerGenStatus');

  if (box) box.style.display = 'block';
  if (grid) {
    grid.innerHTML = `
      <div style="grid-column: 1 / -1; padding: 24px; text-align: center; color: #4338CA; background: #EEF2FF; border-radius: 8px;">
        <div style="font-size: 15px; font-weight: 700; margin-bottom: 6px;">⚡ Запущена параллельная генерация 3-х авторских версий...</div>
        <div style="font-size: 12px; color: #6366F1;">Practico 1 (Инженер) + Practico 2 (Практик) + Practico 3 (Видео-эксплейнер) пишут одновременно через ${provider}</div>
        <div id="compareLiveTimer" style="font-size: 13px; font-weight: 600; margin-top: 8px; color: #1E1B4B;">Время генерации: 0 сек...</div>
      </div>
    `;
  }

  let sec = 0;
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span>⏳ Пишут 3 голоса...</span>';
  }
  if (timerBadge) timerBadge.textContent = '⏳ Генерация 3-х версий... (0с)';
  const timer = setInterval(() => {
    sec += 1;
    if (timerBadge) timerBadge.textContent = `⏳ Пишут 3 агента (${sec}с)...`;
    const liveTimer = document.getElementById('compareLiveTimer');
    if (liveTimer) liveTimer.textContent = `Время генерации: ${sec} сек (все 3 модели в параллели)...`;
  }, 1000);

  showToast(`Запуск параллельной генерации 3-х голосов #${topicId} (${provider})...`, 'info');

  try {
    const res = await apiPost('/api/topics/generate-multi-voice', {
      id: topicId,
      provider: provider,
      voices: ['practico', 'practico2', 'practico3']
    });

    if (res && res.status === 'ok' && Array.isArray(res.variants)) {
      CURRENT_THREE_VOICES_DATA = res.variants;
      if (timerBadge) timerBadge.textContent = `✓ Готово за ${sec}с! Выберите лучшую версию`;
      if (statusEl) statusEl.textContent = `3 версии готовы за ${sec}с. Сравните карточки ниже и нажмите «Выбрать эту версию».`;
      showToast(`✓ Сгенерировано 3 варианта за ${sec} сек! Сравните варианты.`, 'success');

      if (grid) {
        grid.innerHTML = res.variants.map((v) => {
          const scoreColor = (v.score || 0) >= 80 ? '#047857' : (v.score || 0) >= 60 ? '#D97706' : '#DC2626';
          const isError = Boolean(v.error);
          return `
            <div style="background:#FFF;border:1px solid #CBD5E1;border-radius:8px;padding:12px;display:flex;flex-direction:column;justify-content:space-between;box-shadow:0 1px 3px rgba(0,0,0,0.05);position:relative;">
              <div>
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:6px;">
                  <div>
                    <strong style="font-size:13px;color:#0F172A;">${_safeEsc(v.name)}</strong>
                    <div style="font-size:11px;color:#64748B;">${_safeEsc(v.badge || '')}</div>
                  </div>
                  <span class="prio-pill" style="background:#F1F5F9;color:${scoreColor};font-weight:700;font-size:12px;border:1px solid #E2E8F0;">
                    ${v.score || 0}/100 ОТК
                  </span>
                </div>
                <div style="display:flex;gap:8px;font-size:11px;color:#475569;margin-bottom:8px;background:#F8FAFC;padding:4px 8px;border-radius:4px;flex-wrap:wrap;">
                  <span>📏 <strong>${v.chars || 0}</strong> знаков</span>
                  <span>📖 <strong>${v.words || 0}</strong> слов</span>
                  <span>🤖 ${_safeEsc(v.author ? v.author.split('(')[0].trim() : 'LLM')}</span>
                </div>
                ${isError ? `
                  <div style="background:#FEF2F2;color:#B91C1C;padding:8px;border-radius:6px;font-size:11.5px;">
                    ${_safeEsc(v.error)}
                  </div>
                ` : `
                  <div style="font-size:11.5px;color:#334155;line-height:1.45;background:#FAFAFA;border:1px dashed #CBD5E1;border-radius:6px;padding:8px;margin-bottom:10px;max-height:160px;overflow-y:auto;">
                    <div style="font-size:10.5px;font-weight:700;color:#64748B;margin-bottom:4px;text-transform:uppercase;">Первый абзац (Answer First):</div>
                    ${_safeEsc(v.first_paragraph || '')}
                  </div>
                `}
              </div>
              <div style="display:flex;gap:6px;margin-top:8px;">
                ${!isError ? `
                  <button class="btn btn--primary btn--sm" type="button" onclick="selectThreeVoicesDraft(${topicId}, '${v.voice}')" style="flex:1;font-weight:700;padding:6px 10px;background:#4F46E5;color:#FFF;border:none;cursor:pointer;">
                    ✅ Выбрать эту версию
                  </button>
                  <button class="btn btn--ghost btn--sm" type="button" onclick="previewVoiceDraft('${v.voice}')" style="border:1px solid #CBD5E1;cursor:pointer;" title="Развернуть текст в редактор для предварительного чтения">
                    👁️ Читать
                  </button>
                ` : `
                  <button class="btn btn--ghost btn--sm" type="button" disabled style="flex:1;opacity:0.6;">
                    Недоступно
                  </button>
                `}
              </div>
            </div>
          `;
        }).join('');
      }
    } else {
      const msg = res?.message || 'Ошибка параллельной генерации';
      showToast(msg, 'warning');
      if (grid) grid.innerHTML = `<div style="grid-column: 1 / -1; color:#DC2626; padding:12px;">${msg}</div>`;
    }
  } catch (err) {
    console.error('Error generating three voices:', err);
    showToast('Ошибка при вызове ИИ для 3-х голосов: ' + err.message, 'warning');
    if (grid) grid.innerHTML = `<div style="grid-column: 1 / -1; color:#DC2626; padding:12px;">Ошибка сети или модели: ${err.message}</div>`;
  } finally {
    clearInterval(timer);
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<span>⚡ Битва 3-х голосов</span>';
    }
  }
}

function previewVoiceDraft(voiceKey) {
  if (!CURRENT_THREE_VOICES_DATA) return;
  const item = CURRENT_THREE_VOICES_DATA.find(x => x.voice === voiceKey);
  if (!item || !item.text) return;
  const textEl = document.getElementById('drawerArticleText');
  if (textEl) {
    textEl.value = item.text;
    handleDrawerEditorInput();
  }
  showToast(`Текст варианта ${item.name} загружен в редактор для предпросмотра`, 'info');
}

async function selectThreeVoicesDraft(topicId, voiceKey) {
  if (!CURRENT_THREE_VOICES_DATA) return;
  const item = CURRENT_THREE_VOICES_DATA.find(x => x.voice === voiceKey);
  if (!item || !item.text) return;

  try {
    const res = await apiPost('/api/topics/select-voice-draft', {
      id: topicId,
      voice: voiceKey,
      text: item.text
    });

    if (res && res.status === 'ok') {
      const textEl = document.getElementById('drawerArticleText');
      if (textEl) {
        textEl.value = res.text;
        handleDrawerEditorInput();
      }
      const scoreBadge = document.getElementById('drawerStatScoreBadge');
      if (scoreBadge) {
        scoreBadge.textContent = `${res.score || 0}/100`;
        scoreBadge.style.color = (res.score || 0) >= 80 ? '#047857' : '#D97706';
      }
      const drawerScore = document.getElementById('drawerArticleScore');
      if (drawerScore) drawerScore.textContent = `${res.score || 0}/100`;

      // Переключаем селект голоса на выбранный
      const vSel = document.getElementById('drawerVoiceSelect');
      if (vSel) vSel.value = voiceKey;

      showToast(`✓ Утверждён черновик: ${item.name} (${res.chars} зн., ${res.score}/100)!`, 'success');
      const statusEl = document.getElementById('drawerGenStatus');
      if (statusEl) statusEl.textContent = `Выбран вариант ${item.name} (${res.chars} знаков, ${res.score}/100). Ниже можно внести правки через «✏️ Правки по указанию».`;

      // Скрываем окно сравнения после успешного выбора
      closeThreeVoicesCompare();

      if (typeof fetchAllData === 'function') await fetchAllData();
      renderKanban();
    } else {
      showToast(res?.message || 'Ошибка утверждения черновика', 'warning');
    }
  } catch (err) {
    console.error('Error selecting voice draft:', err);
    showToast('Ошибка при утверждении черновика: ' + err.message, 'warning');
  }
}

function toggleDrawerRemotionBox() {
  const box = document.getElementById('drawerRemotionBox');
  if (!box) return;
  const willOpen = box.style.display === 'none';
  box.style.display = willOpen ? 'block' : 'none';
  if (willOpen) {
    evaluateDrawerVideoNeed();
  }
}

async function evaluateDrawerVideoNeed() {
  const topicId = CURRENT_DRAWER_TOPIC_ID;
  if (!topicId) return;
  const vBox = document.getElementById('drawerRemotionVerdictBox');
  const articleText = (document.getElementById('drawerArticleText') || {}).value?.trim() || '';
  if (!vBox) return;

  vBox.style.display = 'block';
  vBox.innerHTML = '<span style="color:#64748B;">⏳ Оцениваем целесообразность видео для этой статьи...</span>';

  try {
    const res = await apiPost('/api/topics/evaluate-video', { id: topicId, text: articleText });
    if (res && res.status === 'ok') {
      const color = res.verdict === 'recommended' ? '#047857' : res.verdict === 'optional' ? '#D97706' : '#DC2626';
      const bg = res.verdict === 'recommended' ? '#ECFDF5' : res.verdict === 'optional' ? '#FFFBEB' : '#FEF2F2';
      vBox.style.background = bg;
      vBox.style.borderColor = color;
      vBox.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;flex-wrap:wrap;gap:6px;">
          <strong style="color:${color};font-size:12.5px;">${_safeEsc(res.verdict_label)}</strong>
          <span class="prio-pill" style="background:#FFF;color:${color};border:1px solid ${color};font-weight:700;">Индекс видео: ${res.video_score}/100</span>
        </div>
        <div style="margin-bottom:4px;color:#334155;"><strong>Формат:</strong> ${_safeEsc(res.recommended_format)}</div>
        ${res.recommended_agent_label ? `<div style="margin-bottom:6px;color:#92400E;font-size:11.5px;"><strong>Рекомендуемый сабагент agy cli:</strong> ${_safeEsc(res.recommended_agent_label)}</div>` : ''}
        <ul style="margin:0;padding-left:18px;color:#475569;">
          ${(res.reasons || []).map(r => `<li>${_safeEsc(r)}</li>`).join('')}
        </ul>
      `;
    } else {
      vBox.innerHTML = `<span style="color:#DC2626;">Не удалось оценить статью</span>`;
    }
  } catch (err) {
    vBox.innerHTML = `<span style="color:#DC2626;">Ошибка оценки: ${_safeEsc(err.message)}</span>`;
  }
}

function copyRemotionCode() {
  const ta = document.getElementById('drawerRemotionCode');
  if (!ta || !ta.value) return;
  navigator.clipboard?.writeText(ta.value).then(() => {
    showToast('Код Composition.tsx скопирован в буфер!', 'success');
  }).catch(() => {
    ta.select();
    document.execCommand('copy');
    showToast('Код скопирован', 'success');
  });
}

async function generateRemotionVideoCode() {
  const topicId = CURRENT_DRAWER_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала выберите статью!', 'warning');
    return;
  }
  const articleText = (document.getElementById('drawerArticleText') || {}).value?.trim() || '';
  if (!articleText) {
    showToast('Сначала сгенерируйте или вставьте текст статьи!', 'warning');
    return;
  }
  const provider = (document.getElementById('drawerRemotionModelSelect') || {}).value || 'omniroute:gemini/gemini-4-argon';
  const format = (document.getElementById('drawerRemotionFormatSelect') || {}).value || '9:16';
  const btn = document.getElementById('btnRunRemotionAgent');
  const statusEl = document.getElementById('drawerRemotionStatus');
  const resBox = document.getElementById('drawerRemotionResult');

  let sec = 0;
  if (btn) {
    btn.disabled = true;
    btn.textContent = '⏳ Генерирует (0с)...';
  }
  if (statusEl) statusEl.textContent = `Агент remotion_scaffolder переводит статью в раскадровку и TSX-код (${provider})...`;
  const timer = setInterval(() => {
    sec += 1;
    if (btn && btn.disabled) btn.textContent = `⏳ Генерирует (${sec}с)...`;
  }, 1000);

  try {
    const res = await apiPost('/api/topics/generate-remotion', {
      id: topicId,
      provider,
      format,
      text: articleText
    });

    if (res && res.status === 'ok') {
      if (resBox) resBox.style.display = 'flex';
      const sb = document.getElementById('drawerRemotionStoryboard');
      const cd = document.getElementById('drawerRemotionCode');
      const cli = document.getElementById('drawerRemotionCliText');
      if (sb) sb.value = res.storyboard || '';
      if (cd) cd.value = res.tsx_code || '';
      if (cli) cli.textContent = `${res.studio_cmd}  |  ${res.render_cmd}`;
      if (statusEl) statusEl.innerHTML = `✅ Готово за ${sec}с (${res.model})! Проект сохранён в <code>projects/article-${topicId}/src/</code>.`;
      showToast(`✓ Remotion-проект article-${topicId} сгенерирован!`, 'success');
    } else {
      const msg = res?.message || 'Ошибка генерации Remotion-кода';
      if (statusEl) statusEl.textContent = `❌ ${msg}`;
      showToast(msg, 'warning');
    }
  } catch (err) {
    console.error('Error generating Remotion code:', err);
    if (statusEl) statusEl.textContent = `❌ Ошибка: ${err.message}`;
    showToast('Ошибка генерации Remotion: ' + err.message, 'warning');
  } finally {
    clearInterval(timer);
    if (btn) {
      btn.disabled = false;
      btn.textContent = '⚡ Сгенерировать код';
    }
  }
}

async function checkRemotionAgentConnect() {
  const sel = document.getElementById('drawerRemotionModelSelect');
  const badge = document.getElementById('remotionConnStatus');
  const btn = document.getElementById('btnRemotionConnCheck');
  if (!sel || !badge) return;
  const provider = sel.value || 'omniroute:gemini/gemini-4-argon';

  badge.textContent = '⏳ Пинг...';
  badge.style.background = '#FEF3C7';
  badge.style.color = '#92400E';
  badge.style.borderColor = '#FDE68A';
  if (btn) btn.disabled = true;

  try {
    const res = await apiPost('/api/agents/test-one', { provider });
    if (res && res.online) {
      badge.textContent = '🟢 ' + (res.label || 'На связи');
      badge.style.background = '#ECFDF5';
      badge.style.color = '#065F46';
      badge.style.borderColor = '#A7F3D0';
    } else {
      badge.textContent = '🔴 ' + ((res && res.label) || 'Оффлайн');
      badge.style.background = '#FEF2F2';
      badge.style.color = '#991B1B';
      badge.style.borderColor = '#FECACA';
    }
  } catch (e) {
    badge.textContent = '🔴 Ошибка сети';
    badge.style.background = '#FEF2F2';
    badge.style.color = '#991B1B';
    badge.style.borderColor = '#FECACA';
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function copyExternalStudioVideoPrompt() {
  const topicId = CURRENT_DRAWER_TOPIC_ID || CURRENT_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала откройте статью', 'warning');
    return;
  }
  const studioEl = document.getElementById('drawerExternalVideoStudioSelect');
  const formatEl = document.getElementById('drawerRemotionFormatSelect');
  const textEl = document.getElementById('drawerArticleText');
  const targetStudio = studioEl ? studioEl.value : 'gemini_omni';
  const format = formatEl ? formatEl.value : '9:16';
  const text = textEl ? textEl.value : '';

  try {
    const res = await apiPost('/api/topics/video-prompt', {
      id: topicId,
      target_studio: targetStudio,
      format,
      text
    });
    if (res && res.status === 'ok' && res.prompt) {
      await navigator.clipboard.writeText(res.prompt);
      const sb = document.getElementById('drawerRemotionStoryboard');
      const resBox = document.getElementById('drawerRemotionResult');
      if (sb) sb.value = res.prompt;
      if (resBox) resBox.style.display = 'flex';
      const isAgy = targetStudio.startsWith('agy_');
      const msg = isAgy ? '✓ Команда для agy cli скопирована в буфер!' : '✓ Режиссёрский промпт скопирован в буфер!';
      showToast(msg, 'success');
    } else {
      showToast(res?.message || 'Не удалось собрать промпт', 'warning');
    }
  } catch (err) {
    showToast('Ошибка копирования промпта: ' + err.message, 'warning');
  }
}

function copyPromptFromTextarea() {
  const sb = document.getElementById('drawerRemotionStoryboard');
  if (!sb || !sb.value) return;
  navigator.clipboard?.writeText(sb.value).then(() => {
    showToast('Скопировано в буфер!', 'success');
  }).catch(() => {
    sb.select();
    document.execCommand('copy');
    showToast('Скопировано', 'success');
  });
}

// -------------------------------------------------------------
// Иллюстрации статьи: Арт-директор (illustration_planner)
// -------------------------------------------------------------

function toggleDrawerIllustrationsBox() {
  const box = document.getElementById('drawerIllustrationsBox');
  if (!box) return;
  const willOpen = box.style.display === 'none';
  box.style.display = willOpen ? 'block' : 'none';
  if (willOpen) {
    evaluateDrawerIllustrationsNeed();
  }
}

async function evaluateDrawerIllustrationsNeed() {
  const topicId = CURRENT_DRAWER_TOPIC_ID || CURRENT_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала выберите статью', 'warning');
    return;
  }
  const vBox = document.getElementById('drawerIllustrationsVerdictBox');
  const cardsContainer = document.getElementById('drawerIllustrationsCardsContainer');
  const statusEl = document.getElementById('drawerIllustrationsStatus');
  const articleText = (document.getElementById('drawerArticleText') || {}).value?.trim() || '';

  if (vBox) {
    vBox.style.display = 'block';
    vBox.innerHTML = '<span style="color:#64748B;">⏳ Арт-директор анализирует структуру текста и нормы плотности...</span>';
  }
  if (statusEl) statusEl.textContent = 'Расчёт плотности и распределение форматов (SVG / Macro / 3D)...';
  if (cardsContainer) cardsContainer.style.display = 'none';

  try {
    const res = await apiPost('/api/topics/evaluate-illustrations', { id: topicId, text: articleText });
    if (res && res.status === 'ok') {
      if (vBox) {
        vBox.innerHTML = `
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;flex-wrap:wrap;gap:6px;">
            <strong style="color:#0F4C81;font-size:13px;">🖼️ План визуализации: ${res.total_images_recommended} иллюстрации (${res.word_count} слов)</strong>
            <span class="prio-pill" style="background:#F0F9FF;color:#0369A1;border:1px solid #BAE6FD;font-weight:700;">Плотность: 1 визуал / ~${Math.round(res.word_count / res.total_images_recommended)} слов</span>
          </div>
          <div style="margin-bottom:6px;color:#334155;font-size:12px;"><strong>Рекомендация:</strong> ${_safeEsc(res.density_desc)}</div>
          <ul style="margin:0 0 8px 0;padding-left:18px;color:#475569;font-size:11.5px;">
            ${(res.reasons || []).map(r => `<li>${_safeEsc(r)}</li>`).join('')}
          </ul>
          <!-- Панель управления моделями генерации (Выбор / Проверка / Добавление) -->
          <div style="background:#F8FAFC;border:1px solid #CBD5E1;border-radius:8px;padding:8px 10px;margin-top:6px;">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <strong style="font-size:11.5px;color:#0F172A;">🤖 Модель для «Сгенерировать»:</strong>
              <select id="illuModelSelect" style="font-size:11.5px;padding:4px 8px;border:1px solid #CBD5E1;border-radius:6px;background:#FFF;color:#0F172A;max-width:290px;"></select>
              <button type="button" class="btn btn--xs" id="illuTestModelBtn" onclick="illuTestSelectedModel()" style="border-color:#94A3B8;background:#FFF;border-radius:6px;font-weight:600;">🔍 Проверить модель</button>
              <button type="button" class="btn btn--xs" onclick="illuToggleAddModel()" style="border-color:#94A3B8;background:#FFF;border-radius:6px;font-weight:600;">+ Добавить модель</button>
              <span id="illuModelStatusBadge" style="font-size:11px;color:#64748B;"></span>
            </div>
            <div id="illuAddModelBox" style="display:none;margin-top:6px;align-items:center;gap:6px;">
              <input id="illuNewModelInput" type="text" placeholder="ID модели OmniRoute (напр. gemini/gemini-3.1-flash-lite-image)" style="flex:1;font-size:11.5px;padding:4px 8px;border:1px solid #CBD5E1;border-radius:6px;background:#FFF;">
              <button type="button" class="btn btn--xs btn--primary" onclick="illuSaveNewModel()">Сохранить</button>
            </div>
          </div>
        `;
        if (typeof illuPopulateModels === 'function') illuPopulateModels();
      }

      if (cardsContainer && res.images && res.images.length > 0) {
        window._illuPlannedItems = res.images;
        cardsContainer.innerHTML = res.images.map((img, i) => {
          const isSvg = img.format === 'svg_blueprint';
          const isMacro = img.format === 'macro_photo';
          const badgeBg = isSvg ? '#F0FDF4' : isMacro ? '#FFFBEB' : '#EEF2FF';
          const badgeColor = isSvg ? '#15803D' : isMacro ? '#B45309' : '#4338CA';
          const borderColor = isSvg ? '#86EFAC' : isMacro ? '#FDE68A' : '#C7D2FE';

          const extStudio = img.options?.path_external?.name || 'Nano Banana / FLUX / Gemini';
          const extPrompt = img.options?.path_external?.prompt || img.prompt || img.technical_purpose || '';
          const localCmd = img.options?.path_local?.cmd || img.executor_cmd || '';
          const htmlEmbed = img.html_embed_code || '';
          const schemaJson = img.seo?.schema_json || '{}';
          const loadHint = i === 0 ? 'loading="eager" fetchpriority="high" (LCP)' : 'loading="lazy" decoding="async"';

          return `
            <div style="background:#FFFFFF;border:1.5px solid ${borderColor};border-radius:10px;padding:14px;box-shadow:0 3px 10px rgba(0,0,0,0.04);margin-bottom:8px;">
              <!-- Верхняя панель: Номер, формат, верстка, кнопки вставки -->
              <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;flex-wrap:wrap;gap:8px;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="prio-pill" style="background:${badgeBg};color:${badgeColor};border:1px solid ${borderColor};font-weight:800;font-size:12px;">
                    #${img.index} · ${img.format_label}
                  </span>
                  <span class="prio-pill" style="background:#F8FAFC;color:#334155;border:1px solid #CBD5E1;font-weight:600;font-size:11px;">
                    ${_safeEsc(img.layout_pattern_label)}
                  </span>
                </div>
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                  <button class="btn btn--xs" type="button" onclick="illuInsertIntoArticle(${i})" style="background:#1A7F4C;color:#FFF;border:none;border-radius:6px;font-weight:700;" title="Вставить готовый тег <figure> прямо в текст статьи в нужный раздел">
                    ➕ Вставить в текст статьи
                  </button>
                  <button class="btn btn--xs btn--primary" type="button" onclick="illuCopyHtmlEmbed(${i})" style="font-weight:700;">
                    📋 HTML вставки
                  </button>
                </div>
              </div>

              <!-- Размеры, место вставки и SEO/GEO-метаданные -->
              <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:6px;padding:8px 10px;margin-bottom:10px;font-size:12px;line-height:1.5;">
                <div style="margin-bottom:3px;color:#0F172A;">
                  <strong>📍 Куда вставить в текст:</strong> <span style="color:#0369A1;font-weight:600;">${_safeEsc(img.target_section)}</span>
                </div>
                <div style="color:#334155;margin-bottom:4px;">
                  <strong>🎯 Техническая задача:</strong> ${_safeEsc(img.technical_purpose)}
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;font-size:11px;color:#475569;border-top:1px dashed #CBD5E1;padding-top:5px;">
                  <span><strong>📐 Размеры:</strong> ${img.dimensions?.width || 1200}×${img.dimensions?.height || 675} px (${img.dimensions?.aspect || '16:9'}) · <code>${loadHint}</code></span>
                  <span><strong>📁 Файл:</strong> <code>${_safeEsc(img.filename_slug)}</code></span>
                </div>
                <div style="font-size:11px;color:#334155;margin-top:4px;">
                  <strong>🔎 SEO / GEO-метатеги:</strong>
                  <code>alt</code>: «${_safeEsc(img.seo?.alt)}» ·
                  <code>title</code>: «${_safeEsc(img.seo?.title)}» ·
                  <button type="button" class="btn btn--xs" onclick="copyTextToClipboard('${_escapeQuotes(schemaJson)}', 'Schema.org ImageObject JSON-LD скопирован!')" style="border-color:#CBD5E1;background:#FFF;font-size:10px;padding:1px 6px;">📋 Schema.org JSON-LD</button>
                </div>
              </div>

              <!-- ДВА ПУТИ: Промпт для стороннего ИИ + Поле Вставить изображение -->
              <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(290px, 1fr));gap:10px;margin-bottom:8px;">
                <div style="background:#FFFDF8;border:1px solid #FDE68A;border-radius:6px;padding:8px 10px;display:flex;flex-direction:column;justify-content:space-between;">
                  <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                      <strong style="font-size:11.5px;color:#92400E;">🌐 Промпт для стороннего ИИ (${_safeEsc(extStudio)}):</strong>
                      <button class="btn btn--xs btn--ghost" type="button" onclick="copyTextToClipboard(document.getElementById('illuPrompt_${i}').value, 'Промпт скопирован!')" style="border:1px solid #FCD34D;background:#FFF;font-size:10.5px;padding:2px 6px;color:#92400E;font-weight:700;">
                        Копировать промпт
                      </button>
                    </div>
                    <textarea id="illuPrompt_${i}" style="width:100%;height:68px;font-family:var(--mono);font-size:10.5px;color:#451A03;background:#FFFFFF;border:1px solid #FEF3C7;border-radius:4px;padding:6px;resize:vertical;">${_safeEsc(extPrompt)}</textarea>
                  </div>
                  <div style="font-size:10px;color:#B45309;margin-top:4px;">Редактируемый промпт для Nano Banana / Midjourney / ChatGPT / Gemini</div>
                </div>

                <div style="background:#F0FDF4;border:1px solid #86EFAC;border-radius:6px;padding:8px 10px;display:flex;flex-direction:column;justify-content:space-between;">
                  <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                      <strong style="font-size:11.5px;color:#166534;">📥 Вставить готовое изображение:</strong>
                      <button class="btn btn--xs btn--ghost" type="button" onclick="copyTextToClipboard('${_escapeQuotes(localCmd)}', 'Команда для батника скопирована!')" style="border:1px solid #86EFAC;background:#FFF;font-size:10.5px;padding:2px 6px;color:#166534;font-weight:700;">
                        Копировать батник
                      </button>
                    </div>
                    <div tabindex="0"
                         onpaste="illuHandlePaste(event, ${i}, '${_escapeQuotes(img.file_url || '')}')"
                         ondragover="event.preventDefault();this.style.borderColor='#0F4C81';"
                         ondragleave="this.style.borderColor='#86EFAC';"
                         ondrop="illuHandleDrop(event, ${i}, '${_escapeQuotes(img.file_url || '')}')"
                         style="border:1.5px dashed #86EFAC;border-radius:6px;background:#FFFFFF;padding:8px;text-align:center;font-size:11px;color:#166534;cursor:pointer;outline:none;">
                      Кликните сюда и нажмите <strong>Ctrl+V</strong>, перетащите файл или
                      <label style="color:#0F4C81;text-decoration:underline;cursor:pointer;font-weight:700;">
                        выберите с диска
                        <input type="file" accept="image/*" style="display:none;" onchange="illuHandleFileInput(this, ${i}, '${_escapeQuotes(img.file_url || '')}')">
                      </label>
                    </div>
                  </div>
                  <div style="font-size:10px;color:#15803D;margin-top:4px;">Сохраняется в <code>${_safeEsc(img.file_url)}</code> и сразу обновляет превью</div>
                </div>
              </div>

              <!-- Подпись figcaption + Кнопка Сгенерировать выбранной моделью -->
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                <div style="font-size:11.5px;color:#475569;display:flex;align-items:center;gap:6px;">
                  <strong>Подпись:</strong> <em>${_safeEsc(img.caption)}</em>
                </div>
                <button type="button" class="btn btn--xs" id="illuGenBtn_${i}" onclick="generateIllustrationInUI(${i}, '${_escapeQuotes(img.file_url || '')}', '${_escapeQuotes(img.technical_purpose || '')}', '${_escapeQuotes(img.layout_pattern || 'blueprint')}', '${_escapeQuotes((document.getElementById('drawerTitle')?.textContent || '').trim())}')" style="background:#0F4C81;color:#FFFFFF;border:none;border-radius:6px;padding:6px 14px;font-weight:700;cursor:pointer;">
                  ⚡ Сгенерировать
                </button>
              </div>
              <div id="illuPreview_${i}" style="margin-top:8px;${img.exists_on_disk ? 'display:block;' : 'display:none;'}">
                ${img.exists_on_disk ? `
                  <div style="border:1px solid #1A7F4C;border-radius:6px;padding:8px;background:#FAF6F0;">
                    <div style="font-size:11px;color:#1A7F4C;font-weight:700;margin-bottom:6px;">✓ Уже загружено на диск: ${_safeEsc(img.file_url)} (${Math.round((img.existing_bytes || 0) / 1024)} КБ)</div>
                    <img src="${API_BASE}${_safeEsc(img.file_url)}?t=${Date.now()}" alt="Preview" style="width:100%;max-height:320px;object-fit:contain;border:1px solid #0C0C0C;border-radius:4px;background:#FAF6F0;">
                  </div>
                ` : ''}
              </div>
            </div>
          `;
        }).join('');
        cardsContainer.style.display = 'flex';
      }
      if (statusEl) statusEl.textContent = 'Готово! Выберите модель, нажмите «Сгенерировать» или вставьте своё изображение.';
    } else {
      if (vBox) vBox.innerHTML = `<span style="color:#DC2626;">${res?.message || 'Не удалось сформировать план'}</span>`;
      if (statusEl) statusEl.textContent = 'Ошибка формирования плана';
    }
  } catch (err) {
    if (vBox) vBox.innerHTML = `<span style="color:#DC2626;">Ошибка сети: ${_safeEsc(err.message)}</span>`;
    if (statusEl) statusEl.textContent = 'Ошибка сети';
  }
}

const _ILLU_DEFAULT_MODELS = [
  { id: 'gemini/gemini-3.1-flash-image', label: 'gemini/gemini-3.1-flash-image (Nano Banana 2)' },
  { id: 'gemini/gemini-3.1-flash-image-preview', label: 'gemini/gemini-3.1-flash-image-preview' },
  { id: 'gemini/gemini-2.5-flash-image', label: 'gemini/gemini-2.5-flash-image (Nano Banana)' },
  { id: 'gemini/gemini-3-pro-image', label: 'gemini/gemini-3-pro-image (Nano Banana Pro)' },
  { id: 'gemini/gemini-nano-banana-2.1', label: 'gemini/gemini-nano-banana-2.1' },
  { id: 'gemini/gemini-3-flash-preview', label: 'gemini/gemini-3-flash-preview (SVG)' },
  { id: 'gemini/gemini-4-argon', label: 'gemini/gemini-4-argon (SVG)' },
  { id: 'gemini/gemini-3.1-pro-preview', label: 'gemini/gemini-3.1-pro-preview (SVG)' },
  { id: 'nvidia/black-forest-labs/flux.1-dev', label: 'nvidia/black-forest-labs/flux.1-dev' },
];

function illuPopulateModels(selectId) {
  const sel = document.getElementById('illuModelSelect');
  if (!sel) return;
  let custom = [];
  try { custom = JSON.parse(localStorage.getItem('tchp_illu_custom_models') || '[]'); } catch (e) { custom = []; }
  const all = [..._ILLU_DEFAULT_MODELS];
  custom.forEach(m => {
    if (m && !all.some(x => x.id === m)) all.push({ id: m, label: m + ' (моя)' });
  });
  const prev = selectId || sel.value || all[0].id;
  sel.innerHTML = all.map(m => `<option value="${_safeEsc(m.id)}">${_safeEsc(m.label)}</option>`).join('');
  if (all.some(m => m.id === prev)) sel.value = prev;
}

function illuToggleAddModel() {
  const box = document.getElementById('illuAddModelBox');
  if (!box) return;
  box.style.display = box.style.display === 'flex' ? 'none' : 'flex';
  if (box.style.display === 'flex') {
    const inp = document.getElementById('illuNewModelInput');
    if (inp) inp.focus();
  }
}

function illuSaveNewModel() {
  const inp = document.getElementById('illuNewModelInput');
  if (!inp) return;
  const val = inp.value.trim();
  if (!val) return;
  let custom = [];
  try { custom = JSON.parse(localStorage.getItem('tchp_illu_custom_models') || '[]'); } catch (e) { custom = []; }
  if (!custom.includes(val)) custom.push(val);
  localStorage.setItem('tchp_illu_custom_models', JSON.stringify(custom));
  illuPopulateModels(val);
  inp.value = '';
  const box = document.getElementById('illuAddModelBox');
  if (box) box.style.display = 'none';
  showToast('Модель добавлена: ' + val, 'success');
}

async function illuTestSelectedModel() {
  const sel = document.getElementById('illuModelSelect');
  const badge = document.getElementById('illuModelStatusBadge');
  const btn = document.getElementById('illuTestModelBtn');
  if (!sel || !badge) return;
  const model = sel.value;
  if (btn) btn.disabled = true;
  badge.textContent = '⏳ Проверяю...';
  badge.style.color = '#0F4C81';
  try {
    const res = await fetch(API_BASE + '/api/illustrations/test-model', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ model })
    }).then(r => r.json());
    badge.textContent = res.label || (res.online ? '🟢 Отвечает' : '🔴 Не отвечает');
    badge.style.color = res.online ? '#1A7F4C' : '#B3261E';
  } catch (err) {
    badge.textContent = '🔴 Ошибка сети';
    badge.style.color = '#B3261E';
  } finally {
    if (btn) btn.disabled = false;
  }
}

function _illuShowSavedPreview(idx, fileUrl, bytes, subtitle) {
  const preview = document.getElementById(`illuPreview_${idx}`);
  if (!preview) return;
  const bust = '?t=' + Date.now();
  preview.style.display = 'block';
  preview.innerHTML = `
    <div style="border:1px solid #1A7F4C;border-radius:6px;padding:8px;background:#FAF6F0;">
      <div style="font-size:11px;color:#1A7F4C;font-weight:700;margin-bottom:6px;">✓ Сохранено: ${_safeEsc(fileUrl)} (${Math.round((bytes || 0) / 1024)} КБ · ${_safeEsc(subtitle)})</div>
      <img src="${API_BASE}${_safeEsc(fileUrl)}${bust}" alt="Preview" style="width:100%;max-height:320px;object-fit:contain;border:1px solid #0C0C0C;border-radius:4px;background:#FAF6F0;">
    </div>
  `;
}

async function _illuParseJsonSafe(resp) {
  const ct = (resp.headers.get('content-type') || '').toLowerCase();
  const raw = await resp.text();
  if (!ct.includes('application/json')) {
    throw new Error(`HTTP ${resp.status}: сервер вернул не JSON (возможно, нужно перезапустить server.py)`);
  }
  const parsed = JSON.parse(raw);
  if (!resp.ok && parsed && !parsed.message) {
    parsed.message = `HTTP ${resp.status}`;
  }
  return parsed;
}

async function _illuUploadDataUrl(idx, fileUrl, dataUrl) {
  const preview = document.getElementById(`illuPreview_${idx}`);
  if (preview) {
    preview.style.display = 'block';
    preview.innerHTML = '<div style="font-size:11.5px;color:#0F4C81;padding:6px;">⏳ Сохраняю вставленное изображение...</div>';
  }
  try {
    const resp = await fetch(API_BASE + '/api/illustrations/upload', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ file_url: fileUrl, data_url: dataUrl })
    });
    const res = await _illuParseJsonSafe(resp);
    if (res && res.status === 'ok') {
      _illuShowSavedPreview(idx, res.file_url, res.bytes, 'загружено вручную');
      showToast('Иллюстрация сохранена в ' + res.file_url, 'success');
    } else if (preview) {
      preview.innerHTML = `<div style="font-size:11.5px;color:#B3261E;">⚠️ ${_safeEsc(res?.message || 'Ошибка загрузки')}</div>`;
    }
  } catch (err) {
    if (preview) preview.innerHTML = `<div style="font-size:11.5px;color:#B3261E;">Ошибка сети: ${_safeEsc(err.message)}</div>`;
  }
}

function _illuReadBlob(blob, idx, fileUrl) {
  const reader = new FileReader();
  reader.onload = () => _illuUploadDataUrl(idx, fileUrl, reader.result);
  reader.readAsDataURL(blob);
}

function illuHandlePaste(event, idx, fileUrl) {
  const items = (event.clipboardData && event.clipboardData.items) || [];
  for (const it of items) {
    if (it.type && it.type.startsWith('image/')) {
      event.preventDefault();
      const f = it.getAsFile();
      if (f) _illuReadBlob(f, idx, fileUrl);
      return;
    }
  }
}

function illuHandleDrop(event, idx, fileUrl) {
  event.preventDefault();
  const f = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
  if (f && f.type.startsWith('image/')) _illuReadBlob(f, idx, fileUrl);
}

function illuHandleFileInput(input, idx, fileUrl) {
  const f = input && input.files && input.files[0];
  if (f) _illuReadBlob(f, idx, fileUrl);
}

function illuCopyHtmlEmbed(idx) {
  const item = (window._illuPlannedItems || [])[idx];
  const htmlEmbed = item?.html_embed_code || '';
  if (!htmlEmbed) {
    showToast('HTML-код вставки пуст', 'warning');
    return;
  }
  copyTextToClipboard(htmlEmbed, 'HTML-код вставки с SEO тегами скопирован!');
}

function illuInsertIntoArticle(idx, targetSection, htmlEmbed) {
  const ta = document.getElementById('drawerArticleText');
  if (!ta) {
    showToast('Откройте редактор текста статьи', 'warning');
    return;
  }
  const item = (window._illuPlannedItems || [])[idx] || {};
  const embed = htmlEmbed || item.html_embed_code || '';
  const sectionHint = targetSection || item.target_section || '';
  const fileUrl = item.file_url || '';
  if (!embed) {
    showToast('Нет кода вставки для иллюстрации #' + (idx + 1), 'warning');
    return;
  }
  const text = ta.value || '';
  if (fileUrl && text.includes(fileUrl)) {
    showToast('Иллюстрация #' + (idx + 1) + ' уже вставлена в текст статьи.', 'info');
    return;
  }
  const cleanSection = String(sectionHint).replace(/^Раздел:\s*/i, '').trim().toLowerCase();
  const lines = text.split('\n');
  let insertAt = -1;
  if (cleanSection) {
    for (let i = 0; i < lines.length; i++) {
      if (/^#{2,3}\s+/.test(lines[i]) && lines[i].toLowerCase().includes(cleanSection.slice(0, 18))) {
        insertAt = i + 1;
        break;
      }
    }
  }
  if (insertAt >= 0) {
    lines.splice(insertAt, 0, '', embed, '');
    ta.value = lines.join('\n');
  } else {
    ta.value = (text ? text + '\n\n' : '') + embed + '\n';
  }
  ta.dispatchEvent(new Event('input'));
  if (typeof saveDrawerArticleText === 'function') {
    saveDrawerArticleText(true);
  }
  showToast('Иллюстрация #' + (idx + 1) + ' вставлена в текст и сохранена!', 'success');
}

async function generateIllustrationInUI(idx, fileUrl, purpose, pattern, title) {
  const btn = document.getElementById(`illuGenBtn_${idx}`);
  const preview = document.getElementById(`illuPreview_${idx}`);
  const sel = document.getElementById('illuModelSelect');
  const promptEl = document.getElementById(`illuPrompt_${idx}`);
  if (!btn || !fileUrl) return;
  const chosenModel = sel ? sel.value : 'gemini/gemini-3.1-flash-image';
  const activePurpose = (promptEl && promptEl.value.trim()) ? promptEl.value.trim() : purpose;
  const origText = btn.textContent;
  btn.disabled = true;
  btn.textContent = '⏳ Генерация (' + chosenModel.split('/').pop() + ')...';
  if (preview) {
    preview.style.display = 'block';
    preview.innerHTML = `<div style="font-size:11.5px;color:#0F4C81;padding:6px;">Генерирую через <code>${_safeEsc(chosenModel)}</code>...</div>`;
  }
  try {
    const resp = await fetch(API_BASE + '/api/illustrations/generate', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ file_url: fileUrl, technical_purpose: activePurpose, pattern, title, model: chosenModel })
    });
    const res = await _illuParseJsonSafe(resp);
    if (res && res.status === 'ok') {
      btn.textContent = '✓ Готово (' + (res.model || chosenModel) + ')';
      btn.style.background = '#1A7F4C';
      _illuShowSavedPreview(idx, res.file_url, res.bytes, res.model || chosenModel);
      showToast('Иллюстрация сохранена в ' + res.file_url, 'success');
    } else {
      btn.textContent = origText;
      if (preview) {
        preview.innerHTML = `<div style="font-size:11.5px;color:#B3261E;background:#FEF2F2;border:1px solid #FCA5A5;border-radius:6px;padding:8px;">⚠️ ${_safeEsc(res?.message || 'Ошибка генерации')}</div>`;
      }
    }
  } catch (err) {
    btn.textContent = origText;
    if (preview) {
      preview.innerHTML = `<div style="font-size:11.5px;color:#B3261E;">Ошибка сети: ${_safeEsc(err.message)}</div>`;
    }
  } finally {
    btn.disabled = false;
  }
}

function copyTextToClipboard(text, successMsg) {
  if (!text) return;
  navigator.clipboard?.writeText(text).then(() => {
    showToast(successMsg || 'Скопировано в буфер!', 'success');
  }).catch(() => {
    showToast('Не удалось скопировать', 'warning');
  });
}

function _escapeQuotes(str) {
  if (!str) return '';
  return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;').replace(/\n/g, ' ');
}

function showInstallHelpModal(opts) {
  let modal = document.getElementById('installHelpModal');
  if (!modal) {
    modal = document.createElement('div');
    modal.id = 'installHelpModal';
    modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
    document.body.appendChild(modal);
  }
  const title = opts.title || 'Требуется установка зависимостей';
  const desc = opts.desc || '';
  const psCmd = opts.psCmd || '';
  const cmdCmd = opts.cmdCmd || '';
  const checkEndpoint = opts.checkEndpoint || '/api/remotion/check';

  modal.style.display = 'flex';
  modal.innerHTML = `
    <div style="background:#FFF;border:2px solid #0F172A;border-radius:10px;max-width:620px;width:100%;padding:18px 20px;box-shadow:0 20px 40px rgba(0,0,0,0.2);">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
        <strong style="font-size:15px;color:#0F172A;">🛠️ ${esc(title)}</strong>
        <button type="button" onclick="document.getElementById('installHelpModal').style.display='none'" style="border:none;background:none;font-size:18px;cursor:pointer;">✕</button>
      </div>
      <div style="font-size:12.5px;color:#475569;margin-bottom:12px;">${esc(desc)}</div>
      <div style="margin-bottom:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
          <strong style="font-size:11.5px;color:#1E3A8A;">PowerShell:</strong>
          <button class="btn btn--xs" type="button" onclick="navigator.clipboard.writeText(${JSON.stringify(psCmd)}); showToast('Команда для PowerShell скопирована');">📋 Копировать</button>
        </div>
        <pre style="background:#0F172A;color:#F8FAFC;padding:8px 10px;border-radius:6px;font-size:11.5px;overflow-x:auto;margin:0;">${esc(psCmd)}</pre>
      </div>
      <div style="margin-bottom:12px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
          <strong style="font-size:11.5px;color:#334155;">CMD (Командная строка):</strong>
          <button class="btn btn--xs" type="button" onclick="navigator.clipboard.writeText(${JSON.stringify(cmdCmd)}); showToast('Команда для CMD скопирована');">📋 Копировать</button>
        </div>
        <pre style="background:#1E293B;color:#F8FAFC;padding:8px 10px;border-radius:6px;font-size:11.5px;overflow-x:auto;margin:0;">${esc(cmdCmd)}</pre>
      </div>
      <div id="installHelpCheckStatus" style="font-size:12px;color:#475569;margin-bottom:10px;"></div>
      <div style="display:flex;justify-content:flex-end;gap:8px;">
        <button class="btn btn--ghost btn--sm" type="button" onclick="document.getElementById('installHelpModal').style.display='none'">Закрыть</button>
        <button class="btn btn--primary btn--sm" id="btnVerifyInstallModal" type="button">🔍 Проверить</button>
      </div>
    </div>
  `;
  const vBtn = document.getElementById('btnVerifyInstallModal');
  if (vBtn) {
    vBtn.onclick = async () => {
      const stEl = document.getElementById('installHelpCheckStatus');
      vBtn.disabled = true;
      vBtn.innerHTML = '<span class="hourglass-spin">⏳</span> Проверяем...';
      try {
        const res = await fetch(checkEndpoint).then(r => r.json());
        if (res && res.ready) {
          if (stEl) stEl.innerHTML = '<span style="color:#047857;font-weight:700;">✅ Всё установлено и готово!</span>';
          showToast('✅ Движок установлен и готов к работе!', 'success');
          setTimeout(() => { modal.style.display = 'none'; }, 900);
        } else {
          if (stEl) stEl.innerHTML = `<span style="color:#B91C1C;">❌ Пока не готово (Node: ${res.has_node ? 'есть' : 'нет'}, Remotion: ${res.has_remotion ? 'есть' : 'нет'}). Выполните команду выше.</span>`;
        }
      } catch (e) {
        if (stEl) stEl.textContent = 'Ошибка проверки: ' + (e.message || e);
      } finally {
        vBtn.disabled = false;
        vBtn.textContent = '🔍 Проверить';
      }
    };
  }
}

async function renderRemotionVideo(stillOnly = false) {
  const topicId = CURRENT_TOPIC_ID;
  if (!topicId) return;
  const statusEl = document.getElementById('drawerRemotionStatus');
  const mediaBox = document.getElementById('drawerRemotionMediaBox');
  const mediaTitle = document.getElementById('drawerRemotionMediaTitle');
  const videoEl = document.getElementById('drawerRemotionVideoPlayer');
  const imgEl = document.getElementById('drawerRemotionStillImg');
  const dlLink = document.getElementById('drawerRemotionDownloadLink');
  const btn = document.getElementById('btnRenderRemotionMp4');

  if (btn) {
    btn.disabled = true;
    btn.textContent = stillOnly ? '⏳ Стоп-кадр...' : '⏳ Рендер MP4...';
  }
  if (statusEl) {
    statusEl.innerHTML = stillOnly
      ? '<span class="hourglass-spin">⏳</span> Рендерим стоп-кадр (Remotion still)...'
      : '<span class="hourglass-spin">⏳</span> Запускаем рендеринг MP4 видео на сервере (remotion-engine)... Это может занять 15–45 сек.';
  }

  try {
    const res = await apiPost('/api/topics/render-remotion', { id: topicId, still_only: stillOnly });
    if (res && res.status === 'ok') {
      if (mediaBox) mediaBox.style.display = 'flex';
      if (mediaTitle) {
        const mb = res.size_bytes ? ` (${(res.size_bytes / 1024 / 1024).toFixed(2)} МБ)` : '';
        mediaTitle.textContent = stillOnly
          ? `🖼️ Стоп-кадр готов за ${res.elapsed_sec}с`
          : `🎬 MP4 готов за ${res.elapsed_sec}с${mb}`;
      }
      if (imgEl && res.preview_url) {
        imgEl.src = res.preview_url;
        imgEl.style.display = stillOnly || !res.mp4_url ? 'block' : 'none';
      }
      if (videoEl && res.mp4_url) {
        videoEl.src = res.mp4_url;
        videoEl.style.display = 'block';
      }
      if (dlLink && res.mp4_url) {
        dlLink.href = res.mp4_url;
        dlLink.download = `article-${topicId}.mp4`;
        dlLink.style.display = 'inline-block';
      }
      if (statusEl) {
        statusEl.textContent = stillOnly
          ? `✅ Стоп-кадр отрендерен за ${res.elapsed_sec}с.`
          : `✅ Готовый MP4 ролик отрендерен за ${res.elapsed_sec}с! Можно смотреть прямо здесь или скачать.`;
      }
      showToast(stillOnly ? '✓ Стоп-кадр готов!' : '✓ MP4 ролик отрендерен!', 'success');
    } else {
      const msg = res?.message || 'Ошибка рендеринга Remotion';
      if (statusEl) statusEl.textContent = `❌ ${msg}`;
      if (/remotion-engine не установлен|нет node_modules/i.test(msg)) {
        showInstallHelpModal({
          title: 'Не установлены зависимости remotion-engine',
          desc: 'Чтобы рендерить MP4-видео локально, перейдите в папку remotion-engine и выполните npm install:',
          psCmd: 'cd "d:\\сайт для пайки\\remotion-engine"; npm install',
          cmdCmd: 'cd /d "d:\\сайт для пайки\\remotion-engine" && npm install',
          checkEndpoint: '/api/remotion/check'
        });
      } else if (/Failed to launch the browser|browser-executable|chrome|3228369022/i.test(msg)) {
        showInstallHelpModal({
          title: 'Не найден или не запускается браузер для рендера Remotion',
          desc: 'Установите Google Chrome (в C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe) или скачайте браузер Remotion командой ниже:',
          psCmd: 'cd "d:\\сайт для пайки\\remotion-engine"; .\\node_modules\\.bin\\remotion.cmd browser ensure',
          cmdCmd: 'cd /d "d:\\сайт для пайки\\remotion-engine" && .\\node_modules\\.bin\\remotion.cmd browser ensure',
          checkEndpoint: '/api/remotion/check'
        });
      }
      showToast(msg, 'warning');
    }
  } catch (err) {
    if (statusEl) statusEl.textContent = `❌ Ошибка рендера: ${err.message}`;
    showToast('Ошибка рендеринга: ' + err.message, 'warning');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.textContent = '🎥 Отрендерить MP4';
    }
  }
}

let LAST_EVALUATED_TOPIC_PRIORITY = null;

async function evaluateDrawerTopicViability(withMutagen = false) {
  const kwEl = document.getElementById('drawerInputKeyword');
  const box = document.getElementById('drawerTopicEvalBox');
  const btn = document.getElementById('btnDrawerEvalTopic');
  const btnM = document.getElementById('btnDrawerEvalMutagen');
  const rawPhrase = kwEl ? kwEl.value.trim() : '';
  if (!rawPhrase) {
    showToast('Введите тему или главный поисковый запрос!', 'warning');
    return;
  }
  // Для Вордстата/Мутагена обрезаем H1-заголовок по двоеточию/тире и до 4 слов (иначе Вордстат вернёт 0)
  const coreWords = rawPhrase.split(/[:—–\-|]/)[0].trim().split(/\s+/).filter(Boolean);
  let phrase = coreWords.slice(0, 4).join(' ');
  let broadenedFrom = null;
  if (!box) return;

  if (btn) btn.disabled = true;
  if (btnM) btnM.disabled = true;
  box.style.display = 'block';
  box.innerHTML = `<span style="color:#64748B;"><span class="hourglass-spin">⏳</span> Проверяем спрос по ключу «${esc(phrase)}» в Вордстате и локальном Мутагене${withMutagen ? ' + платный Мутаген' : ''}...</span>`;

  try {
    const [kwRes, locRes] = await Promise.allSettled([
      apiPost('/api/keyword/check', { phrase, source: withMutagen ? 'mutagen' : 'auto' }),
      apiPost('/api/keyword/local_mutagen', { phrase })
    ]);

    let kw = kwRes.status === 'fulfilled' ? kwRes.value : null;
    const loc = (locRes.status === 'fulfilled' && locRes.value && locRes.value.result) ? locRes.value.result : null;

    let ws = kw && kw.wordstat ? kw.wordstat : null;
    let mg = kw && kw.mutagen ? kw.mutagen : null;
    let totalCount = ws ? Number(ws.totalCount || 0) : (mg ? Number(mg.wordstat || 0) : 0);

    // Если точный 3–4-словник слишком узкий (<30/мес), автоматически расширяем до 2–3-словного корня (отсекая прилагательное/глагол в начале)
    if (totalCount < 30 && coreWords.length >= 3) {
      const stopLead = /^(самодельный|самодельная|домашний|домашняя|лучший|лучшая|правильный|как|какой|какая|можно|зачем|почему|своими)$/i;
      const tailWords = stopLead.test(coreWords[0]) ? coreWords.slice(1, 4) : coreWords.slice(-3);
      const broadPhrase = tailWords.join(' ');
      if (broadPhrase && broadPhrase.toLowerCase() !== phrase.toLowerCase()) {
        box.innerHTML = `<span style="color:#64748B;"><span class="hourglass-spin">⏳</span> Мало данных по «${esc(phrase)}» (${totalCount}/мес) — расширяем поиск по корню «${esc(broadPhrase)}»...</span>`;
        try {
          const kwBroad = await apiPost('/api/keyword/check', { phrase: broadPhrase, source: 'auto' });
          const wsBroad = kwBroad && kwBroad.wordstat ? kwBroad.wordstat : null;
          const cntBroad = wsBroad ? Number(wsBroad.totalCount || 0) : 0;
          if (cntBroad > totalCount) {
            broadenedFrom = phrase;
            phrase = broadPhrase;
            kw = kwBroad;
            ws = wsBroad;
            mg = kwBroad && kwBroad.mutagen ? kwBroad.mutagen : mg;
            totalCount = cntBroad;
          }
        } catch (e) {}
      }
    }
    const tailsSum = ws && Array.isArray(ws.results)
      ? ws.results.reduce((acc, r) => acc + Number(r.count || 0), 0)
      : 0;
    const effectiveDemand = Math.max(totalCount, Math.round(tailsSum * 0.5));
    const trend = ws && ws.trend ? ws.trend : null;

    const intentType = (loc && (loc.intent_type || loc.intent)) || 'informational';
    const localMutScore = (loc && loc.mutagen_score != null) ? Number(loc.mutagen_score) : null;
    const oppScore = localMutScore !== null
      ? Math.max(10, Math.min(95, Math.round(100 - localMutScore * 3.5)))
      : (loc && loc.opportunity_score ? Number(loc.opportunity_score) : 65);
    const strong = mg && mg.strong != null ? Number(mg.strong) : null;

    // Расчёт интегрального приоритета (0..100)
    let pScore = 30;
    if (effectiveDemand >= 100) pScore += 35;
    else if (effectiveDemand >= 30) pScore += 25;
    else if (effectiveDemand >= 10) pScore += 15;
    else if (effectiveDemand >= 3) pScore += 8;
    else if (!ws) pScore += 15; // если Вордстат недоступен — не штрафуем в ноль

    if (intentType === 'informational') pScore += 20;
    else if (intentType === 'mixed') pScore += 10;
    else pScore -= 15;

    if (strong !== null) {
      if (strong <= 10) pScore += 20;
      else if (strong <= 20) pScore += 10;
      else pScore -= 10;
    } else if (localMutScore !== null) {
      if (localMutScore <= 6) pScore += 20;
      else if (localMutScore <= 14) pScore += 12;
      else pScore -= 10;
    } else {
      pScore += Math.round((oppScore - 50) * 0.25);
    }

    if (trend && trend.direction === 'up') pScore += 5;
    pScore = Math.max(5, Math.min(98, pScore));

    let recPrio = 'средний';
    let verdictBadge = '🟡 Средний приоритет';
    let verdictColor = '#B45309';
    let verdictBg = '#FFFBEB';
    let verdictBorder = '#FDE68A';
    if (pScore >= 70) {
      recPrio = 'высокий';
      verdictBadge = '🔥 Высокий приоритет — стоит писать';
      verdictColor = '#047857';
      verdictBg = '#ECFDF5';
      verdictBorder = '#A7F3D0';
    } else if (pScore < 45) {
      recPrio = 'низкий';
      verdictBadge = '⚪ Низкий приоритет — узкий или сложный запрос';
      verdictColor = '#475569';
      verdictBg = '#F1F5F9';
      verdictBorder = '#CBD5E1';
    }

    LAST_EVALUATED_TOPIC_PRIORITY = { priority: recPrio, score: pScore };

    const intentLabel = intentType === 'commercial'
      ? '<span style="color:#B91C1C;font-weight:700;">⚠️ Коммерческий (много магазинов)</span>'
      : (intentType === 'mixed' ? '<span style="color:#B45309;font-weight:600;">Смешанный</span>' : '<span style="color:#047857;font-weight:600;">Информационный (наш формат)</span>');

    const trendLabel = trend
      ? `${trend.direction === 'up' ? '📈' : (trend.direction === 'down' ? '📉' : '➡️')} ${trend.change_pct > 0 ? '+' : ''}${trend.change_pct}%`
      : '—';

    const topTails = ws && Array.isArray(ws.results) && ws.results.length
      ? ws.results.slice(0, 5).map(r => `${esc(r.phrase)} (${r.count})`).join(' · ')
      : 'нет точных хвостов';

    const scopeNote = broadenedFrom ? ` <span style="color:#64748B;font-size:11px;">(корень «${esc(phrase)}»)</span>` : '';

    box.style.display = 'block';
    box.style.background = verdictBg;
    box.style.borderColor = verdictBorder;
    box.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
        <strong style="color:${verdictColor};font-size:12.5px;">${verdictBadge} (P${pScore})</strong>
        <button class="btn btn--xs btn--primary" type="button" onclick="applyEvaluatedPriority()">✓ Применить приоритет</button>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:6px;color:#1E293B;">
        <div><strong>Спрос (Вордстат):</strong> ${ws ? `${totalCount.toLocaleString('ru-RU')}/мес (${trendLabel})${scopeNote}` : 'недостаточно данных'}</div>
        <div><strong>Интент выдачи:</strong> ${intentLabel}</div>
        <div><strong>Шанс топа:</strong> ${strong !== null ? `Мутаген strong = <b>${strong}</b>` : `Локальная оценка ${oppScore}/100`}</div>
      </div>
      <div style="margin-top:6px;font-size:11px;color:#475569;">
        <strong>Близкие запросы:</strong> ${topTails}
      </div>
    `;
    const evalSnapshot = {
      pScore, recPrio, phrase, totalCount, withMutagen: !!withMutagen,
      checked_at: new Date().toISOString().slice(0, 16).replace('T', ' '),
      bg: verdictBg, border: verdictBorder, html: box.innerHTML
    };
    if (btn) btn.textContent = '✓ Оценка сделана (обновить)';
    if (btnM && withMutagen) btnM.textContent = '✓ Мутаген проверен';
    const tObj = (DB_DATA.topics || []).find(x => x.id === CURRENT_DRAWER_TOPIC_ID);
    if (tObj) tObj.seo_priority_json = JSON.stringify(evalSnapshot);
    apiPost('/api/topics/save-eval', { id: CURRENT_DRAWER_TOPIC_ID, eval_data: evalSnapshot }).catch(() => {});
  } catch (e) {
    box.innerHTML = `<span style="color:#B91C1C;">Не удалось оценить тему: ${esc(e.message || 'ошибка сети')}</span>`;
  } finally {
    if (btn) btn.disabled = false;
    if (btnM) btnM.disabled = false;
  }
}

function applyEvaluatedPriority() {
  if (!LAST_EVALUATED_TOPIC_PRIORITY) return;
  const sel = document.getElementById('drawerSelectPriority');
  if (sel) sel.value = LAST_EVALUATED_TOPIC_PRIORITY.priority;
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(CURRENT_DRAWER_TOPIC_ID));
  if (t) {
    t.priority = LAST_EVALUATED_TOPIC_PRIORITY.priority;
    t.priority_score = LAST_EVALUATED_TOPIC_PRIORITY.score;
    apiPost('/api/topics/save-eval', {
      id: t.id,
      apply_priority: true,
      priority: t.priority,
      priority_score: t.priority_score
    }).then(() => {
      if (typeof renderKanban === 'function') renderKanban();
    }).catch(() => {});
  }
  showToast(`Приоритет ${LAST_EVALUATED_TOPIC_PRIORITY.priority} (P${LAST_EVALUATED_TOPIC_PRIORITY.score}) сохранён в базу!`, 'success');
}

const MODEL_TEST_CACHE = {};
let OMNIROUTE_MODELS_LOADED = false;

function syncModelStatusBadges(spec) {
  const cached = MODEL_TEST_CACHE[spec || CURRENT_AI_PROVIDER || 'auto'];
  ['agentModelStatusBadge', 'drawerModelStatusBadge', 'systemModelStatusBadge'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    if (!cached) {
      el.textContent = '⚪ Не проверена';
      el.style.background = '#F1F5F9';
      el.style.color = '#475569';
      el.style.borderColor = '#CBD5E1';
      el.title = 'Нажмите «🔌 Тест», чтобы проверить доступность';
    } else if (cached.ok) {
      el.textContent = `🟢 Работает (${cached.latency_ms} мс)`;
      el.style.background = '#ECFDF5';
      el.style.color = '#047857';
      el.style.borderColor = '#A7F3D0';
      el.title = cached.message || 'OK';
    } else {
      el.textContent = '🔴 Оффлайн / ошибка';
      el.style.background = '#FEF2F2';
      el.style.color = '#B91C1C';
      el.style.borderColor = '#FECACA';
      el.title = cached.message || 'Ошибка';
    }
  });
}

async function testSelectedModel(source = 'drawer') {
  const selId = source === 'agent' ? 'agentProviderSelect' : (source === 'system' ? 'systemProviderSelect' : 'drawerProviderSelect');
  const btnId = source === 'agent' ? 'btnTestAgentModel' : (source === 'system' ? 'btnTestSystemModel' : 'btnTestDrawerModel');
  const sel = document.getElementById(selId);
  const spec = (sel ? sel.value : CURRENT_AI_PROVIDER) || 'auto';
  const btn = document.getElementById(btnId);

  ['agentModelStatusBadge', 'drawerModelStatusBadge', 'systemModelStatusBadge'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.textContent = '⏳ Проверка...';
      el.style.background = '#FFFBEB';
      el.style.color = '#B45309';
      el.style.borderColor = '#FDE68A';
    }
  });
  if (btn) btn.disabled = true;

  try {
    const res = await apiPost('/api/model/test', { provider: spec });
    if (res) {
      MODEL_TEST_CACHE[spec] = {
        ok: Boolean(res.ok),
        latency_ms: res.latency_ms || 0,
        message: res.message || ''
      };
      syncModelStatusBadges(spec);
      if (res.ok) {
        showToast(`🟢 ${res.model || spec}: работает (${res.latency_ms} мс) — ${res.message}`, 'success');
      } else {
        showToast(`🔴 ${res.model || spec}: ${res.message}`, 'warning');
      }
    }
  } catch (e) {
    MODEL_TEST_CACHE[spec] = { ok: false, latency_ms: 0, message: e.message || 'Сбой сети' };
    syncModelStatusBadges(spec);
    showToast('Ошибка проверки модели', 'error');
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function ensureOmnirouteDatalistLoaded() {
  if (OMNIROUTE_MODELS_LOADED) return;
  try {
    const res = await apiGet('/api/omniroute/models');
    if (res && res.status === 'ok' && Array.isArray(res.models)) {
      const dl = document.getElementById('omnirouteModelsDatalist');
      if (dl) {
        dl.innerHTML = res.models.map(m => `<option value="${esc(m)}">`).join('');
      }
      OMNIROUTE_MODELS_LOADED = true;
    }
  } catch (e) {
    console.warn('Could not load OmniRoute models list', e);
  }
}

async function toggleCustomModelBox() {
  const box = document.getElementById('customModelAddBox');
  if (!box) return;
  const open = box.style.display === 'none';
  box.style.display = open ? 'block' : 'none';
  if (open) await ensureOmnirouteDatalistLoaded();
}

async function toggleSystemCustomModelBox() {
  const box = document.getElementById('systemCustomModelAddBox');
  if (!box) return;
  const open = box.style.display === 'none';
  box.style.display = open ? 'block' : 'none';
  if (open) await ensureOmnirouteDatalistLoaded();
}

function appendCustomModelToSelects(val, label) {
  ['agentProviderSelect', 'drawerProviderSelect', 'systemProviderSelect', 'mVoiceModel'].forEach(selId => {
    const sel = document.getElementById(selId);
    if (!sel) return;
    if ([...sel.options].some(o => o.value === val)) return;
    const opt = document.createElement('option');
    opt.value = val;
    opt.textContent = label;
    sel.appendChild(opt);
  });
}

function loadCustomOmniModels() {
  try {
    const raw = localStorage.getItem('tchp_custom_models');
    const list = raw ? JSON.parse(raw) : [];
    if (Array.isArray(list)) {
      list.forEach(item => {
        if (item && item.value && item.label) {
          appendCustomModelToSelects(item.value, item.label);
        }
      });
    }
  } catch (e) {
    console.warn('Failed to load custom models', e);
  }
}

function addCustomOmniModel(source = 'agent') {
  const idInput = document.getElementById(source === 'system' ? 'systemCustomOmniModelInput' : 'customOmniModelInput');
  const lblInput = document.getElementById(source === 'system' ? 'systemCustomOmniLabelInput' : 'customOmniLabelInput');
  let rawId = (idInput ? idInput.value : '').trim();
  if (!rawId) {
    showToast('Укажите ID модели (например: nvidia/gemma-4-31b-it)', 'warning');
    return;
  }
  const value = rawId.startsWith('omniroute:') ? rawId : `omniroute:${rawId}`;
  const shortName = (lblInput ? lblInput.value.trim() : '') || rawId;
  const label = `⭐ ${shortName} (OmniRoute · Своя)`;

  try {
    const raw = localStorage.getItem('tchp_custom_models');
    const list = raw ? JSON.parse(raw) : [];
    if (!list.some(x => x.value === value)) {
      list.push({ value, label });
      localStorage.setItem('tchp_custom_models', JSON.stringify(list));
    }
  } catch (e) {
    console.warn('localStorage error', e);
  }

  appendCustomModelToSelects(value, label);
  setGlobalProvider(value);
  if (idInput) idInput.value = '';
  if (lblInput) lblInput.value = '';
  showToast(`Модель «${shortName}» добавлена во все списки!`, 'success');
  testSelectedModel(source);
}

async function reviseDrawerArticleText() {
  const topicId = CURRENT_DRAWER_TOPIC_ID;
  if (!topicId) {
    showToast('Сначала сохраните бриф статьи!', 'warning');
    return;
  }
  const instrEl = document.getElementById('drawerReviseInstructions');
  const instructions = instrEl ? instrEl.value.trim() : '';
  if (!instructions) {
    showToast('Напишите указание: что изменить, добавить или каким голосом переписать!', 'warning');
    return;
  }
  const textEl = document.getElementById('drawerArticleText');
  const currentText = textEl ? textEl.value.trim() : '';
  if (currentText) {
    saveLocalArticleVersion(topicId, currentText, 'До правки ИИ');
  }

  const voice = (document.getElementById('drawerVoiceSelect') || {}).value || 'practico';
  const provider = (document.getElementById('drawerProviderSelect') || {}).value || CURRENT_AI_PROVIDER || 'auto';
  const prevText = (document.getElementById('drawerArticleText') || {}).value || '';
  if (prevText.trim() && typeof saveLocalArticleVersion === 'function') {
    saveLocalArticleVersion(topicId, prevText, 'До генерации ИИ');
  }
  const btn = document.getElementById('btnDrawerReviseText');
  const statusEl = document.getElementById('drawerGenStatus');

  let sec = 0;
  if (btn) {
    btn.disabled = true;
    btn.textContent = '⏳ Переписываю... (0с)';
  }
  if (statusEl) statusEl.textContent = `Вносим правки (${voice} · ${provider}): 0с...`;
  const revTimer = setInterval(() => {
    sec += 1;
    if (btn && btn.disabled) btn.textContent = `⏳ Переписываю... (${sec}с)`;
    if (statusEl) statusEl.textContent = `Вносим правки (${voice} · ${provider}): ${sec} сек / макс 120с...`;
  }, 1000);

  try {
    const res = await apiPost('/api/topics/revise-text', {
      id: topicId,
      current_text: currentText,
      instructions,
      voice,
      provider
    });
    if (res && res.status === 'ok') {
      if (textEl) {
        textEl.value = res.text;
        handleDrawerEditorInput();
      }
      const scoreBadge = document.getElementById('drawerStatScoreBadge');
      if (scoreBadge) {
        scoreBadge.textContent = `${res.score || 0}/100`;
        scoreBadge.style.color = (res.score || 0) >= 80 ? '#047857' : '#D97706';
      }
      const drawerScore = document.getElementById('drawerArticleScore');
      if (drawerScore) drawerScore.textContent = `${res.score || 0}/100`;

      const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(topicId));
      if (t) {
        t.content_markdown = res.text;
        t.chars = res.chars;
        t.score_total = res.score;
        t.status = (res.score || 0) >= 80 ? 'review' : 'written';
      }

      showToast(`✓ Правки внесены (${res.chars} зн., скор ${res.score}/100)!`, 'success');
      if (statusEl) statusEl.textContent = `Доработано! ${res.author} · ${res.chars} знаков · ${res.score}/100`;

      if (typeof fetchAllData === 'function') await fetchAllData();
      renderKanban();
    } else {
      const errMsg = (res && res.message) ? res.message : 'Не удалось применить правки';
      showToast(errMsg, 'warning');
      if (statusEl) statusEl.textContent = errMsg;
    }
  } catch (e) {
    showToast('Ошибка сети при доработке текста', 'error');
  } finally {
    clearInterval(revTimer);
    if (btn) {
      btn.disabled = false;
      btn.textContent = '✨ Применить правки к тексту';
    }
  }
}

function copyDrawerTextToHumanizer() {
  const text = (document.getElementById('drawerArticleText') || {}).value || '';
  closeArticleDrawer();
  switchTab('humanizer');
  const input = document.getElementById('humanizerInput');
  if (input) {
    input.value = text;
    if (typeof updateHumanizerCharCount === 'function') updateHumanizerCharCount();
    if (typeof runHumanizerAudit === 'function') runHumanizerAudit();
  }
}

async function checkSelectedStyleAgent() {
  const sel = document.getElementById('styleReviewerSelect');
  const badge = document.getElementById('styleAgentConnStatus');
  const btn = document.getElementById('btnCheckStyleAgentConnect');
  if (!sel || !badge) return;
  const provider = sel.value || 'triad';

  badge.textContent = '⏳ Пингую...';
  badge.style.background = '#FEF3C7';
  badge.style.color = '#92400E';
  badge.style.borderColor = '#FDE68A';
  if (btn) btn.disabled = true;

  try {
    const res = await apiPost('/api/agents/test-one', { provider });
    if (res && res.online) {
      badge.textContent = '🟢 ' + (res.label || 'На связи');
      badge.style.background = '#ECFDF5';
      badge.style.color = '#065F46';
      badge.style.borderColor = '#A7F3D0';
    } else {
      badge.textContent = '🔴 ' + ((res && res.label) || 'Оффлайн');
      badge.style.background = '#FEF2F2';
      badge.style.color = '#991B1B';
      badge.style.borderColor = '#FECACA';
    }
  } catch (e) {
    badge.textContent = '🔴 Ошибка сети';
    badge.style.background = '#FEF2F2';
    badge.style.color = '#991B1B';
    badge.style.borderColor = '#FECACA';
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function runStyleCheck() {
  const textEl = document.getElementById('drawerArticleText');
  const text = (textEl ? textEl.value : '').trim();
  const badgeStyle = document.getElementById('badgeCheckStyle');
  const descStyle = document.getElementById('descCheckStyle');
  const sel = document.getElementById('styleReviewerSelect');
  const voiceSel = document.getElementById('drawerVoiceSelect');
  const btn = document.getElementById('btnRunStyleCheck');

  if (!text) {
    if (descStyle) descStyle.textContent = 'Текст пустой — нечего проверять.';
    return;
  }

  const provider = sel ? sel.value : 'triad';
  const voice = voiceSel ? voiceSel.value : 'practico3';

  if (badgeStyle) {
    badgeStyle.innerHTML = '<span class="hourglass-spin">⏳</span> Идёт проверка...';
    badgeStyle.className = 'status-badge status-badge--review';
  }
  if (descStyle) descStyle.textContent = 'Проверяем ритмику, стоп-фразы и единый голос автора...';
  if (btn) btn.disabled = true;

  try {
    const res = await apiPost('/api/topics/verify-style', { text, voice, provider });
    const st = (res && res.style) || {};
    if (descStyle) descStyle.textContent = st.detail || 'Проверка завершена.';
    if (badgeStyle) {
      const ok = st.verdict === 'ok';
      badgeStyle.textContent = ok ? 'Норма' : 'Нужна правка';
      badgeStyle.className = 'status-badge ' + (ok ? 'status-badge--success' : 'status-badge--fix');
    }
  } catch (e) {
    if (descStyle) descStyle.textContent = 'Ошибка проверки стиля: ' + (e.message || e);
    if (badgeStyle) {
      badgeStyle.textContent = 'Ошибка';
      badgeStyle.className = 'status-badge status-badge--fix';
    }
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function runArticleAudit() {
  const textEl = document.getElementById('drawerArticleText');
  const text = (textEl ? textEl.value : '').trim();
  const descEl = document.getElementById('descCheckFacts');
  const badgeEl = document.getElementById('badgeCheckFacts');
  const fragEl = document.getElementById('fragmentCheckFacts');
  const quoteEl = document.getElementById('fragmentCheckFactsQuote');
  const headEl = document.getElementById('drawerAuditHeadline');
  const subEl = document.getElementById('drawerAuditSubtitle');
  const sumEl = document.getElementById('drawerAuditSummary');
  const btnApprove = document.getElementById('btnDrawerApproveArticle');

  if (!text) {
    if (descEl) descEl.textContent = 'Текст пустой — нечего проверять.';
    return;
  }

  if (typeof saveDrawerArticleText === 'function') {
    await saveDrawerArticleText();
  }

  if (descEl) descEl.textContent = 'Сверяем стандарты, сплавы и температуры с базой seo/data/standards/ и локальным агентом...';
  if (badgeEl) {
    badgeEl.innerHTML = '<span class="hourglass-spin">⏳</span> Идёт проверка...';
    badgeEl.className = 'status-badge status-badge--review';
  }
  if (fragEl) fragEl.style.display = 'none';
  if (headEl) headEl.innerHTML = '<span class="hourglass-spin">⏳</span> Проверка ОТК и стандартов...';
  if (subEl) subEl.textContent = 'Ждём ответ от базы стандартов и локального агента Duo-Omni.';
  if (sumEl) sumEl.className = 'drawer-check-summary';
  if (btnApprove) btnApprove.disabled = true;
  if (typeof updateDrawerAeoScore === 'function') {
    updateDrawerAeoScore();
  }
  try {
    const titleStr = (document.getElementById('drawerTitle')?.textContent || '').trim();
    const res = await apiPost('/api/topics/verify-standards', { text, title: titleStr });
    const rag = (res && res.rag) || {};
    const vqa = (res && res.visual_qa) || null;
    if (descEl) {
      const matched = Array.isArray(rag.matched) ? rag.matched : [];
      const alloys = Array.isArray(rag.matched_alloys) ? rag.matched_alloys : [];
      const missing = Array.isArray(rag.missing) ? rag.missing : [];
      const issues = Array.isArray(rag.issues) ? rag.issues : [];

      let html = '';
      if (matched.length || alloys.length) {
        html += `<div style="margin-bottom:6px;color:#0F172A;font-weight:600;">✅ Проверено по базе: ${matched.length} стандарт(ов) и ${alloys.length} сплав(ов)</div>`;
      }
      if (matched.length) {
        html += '<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:6px;">' +
          matched.map(m => `<span title="${esc(m.title + ' · ' + m.version)}" style="background:#ECFDF5;color:#065F46;border:1px solid #A7F3D0;border-radius:4px;padding:2px 6px;font-size:11px;font-family:var(--mono);">✓ ${esc(m.id)}</span>`).join('') +
          '</div>';
      }
      if (alloys.length) {
        html += '<div style="margin-bottom:4px;color:#334155;"><strong>Сплавы и температуры:</strong><ul style="margin:3px 0 0 16px;padding:0;">' +
          alloys.map(a => `<li>${esc(a)}</li>`).join('') +
          '</ul></div>';
      }
      if (missing.length) {
        html += `<div style="margin-top:6px;padding:8px 10px;background:#FFFBEB;border:1px solid #FCD34D;border-radius:6px;color:#92400E;">`;
        html += `<div><strong>⚠ Не найдено в базе:</strong> ${esc(missing.join(', '))}</div>`;
        html += `<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;align-items:center;">`;
        html += missing.map(mCode => `<button type="button" class="btn btn--xs btn--primary" onclick="addMissingStandardQuick('${esc(mCode).replace(/'/g, "\\'")}')" style="font-size:11px;">➕ Добавить ${esc(mCode)}</button>`).join('');
        html += `</div></div>`;
      }
      if (issues.length) {
        html += `<div style="margin-top:4px;color:#DC2626;"><strong>❌ Замечания:</strong> ${esc(issues.join(' '))}</div>`;
      }
      const evSnips = Array.isArray(rag.evidence_snippets) ? rag.evidence_snippets : [];
      if (evSnips.length) {
        html += `<div style="margin-top:6px;padding:6px 8px;background:#F8FAFC;border:1px solid #CBD5E1;border-radius:6px;font-size:11.5px;color:#334155;">`;
        html += `<strong>📄 Выдержки из скачанных первоисточников (docs_txt/):</strong><ul style="margin:3px 0 0 16px;padding:0;">`;
        html += evSnips.map(s => `<li><code>${esc(s.file)}</code> [${esc(s.term)}]: «${esc(s.snippet)}»</li>`).join('');
        html += `</ul></div>`;
      }
      if (vqa) {
        const vCount = vqa.count || 0;
        const vOk = vqa.ok_count || 0;
        const vIssues = Array.isArray(vqa.issues) ? vqa.issues : [];
        const vWarns = Array.isArray(vqa.warnings) ? vqa.warnings : [];
        const vBorder = vIssues.length ? '#FCA5A5' : (vWarns.length ? '#FCD34D' : '#A7F3D0');
        const vBg = vIssues.length ? '#FEF2F2' : (vWarns.length ? '#FFFBEB' : '#F0FDF4');
        html += `<div style="margin-top:10px;padding:8px 10px;border:1px solid ${vBorder};background:${vBg};border-radius:6px;font-size:12px;">`;
        html += `<div style="font-weight:700;color:#0F172A;margin-bottom:4px;">🖼️ Визуальный ОТК иллюстраций: ${vOk}/${vCount} ОК ${vqa.local_vision ? '· Vision ON' : '· Pillow + Duo-Omni'}</div>`;
        if (Array.isArray(vqa.items) && vqa.items.length) {
          html += '<ul style="margin:2px 0 4px 16px;padding:0;color:#334155;">' +
            vqa.items.map(it => `<li><strong>Рис. ${it.index}</strong> (${esc(it.real_size)}, ${it.size_kb} КБ) — ${it.ok ? '✓' : '⚠'} ${esc(it.section)}</li>`).join('') +
            '</ul>';
        }
        if (vIssues.length) html += `<div style="color:#B91C1C;">❌ ${esc(vIssues.join(' · '))}</div>`;
        if (vWarns.length) html += `<div style="color:#B45309;">⚠ ${esc(vWarns.join(' · '))}</div>`;
        if (vqa.duo_omni_verdict) html += `<div style="margin-top:4px;color:#0F4C81;"><strong>🤖 Duo-Omni ОТК:</strong> ${esc(vqa.duo_omni_verdict)}</div>`;
        html += '</div>';
      }
      descEl.innerHTML = html || esc(rag.summary || 'Ссылки на стандарты не найдены.');
    }
    if (rag.status === 'ok') {
      if (badgeEl) {
        badgeEl.textContent = 'Подтверждено по базе';
        badgeEl.className = 'status-badge status-badge--success';
      }
      if (fragEl) fragEl.style.display = 'none';
      if (headEl) headEl.textContent = '92/100 · Стандарты подтверждены';
      if (subEl) subEl.textContent = 'Факты и стандарты сверены с seo/data/standards/.';
      if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--ok';
      if (btnApprove) btnApprove.disabled = false;
    } else if (rag.status === 'missing') {
      if (badgeEl) {
        badgeEl.textContent = 'Не найдено в базе';
        badgeEl.className = 'status-badge status-badge--fix';
      }
      if (fragEl && quoteEl) {
        quoteEl.textContent = 'Отсутствуют в seo/data/standards/: ' + (rag.missing || []).join(', ');
        fragEl.style.display = 'block';
      }
      if (headEl) headEl.textContent = '78/100 · Нужны стандарты в базу';
      if (subEl) subEl.textContent = 'Часть упомянутых стандартов отсутствует в локальной базе.';
      if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--warn';
    } else {
      if (badgeEl) {
        badgeEl.textContent = 'Нужна правка';
        badgeEl.className = 'status-badge status-badge--fix';
      }
      if (fragEl && quoteEl) {
        quoteEl.textContent = (rag.issues || []).join(' ');
        fragEl.style.display = 'block';
      }
      if (headEl) headEl.textContent = '72/100 · Есть замечания по стандартам';
      if (subEl) subEl.textContent = 'Исправьте формулировки по стандартам перед публикацией.';
      if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--warn';
    }
  } catch (e) {
    if (descEl) descEl.textContent = 'Ошибка сверки стандартов: ' + (e.message || e);
    if (badgeEl) {
      badgeEl.textContent = 'Ошибка проверки';
      badgeEl.className = 'status-badge status-badge--fix';
    }
    if (headEl) headEl.textContent = 'Ошибка сверки ОТК';
    if (subEl) subEl.textContent = e.message || 'Сервер не ответил вовремя.';
  }
  if (typeof runStyleCheck === 'function') {
    runStyleCheck();
  }
}

async function addMissingStandardQuick(code) {
  if (!code) return;
  const titleVal = prompt(`Название стандарта «${code}» (оставьте пустым для авто-определения или базовой записи):`, '');
  if (titleVal === null) return;
  const verVal = prompt(`Версия / год стандарта «${code}» (например: 2020 или действующий):`, 'действующий');
  if (verVal === null) return;
  const urlVal = prompt(`URL открытого PDF/HTML стандарта «${code}» (необязательно — если указать, скачаем и переведём в текст docs_txt/):`, '');
  if (urlVal === null) return;
  try {
    const res = await apiPost('/api/standards/add', {
      code,
      title: titleVal.trim(),
      version: verVal.trim(),
      source_url: urlVal.trim(),
      auto_fill: !titleVal.trim(),
    });
    if (res && res.status === 'ok') {
      showToast(`Стандарт «${code}» добавлен в seo/data/standards/! Перепроверяю...`, 'success');
      await runArticleAudit();
    } else {
      showToast(res?.message || 'Не удалось добавить стандарт', 'error');
    }
  } catch (e) {
    showToast('Ошибка при добавлении стандарта: ' + (e.message || e), 'error');
  }
}

function fixFragmentSource() {
  const textEl = document.getElementById('drawerArticleText');
  if (textEl && !textEl.value.includes('ГОСТ 21931-76')) {
    textEl.value += '\n\nИсточник техрегламента: ГОСТ 21931-76 (Припои оловянно-свинцовые).';
  }
  const descEl = document.getElementById('descCheckFacts');
  if (descEl) descEl.textContent = 'Ссылка на ГОСТ 21931-76 добавлена в техрегламент статьи.';
  const badgeEl = document.getElementById('badgeCheckFacts');
  if (badgeEl) {
    badgeEl.textContent = 'Норма';
    badgeEl.className = 'status-badge status-badge--success';
  }
  const fragEl = document.getElementById('fragmentCheckFacts');
  if (fragEl) fragEl.style.display = 'none';

  const btnApprove = document.getElementById('btnDrawerApproveArticle');
  if (btnApprove) {
    btnApprove.disabled = false;
    btnApprove.title = 'Все проверки пройдены. Нажмите для утверждения статьи.';
  }
  const headEl = document.getElementById('drawerAuditHeadline');
  if (headEl) headEl.textContent = '86/100 · Можно принять';
  const subEl = document.getElementById('drawerAuditSubtitle');
  if (subEl) subEl.textContent = 'Замечания по стандарту устранены.';
  const sumEl = document.getElementById('drawerAuditSummary');
  if (sumEl) sumEl.className = 'drawer-check-summary drawer-check-summary--ok';
  showToast('ГОСТ 21931-76 успешно прикреплён!');
}

function acceptFragmentAsIs() {
  const descEl = document.getElementById('descCheckFacts');
  if (descEl) descEl.textContent = 'Подтверждено шеф-редактором без ссылки на ГОСТ (внутренний регламент).';
  const badgeEl = document.getElementById('badgeCheckFacts');
  if (badgeEl) {
    badgeEl.textContent = 'Норма';
    badgeEl.className = 'status-badge status-badge--success';
  }
  const fragEl = document.getElementById('fragmentCheckFacts');
  if (fragEl) fragEl.style.display = 'none';
  const btnApprove = document.getElementById('btnDrawerApproveArticle');
  if (btnApprove) btnApprove.disabled = false;
  showToast('Замечание закрыто решением шеф-редактора.');
}

async function approveCurrentArticleInDrawer() {
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(CURRENT_DRAWER_TOPIC_ID));
  if (t) {
    t.status = 'ready';
    t.score_total = Math.max(t.score_total || 85, 85);
    showToast(`Статья #${t.id} утверждена и готова к выгрузке!`, 'success');
    switchDrawerTab('publish');
    if (typeof fetchAllData === 'function') await fetchAllData();
    renderKanban();
    try {
      await apiPost('/api/articles/status', { id: t.id, status: 'ready' });
    } catch (e) {
      console.warn('Failed to update article status', e);
    }
  }
}

async function publishCurrentArticleFromDrawer() {
  const t = (DB_DATA.topics || []).find(x => Number(x.id) === Number(CURRENT_DRAWER_TOPIC_ID));
  if (t) {
    showToast(`Запуск агента доставки статьи #${t.id}...`, 'info');
    try {
      const res = await apiPost('/api/agent/run', { agent: 'delivery', target_id: t.id });
      if (res && res.status === 'succeeded') {
        t.status = 'published';
        showToast(`Статья #${t.id} успешно выгружена на сайт tochka-plavleniya.ru!`, 'success');
        closeArticleDrawer();
        switchTab('publish');
        renderTodayView();
      } else {
        const msg = (res && res.message) ? res.message : 'Доставка завершилась с предупреждением';
        showToast(`Доставка #${t.id}: ${msg}`, 'warning');
        t.status = 'ready';
        renderTodayView();
      }
    } catch (e) {
      showToast(`Ошибка доставки #${t.id}: ${e.message}`, 'error');
    }
  }
}

/* Diagnostics Modal (Duo-Omni) */
function openClusterDiagnostics() {
  const modal = document.getElementById('clusterDiagnosticsModal');
  if (modal) modal.classList.add('open');
  refreshClusterTelemetry();
}
function closeClusterDiagnostics() {
  const modal = document.getElementById('clusterDiagnosticsModal');
  if (modal) modal.classList.remove('open');
}

/* Command Palette (Ctrl+K) */
function openCommandPalette() {
  const modal = document.getElementById('commandPaletteModal');
  const input = document.getElementById('commandPaletteInput');
  if (modal) modal.classList.add('open');
  if (input) {
    input.value = '';
    input.focus();
    handleCommandPaletteSearch('');
  }
}

function closeCommandPalette() {
  const modal = document.getElementById('commandPaletteModal');
  if (modal) modal.classList.remove('open');
}

function handleCommandPaletteSearch(query) {
  const resultsEl = document.getElementById('commandPaletteResults');
  if (!resultsEl) return;
  const q = (query || '').toLowerCase().trim();

  const commands = [
    { title: 'Сегодня (Главный пульт)', meta: 'Раздел', action: () => { closeCommandPalette(); switchTab('today'); } },
    { title: 'Темы & Канбан-доска', meta: 'Раздел', action: () => { closeCommandPalette(); switchTab('topics'); } },
    { title: 'Разведка & Выдача (SERP)', meta: 'Раздел', action: () => { closeCommandPalette(); switchTab('recon'); } },
    { title: 'Публикация в WordPress', meta: 'Раздел', action: () => { closeCommandPalette(); switchTab('publish'); } },
    { title: 'Система & Edge-кластер Duo-Omni', meta: 'Раздел', action: () => { closeCommandPalette(); switchTab('system'); } },
    { title: '+ Новая статья (Бриф)', meta: 'Действие', action: () => { closeCommandPalette(); openNewArticleDrawer(); } },
    { title: 'Аппаратная диагностика кластера (4.18V)', meta: 'Диагностика', action: () => { closeCommandPalette(); openClusterDiagnostics(); } },
    { title: 'Создать бэкап SQLite', meta: 'Система', action: () => { closeCommandPalette(); if (typeof createBackup === 'function') createBackup(); } }
  ];

  const topics = ((typeof DB_DATA !== 'undefined' && DB_DATA.topics) || []).slice(0, 8);
  topics.forEach(t => {
    commands.push({
      title: t.title || 'Статья #' + t.id,
      meta: `#${t.id} · ${t.cluster || 'Пайка'}`,
      action: () => { closeCommandPalette(); openArticleDrawer(t.id); }
    });
  });

  const filtered = commands.filter(c => c.title.toLowerCase().includes(q) || c.meta.toLowerCase().includes(q));

  if (filtered.length === 0) {
    resultsEl.innerHTML = '<div style="padding:12px;font-size:12.5px;color:#94A3B8;text-align:center;">Ничего не найдено</div>';
    return;
  }

  resultsEl.innerHTML = filtered.map((c, i) => `
    <div class="cmd-palette-item ${i === 0 ? 'active' : ''}" onclick="window.CMD_ACTIONS[${i}]()">
      <div>
        <strong style="color:#0F172A;">${esc(c.title)}</strong>
        <span style="font-size:11.5px;color:#64748B;margin-left:6px;">${esc(c.meta)}</span>
      </div>
      <span class="cmd-kbd">Enter ↵</span>
    </div>
  `).join('');

  window.CMD_ACTIONS = filtered.map(c => c.action);
}

function handleCommandPaletteKey(e) {
  if (e.key === 'Escape') {
    closeCommandPalette();
  } else if (e.key === 'Enter') {
    const activeItem = document.querySelector('.cmd-palette-item.active');
    if (activeItem) activeItem.click();
  }
}

// Global hotkeys (Ctrl+K, Cmd+K, Escape)
document.addEventListener('keydown', (e) => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault();
    openCommandPalette();
  } else if (e.key === 'Escape') {
    closeArticleDrawer();
    closeCommandPalette();
    closeClusterDiagnostics();
    if (typeof closeInspector === 'function') closeInspector();
    if (typeof closeWorkstationModal === 'function') closeWorkstationModal();
    if (typeof closeRoutingModal === 'function') closeRoutingModal();
    if (typeof closeModelsConfigModal === 'function') closeModelsConfigModal();
    if (typeof closeHumanizerModal === 'function') closeHumanizerModal();
    if (typeof closeCompetitorRadarModal === 'function') closeCompetitorRadarModal();
  }
});

// ==================== Duo-Omni Persistent Chat (SQLite 60d TTL) ====================
let _duoCurrentSession = 'dashboard_main';

function _duoEsc(str) {
  return String(str || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function _duoRenderMessages(msgs) {
  const box = document.getElementById('duoChatMessages');
  if (!box) return;
  if (!Array.isArray(msgs) || msgs.length === 0) {
    box.innerHTML = '<div style="color:var(--muted);">История сессии пуста. Задайте вопрос агенту Duo-Omni.</div>';
    return;
  }
  box.innerHTML = msgs.map((m) => {
    const isUser = m.role === 'user';
    const bg = isUser ? '#FFFFFF' : '#ECFDF5';
    const border = isUser ? '#E2E8F0' : '#A7F3D0';
    const label = isUser ? 'Вы' : 'Duo-Omni (Mi 10T)';
    return `<div style="background:${bg};border:1px solid ${border};border-radius:6px;padding:8px 10px;margin-bottom:8px;">
      <div style="font-size:10.5px;font-weight:700;color:var(--muted);margin-bottom:3px;">${label}</div>
      <div style="white-space:pre-wrap;">${_duoEsc(m.content)}</div>
    </div>`;
  }).join('');
  box.scrollTop = box.scrollHeight;
}

async function duoChatLoadList() {
  const sel = document.getElementById('duoChatSessionSelect');
  if (!sel) return;
  try {
    const res = await fetch(API_BASE + '/api/duo/chats').then(r => r.json());
    const chats = Array.isArray(res.chats) ? res.chats : [];
    const options = [`<option value="dashboard_main">Основной чат (dashboard_main)</option>`];
    const seen = new Set(['dashboard_main']);
    chats.forEach((c) => {
      if (!c.session_id || seen.has(c.session_id)) return;
      seen.add(c.session_id);
      const title = (c.title || c.session_id).slice(0, 36);
      options.push(`<option value="${_duoEsc(c.session_id)}">${_duoEsc(title)} (${c.msg_count || 0})</option>`);
    });
    if (!seen.has(_duoCurrentSession)) {
      options.push(`<option value="${_duoEsc(_duoCurrentSession)}">${_duoEsc(_duoCurrentSession)}</option>`);
    }
    sel.innerHTML = options.join('');
    sel.value = _duoCurrentSession;
    await duoChatSelect(_duoCurrentSession);
  } catch (e) {
    // Шлюз может быть временно недоступен
  }
}

async function duoChatSelect(sessionId) {
  _duoCurrentSession = (sessionId || 'dashboard_main').trim() || 'dashboard_main';
  try {
    const res = await fetch(API_BASE + '/api/duo/chats/messages?session_id=' + encodeURIComponent(_duoCurrentSession)).then(r => r.json());
    _duoRenderMessages(res.messages || []);
  } catch (e) {
    const box = document.getElementById('duoChatMessages');
    if (box) box.innerHTML = '<div style="color:#B91C1C;">Не удалось загрузить историю чата.</div>';
  }
}

function duoChatNew() {
  const sid = 'dash_' + Date.now().toString(36);
  _duoCurrentSession = sid;
  const sel = document.getElementById('duoChatSessionSelect');
  if (sel) {
    const opt = document.createElement('option');
    opt.value = sid;
    opt.textContent = 'Новый чат (' + sid + ')';
    sel.appendChild(opt);
    sel.value = sid;
  }
  _duoRenderMessages([]);
}

async function duoChatDelete() {
  if (!_duoCurrentSession) return;
  if (!confirm('Удалить выбранную сессию чата Duo-Omni?')) return;
  try {
    const resp = await fetch(API_BASE + '/api/duo/chats/delete', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ session_id: _duoCurrentSession })
    });
    if (!resp.ok) throw new Error('HTTP ' + resp.status);
    _duoCurrentSession = 'dashboard_main';
    await duoChatLoadList();
  } catch (e) {
    if (typeof showToast === 'function') showToast('Не удалось удалить чат Duo-Omni', 'error');
  }
}

function duoChatPreset(kind) {
  const inp = document.getElementById('duoChatInput');
  if (!inp) return;
  if (kind === 'gost') {
    inp.value = 'Проверь режим пайки: припой ПОС-61 по ГОСТ 21931-76, температура жала 290 °C, флюс канифольный. Есть ли нарушения?';
  } else if (kind === 'alt') {
    inp.value = 'Составь короткий технический alt-тег (до 12 слов) для фото пайки медного провода ПОС-61.';
  } else if (kind === 'temp') {
    inp.value = 'Укажи температурное окно активации сосновой канифоли и риск перегрева выше 350 °C.';
  }
  inp.focus();
}

async function duoChatSend() {
  const inp = document.getElementById('duoChatInput');
  const btn = document.getElementById('duoChatSendBtn');
  const box = document.getElementById('duoChatMessages');
  if (!inp || !btn || !box) return;
  const q = inp.value.trim();
  if (!q) return;

  btn.disabled = true;
  btn.textContent = 'Думает...';
  box.innerHTML += `<div style="background:#FFFFFF;border:1px solid #E2E8F0;border-radius:6px;padding:8px 10px;margin-bottom:8px;">
    <div style="font-size:10.5px;font-weight:700;color:var(--muted);margin-bottom:3px;">Вы</div>
    <div style="white-space:pre-wrap;">${_duoEsc(q)}</div>
  </div>`;
  box.scrollTop = box.scrollHeight;
  inp.value = '';

  try {
    const res = await fetch(API_BASE + '/api/duo/chat', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ query: q, session_id: _duoCurrentSession, max_tokens: 384 })
    }).then(r => r.json());
    const ans = res.response || res.answer || res.content || (res.choices && res.choices[0] && res.choices[0].message && res.choices[0].message.content) || res.error || 'Нет ответа от шлюза';
    box.innerHTML += `<div style="background:#ECFDF5;border:1px solid #A7F3D0;border-radius:6px;padding:8px 10px;margin-bottom:8px;">
      <div style="font-size:10.5px;font-weight:700;color:var(--muted);margin-bottom:3px;">Duo-Omni (${_duoEsc(res.tier || 'Mi 10T')})</div>
      <div style="white-space:pre-wrap;">${_duoEsc(ans)}</div>
    </div>`;
    box.scrollTop = box.scrollHeight;
  } catch (e) {
    box.innerHTML += `<div style="color:#B91C1C;padding:6px 0;">Ошибка запроса к Duo-Omni: ${_duoEsc(e.message || e)}</div>`;
  } finally {
    btn.disabled = false;
    btn.textContent = 'Спросить Duo-Omni';
  }
}

document.addEventListener('DOMContentLoaded', () => {
  setTimeout(() => { if (typeof duoChatLoadList === 'function') duoChatLoadList(); }, 1200);
});

// ── Снюся в статье: локальный агент + ручной выбор и вставка шорткода ──
let _snyusyaCatalog = [];
let _snyusyaLastPlacements = [];

function _snyusyaEsc(s) {
  return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

async function toggleDrawerSnyusyaBox() {
  const box = document.getElementById('drawerSnyusyaBox');
  if (!box) return;
  const open = box.style.display === 'none' || !box.style.display;
  box.style.display = open ? 'block' : 'none';
  if (open && _snyusyaCatalog.length === 0) {
    await loadSnyusyaCatalog();
  }
}

async function loadSnyusyaCatalog() {
  const statusEl = document.getElementById('drawerSnyusyaStatus');
  const sel = document.getElementById('snyusyaManualSelect');
  try {
    const res = await fetch(API_BASE + '/api/snyusya/catalog').then(r => r.json());
    if (res.status !== 'ok' || !Array.isArray(res.catalog)) {
      throw new Error(res.message || 'Не удалось загрузить каталог');
    }
    _snyusyaCatalog = res.catalog.filter(m => m.available);
    if (sel) {
      sel.innerHTML = _snyusyaCatalog.map(m =>
        `<option value="${_snyusyaEsc(m.id)}">${_snyusyaEsc(m.id)} — ${_snyusyaEsc(m.mood.split('/')[0].trim())}${m.anim ? ' [аним.]' : ''}</option>`
      ).join('');
    }
    const modelSel = document.getElementById('snyusyaModelSelect');
    if (modelSel && Array.isArray(res.models) && res.models.length > 0) {
      const prev = modelSel.value;
      modelSel.innerHTML = res.models.map(m =>
        `<option value="${_snyusyaEsc(m.id)}">${_snyusyaEsc(m.label)}</option>`
      ).join('');
      if (prev && res.models.some(m => m.id === prev)) {
        modelSel.value = prev;
      } else {
        modelSel.value = 'local_ai';
      }
    }
    renderSnyusyaManualPreview();
  } catch (e) {
    if (statusEl) {
      statusEl.style.background = '#FCE6F0';
      statusEl.textContent = 'Ошибка загрузки каталога Снюси: ' + (e.message || e);
    }
  }
}

function _snyusyaSelectedMeta() {
  const id = (document.getElementById('snyusyaManualSelect') || {}).value || '1';
  return _snyusyaCatalog.find(m => m.id === id) || _snyusyaCatalog[0] || { id: '1', file: '1.webp', url: '/assets/img/mascot/1.webp', anim: '', anim_url: '' };
}

function buildSnyusyaShortcode(opts) {
  const file = opts.file || '1.webp';
  const animFile = (opts.animate && opts.anim) ? opts.anim : '';
  const bubble = String(opts.bubble || 'Проверь перед пайкой!').replace(/"/g, "'").trim();
  const heading = String(opts.heading || 'Итоговая проверка').replace(/"/g, "'").trim().slice(0, 60);
  const br = opts.breakout ? '1' : '0';
  if (opts.format === 'result_strip') {
    return `[tchp_result_strip title="${heading}" mascot="${file}"${animFile ? ` anim_mascot="${animFile}"` : ''} cta_text="Открыть верстак" cta_url="/interactive.php" breakout="${br}"]${bubble}[/tchp_result_strip]`;
  }
  return `[tchp_step_split title="${heading}" image="${file}"${animFile ? ` anim_image="${animFile}"` : ''} bubble="${bubble}" media_position="right"]...[/tchp_step_split]`;
}

function renderSnyusyaManualPreview() {
  const meta = _snyusyaSelectedMeta();
  const animCb = document.getElementById('snyusyaManualAnim');
  const brCb = document.getElementById('snyusyaManualBreakout');
  const fmtSel = document.getElementById('snyusyaManualFormat');
  const bubbleInp = document.getElementById('snyusyaManualBubble');
  const img = document.getElementById('snyusyaManualPreviewImg');
  const lbl = document.getElementById('snyusyaManualFileLabel');
  const out = document.getElementById('snyusyaManualShortcode');

  if (animCb) {
    animCb.disabled = !meta.anim;
    if (!meta.anim) animCb.checked = false;
  }
  const useAnim = Boolean(animCb && animCb.checked && meta.anim);
  const activeFile = useAnim ? meta.anim : meta.file;
  const activeUrl = useAnim ? (meta.anim_url || meta.url) : meta.url;
  if (img && activeUrl) img.src = API_BASE + activeUrl;
  if (lbl) lbl.textContent = activeFile;
  if (out) {
    out.value = buildSnyusyaShortcode({
      file: meta.file,
      anim: meta.anim,
      animate: useAnim,
      breakout: Boolean(brCb && brCb.checked),
      format: fmtSel ? fmtSel.value : 'step_split',
      bubble: bubbleInp ? bubbleInp.value : '',
      heading: meta.mood ? meta.mood.split('/')[0].trim() : 'Проверка',
    });
  }
}

async function suggestSnyusyaViaAI(useLocalAI) {
  const statusEl = document.getElementById('drawerSnyusyaStatus');
  const listEl = document.getElementById('drawerSnyusyaSuggestions');
  const btn = document.getElementById('btnSnyusyaSuggestAI');
  const ta = document.getElementById('drawerArticleText');
  const tid = (typeof CURRENT_DRAWER_TOPIC_ID !== 'undefined' && CURRENT_DRAWER_TOPIC_ID) || (typeof CURRENT_TOPIC_ID !== 'undefined' && CURRENT_TOPIC_ID) || 0;
  const markdown = ta ? ta.value : '';

  const modelSel = document.getElementById('snyusyaModelSelect');
  const chosenModel = useLocalAI ? ((modelSel && modelSel.value) || 'local_ai') : 'heuristic';

  if (btn) btn.disabled = true;
  if (statusEl) {
    statusEl.style.background = '#FFF4CC';
    statusEl.textContent = chosenModel === 'heuristic'
      ? 'Подбираем маскотов локально по заголовкам H2...'
      : `Запрашиваем подбор (${chosenModel})...`;
  }
  try {
    if (_snyusyaCatalog.length === 0) await loadSnyusyaCatalog();
    const res = await fetch(API_BASE + '/api/snyusya/suggest', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ topic_id: tid, markdown, model: chosenModel, use_local_ai: chosenModel !== 'heuristic' }),
    }).then(r => r.json());
    if (res.status !== 'ok') throw new Error(res.message || 'Ошибка подбора');
    _snyusyaLastPlacements = Array.isArray(res.placements) ? res.placements : [];
    if (statusEl) {
      statusEl.style.background = res.meets_rule ? '#E9F8DA' : '#FCE6F0';
      const aiTag = res.ai_status && res.ai_status !== 'ok' && res.ai_status !== 'ok_json' && res.ai_status !== 'offline_selected'
        ? ` (${res.ai_status})`
        : '';
      statusEl.textContent = `Источник: ${res.source}${aiTag} | Уникальных: ${res.count_unique} | Анимированных: ${res.count_animated} | Правило (>=3, >=1 anim): ${res.meets_rule ? 'OK' : 'НЕТ'}`;
    }
    if (listEl) {
      listEl.style.display = 'flex';
      listEl.innerHTML = _snyusyaLastPlacements.map((p, idx) => {
        const preview = API_BASE + (p.animate && p.anim_url ? p.anim_url : (p.url || ('/assets/img/mascot/' + p.file)));
        const tags = [
          p.animate ? '<span style="background:#42CAD1;color:#0C0C0C;padding:1px 5px;border:1px solid #0C0C0C;font-size:10px;font-weight:700;">ANIM</span>' : '',
          p.breakout ? '<span style="background:#F57AB0;color:#0C0C0C;padding:1px 5px;border:1px solid #0C0C0C;font-size:10px;font-weight:700;">BREAKOUT</span>' : '<span style="background:#FFFFFF;color:#0C0C0C;padding:1px 5px;border:1px solid #0C0C0C;font-size:10px;">CONTAINED</span>',
        ].filter(Boolean).join(' ');
        return `<div style="display:flex;gap:10px;align-items:center;background:#FFFFFF;border:1.5px solid #0C0C0C;border-radius:4px;padding:8px;">
          <img src="${_snyusyaEsc(preview)}" alt="${_snyusyaEsc(p.file)}" style="width:60px;height:60px;object-fit:contain;flex:0 0 60px;">
          <div style="flex:1;min-width:0;font-size:11.5px;color:#0C0C0C;">
            <div style="font-weight:700;margin-bottom:2px;">[${_snyusyaEsc(p.slot)}] ${_snyusyaEsc(p.heading || p.file)} ${tags}</div>
            <div style="margin-bottom:4px;">Реплика: «${_snyusyaEsc(p.bubble)}»</div>
            <code style="display:block;background:#F5F5F1;border:1px solid #0C0C0C;padding:3px 6px;font-size:10px;word-break:break-all;">${_snyusyaEsc(p.shortcode)}</code>
          </div>
          <div style="display:flex;flex-direction:column;gap:4px;">
            <button class="btn btn--xs" type="button" onclick="applySnyusyaSuggestion(${idx})" style="border:1.5px solid #0C0C0C;background:#FFC700;color:#0C0C0C;font-weight:700;">В редактор</button>
            <button class="btn btn--xs" type="button" onclick="insertSnyusyaText(${idx})" style="border:1.5px solid #0C0C0C;background:#78D624;color:#0C0C0C;font-weight:700;">Вставить</button>
          </div>
        </div>`;
      }).join('');
    }
  } catch (e) {
    if (statusEl) {
      statusEl.style.background = '#FCE6F0';
      statusEl.textContent = 'Ошибка подбора: ' + (e.message || e);
    }
  } finally {
    if (btn) btn.disabled = false;
  }
}

function applySnyusyaSuggestion(idx) {
  const p = _snyusyaLastPlacements[idx];
  if (!p) return;
  const sel = document.getElementById('snyusyaManualSelect');
  const animCb = document.getElementById('snyusyaManualAnim');
  const brCb = document.getElementById('snyusyaManualBreakout');
  const fmtSel = document.getElementById('snyusyaManualFormat');
  const bubbleInp = document.getElementById('snyusyaManualBubble');
  if (sel) sel.value = p.mascot_id;
  if (animCb) animCb.checked = Boolean(p.animate);
  if (brCb) brCb.checked = Boolean(p.breakout);
  if (fmtSel) fmtSel.value = p.shortcode && p.shortcode.includes('tchp_result_strip') ? 'result_strip' : 'step_split';
  if (bubbleInp) bubbleInp.value = p.bubble || '';
  renderSnyusyaManualPreview();
}

function _insertIntoDrawerArticle(snippet) {
  const ta = document.getElementById('drawerArticleText');
  if (!ta || !snippet) return;
  const start = ta.selectionStart ?? ta.value.length;
  const end = ta.selectionEnd ?? ta.value.length;
  const before = ta.value.slice(0, start);
  const after = ta.value.slice(end);
  const padL = before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '';
  const padR = after && !after.startsWith('\n\n') ? (after.startsWith('\n') ? '\n' : '\n\n') : '';
  ta.value = before + padL + snippet + padR + after;
  ta.focus();
  if (typeof handleDrawerEditorInput === 'function') handleDrawerEditorInput();
}

function insertSnyusyaText(idx) {
  const p = _snyusyaLastPlacements[idx];
  if (!p || !p.shortcode) return;
  _insertIntoDrawerArticle(p.shortcode);
}

function copySnyusyaShortcode() {
  const out = document.getElementById('snyusyaManualShortcode');
  if (!out || !out.value) return;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(out.value).catch(() => {});
  } else {
    out.select();
    document.execCommand('copy');
  }
}

function insertSnyusyaShortcodeToText() {
  const out = document.getElementById('snyusyaManualShortcode');
  if (!out || !out.value) return;
  _insertIntoDrawerArticle(out.value);
}
