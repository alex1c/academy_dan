<?php
/**
 * Template Name: Контентная страница портала
 * Template Post Type: page
 *
 * @package AcademyDanChild
 */

get_header('portal');
?>
<main id="academy-main" class="academy-page">
	<div class="academy-shell">
		<nav class="academy-breadcrumbs" aria-label="<?php esc_attr_e('Хлебные крошки', 'academy-dan-child'); ?>">
			<a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Главная', 'academy-dan-child'); ?></a>
			· <?php the_title(); ?>
		</nav>
		<article <?php post_class(); ?>>
			<h1><?php the_title(); ?></h1>
			<?php
			if (is_page('zameny') && shortcode_exists('academy_dan_replacements')) {
				echo do_shortcode('[academy_dan_replacements]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				while (have_posts()) {
					the_post();
					the_content();
				}
			}
			?>
		</article>
	</div>
</main>
<?php
get_footer('portal');
