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
<div class="academy-schedule" data-academy-schedule>
	<div class="academy-alert academy-alert--warning" role="note" data-academy-schedule-notice>
		<?php echo esc_html($payload['notice']); ?>
	</div>

	<div class="academy-schedule-toolbar">
		<div class="academy-schedule-toolbar__row academy-schedule-toolbar__row--main">
			<div class="academy-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-child'); ?>">
				<button type="button" role="tab" data-academy-schedule-tab="groups" aria-selected="true">
					<?php esc_html_e('Группы', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-academy-schedule-tab="teachers" aria-selected="false">
					<?php esc_html_e('Преподаватели', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-academy-schedule-tab="rooms" aria-selected="false">
					<?php esc_html_e('Кабинеты', 'academy-dan-child'); ?>
				</button>
			</div>

			<label>
				<span class="academy-finder__label" data-academy-entity-label><?php esc_html_e('Учебная группа', 'academy-dan-child'); ?></span>
				<select class="academy-select" data-academy-entity-select></select>
			</label>

			<div class="academy-week-nav" aria-label="<?php esc_attr_e('Навигация по неделям', 'academy-dan-child'); ?>">
				<button type="button" data-academy-week="prev" aria-label="<?php esc_attr_e('Предыдущая неделя', 'academy-dan-child'); ?>">←</button>
				<button type="button" data-academy-week="current" aria-current="date"><?php esc_html_e('Сегодня', 'academy-dan-child'); ?></button>
				<button type="button" data-academy-week="next" aria-label="<?php esc_attr_e('Следующая неделя', 'academy-dan-child'); ?>">→</button>
				<span class="academy-week-range" data-academy-week-range></span>
			</div>
		</div>
	</div>

	<div class="academy-mobile-only" data-academy-mobile-schedule>
		<div class="academy-loading"><?php esc_html_e('Загрузка…', 'academy-dan-child'); ?></div>
	</div>
	<div class="academy-desktop-only" data-academy-desktop-schedule>
		<div class="academy-loading"><?php esc_html_e('Загрузка…', 'academy-dan-child'); ?></div>
	</div>
</div>

<script type="application/json" id="academy-schedule-data">
<?php echo wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
</script>
