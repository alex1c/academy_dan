<?php
/**
 * Schedule finder + compact «today» block — SSR first, JS enhances.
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

$initial_view = 'groups';
$initial_entity = '';
if (!empty($entities[$initial_view][0]['id'])) {
	$initial_entity = (string) $entities[$initial_view][0]['id'];
}

$today_html = '<div class="academy-alert academy-alert--empty" role="status">' .
	esc_html__('Выберите группу, преподавателя или кабинет.', 'academy-dan-child') .
	'</div>';
if (class_exists('ADS_Public') && $initial_entity !== '') {
	$payload = ADS_Public::schedule_payload(
		array(
			'view' => $initial_view,
			'entity' => $initial_entity,
		)
	);
	$today_html = ADS_Public::render_today_html($payload, $initial_view, $initial_entity);
}

$group_options = isset($entities['groups']) && is_array($entities['groups']) ? $entities['groups'] : array();
?>
<section class="academy-section academy-section--finder" aria-labelledby="academy-quick-title">
	<div class="academy-shell">
		<div class="academy-section__head">
			<div>
				<h2 id="academy-quick-title"><?php esc_html_e('Найти расписание', 'academy-dan-child'); ?></h2>
				<p><?php echo esc_html(class_exists('ADS_Public') ? __('Группа, преподаватель или кабинет.', 'academy-dan-child') : __('Демонстрационный поиск расписания.', 'academy-dan-child')); ?></p>
			</div>
		</div>

		<div
			class="academy-finder"
			data-academy-finder
			data-academy-finder-ssr="1"
			data-mode="<?php echo esc_attr($initial_view); ?>"
			data-entities="<?php echo esc_attr(wp_json_encode($entities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
			<?php if ($schedule_api) : ?>
				data-schedule-api="<?php echo esc_url($schedule_api); ?>"
			<?php endif; ?>
		>
			<div class="academy-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-child'); ?>">
				<button type="button" class="is-active" role="tab" data-academy-finder-tab="groups" aria-selected="true">
					<span class="academy-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
					</span>
					<?php esc_html_e('Группы', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-academy-finder-tab="teachers" aria-selected="false">
					<span class="academy-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
					</span>
					<?php esc_html_e('Преподаватели', 'academy-dan-child'); ?>
				</button>
				<button type="button" role="tab" data-academy-finder-tab="rooms" aria-selected="false">
					<span class="academy-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
					</span>
					<?php esc_html_e('Кабинеты', 'academy-dan-child'); ?>
				</button>
			</div>

			<form action="<?php echo esc_url(home_url('/raspisanie/')); ?>" method="get">
				<input type="hidden" name="view" value="<?php echo esc_attr($initial_view); ?>" data-academy-finder-view>
				<div class="academy-finder__row academy-finder__row--controls">
					<label>
						<span class="academy-finder__label" data-academy-entity-label><?php esc_html_e('Учебная группа', 'academy-dan-child'); ?></span>
						<select class="academy-select" name="entity" data-academy-finder-select required>
							<?php foreach ($group_options as $item) : ?>
								<option
									value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>"
									<?php selected((string) ($item['id'] ?? ''), $initial_entity); ?>
								><?php echo esc_html((string) ($item['label'] ?? '')); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="submit" class="academy-btn academy-btn--primary academy-btn--block">
						<?php esc_html_e('Расписание на неделю', 'academy-dan-child'); ?>
					</button>
				</div>
				<p class="academy-finder__hint"><?php echo esc_html($finder_hint); ?></p>
			</form>

			<div class="academy-today" aria-labelledby="academy-today-title">
				<div class="academy-today__head">
					<h3 id="academy-today-title"><?php esc_html_e('Расписание на сегодня', 'academy-dan-child'); ?></h3>
					<a
						class="academy-btn academy-btn--ghost"
						data-academy-week-link
						href="<?php echo esc_url(home_url('/raspisanie/?view=' . rawurlencode($initial_view) . '&entity=' . rawurlencode($initial_entity))); ?>"
					>
						<?php esc_html_e('Расписание на неделю', 'academy-dan-child'); ?>
					</a>
				</div>
				<div data-academy-today-schedule data-academy-today-ssr="1">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ADS_Public::render_today_html escapes.
					echo $today_html;
					?>
				</div>
			</div>
		</div>
	</div>
</section>
