<?php
/**
 * Explicitly labelled DEMO schedule fixtures for UI review only.
 * Not real academy timetable data. No persistent DB schema.
 *
 * Week length and calendar dates are fixture configuration — not hard-coded
 * academy business rules inside a reusable domain engine.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Demo entities for selects (public UI labels stay short and readable).
 *
 * @return array<string, array<int, array{id:string,label:string}>>
 */
function academy_dan_demo_entities() {
	return array(
		'groups' => array(
			array('id' => 'demo-101', 'label' => 'СВ-101 (демо)'),
			array('id' => 'demo-205', 'label' => 'МТ-205 (демо)'),
			array('id' => 'demo-empty', 'label' => 'СВ-310 — нет занятий (демо)'),
		),
		'teachers' => array(
			array('id' => 'demo-t1', 'label' => 'И. И. Преподавателев (демо)'),
			array('id' => 'demo-t2', 'label' => 'А. В. Навигацкая (демо)'),
		),
		'rooms' => array(
			array('id' => 'demo-r12', 'label' => 'Каб. 12 (демо)'),
			array('id' => 'demo-r314', 'label' => 'Каб. 314 (демо)'),
		),
	);
}

/**
 * Long titles reserved for stress tests — not used in default public UI.
 *
 * @return array<string, string>
 */
function academy_dan_demo_stress_titles() {
	return array(
		'discipline' => 'Демо: Математика (очень длинное название дисциплины для проверки переноса строк без горизонтального overflow)',
		'group' => 'Демо-группа МТ-205 (очень длинное название для проверки переноса)',
	);
}

/**
 * Demo bell periods. Intervals are illustrative only — not official academy times.
 *
 * @return array<int, array{pair:int,start:string,end:string}>
 */
function academy_dan_demo_periods() {
	return array(
		array('pair' => 1, 'start' => '09:00', 'end' => '10:30'),
		array('pair' => 2, 'start' => '10:45', 'end' => '12:15'),
		array('pair' => 3, 'start' => '13:00', 'end' => '14:30'),
		array('pair' => 4, 'start' => '14:45', 'end' => '16:15'),
	);
}

/**
 * Demo replacements for the home teaser / replacements page.
 *
 * @return array<int, array<string, string>>
 */
