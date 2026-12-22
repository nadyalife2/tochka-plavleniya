<?php
/**
 * The template for displaying the blog posts feed (Snyusya Notebook UI)
 *
 * @package TCHP
 * @version 4.0.0
 */

get_header();
?>

<main id="main-content" class="w-full flex-grow py-8 sm:py-10">
  <div class="container space-y-8">

    <section class="zine-card" aria-labelledby="home-feed-title">
      <div class="zine-card__bar">
        <span class="portal-dot" aria-hidden="true"></span>
        <span>ЖУРНАЛ · ЛЕНТА ПУБЛИКАЦИЙ</span>
        <span>ОТКРЫТАЯ ЛАБОРАТОРИЯ ТЧП</span>
      </div>
      <div class="zine-card__body">
        <span class="otk-stamp" aria-label="Штамп ОТК">ОТК</span>
        <h1 id="home-feed-title" class="text-3xl sm:text-4xl font-bold tracking-tight text-ink">Лента статей и регламентов</h1>
        <p class="text-sm font-mono text-ink-muted">Все публикации открытой лаборатории «Точка Плавления» — режимы пайки, сплавы, дефекты и разборы.</p>
      </div>
    </section>

    <?php if (have_posts()) : ?>
      <section class="section-frame" aria-label="Список публикаций">
        <div class="section-tab section-tab--articles">СТАТЬИ И РЕГЛАМЕНТЫ</div>
        <div class="section-box">
          <div class="articles-bento">
            <?php while (have_posts()) : the_post();
              $cats = get_the_category();
              $cat_name = (!empty($cats) && isset($cats[0]->name)) ? $cats[0]->name : 'Гайд';
            ?>
              <article <?php post_class('article-card article-card--half flex flex-col justify-between gap-4'); ?>>
                <div class="space-y-3">
                  <?php if (has_post_thumbnail()) : ?>
                    <div class="article-card__media rounded overflow-hidden border border-paper-border h-44 bg-paper">
                      <?php the_post_thumbnail('medium_large', ['class' => 'w-full h-full object-cover']); ?>
                    </div>
                  <?php endif; ?>

                  <div class="article-card__meta flex items-center justify-between gap-2 text-xs font-mono text-ink-muted">
                    <span><?php echo esc_html(get_the_date('j M Y')); ?></span>
                    <span class="pill-tag-yellow text-[11px]"><?php echo esc_html($cat_name); ?></span>
                  </div>

                  <h2 class="article-card__title font-bold text-lg text-ink leading-snug">
                    <a class="hover:underline decoration-ink" href="<?php the_permalink(); ?>">
                      <?php the_title(); ?>
                    </a>
                  </h2>

                  <p class="text-xs text-ink-muted leading-relaxed">
                    <?php echo esc_html(wp_trim_words(get_the_excerpt(), 20)); ?>
                  </p>
                </div>

                <div class="pt-3 border-t border-paper-border flex items-center justify-between text-xs font-mono">
                  <span class="text-ink-faint">Автор: <?php echo esc_html(get_the_author()); ?></span>
                  <a class="text-ink font-bold hover:underline" href="<?php the_permalink(); ?>">Читать →</a>
                </div>
              </article>
            <?php endwhile; ?>
          </div>

          <div class="pt-6 flex justify-center">
            <?php
            the_posts_pagination([
                'mid_size'  => 2,
                'prev_text' => '← Назад',
                'next_text' => 'Вперёд →',
            ]);
            ?>
          </div>
        </div>
      </section>
    <?php else : ?>
      <div class="zine-card" role="status">
        <div class="zine-card__body text-center py-8">
          <p class="text-ink-muted font-mono">Записей пока нет.</p>
        </div>
      </div>
    <?php endif; ?>

  </div>
</main>

<?php
get_footer();
