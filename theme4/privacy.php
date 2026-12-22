<?php
/**
 * Template Name: Политика конфиденциальности
 * Description: Положение о нулевом сборе данных (152-ФЗ compliant)
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 */
require_once __DIR__ . '/includes/functions.php';

$page_title = "Политика конфиденциальности — ТОЧКА ПЛАВЛЕНИЯ";
$page_desc = "Политика конфиденциальности и правила обработки персональных данных портала Точка Плавления.";
$current_page = 'privacy';
$site_root = function_exists('home_url') ? home_url('/') : '/';
include __DIR__ . '/includes/header.php';
?>

  <!-- Main Content -->
  <main class="w-full flex-grow pb-10 space-y-6" id="main-content">

    <section class="zine-card">
      <div class="zine-card__bar">
        <span>LEGAL // 152-ФЗ COMPLIANT</span>
        <span><span class="portal-dot" aria-hidden="true"></span>РЕВИЗИЯ: СЕНТЯБРЬ 2026</span>
      </div>
      <div class="zine-card__body space-y-3">
        <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
        <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 pr-16" aria-label="Хлебные крошки">
          <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
          <span aria-hidden="true">→</span>
          <span class="text-ink font-bold">Политика конфиденциальности</span>
        </nav>
        <h1 class="article-title">
          Политика конфиденциальности и положение о нулевом сборе персональных данных
        </h1>
        <p class="hero-lead">
          Сайт «ТОЧКА ПЛАВЛЕНИЯ» функционирует в режиме открытого образовательного справочника. Мы принципиально не собираем персональные данные пользователей.
        </p>
      </div>
    </section>

    <div class="postit-note">
      <div class="postit-note__title">ПРИНЦИП ZERO-PII</div>
      <p class="text-sm leading-relaxed m-0">«Нулевой сбор данных — не маркетинг, а архитектура сайта».</p>
    </div>

    <article class="space-y-5 text-sm sm:text-base text-ink-muted leading-relaxed">
      <section class="section-frame">
        <h2 class="section-tab">01. Общие положения и статус ресурса</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">1.1. Настоящая Политика определяет порядок обработки информации на сайте <strong>«ТОЧКА ПЛАВЛЕНИЯ»</strong> (далее — «Сайт»).</p>
          <p class="m-0">1.2. Сайт является исключительно <strong>информационно-справочным и образовательным ресурсом</strong>, посвящённым технологиям монтажа РЭА, радиоэлектронике, свойствам сплавов и теплофизике пайки.</p>
          <p class="m-0">1.3. В соответствии с Федеральным законом РФ № 152-ФЗ «О персональных данных», Сайт <strong>не осуществляет сбор, обработку, систематизацию или хранение персональных данных физических лиц</strong>.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">02. Отсутствие регистрации и форм сбора данных</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">2.1. На Сайте <strong>отключена регистрация пользователей</strong>, закрыты комментарии, отсутствуют формы подписки с вводом e-mail, формы обратной связи и любые иные интерфейсы ввода персональных данных (ФИО, телефоны, адреса).</p>
          <p class="m-0">2.2. Сайт не требует авторизации и доступен всем посетителям на полностью анонимной основе.</p>
          <p class="m-0">2.3. В связи с отсутствием сбора и обработки персональных данных, Сайт не является оператором персональных данных и освобождён от необходимости подачи уведомления в Роскомнадзор в порядке ст. 22 Федерального закона № 152-ФЗ.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">03. Использование файлов Cookie и локального хранилища</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">3.1. Для удобства взаимодействия Сайт использует исключительно технические файлы <code>Cookie</code> и локальное хранилище браузера (<code>localStorage</code>):</p>
          <ul class="bullet-list font-mono text-xs">
            <li><code>tp_theme</code> (localStorage) — сохранение выбранной цветовой темы (светлая / тёмная);</li>
            <li><code>tp_cookie_consent</code> (Cookie / localStorage) — сохранение факта согласия с использованием cookie;</li>
            <li>Параметры состояния интерактивных калькуляторов сохраняются локально.</li>
          </ul>
          <p class="m-0">3.2. Указанные данные хранятся исключительно на устройстве пользователя и не передаются на сторонние серверы.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">04. Обезличенная веб-аналитика (Яндекс Метрика)</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">4.1. Для подсчёта общей посещаемости, анализа популярных разделов и оптимизации скорости загрузки страниц на Сайте может применяться сервис веб-аналитики <strong>«Яндекс Метрика»</strong> (ООО «Яндекс»).</p>
          <p class="m-0">4.2. Сервис собирает исключительно <strong>обезличенные статистические сведения</strong> (количество просмотров, тип браузера, разрешение экрана, источник перехода) в агрегированном виде без идентификации конкретного пользователя.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">05. Внешние ссылки и партнёрские материалы</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">5.1. Сайт может содержать гиперссылки на сторонние ресурсы (производители оборудования, маркетплейсы, технические стандарты IPC/ГОСТ). Сайт не несёт ответственности за политику конфиденциальности сторонних ресурсов.</p>
        </div>
      </section>
    </article>

    <div class="result-strip">
      <span>ТОЧКА ПЛАВЛЕНИЯ · 2026</span>
      <div class="flex flex-wrap gap-2.5">
        <a class="btn btn-secondary" href="<?= esc_url($site_root) ?>terms.php">Пользовательское соглашение →</a>
        <a class="btn btn-primary" href="<?= esc_url($site_root) ?>">На главную →</a>
      </div>
    </div>

  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
