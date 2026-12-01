<?php
/**
 * Portal header chrome (used by front-page and portal page templates).
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$brand = academy_dan_branding();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="ad-skip-link" href="#ad-main"><?php esc_html_e('Перейти к содержимому', 'academy-dan-child'); ?></a>
<header class="ad-site-header" role="banner">
	<div class="ad-shell ad-site-header__inner">
		<div class="ad-brand">
			<?php if (has_custom_logo()) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a class="ad-brand__home" href="<?php echo esc_url(home_url('/')); ?>">
					<img class="ad-brand__mark" src="<?php echo esc_url(academy_dan_mark_url()); ?>" width="40" height="40" alt="">
				</a>
			<?php endif; ?>
			<a class="ad-brand__text" href="<?php echo esc_url(home_url('/')); ?>">
				<span class="ad-brand__title ad-brand__title--full"><?php echo esc_html($brand['org_short']); ?></span>
				<span class="ad-brand__title ad-brand__title--short"><?php echo esc_html($brand['org_short_mobile']); ?></span>
				<span class="ad-brand__tag"><?php echo esc_html($brand['portal_name']); ?></span>
			</a>
		</div>

		<nav class="ad-site-nav" aria-label="<?php esc_attr_e('Основная навигация', 'academy-dan-child'); ?>">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'academy_primary',
					'container' => false,
					'fallback_cb' => 'academy_dan_fallback_primary_menu',
					'depth' => 1,
				)
			);
			?>
		</nav>

		<div class="ad-header-actions">
			<a class="ad-btn ad-btn--primary" href="<?php echo esc_url(home_url('/raspisanie/')); ?>">
				<?php esc_html_e('Расписание', 'academy-dan-child'); ?>
			</a>
			<button
				type="button"
				class="ad-nav-toggle"
				data-ad-nav-toggle
				aria-expanded="false"
				aria-controls="ad-mobile-nav"
			>
				<span class="screen-reader-text"><?php esc_html_e('Меню', 'academy-dan-child'); ?></span>
				☰
			</button>
		</div>
	</div>
	<div class="ad-shell ad-mobile-nav" id="ad-mobile-nav" data-ad-mobile-nav>
		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'academy_primary',
				'container' => false,
				'fallback_cb' => 'academy_dan_fallback_primary_menu',
				'depth' => 1,
			)
		);
		?>
	</div>
</header>