function academy_dan_demo_replacements() {
	if (isset($_GET['ad_empty_replacements'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array();
	}

	return array(
		array(
			'date' => '01.12.2026',
			'group' => 'СВ-101',
			'pair' => '2',
			'change' => 'Замена преподавателя',
			'detail' => 'Математика — вместо И. И. Преподавателева ведёт А. В. Навигацкая',
			'url' => home_url('/zameny/'),
		),
		array(
			'date' => '02.12.2026',
			'group' => 'МТ-205',
			'pair' => '1',
			'change' => 'Замена кабинета',
			'detail' => 'Английский язык — каб. 12 вместо каб. 314',
			'url' => home_url('/zameny/'),
		),
	);
}

/**
 * Configurable demo weeks (5-day and 6-day examples).
 * Dates intentionally match real calendar weekdays.
 *
 * @return array<int, array<string, mixed>>
 */
function academy_dan_demo_weeks() {
	$stress = academy_dan_demo_stress_titles();
	$use_stress = isset($_GET['ad_stress']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$math_title = $use_stress ? $stress['discipline'] : 'Математика (демо)';

	return array(
		array(
			'id' => 'week-6day-2026-11-30',
			'published' => true,
			'days_count' => 6,
			'start' => '2026-11-30',
			'end' => '2026-12-05',
			'today' => '2026-12-01',
			'range_label' => '30.11.2026 – 05.12.2026',
			'days' => array(
				array(
					'date' => '2026-11-30',
					'weekday' => 'Пн',
					'weekday_full' => 'Понедельник',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Основы судовождения (демо)',
							'teacher' => 'И. И. Преподавателев',
							'room' => '12',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-t1', 'demo-r12'),
						),
						array(
							'pair' => 2,
							'title' => $math_title,
							'teacher' => 'А. В. Навигацкая',
							'room' => '314',
							'status' => 'replace_teacher',
							'status_label' => 'Замена преподавателя',
							'entities' => array('demo-101', 'demo-t2', 'demo-r314'),
						),
					),
				),
				array(
					'date' => '2026-12-01',
					'weekday' => 'Вт',
					'weekday_full' => 'Вторник',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Английский язык (демо)',
							'teacher' => 'А. В. Навигацкая',
							'room' => '12',
							'status' => 'replace_room',
							'status_label' => 'Замена кабинета',
							'entities' => array('demo-101', 'demo-205', 'demo-t2', 'demo-r12'),
						),
						array(
							'pair' => 3,
							'title' => 'Информатика (демо)',
							'teacher' => 'И. И. Преподавателев',
							'room' => '314',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-t1', 'demo-r314'),
						),
					),
				),
				array(
					'date' => '2026-12-02',
					'weekday' => 'Ср',
					'weekday_full' => 'Среда',
					'lessons' => array(),
				),
				array(
					'date' => '2026-12-03',
					'weekday' => 'Чт',
					'weekday_full' => 'Четверг',
					'lessons' => array(
						array(
							'pair' => 2,
							'title' => 'Физика (демо)',
							'teacher' => 'И. И. Преподавателев',
							'room' => '12',
							'status' => 'cancel',
							'status_label' => 'Отмена занятия',
							'entities' => array('demo-101', 'demo-t1', 'demo-r12'),
						),
					),
				),
				array(
					'date' => '2026-12-04',
					'weekday' => 'Пт',
					'weekday_full' => 'Пятница',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Физическая культура (демо)',
							'teacher' => 'Спортзал',
							'room' => 'Спортзал',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-205', 'demo-r12'),
						),
					),
				),
				array(
					'date' => '2026-12-05',
					'weekday' => 'Сб',
					'weekday_full' => 'Суббота',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Учебная практика (демо)',
							'teacher' => 'А. В. Навигацкая',
							'room' => '314',
							'status' => 'practice',
							'status_label' => 'Практика',
							'entities' => array('demo-205', 'demo-t2', 'demo-r314'),
						),
					),
				),
			),
		),
		array(
			'id' => 'week-5day-2026-09-07',
			'published' => true,
			'days_count' => 5,
			'start' => '2026-09-07',
			'end' => '2026-09-11',
			'today' => '2026-09-08',
			'range_label' => '07.09.2026 – 11.09.2026',
			'days' => array(
				array(
					'date' => '2026-09-07',
					'weekday' => 'Пн',
					'weekday_full' => 'Понедельник',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Введение в специальность (демо)',
							'teacher' => 'И. И. Преподавателев',
							'room' => '12',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-t1', 'demo-r12'),
						),
					),
				),
				array(
					'date' => '2026-09-08',
					'weekday' => 'Вт',
					'weekday_full' => 'Вторник',
					'lessons' => array(
						array(
							'pair' => 2,
							'title' => 'Математика (демо)',
							'teacher' => 'А. В. Навигацкая',
							'room' => '314',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-t2', 'demo-r314'),
						),
					),
				),
				array(
					'date' => '2026-09-09',
					'weekday' => 'Ср',
					'weekday_full' => 'Среда',
					'lessons' => array(),
				),
				array(
					'date' => '2026-09-10',
					'weekday' => 'Чт',
					'weekday_full' => 'Четверг',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Английский язык (демо)',
							'teacher' => 'А. В. Навигацкая',
							'room' => '12',
							'status' => 'replace_teacher',
							'status_label' => 'Замена преподавателя',
							'entities' => array('demo-101', 'demo-t2', 'demo-r12'),
						),
					),
				),
				array(
					'date' => '2026-09-11',
					'weekday' => 'Пт',
					'weekday_full' => 'Пятница',
					'lessons' => array(
						array(
							'pair' => 1,
							'title' => 'Классный час (демо)',
							'teacher' => 'И. И. Преподавателев',
							'room' => '12',
							'status' => 'normal',
							'entities' => array('demo-101', 'demo-t1', 'demo-r12'),
						),
					),
				),
			),
		),
		array(
			'id' => 'week-unpublished',
			'published' => false,
			'days_count' => 6,
			'start' => '2026-12-07',
			'end' => '2026-12-12',
			'today' => '2026-12-07',
			'range_label' => '07.12.2026 – 12.12.2026',
			'days' => array(),
		),
	);
}

/**
 * Payload for the interactive schedule demo (JSON in page).
 *
 * @return array<string, mixed>
 */
function academy_dan_demo_schedule_payload() {
	$view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : 'groups'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if (!in_array($view, array('groups', 'teachers', 'rooms'), true)) {
		$view = 'groups';
	}

	$entity = isset($_GET['entity']) ? sanitize_text_field(wp_unslash($_GET['entity'])) : 'demo-101'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$week = isset($_GET['week']) ? sanitize_key(wp_unslash($_GET['week'])) : 'week-6day-2026-11-30'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	return array(
		'view' => $view,
		'entity' => $entity,
		'week' => $week,
		'entities' => academy_dan_demo_entities(),
		'periods' => academy_dan_demo_periods(),
		'weeks' => academy_dan_demo_weeks(),
		'notice' => 'Демонстрационное расписание. Не является официальным расписанием академии. Временные интервалы указаны для примера.',
	);
}
