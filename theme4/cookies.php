<?php
/**
 * Template Name: Политика cookie
 * Description: Информация об использовании технических cookie
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 */
require_once __DIR__ . '/includes/functions.php';

$page_title = "Политика использования файлов cookie — ТОЧКА ПЛАВЛЕНИЯ";
$page_desc = "Информация об использовании файлов cookie и аналогичных технологий на портале Точка Плавления.";
$current_page = 'cookies';
$site_root = function_exists('home_url') ? home_url('/') : '/';

include __DIR__ . '/includes/header.php';
?>

  <!-- Main Content -->
  <main class="w-full flex-grow pb-10 space-y-6" id="main-content">

    <section class="zine-card">
      <div class="zine-card__bar">
        <span>LEGAL // COOKIE POLICY</span>
        <span><span class="portal-dot" aria-hidden="true"></span>РЕВИЗИЯ: СЕНТЯБРЬ 2026</span>
      </div>
      <div class="zine-card__body space-y-3">
        <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
        <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 pr-16" aria-label="Хлебные крошки">
          <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
          <span aria-hidden="true">→</span>
          <span class="text-ink font-bold">Политика использования файлов cookie</span>
        </nav>
        <h1 class="article-title">
          Политика использования файлов cookie
        </h1>
        <p class="hero-lead">
          Мы используем минимальный набор технических cookie и локальных настроек, чтобы сайт запоминал тему оформления и ваше согласие.
        </p>
      </div>
    </section>

    <article class="space-y-5 text-sm sm:text-base text-ink-muted leading-relaxed">
      <section class="section-frame">
        <h2 class="section-tab">01. Что такое файлы cookie?</h2>
        <div class="section-box">
          <p class="m-0">
            Cookie (куки) — это небольшие текстовые фрагменты данных, которые ваш браузер сохраняет на устройстве при посещении веб-страниц. Они помогают сайту запомнить ваши предпочтения.
          </p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">02. Какие куки мы используем</h2>
        <div class="section-box space-y-3">
          <p class="m-0">Наш портал использует минимальный технический набор cookie-файлов и локальных хранилищ:</p>
          <div class="tech-table-wrap">
            <table class="tech-table">
              <thead>
                <tr>
                  <th scope="col">Имя Cookie / Данных</th>
                  <th scope="col">Назначение</th>
                  <th scope="col">Срок хранения</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="mono">tp_cookie_consent</td>
                  <td>Хранит выбор согласия на использование необязательных технологий.</td>
                  <td class="mono">1 год</td>
                </tr>
                <tr>
                  <td class="mono">tp_theme</td>
                  <td>Сохраняет выбранную тему (светлая/тёмная) в локальном хранилище (localStorage).</td>
                  <td class="mono">До очистки кэша</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">03. Как отключить cookie?</h2>
        <div class="section-box">
          <p class="m-0">
            Вы можете запретить сохранение cookie в настройках любого браузера (Chrome, Firefox, Safari, Edge). Обратите внимание, что в этом случае баннер куки будет выводиться при каждом визите, а выбранная тема оформления может не сохраняться.
          </p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">04. Контакты</h2>
        <div class="section-box">
          <p class="m-0">
            Если у вас есть вопросы по работе портала, напишите нам по адресу: <code class="font-mono text-ink bg-paper-subtle px-1 py-0.5 rounded border border-paper-border">privacy@tochka-plavleniya.ru</code>
          </p>
        </div>
      </section>
    </article>

    <div class="result-strip">
      <span>ТОЧКА ПЛАВЛЕНИЯ · 2026</span>
      <div class="flex flex-wrap gap-2.5">
        <a class="btn btn-secondary" href="<?= esc_url($site_root) ?>terms.php">Пользовательское соглашение →</a>
        <a class="btn btn-primary" href="<?= esc_url($site_root) ?>privacy.php">Политика конфиденциальности →</a>
      </div>
    </div>

  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
