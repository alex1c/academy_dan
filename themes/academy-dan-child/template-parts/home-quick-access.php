<?php
/**
 * Schedule finder + compact «today» block from the published plugin DTO.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$entities = function_exists('ads_public_directories')
	? ads_public_directories()
	: (class_exists('ADS_Public') ? ADS_Public::directories_payload() : academy_dan_demo_entities());
$finder_hint = class_exists('ADS_Public')
	? __('Откроется расписание выбранной группы, преподавателя или кабинета.', 'academy-dan-child')
	: __('Демонстрационный список. Подключите расписание, чтобы видеть опубликованные данные.', 'academy-dan-child');
$schedule_api = class_exists('ADS_Public')
	? esc_url_raw(rest_url('academy-dan/v1/public/schedule'))
	: '';
?>
<section class="ad-section ad-section--finder" aria-labelledby="ad-quick-title">
	<div class="ad-shell">
		<div class="ad-section__head">
			<div>
				<h2 id="ad-quick-title"><?php esc_html_e('Найти расписание', 'academy-dan-child'); ?></h2>
				<p><?php echo esc_html(class_exists('ADS_Public') ? __('Группа, преподаватель или кабинет.', 'academy-dan-child') : __('Демонстрационный поиск расписания.', 'academy-dan-child')); ?></p>
			</div>
		</div>

		<div
			class="ad-finder"
			data-ad-finder
			data-mode="groups"
			data-entities="<?php echo esc_attr(wp_json_encode($entities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
			<?php if ($schedule_api) : ?>
				data-schedule-api="<?php echo esc_url($schedule_api); ?>"
			<?php endif; ?>
		>
			<div class="ad-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-child'); ?>">
				<button type="button" class="is-active" role="tab" data-ad-finder-tab="groups" aria-selected="true">
					<span class="ad-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
					</span>
					<?php esc_html_e('Группы', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-ad-finder-tab="teachers" aria-selected="false">
					<span class="ad-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
					</span>
					<?php esc_html_e('Преподаватели', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-ad-finder-tab="rooms" aria-selected="false">
					<span class="ad-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
					</span>
					<?php esc_html_e('Кабинеты', 'academy-dan-child'); ?>
				</button>
			</div>

			<form action="<?php echo esc_url(home_url('/raspisanie/')); ?>" method="get">
				<div class="ad-finder__row ad-finder__row--controls">
					<label>
						<span class="ad-finder__label" data-ad-entity-label><?php esc_html_e('Учебная группа', 'academy-dan-child'); ?></span>
						<select class="ad-select" name="entity" data-ad-finder-select required></select>
					</label>
					<button type="submit" class="ad-btn ad-btn--primary ad-btn--block">
						<?php esc_html_e('Расписание на неделю', 'academy-dan-child'); ?>
					</button>
				</div>
				<p class="ad-finder__hint"><?php echo esc_html($finder_hint); ?></p>
			</form>

			<div class="ad-today" aria-labelledby="ad-today-title">
				<div class="ad-today__head">
					<h3 id="ad-today-title"><?php esc_html_e('Расписание на сегодня', 'academy-dan-child'); ?></h3>
					<a class="ad-btn ad-btn--ghost" data-ad-week-link href="<?php echo esc_url(home_url('/raspisanie/')); ?>">
						<?php esc_html_e('Расписание на неделю', 'academy-dan-child'); ?>
					</a>
				</div>
				<div data-ad-today-schedule>
					<div class="ad-alert ad-alert--empty" role="status"><?php esc_html_e('Выберите группу, преподавателя или кабинет.', 'academy-dan-child'); ?></div>
				</div>
			</div>
		</div>
	</div>
</section>
