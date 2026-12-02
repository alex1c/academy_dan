<?php
/**
 * Latest news + announcements (standard WP queries).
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
		'post__not_in' => array(),
	)
);

$announcements = new WP_Query(
	array(
		'post_type' => 'page',
		'posts_per_page' => 3,
		'meta_key' => '_academy_dan_is_announcement',
		'meta_value' => '1',
		'no_found_rows' => true,
	)
);
?>
<section class="academy-section" aria-labelledby="academy-news-title">
	<div class="academy-shell">
		<div class="academy-section__head">
			<div>
				<h2 id="academy-news-title"><?php esc_html_e('Новости и объявления', 'academy-dan-child'); ?></h2>
				<p><?php esc_html_e('Актуальные материалы портала.', 'academy-dan-child'); ?></p>
			</div>
			<a class="academy-btn academy-btn--ghost" href="<?php echo esc_url(home_url('/novosti/')); ?>">
				<?php esc_html_e('Все новости', 'academy-dan-child'); ?>
			</a>
		</div>

		<div class="academy-feed-grid">
			<div class="academy-feed-col">
				<h3><?php esc_html_e('Новости', 'academy-dan-child'); ?></h3>
				<div class="academy-feed-list">
					<?php if ($news->have_posts()) : ?>
						<?php while ($news->have_posts()) : ?>
							<?php $news->the_post(); ?>
							<article <?php post_class('academy-feed-card academy-feed-card--news'); ?>>
								<p class="academy-meta">
									<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
										<?php echo esc_html(get_the_date()); ?>
									</time>
								</p>
								<h4><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h4>
								<?php
								$excerpt = get_the_excerpt();
								if ($excerpt) {
									echo '<p>' . esc_html(wp_strip_all_tags($excerpt)) . '</p>';
								}
								?>
								<a class="academy-feed-card__more" href="<?php the_permalink(); ?>">
									<?php esc_html_e('Читать полностью', 'academy-dan-child'); ?>
								</a>
							</article>
						<?php endwhile; ?>
						<?php wp_reset_postdata(); ?>
					<?php else : ?>
						<div class="academy-alert academy-alert--empty">
							<?php esc_html_e('Пока нет опубликованных новостей.', 'academy-dan-child'); ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="academy-feed-col">
				<h3><?php esc_html_e('Объявления', 'academy-dan-child'); ?></h3>
				<div class="academy-feed-list">
					<?php if ($announcements->have_posts()) : ?>
						<?php while ($announcements->have_posts()) : ?>
							<?php $announcements->the_post(); ?>
							<article <?php post_class('academy-feed-card academy-feed-card--announce'); ?>>
								<span class="academy-chip academy-chip--info"><?php esc_html_e('Объявление', 'academy-dan-child'); ?></span>
								<p class="academy-meta">
									<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
										<?php echo esc_html(get_the_date()); ?>
									</time>
								</p>
								<h4><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h4>
								<a class="academy-feed-card__more" href="<?php the_permalink(); ?>">
									<?php esc_html_e('Подробнее', 'academy-dan-child'); ?>
								</a>
							</article>
						<?php endwhile; ?>
						<?php wp_reset_postdata(); ?>
					<?php else : ?>
						<div class="academy-alert academy-alert--empty">
							<?php esc_html_e('Важных объявлений пока нет.', 'academy-dan-child'); ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</section>
