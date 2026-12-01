<?php
/**
 * Schedule demo UI shell — no business logic / no DB schema.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$entities = academy_dan_demo_entities();
$week = academy_dan_demo_week();
$view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : 'groups';
if (!in_array($view, array('groups', 'teachers', 'rooms'), true)) {
	$view = 'groups';
}
$select_key = $view;
?>
<div class="ad-schedule" data-ad-schedule>
	<div class="ad-alert ad-alert--warning" role="note">
		<span class="ad-chip ad-chip--demo"><?php esc_html_e('Демо-интерфейс', 'academy-dan-child'); ?></span>
		<?php esc_html_e('Это макет будущего модуля. Данные вымышлены и не являются расписанием академии.', 'academy-dan-child'); ?>
	</div>

	<div class="ad-schedule-toolbar">
		<div class="ad-schedule-tabs" role="tablist" aria-label="<?php esc_attr_e('Тип расписания', 'academy-dan-child'); ?>">
			<button type="button" role="tab" data-ad-schedule-tab="groups" aria-selected="<?php echo $view === 'groups' ? 'true' : 'false'; ?>">
				<?php esc_html_e('Группы', 'academy-dan-child'); ?>
			</button>
			<button type="button" role="tab" data-ad-schedule-tab="teachers" aria-selected="<?php echo $view === 'teachers' ? 'true' : 'false'; ?>">
				<?php esc_html_e('Преподаватели', 'academy-dan-child'); ?>
			</button>
			<button type="button" role="tab" data-ad-schedule-tab="rooms" aria-selected="<?php echo $view === 'rooms' ? 'true' : 'false'; ?>">
				<?php esc_html_e('Кабинеты', 'academy-dan-child'); ?>
			</button>
		</div>

		<div class="ad-schedule-controls">
			<label>
				<span class="screen-reader-text"><?php esc_html_e('Выбор', 'academy-dan-child'); ?></span>
				<select class="ad-select" data-ad-entity-select data-mode="<?php echo esc_attr($view); ?>">
					<?php foreach ($entities[$select_key] as $item) : ?>
						<option value="<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['label']); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<div class="ad-week-nav" aria-label="<?php esc_attr_e('Навигация по неделям', 'academy-dan-child'); ?>">
				<button type="button" data-ad-week="prev"><?php esc_html_e('← Пред.', 'academy-dan-child'); ?></button>
				<button type="button" data-ad-week="current"><?php esc_html_e('Текущая', 'academy-dan-child'); ?></button>
				<button type="button" data-ad-week="next"><?php esc_html_e('След. →', 'academy-dan-child'); ?></button>
				<span class="ad-week-label" data-ad-week-label><?php esc_html_e('Текущая неделя (демо)', 'academy-dan-child'); ?></span>
				<span class="screen-reader-text" data-ad-schedule-mode><?php echo esc_html($view); ?></span>
			</div>
		</div>
	</div>

	<div class="ad-day-stack">
		<?php foreach ($week as $day) : ?>
			<section class="ad-day">
				<header class="ad-day__head">
					<h3><?php echo esc_html($day['day']); ?></h3>
					<span><?php echo esc_html($day['date']); ?></span>
				</header>
				<?php if (empty($day['lessons'])) : ?>
					<div class="ad-alert ad-alert--empty"><?php esc_html_e('Нет занятий', 'academy-dan-child'); ?></div>
				<?php else : ?>
					<?php foreach ($day['lessons'] as $lesson) : ?>
						<article class="ad-lesson<?php echo !empty($lesson['replacement']) ? ' is-replacement' : ''; ?>">
							<div class="ad-lesson__time"><?php echo esc_html($lesson['time']); ?></div>
							<h4 class="ad-lesson__title"><?php echo esc_html($lesson['title']); ?></h4>
							<div class="ad-lesson__meta">
								<span><?php echo esc_html($lesson['teacher']); ?></span>
								<span><?php echo esc_html($lesson['room']); ?></span>
								<?php if (!empty($lesson['replacement'])) : ?>
									<span class="ad-chip ad-chip--replace"><?php echo esc_html($lesson['replacement_note'] ?? __('Замена', 'academy-dan-child')); ?></span>
								<?php endif; ?>
							</div>
						</article>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>

	<div class="ad-week-table-wrap" tabindex="0" aria-label="<?php esc_attr_e('Недельное расписание', 'academy-dan-child'); ?>">
		<table class="ad-week-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e('Время', 'academy-dan-child'); ?></th>
					<?php foreach ($week as $day) : ?>
						<th scope="col"><?php echo esc_html($day['day'] . ' ' . $day['date']); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<tr>
					<th scope="row">09:00</th>
					<?php foreach ($week as $day) : ?>
						<?php
						$cell = null;
						foreach ($day['lessons'] as $lesson) {
							if (str_starts_with($lesson['time'], '09:00')) {
								$cell = $lesson;
								break;
							}
						}
						?>
						<td class="ad-lesson-cell<?php echo ($cell && !empty($cell['replacement'])) ? ' is-replacement' : ''; ?>">
							<?php if ($cell) : ?>
								<strong><?php echo esc_html($cell['title']); ?></strong>
								<span><?php echo esc_html($cell['teacher']); ?> · <?php echo esc_html($cell['room']); ?></span>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
				<tr>
					<th scope="row">10:45</th>
					<?php foreach ($week as $day) : ?>
						<?php
						$cell = null;
						foreach ($day['lessons'] as $lesson) {
							if (str_starts_with($lesson['time'], '10:45')) {
								$cell = $lesson;
								break;
							}
						}
						?>
						<td class="ad-lesson-cell<?php echo ($cell && !empty($cell['replacement'])) ? ' is-replacement' : ''; ?>">
							<?php if ($cell) : ?>
								<strong><?php echo esc_html($cell['title']); ?></strong>
								<span><?php echo esc_html($cell['teacher']); ?> · <?php echo esc_html($cell['room']); ?></span>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
				<tr>
					<th scope="row">13:00</th>
					<?php foreach ($week as $day) : ?>
						<?php
						$cell = null;
						foreach ($day['lessons'] as $lesson) {
							if (str_starts_with($lesson['time'], '13:00')) {
								$cell = $lesson;
								break;
							}
						}
						?>
						<td class="ad-lesson-cell<?php echo ($cell && !empty($cell['replacement'])) ? ' is-replacement' : ''; ?>">
							<?php if ($cell) : ?>
								<strong><?php echo esc_html($cell['title']); ?></strong>
								<span><?php echo esc_html($cell['teacher']); ?> · <?php echo esc_html($cell['room']); ?></span>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			</tbody>
		</table>
	</div>

	<div class="ad-alert ad-alert--empty" role="status">
		<?php esc_html_e('Состояние «расписание не опубликовано» будет показано отдельным экраном в Phase 2.', 'academy-dan-child'); ?>
	</div>
</div>
