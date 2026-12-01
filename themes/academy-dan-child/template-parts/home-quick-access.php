<?php
/**
 * Quick access cards for schedule entry points.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}
?>
<section class="ad-section" aria-labelledby="ad-quick-title">
	<div class="ad-shell">
		<div class="ad-section__head">
			<div>
				<h2 id="ad-quick-title"><?php esc_html_e('Быстрый доступ', 'academy-dan-child'); ?></h2>
				<p><?php esc_html_e('Три основных представления будущего модуля расписания.', 'academy-dan-child'); ?></p>
			</div>
		</div>
		<div class="ad-grid-3">
			<a class="ad-card-link" href="<?php echo esc_url(home_url('/raspisanie/?view=groups')); ?>">
				<h3><?php esc_html_e('Расписание групп', 'academy-dan-child'); ?></h3>
				<p><?php esc_html_e('Неделя занятий выбранной учебной группы.', 'academy-dan-child'); ?></p>
			</a>
			<a class="ad-card-link" href="<?php echo esc_url(home_url('/raspisanie/?view=teachers')); ?>">
				<h3><?php esc_html_e('Расписание преподавателей', 'academy-dan-child'); ?></h3>
				<p><?php esc_html_e('Нагрузка и аудитории по преподавателю.', 'academy-dan-child'); ?></p>
			</a>
			<a class="ad-card-link" href="<?php echo esc_url(home_url('/raspisanie/?view=rooms')); ?>">
				<h3><?php esc_html_e('Расписание кабинетов', 'academy-dan-child'); ?></h3>
				<p><?php esc_html_e('Занятость аудиторий и корпусов.', 'academy-dan-child'); ?></p>
			</a>
		</div>
	</div>
</section>
