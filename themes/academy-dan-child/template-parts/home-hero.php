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
<section class="ad-hero" aria-labelledby="ad-hero-title">
	<div class="ad-shell ad-hero__inner">
		<div>
			<p class="ad-hero__eyebrow">
				<span class="ad-chip ad-chip--demo"><?php esc_html_e('Демо', 'academy-dan-child'); ?></span>
				<span><?php echo esc_html($brand['org_short']); ?></span>
			</p>
			<h1 id="ad-hero-title" class="ad-hero__title"><?php echo esc_html($brand['portal_name']); ?></h1>
			<p class="ad-hero__lede"><?php echo esc_html($brand['tagline']); ?></p>
			<div class="ad-hero__actions">
				<a class="ad-btn ad-btn--primary" href="<?php echo esc_url(home_url('/raspisanie/')); ?>">
					<?php esc_html_e('Открыть расписание', 'academy-dan-child'); ?>
				</a>
				<a class="ad-btn ad-btn--secondary" href="<?php echo esc_url(home_url('/zameny/')); ?>">
					<?php esc_html_e('Актуальные замены', 'academy-dan-child'); ?>
				</a>
			</div>
		</div>
		<img
			class="ad-hero__mark"
			src="<?php echo esc_url(academy_dan_mark_url()); ?>"
			width="180"
			height="180"
			alt=""
			aria-hidden="true"
		>
	</div>
</section>
