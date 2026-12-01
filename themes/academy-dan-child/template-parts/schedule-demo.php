<?php
/**
 * Schedule surface — live plugin when active, otherwise labelled demo fixtures.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

// Prefer the independent schedule plugin (no theme business logic).
if (shortcode_exists('academy_dan_schedule')) {
	echo do_shortcode('[academy_dan_schedule]');
	return;
}

$payload = academy_dan_demo_schedule_payload();
?>
<div class="ad-schedule" data-ad-schedule>
	<div class="ad-alert ad-alert--warning" role="note" data-ad-schedule-notice>
		<?php echo esc_html($payload['notice']); ?>
	</div>

	<div class="ad-schedule-toolbar">
		<div class="ad-schedule-toolbar__row ad-schedule-toolbar__row--main">
			<div class="ad-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-child'); ?>">
				<button type="button" role="tab" data-ad-schedule-tab="groups" aria-selected="true">
					<?php esc_html_e('Группы', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-ad-schedule-tab="teachers" aria-selected="false">
					<?php esc_html_e('Преподаватели', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-ad-schedule-tab="rooms" aria-selected="false">
					<?php esc_html_e('Кабинеты', 'academy-dan-child'); ?>
				</button>
			</div>

			<label>
				<span class="ad-finder__label" data-ad-entity-label><?php esc_html_e('Учебная группа', 'academy-dan-child'); ?></span>
				<select class="ad-select" data-ad-entity-select></select>
			</label>

			<div class="ad-week-nav" aria-label="<?php esc_attr_e('Навигация по неделям', 'academy-dan-child'); ?>">
				<button type="button" data-ad-week="prev" aria-label="<?php esc_attr_e('Предыдущая неделя', 'academy-dan-child'); ?>">←</button>
				<button type="button" data-ad-week="current" aria-current="date"><?php esc_html_e('Сегодня', 'academy-dan-child'); ?></button>
				<button type="button" data-ad-week="next" aria-label="<?php esc_attr_e('Следующая неделя', 'academy-dan-child'); ?>">→</button>
				<span class="ad-week-range" data-ad-week-range></span>
			</div>
		</div>
	</div>

	<div class="ad-mobile-only" data-ad-mobile-schedule>
		<div class="ad-loading"><?php esc_html_e('Загрузка…', 'academy-dan-child'); ?></div>
	</div>
	<div class="ad-desktop-only" data-ad-desktop-schedule>
		<div class="ad-loading"><?php esc_html_e('Загрузка…', 'academy-dan-child'); ?></div>
	</div>
</div>

<script type="application/json" id="ad-schedule-data">
<?php echo wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
</script>
