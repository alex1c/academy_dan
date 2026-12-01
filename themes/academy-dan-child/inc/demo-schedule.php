<?php
/**
 * Explicitly labelled DEMO schedule fixtures for UI review only.
 * Not real academy timetable data. No persistent DB schema.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Demo entities for selects.
 *
 * @return array<string, array<int, array{id:string,label:string}>>
 */
function academy_dan_demo_entities() {
	return array(
		'groups' => array(
			array('id' => 'demo-101', 'label' => 'Демо-группа СВ-101'),
			array('id' => 'demo-205', 'label' => 'Демо-группа МТ-205 (очень длинное название для проверки переноса)'),
		),
		'teachers' => array(
			array('id' => 'demo-t1', 'label' => 'Демо: И. И. Преподавателев'),
			array('id' => 'demo-t2', 'label' => 'Демо: А. В. Навигацкая'),
		),
		'rooms' => array(
			array('id' => 'demo-r12', 'label' => 'Демо-каб. 12'),
			array('id' => 'demo-r314', 'label' => 'Демо-каб. 314 / корпус «Северный»'),
		),
	);
}

/**
 * Demo week grid: day => lessons.
 *
 * @return array<int, array{day:string,date:string,lessons:array<int,array<string,mixed>>}>
 */
function academy_dan_demo_week() {
	return array(
		array(
			'day' => 'Понедельник',
			'date' => '01.12',
			'lessons' => array(
				array(
					'time' => '09:00–10:30',
					'title' => 'Демо: Основы судовождения',
					'teacher' => 'И. И. Преподавателев',
					'room' => 'каб. 12',
					'replacement' => false,
				),
				array(
					'time' => '10:45–12:15',
					'title' => 'Демо: Математика (очень длинное название дисциплины для проверки переноса строк без горизонтального overflow)',
					'teacher' => 'А. В. Навигацкая',
					'room' => 'каб. 314',
					'replacement' => true,
					'replacement_note' => 'Замена преподавателя (демо)',
				),
			),
		),
		array(
			'day' => 'Вторник',
			'date' => '02.12',
			'lessons' => array(
				array(
					'time' => '09:00–10:30',
					'title' => 'Демо: Английский язык',
					'teacher' => 'А. В. Навигацкая',
					'room' => 'каб. 12',
					'replacement' => false,
				),
			),
		),
		array(
			'day' => 'Среда',
			'date' => '03.12',
			'lessons' => array(),
		),
		array(
			'day' => 'Четверг',
			'date' => '04.12',
			'lessons' => array(
				array(
					'time' => '13:00–14:30',
					'title' => 'Демо: Информатика',
					'teacher' => 'И. И. Преподавателев',
					'room' => 'каб. 314',
					'replacement' => false,
				),
			),
		),
		array(
			'day' => 'Пятница',
			'date' => '05.12',
			'lessons' => array(
				array(
					'time' => '09:00–10:30',
					'title' => 'Демо: Физическая культура',
					'teacher' => 'Спортзал',
					'room' => 'спортзал',
					'replacement' => false,
				),
			),
		),
	);
}
