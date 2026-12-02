<?php
/**
 * Fallback index — keep portal chrome consistent.
 *
 * @package AcademyDanChild
 */

get_header('portal');
?>
<main id="academy-main" class="academy-page">
	<div class="academy-shell">
		<?php if (have_posts()) : ?>
			<?php while (have_posts()) : ?>
				<?php the_post(); ?>
				<article <?php post_class('academy-news-item'); ?> style="margin-bottom:1.5rem;">
					<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					<p class="academy-meta">
						<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
							<?php echo esc_html(get_the_date()); ?>
						</time>
					</p>
					<?php the_excerpt(); ?>
				</article>
			<?php endwhile; ?>
			<?php the_posts_pagination(); ?>
		<?php else : ?>
			<div class="academy-alert academy-alert--empty">
				<?php esc_html_e('Материалы не найдены.', 'academy-dan-child'); ?>
			</div>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer('portal');
