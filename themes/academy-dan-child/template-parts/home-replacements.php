<?php
/**
 * Compact replacements teaser with explicit demo empty/demo rows.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}
?>
<section class="ad-section ad-section--muted" aria-labelledby="ad-repl-title">
	<div class="ad-shell">
		<div class="ad-section__head">
			<div>
				<h2 id="ad-repl-title"><?php esc_html_e('Актуальные замены', 'academy-dan-child'); ?></h2>
				<p><?php esc_html_e('Краткий блок. Данные ниже помечены как демонстрационные.', 'academy-dan-child'); ?></p>
			</div>
			<a class="ad-btn ad-btn--ghost" href="<?php echo esc_url(home_url('/zameny/')); ?>">
				<?php esc_html_e('Все замены', 'academy-dan-child'); ?>
			</a>
		</div>

		<div class="ad-alert ad-alert--warning" role="status">
			<span class="ad-chip ad-chip--demo"><?php esc_html_e('Демо-данные', 'academy-dan-child'); ?></span>
			<strong><?php esc_html_e('СВ-101', 'academy-dan-child'); ?></strong>
			— <?php esc_html_e('02.12, 2 пара: математика — замена преподавателя (не реальное расписание).', 'academy-dan-child'); ?>
		</div>
	</div>
</section>
