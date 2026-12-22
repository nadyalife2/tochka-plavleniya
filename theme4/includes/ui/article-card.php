<?php
/**
 * @var array $article - The article array
 * @var bool $is_featured - Whether this is the featured (large) card
 */
$is_featured = $is_featured ?? false;
$level = $article['level'] ?? 'Новичок';
$art_href = function_exists('tchp_get_article_url')
    ? tchp_get_article_url($article['slug'], $article['id'] ?? 0)
    : ($article['slug'] . '/');
$card_class = $is_featured ? 'article-card article-card--wide article-card--img-left' : 'article-card article-card--half article-card--img-right';
?>
<a href="<?= esc_url($art_href) ?>" class="<?= $card_class ?>">
  <img src="<?= e($article['image']) ?>" alt="" class="article-card__img" loading="lazy">
  <div class="article-card__body">
    <div class="article-card__meta">[<?= e($article['tag']) ?>] · <?= e($level) ?> · <?= e($article['read_min']) ?> мин</div>
    <h3 class="article-card__title"><?= e($article['title']) ?></h3>
    <p class="article-card__excerpt"><?= e($article['excerpt']) ?></p>
  </div>
  <?php if ($is_featured): ?><span class="arrow" aria-hidden="true">→</span><?php endif; ?>
</a>
