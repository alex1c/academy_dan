<?php
/**
 * Home hero — compact on mobile, brand-first.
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
			<h1 id="ad-hero-title"><?php echo esc_html($brand['portal_name']); ?></h1>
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
		<div aria-hidden="true">
			<img src="<?php echo esc_url(academy_dan_mark_url()); ?>" width="220" height="220" alt="" style="width:min(100%,14rem);height:auto;opacity:0.92;">
		</div>
	</div>
</section>
