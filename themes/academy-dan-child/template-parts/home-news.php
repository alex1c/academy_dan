<?php
/**
 * Latest posts + announcements (standard WP queries).
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$news = new WP_Query(
	array(
		'post_type' => 'post',
		'posts_per_page' => 3,
		'ignore_sticky_posts' => true,
		'no_found_rows' => true,
	)
);

$announcements = new WP_Query(
	array(
		'post_type' => 'page',
		'post_parent' => 0,
		'posts_per_page' => 3,
		'meta_key' => '_academy_dan_is_announcement',
		'meta_value' => '1',
		'no_found_rows' => true,
	)
);
?>
<section class="ad-section" aria-labelledby="ad-news-title">
	<div class="ad-shell">
		<div class="ad-section__head">
			<div>
				<h2 id="ad-news-title"><?php esc_html_e('Новости и объявления', 'academy-dan-child'); ?></h2>
				<p><?php esc_html_e('Редактируются через обычный редактор WordPress (Gutenberg).', 'academy-dan-child'); ?></p>
			</div>
			<a class="ad-btn ad-btn--ghost" href="<?php echo esc_url(home_url('/novosti/')); ?>">
				<?php esc_html_e('Все новости', 'academy-dan-child'); ?>
			</a>
		</div>

		<div class="ad-news-list">
			<div>
				<?php if ($news->have_posts()) : ?>
					<?php while ($news->have_posts()) : ?>
						<?php $news->the_post(); ?>
						<article <?php post_class('ad-news-item'); ?>>
							<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
							<p class="ad-meta">
								<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
									<?php echo esc_html(get_the_date()); ?>
								</time>
							</p>
							<?php the_excerpt(); ?>
						</article>
					<?php endwhile; ?>
					<?php wp_reset_postdata(); ?>
				<?php else : ?>
					<div class="ad-alert ad-alert--empty">
						<?php esc_html_e('Пока нет опубликованных новостей. Создайте запись в разделе «Записи».', 'academy-dan-child'); ?>
					</div>
				<?php endif; ?>
			</div>
			<div>
				<h3 class="screen-reader-text"><?php esc_html_e('Объявления', 'academy-dan-child'); ?></h3>
				<?php if ($announcements->have_posts()) : ?>
					<?php while ($announcements->have_posts()) : ?>
						<?php $announcements->the_post(); ?>
						<article <?php post_class('ad-news-item'); ?>>
							<span class="ad-chip ad-chip--info"><?php esc_html_e('Объявление', 'academy-dan-child'); ?></span>
							<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
							<p class="ad-meta">
								<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
									<?php echo esc_html(get_the_date()); ?>
								</time>
							</p>
						</article>
					<?php endwhile; ?>
					<?php wp_reset_postdata(); ?>
				<?php else : ?>
					<div class="ad-alert ad-alert--empty">
						<?php esc_html_e('Важные объявления появятся здесь после публикации страниц с пометкой объявления.', 'academy-dan-child'); ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</section>
