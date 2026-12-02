<?php
/**
 * Home hero — compact, brand-first, high-contrast title on navy.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$brand = academy_dan_branding();
?>
<section class="academy-hero" aria-labelledby="academy-hero-title">
	<div class="academy-shell academy-hero__inner">
		<div>
			<p class="academy-hero__eyebrow">
				<span class="academy-chip academy-chip--demo"><?php esc_html_e('Демо', 'academy-dan-child'); ?></span>
				<span><?php echo esc_html($brand['org_short']); ?></span>
			</p>
			<h1 id="academy-hero-title" class="academy-hero__title"><?php echo esc_html($brand['portal_name']); ?></h1>
			<p class="academy-hero__lede"><?php echo esc_html($brand['tagline']); ?></p>
			<div class="academy-hero__actions">
				<a class="academy-btn academy-btn--primary" href="<?php echo esc_url(home_url('/raspisanie/')); ?>">
					<?php esc_html_e('Открыть расписание', 'academy-dan-child'); ?>
				</a>
				<a class="academy-btn academy-btn--secondary" href="<?php echo esc_url(home_url('/zameny/')); ?>">
					<?php esc_html_e('Актуальные замены', 'academy-dan-child'); ?>
				</a>
			</div>
		</div>
		<img
			class="academy-hero__mark"
			src="<?php echo esc_url(academy_dan_mark_url()); ?>"
			width="180"
			height="180"
			alt=""
			aria-hidden="true"
		>
	</div>
</section>
