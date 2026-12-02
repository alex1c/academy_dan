<?php
/**
 * Template Name: Расписание (демо-интерфейс)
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
			· <?php esc_html_e('Расписание', 'academy-dan-child'); ?>
		</nav>
		<h1><?php the_title(); ?></h1>
		<?php get_template_part('template-parts/schedule', 'demo'); ?>
	</div>
</main>
<?php
get_footer('portal');
