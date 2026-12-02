<?php
/**
 * Single post template with portal chrome.
 *
 * @package AcademyDanChild
 */

get_header('portal');
?>
<main id="academy-main" class="academy-page">
	<div class="academy-shell">
		<?php while (have_posts()) : ?>
			<?php the_post(); ?>
			<nav class="academy-breadcrumbs" aria-label="<?php esc_attr_e('Хлебные крошки', 'academy-dan-child'); ?>">
				<a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Главная', 'academy-dan-child'); ?></a>
				· <a href="<?php echo esc_url(home_url('/novosti/')); ?>"><?php esc_html_e('Новости', 'academy-dan-child'); ?></a>
				· <?php the_title(); ?>
			</nav>
			<article <?php post_class(); ?>>
				<h1><?php the_title(); ?></h1>
				<p class="academy-meta">
					<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
						<?php echo esc_html(get_the_date()); ?>
					</time>
				</p>
				<?php the_content(); ?>
			</article>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer('portal');
