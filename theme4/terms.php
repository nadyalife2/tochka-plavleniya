<?php
/**
 * Template Name: Пользовательское соглашение
 * Description: Условия использования материалов и инженерный отказ от ответственности
 *
 * @package ТОЧКА ПЛАВЛЕНИЯ
 */
require_once __DIR__ . '/includes/functions.php';

$page_title = "Пользовательское соглашение — ТОЧКА ПЛАВЛЕНИЯ";
$page_desc = "Пользовательское соглашение, условия использования материалов и инженерный отказ от ответственности портала Точка Плавления.";
$current_page = 'terms';
$site_root = function_exists('home_url') ? home_url('/') : '/';
include __DIR__ . '/includes/header.php';
?>

  <!-- Main Content -->
  <main class="w-full flex-grow pb-10 space-y-6" id="main-content">

    <section class="zine-card">
      <div class="zine-card__bar">
        <span>LEGAL // TERMS OF USE</span>
        <span><span class="portal-dot" aria-hidden="true"></span>РЕВИЗИЯ: СЕНТЯБРЬ 2026</span>
      </div>
      <div class="zine-card__body space-y-3">
        <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
        <nav class="text-xs font-mono text-ink-muted flex items-center gap-1.5 pr-16" aria-label="Хлебные крошки">
          <a class="underline hover:text-ink" href="<?= esc_url($site_root) ?>">Главная</a>
          <span aria-hidden="true">→</span>
          <span class="text-ink font-bold">Пользовательское соглашение</span>
        </nav>
        <h1 class="article-title">
          Пользовательское соглашение и инженерный отказ от ответственности
        </h1>
        <p class="hero-lead">
          Условия использования материалов, расчётных моделей и интерактивных инструментов проекта «ТОЧКА ПЛАВЛЕНИЯ».
        </p>
      </div>
    </section>

    <article class="space-y-5 text-sm sm:text-base text-ink-muted leading-relaxed">
      <section class="section-frame">
        <h2 class="section-tab">01. Предмет соглашения</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">1.1. Настоящее Пользовательское соглашение (далее — «Соглашение») регулирует порядок использования материалов, калькуляторов, таблиц термопрофилей и статей сайта <strong>«ТОЧКА ПЛАВЛЕНИЯ»</strong> (далее — «Сайт»).</p>
          <p class="m-0">1.2. Использование любых разделов Сайта означает безоговорочное согласие пользователя с условиями настоящего Соглашения.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab section-tab--defect">02. Инженерный отказ от ответственности (Дисклеймер)</h2>
        <div class="section-box section-box--defect space-y-2.5">
          <p class="m-0">2.1. Все опубликованные материалы, включая температурные диапазоны, режимы преднагрева, рецептуры и симуляторы термопрофилей, носят <strong>исключительно научно-познавательный, справочный и ознакомительный характер</strong>.</p>
          <p class="m-0">2.2. Пайка радиоэлектронных компонентов, работа с термовоздушными станциями, инфракрасными термостолами и химическими флюсами сопряжена с рисками термических ожогов, повреждения электронных компонентов и выделения аэрозолей.</p>
          <p class="m-0">2.3. Администрация Сайта не несёт ответственности за любой прямой или косвенный ущерб (повреждение печатных плат, кристалла BGA, оборудования), возникший в результате применения информации или расчётов, размещённых на Сайте.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">03. Интеллектуальная собственность и правила цитирования</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">3.1. Текстовые материалы, интерактивные алгоритмы калькуляторов, авторские инженерные схемы и дизайн верстака являются объектами авторского права проекта «ТОЧКА ПЛАВЛЕНИЯ».</p>
          <p class="m-0">3.2. Свободное цитирование и републикация фрагментов материалов разрешается при обязательном указании активной гиперссылки на первоисточник на сайте <code>tochka-plavleniya.ru</code>.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">04. Изменение условий</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">4.1. Администрация Сайта оставляет за собой право вносить изменения в настоящее Соглашение в любое время без предварительного уведомления пользователей. Актуальная редакция всегда доступна по адресу <code>/terms.php</code>.</p>
        </div>
      </section>

      <section class="section-frame">
        <h2 class="section-tab">05. Платные сервисы, лимиты и возврат средств</h2>
        <div class="section-box space-y-2.5">
          <p class="m-0">5.1. Доступ к расширенным функциям верстака, калькуляторам и Vision-аудиту предоставляется по подписочной модели или пакетами кредитов.</p>
          <p class="m-0">5.2. <strong>Политика добросовестного использования (Fair-Use):</strong> В платный тариф «Мастер PRO» включён ежемесячный пакет из 120 проверок. Автоматизированный парсинг, перепродажа API или запуск ботов через аккаунт без письменного согласования запрещены.</p>
          <p class="m-0">5.3. <strong>Порядок возврата (Refund Policy):</strong> Пользователь вправе запросить 100% возврат средств в течение 7 календарных дней с момента оплаты при условии, что с момента активации было израсходовано менее 10% лимита проверок.</p>
          <p class="m-0">5.4. <strong>Отказ от ответственности за AI-диагностику:</strong> Результаты нейросетевого анализа пайки по фото (SolderCam-Pro Vision) носят рекомендательно-консультативный характер и не заменяют официальное заключение ОТК по ГОСТ Р ИСО 9001.</p>
        </div>
      </section>
    </article>

    <div class="result-strip">
      <span>ТОЧКА ПЛАВЛЕНИЯ · 2026</span>
      <div class="flex flex-wrap gap-2.5">
        <a class="btn btn-secondary" href="<?= esc_url($site_root) ?>privacy.php">Политика конфиденциальности →</a>
        <a class="btn btn-primary" href="<?= esc_url($site_root) ?>">На главную →</a>
      </div>
    </div>

  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
