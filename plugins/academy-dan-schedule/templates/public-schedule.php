<?php
/**
 * Public schedule — server-rendered HTML (progressive enhancement only).
 *
 * Main content is never a JS-only "Загрузка…" placeholder. Day / view / week /
 * entity navigation works via GET URLs without JavaScript.
 *
 * @package AcademyDanSchedule
 * @var array $payload Schedule DTO from ADS_Public::schedule_payload().
 */

if (!defined('ABSPATH')) {
	exit;
}

$view = (string) ($payload['view'] ?? 'groups');
$entity = (string) ($payload['entity'] ?? '');
$week_id = (string) ($payload['week'] ?? '');
$day_index = (int) ($payload['day'] ?? 0);
$periods = isset($payload['periods']) && is_array($payload['periods']) ? $payload['periods'] : array();
$weeks = isset($payload['weeks']) && is_array($payload['weeks']) ? $payload['weeks'] : array();
$entities = isset($payload['entities'][$view]) && is_array($payload['entities'][$view])
	? $payload['entities'][$view]
	: array();

$base_url = get_permalink();
if (!$base_url) {
	$base_url = home_url('/raspisanie/');
}

$week_index = 0;
$current_week = null;
foreach ($weeks as $idx => $w) {
	if (($w['id'] ?? '') === $week_id) {
		$week_index = (int) $idx;
		$current_week = $w;
		break;
	}
}
if (!$current_week && !empty($weeks[0])) {
	$current_week = $weeks[0];
	$week_id = (string) ($current_week['id'] ?? '');
	$week_index = 0;
}

$nav = array(
	'view' => $view,
	'entity' => $entity,
	'week' => $week_id,
	'day' => $day_index,
);

$label_for_view = static function ($mode) {
	if ($mode === 'teachers') {
		return 'Преподаватель';
	}
	if ($mode === 'rooms') {
		return 'Кабинет';
	}
	return 'Учебная группа';
};

$prev_week = $weeks[max(0, $week_index - 1)] ?? $current_week;
$next_week = $weeks[min(count($weeks) - 1, $week_index + 1)] ?? $current_week;
$today_week_id = $week_id;
foreach ($weeks as $w) {
	if (!empty($w['today']) && ($w['start'] ?? '') <= $w['today'] && ($w['end'] ?? '') >= $w['today']) {
		$today_week_id = (string) ($w['id'] ?? $today_week_id);
		break;
	}
}
?>
<div
	class="academy-schedule"
	data-academy-schedule
	data-academy-ssr="1"
	data-academy-bound="1"
	data-academy-view="<?php echo esc_attr($view); ?>"
	data-academy-entity="<?php echo esc_attr($entity); ?>"
	data-academy-week="<?php echo esc_attr($week_id); ?>"
	data-academy-day="<?php echo esc_attr((string) $day_index); ?>"
>
	<?php if (!empty($payload['notice'])) : ?>
		<div class="academy-alert academy-alert--empty" role="status" data-academy-schedule-notice>
			<?php echo esc_html((string) $payload['notice']); ?>
		</div>
	<?php endif; ?>

	<div class="academy-schedule-toolbar">
		<div class="academy-schedule-toolbar__row academy-schedule-toolbar__row--main">
			<div class="academy-seg" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-schedule'); ?>">
				<?php foreach (array('groups' => 'Группы', 'teachers' => 'Преподаватели', 'rooms' => 'Кабинеты') as $mode => $label) : ?>
					<?php
					$selected = ($view === $mode);
					$mode_entity = $entity;
					if (!empty($payload['entities'][$mode][0]['id']) && $mode !== $view) {
						// Switching mode: default to first entity of that directory.
						$mode_entity = (string) $payload['entities'][$mode][0]['id'];
					}
					$href = ADS_Public::schedule_url(
						array(
							'view' => $mode,
							'entity' => $mode_entity,
							'week' => $week_id,
							'day' => $day_index,
						),
						$base_url
					);
					?>
					<a
						role="tab"
						href="<?php echo esc_url($href); ?>"
						data-academy-schedule-tab="<?php echo esc_attr($mode); ?>"
						aria-selected="<?php echo $selected ? 'true' : 'false'; ?>"
					><?php echo esc_html($label); ?></a>
				<?php endforeach; ?>
			</div>

			<form class="academy-schedule-entity-form" method="get" action="<?php echo esc_url($base_url); ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
				<input type="hidden" name="week" value="<?php echo esc_attr($week_id); ?>">
				<input type="hidden" name="ads_day" value="<?php echo esc_attr((string) $day_index); ?>">
				<label>
					<span class="academy-finder__label" data-academy-entity-label><?php echo esc_html($label_for_view($view)); ?></span>
					<select class="academy-select" name="entity" data-academy-entity-select>
						<?php foreach ($entities as $item) : ?>
							<option
								value="<?php echo esc_attr((string) ($item['id'] ?? '')); ?>"
								<?php selected((string) ($item['id'] ?? ''), $entity); ?>
							><?php echo esc_html((string) ($item['label'] ?? '')); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<noscript>
					<button type="submit" class="academy-btn academy-btn--primary">Показать</button>
				</noscript>
			</form>

			<div class="academy-week-nav" aria-label="Навигация по неделям">
				<a
					href="<?php echo esc_url(ADS_Public::schedule_url(array('view' => $view, 'entity' => $entity, 'week' => (string) ($prev_week['id'] ?? $week_id), 'day' => $day_index), $base_url)); ?>"
					data-academy-week="prev"
					aria-label="Предыдущая неделя"
				>←</a>
				<a
					href="<?php echo esc_url(ADS_Public::schedule_url(array('view' => $view, 'entity' => $entity, 'week' => $today_week_id, 'day' => ''), $base_url)); ?>"
					data-academy-week="current"
					aria-current="date"
				>Сегодня</a>
				<a
					href="<?php echo esc_url(ADS_Public::schedule_url(array('view' => $view, 'entity' => $entity, 'week' => (string) ($next_week['id'] ?? $week_id), 'day' => $day_index), $base_url)); ?>"
					data-academy-week="next"
					aria-label="Следующая неделя"
				>→</a>
				<span class="academy-week-range" data-academy-week-range><?php echo esc_html((string) ($current_week['range_label'] ?? '')); ?></span>
			</div>
		</div>
	</div>

	<div class="academy-mobile-only" data-academy-mobile-schedule>
		<?php
		if ($current_week) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helpers escape internally.
			echo ADS_Public::render_mobile_html($current_week, $view, $entity, $day_index, $periods, $base_url, $nav);
		} else {
			echo '<div class="academy-alert academy-alert--empty" role="status">На выбранный период опубликованное расписание пока отсутствует.</div>';
		}
		?>
	</div>
	<div class="academy-desktop-only" data-academy-desktop-schedule>
		<?php
		if ($current_week) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helpers escape internally.
			echo ADS_Public::render_desktop_html($current_week, $view, $entity, $periods);
		} else {
			echo '<div class="academy-alert academy-alert--empty" role="status">На выбранный период опубликованное расписание пока отсутствует.</div>';
		}
		?>
	</div>
</div>

<script type="application/json" id="academy-schedule-data">
<?php echo wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
</script>
