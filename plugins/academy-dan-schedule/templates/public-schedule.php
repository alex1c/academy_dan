<?php
/**
 * Public schedule markup — mirrors portal demo structure for CSS reuse.
 *
 * @package AcademyDanSchedule
 * @var array $payload Schedule DTO.
 */

if (!defined('ABSPATH')) {
	exit;
}
?>
<div class="ad-schedule" data-ad-schedule>
	<?php if (!empty($payload['notice'])) : ?>
		<div class="ad-alert ad-alert--empty" role="status" data-ad-schedule-notice>
			<?php echo esc_html($payload['notice']); ?>
		</div>
	<?php endif; ?>

	<div class="ad-schedule-toolbar">
		<div class="ad-schedule-toolbar__row ad-schedule-toolbar__row--main">
			<div class="ad-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-schedule'); ?>">
				<button type="button" role="tab" data-ad-schedule-tab="groups" aria-selected="true">Группы</button>
				<button type="button" role="tab" data-ad-schedule-tab="teachers" aria-selected="false">Преподаватели</button>
				<button type="button" role="tab" data-ad-schedule-tab="rooms" aria-selected="false">Кабинеты</button>
			</div>

			<label>
				<span class="ad-finder__label" data-ad-entity-label>Учебная группа</span>
				<select class="ad-select" data-ad-entity-select></select>
			</label>

			<div class="ad-week-nav" aria-label="Навигация по неделям">
				<button type="button" data-ad-week="prev" aria-label="Предыдущая неделя">←</button>
				<button type="button" data-ad-week="current" aria-current="date">Сегодня</button>
				<button type="button" data-ad-week="next" aria-label="Следующая неделя">→</button>
				<span class="ad-week-range" data-ad-week-range></span>
			</div>
		</div>
	</div>

	<div class="ad-mobile-only" data-ad-mobile-schedule>
		<div class="ad-loading">Загрузка…</div>
	</div>
	<div class="ad-desktop-only" data-ad-desktop-schedule>
		<div class="ad-loading">Загрузка…</div>
	</div>
</div>

<script type="application/json" id="ad-schedule-data">
<?php echo wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
</script>
