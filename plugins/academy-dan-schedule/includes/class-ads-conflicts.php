<?php
/**
 * Server-side conflict detection using half-open time intervals.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Conflict service — authoritative for publish / save / replacement.
 */
class ADS_Conflicts {
	/**
	 * Validate all lessons of a version.
	 *
	 * @param int   $version_id Version.
	 * @param int   $week_id Week.
	 * @return array{blocking:array<int,array>,warnings:array<int,array>}
	 */
	public static function check_version($version_id, $week_id) {
		$week = ADS_Schedule::get_week($week_id);
		if (!$week) {
			throw new InvalidArgumentException('Неделя не найдена.');
		}
		$lessons = ADS_Schedule::get_lessons($version_id);
		return self::check_lessons($lessons, $week);
	}

	/**
	 * @param array<int,object> $lessons Lesson rows.
	 * @param object            $week Week row.
	 * @return array{blocking:array<int,array>,warnings:array<int,array>}
	 */
	public static function check_lessons($lessons, $week) {
		ADS_Calendar::assert_period_set_valid((int) $week->period_set_id);
		$periods = array();
		foreach (ADS_Calendar::periods_for_set((int) $week->period_set_id) as $p) {
			$periods[(int) $p->id] = $p;
		}

		$blocking = array();
		$warnings = array();
		$active = array();
		$labels = self::labels();

		foreach ($lessons as $lesson) {
			$period_id = (int) $lesson->period_id;
			if (!isset($periods[$period_id])) {
				$blocking[] = self::msg(
					'bad_period',
					sprintf(
						'%s: пара не входит в сетку этой недели.',
						self::slot_label($lesson, $week, $periods, $labels)
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods
				);
				continue;
			}
			if (!ADS_Calendar::is_teaching_day_index((int) $week->calendar_id, $week->week_start, (int) $lesson->day_index)) {
				$blocking[] = self::msg(
					'non_teaching_day',
					sprintf(
						'%s: день отмечен в календаре как неучебный.',
						self::slot_label($lesson, $week, $periods, $labels)
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods
				);
			}

			// Preferred / required room checks.
			$constraints = ADS_Directories::subject_rooms((int) $lesson->subject_id);
			$required_ids = array();
			$preferred_ids = array();
			foreach ($constraints as $c) {
				if ($c->constraint_type === 'required') {
					$required_ids[] = (int) $c->room_id;
				} else {
					$preferred_ids[] = (int) $c->room_id;
				}
			}
			if ($required_ids && !in_array((int) $lesson->room_id, $required_ids, true)) {
				$allowed = array();
				foreach ($required_ids as $room_id) {
					$allowed[] = $labels['rooms'][$room_id] ?? ('#' . $room_id);
				}
				$blocking[] = self::msg(
					'required_room',
					sprintf(
						'%s: дисциплина «%s» назначена в кабинет %s. Обязательные кабинеты: %s.',
						self::slot_label($lesson, $week, $periods, $labels),
						$labels['subjects'][(int) $lesson->subject_id] ?? ('#' . (int) $lesson->subject_id),
						$labels['rooms'][(int) $lesson->room_id] ?? ('#' . (int) $lesson->room_id),
						implode(', ', $allowed)
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods,
					$allowed
				);
			} elseif ($preferred_ids && !in_array((int) $lesson->room_id, $preferred_ids, true) && !$required_ids) {
				$preferred = array();
				foreach ($preferred_ids as $room_id) {
					$preferred[] = $labels['rooms'][$room_id] ?? ('#' . $room_id);
				}
				$warnings[] = self::msg(
					'preferred_room',
					sprintf(
						'%s: кабинет %s не входит в предпочтительные для «%s» (%s). Публикацию это не блокирует.',
						self::slot_label($lesson, $week, $periods, $labels),
						$labels['rooms'][(int) $lesson->room_id] ?? ('#' . (int) $lesson->room_id),
						$labels['subjects'][(int) $lesson->subject_id] ?? '',
						implode(', ', $preferred)
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods,
					$preferred
				);
			}

			if ($lesson->status === 'cancelled') {
				continue;
			}

			$p = $periods[$period_id];
			$date = ADS_Calendar::date_for_day_index($week->week_start, (int) $lesson->day_index);
			$lesson->_date = $date;
			$lesson->_start = $p->start_time;
			$lesson->_end = $p->end_time;

			$teacher_block = self::availability_block('teacher', (int) $lesson->teacher_id, $date, $p->start_time, $p->end_time);
			if ($teacher_block) {
				$blocking[] = self::msg(
					'teacher_unavailable',
					sprintf(
						'%s: преподаватель %s недоступен %s–%s.%s',
						self::slot_label($lesson, $week, $periods, $labels),
						$labels['teachers'][(int) $lesson->teacher_id] ?? '',
						substr($teacher_block->start_time, 0, 5),
						substr($teacher_block->end_time, 0, 5),
						$teacher_block->note !== '' ? ' Причина: ' . $teacher_block->note : ''
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods
				);
			}
			$room_block = self::availability_block('room', (int) $lesson->room_id, $date, $p->start_time, $p->end_time);
			if ($room_block) {
				$blocking[] = self::msg(
					'room_unavailable',
					sprintf(
						'%s: кабинет %s недоступен %s–%s.%s',
						self::slot_label($lesson, $week, $periods, $labels),
						$labels['rooms'][(int) $lesson->room_id] ?? '',
						substr($room_block->start_time, 0, 5),
						substr($room_block->end_time, 0, 5),
						$room_block->note !== '' ? ' Причина: ' . $room_block->note : ''
					),
					$lesson,
					null,
					$labels,
					$week,
					$periods
				);
			}

			$active[] = $lesson;
		}

		// Pairwise overlap conflicts on same calendar day.
		$n = count($active);
		for ($i = 0; $i < $n; $i++) {
			for ($j = $i + 1; $j < $n; $j++) {
				$a = $active[$i];
				$b = $active[$j];
				if ($a->_date !== $b->_date) {
					continue;
				}
				if (!self::intervals_overlap($a->_start, $a->_end, $b->_start, $b->_end)) {
					continue;
				}
				if ((int) $a->group_id === (int) $b->group_id) {
					$blocking[] = self::msg(
						'group_overlap',
						sprintf(
							'%s и %s: группа %s назначена на два занятия одновременно.',
							self::slot_label($a, $week, $periods, $labels),
							self::slot_label($b, $week, $periods, $labels),
							$labels['groups'][(int) $a->group_id] ?? ''
						),
						$a,
						$b,
						$labels,
						$week,
						$periods
					);
				}
				if ((int) $a->teacher_id === (int) $b->teacher_id) {
					$blocking[] = self::msg(
						'teacher_overlap',
						sprintf(
							'%s и %s: преподаватель %s ведёт два занятия одновременно.',
							self::slot_label($a, $week, $periods, $labels),
							self::slot_label($b, $week, $periods, $labels),
							$labels['teachers'][(int) $a->teacher_id] ?? ''
						),
						$a,
						$b,
						$labels,
						$week,
						$periods
					);
				}
				if ((int) $a->room_id === (int) $b->room_id) {
					$blocking[] = self::msg(
						'room_overlap',
						sprintf(
							'%s и %s: кабинет %s занят двумя занятиями одновременно.',
							self::slot_label($a, $week, $periods, $labels),
							self::slot_label($b, $week, $periods, $labels),
							$labels['rooms'][(int) $a->room_id] ?? ''
						),
						$a,
						$b,
						$labels,
						$week,
						$periods
					);
				}
			}
		}

		return array(
			'blocking' => $blocking,
			'warnings' => $warnings,
		);
	}

	/**
	 * Half-open [start, end) overlap.
	 *
	 * @param string $a0 Start A.
	 * @param string $a1 End A.
	 * @param string $b0 Start B.
	 * @param string $b1 End B.
	 */
	public static function intervals_overlap($a0, $a1, $b0, $b1) {
		return ($a0 < $b1) && ($b0 < $a1);
	}

	/**
	 * @param string $entity_type teacher|room.
	 * @param int    $entity_id Id.
	 * @param string $date Y-m-d.
	 * @param string $start Time.
	 * @param string $end Time.
	 */
	public static function availability_blocked($entity_type, $entity_id, $date, $start, $end) {
		return (bool) self::availability_block($entity_type, $entity_id, $date, $start, $end);
	}

	/**
	 * First unavailable window that overlaps the lesson, if any.
	 *
	 * @param string $entity_type teacher|room.
	 * @param int    $entity_id Id.
	 * @param string $date Y-m-d.
	 * @param string $start Time.
	 * @param string $end Time.
	 * @return object|null
	 */
	public static function availability_block($entity_type, $entity_id, $date, $start, $end) {
		global $wpdb;
		$table = ADS_DB::table('availability');
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE entity_type = %s AND entity_id = %d AND day = %s AND kind = 'unavailable'",
				$entity_type,
				$entity_id,
				$date
			)
		);
		foreach ($rows as $row) {
			if (self::intervals_overlap($start, $end, $row->start_time, $row->end_time)) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Directory labels used by conflict text. Includes inactive rows so a
	 * historical assignment still has a readable name.
	 *
	 * @return array<string,array<int,string>>
	 */
	private static function labels() {
		$groups = array();
		$teachers = array();
		$subjects = array();
		$rooms = array();
		foreach (ADS_Directories::list_items('groups') as $row) {
			$groups[(int) $row->id] = $row->name;
		}
		foreach (ADS_Directories::list_items('teachers') as $row) {
			$teachers[(int) $row->id] = $row->full_name;
		}
		foreach (ADS_Directories::list_items('subjects') as $row) {
			$subjects[(int) $row->id] = $row->name;
		}
		foreach (ADS_Directories::list_items('rooms') as $row) {
			$rooms[(int) $row->id] = $row->code;
		}
		return array(
			'groups' => $groups,
			'teachers' => $teachers,
			'subjects' => $subjects,
			'rooms' => $rooms,
		);
	}

	/**
	 * Human slot: weekday, date, pair, group, subject, teacher, room.
	 *
	 * @param object                         $lesson Lesson.
	 * @param object                         $week Week.
	 * @param array<int,object>              $periods Periods by id.
	 * @param array<string,array<int,string>> $labels Labels.
	 */
	private static function slot_label($lesson, $week, $periods, $labels) {
		$days = array('понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье');
		$day = $days[(int) $lesson->day_index] ?? ('день ' . (int) $lesson->day_index);
		$date = ADS_Calendar::date_for_day_index($week->week_start, (int) $lesson->day_index);
		$pair = isset($periods[(int) $lesson->period_id]) ? (int) $periods[(int) $lesson->period_id]->pair_no : 0;
		return sprintf(
			'%s %s, %d пара, группа %s, «%s», %s, каб. %s',
			$day,
			wp_date('d.m.Y', strtotime($date)),
			$pair,
			$labels['groups'][(int) $lesson->group_id] ?? ('#' . (int) $lesson->group_id),
			$labels['subjects'][(int) $lesson->subject_id] ?? ('#' . (int) $lesson->subject_id),
			$labels['teachers'][(int) $lesson->teacher_id] ?? ('#' . (int) $lesson->teacher_id),
			$labels['rooms'][(int) $lesson->room_id] ?? ('#' . (int) $lesson->room_id)
		);
	}

	/**
	 * @param string                              $code Code.
	 * @param string                              $message Russian message.
	 * @param object                              $lesson Lesson.
	 * @param object|null                         $other Other lesson.
	 * @param array<string,array<int,string>>|null $labels Labels.
	 * @param object|null                         $week Week.
	 * @param array<int,object>|null              $periods Periods.
	 * @param array<int,string>                   $allowed_rooms Room codes for a constraint.
	 * @return array<string,mixed>
	 */
	private static function msg($code, $message, $lesson, $other = null, $labels = null, $week = null, $periods = null, $allowed_rooms = array()) {
		if (!$labels) {
			$labels = self::labels();
		}
		return array(
			'code' => $code,
			'message' => $message,
			'lesson' => self::lesson_ref($lesson, $labels, $week, $periods),
			'other' => $other ? self::lesson_ref($other, $labels, $week, $periods) : null,
			'allowed_rooms' => array_values($allowed_rooms),
		);
	}

	/**
	 * @param object                              $lesson Lesson.
	 * @param array<string,array<int,string>>|null $labels Labels.
	 * @param object|null                         $week Week.
	 * @param array<int,object>|null              $periods Periods.
	 * @return array<string,mixed>
	 */
	private static function lesson_ref($lesson, $labels = null, $week = null, $periods = null) {
		if (!$labels) {
			$labels = self::labels();
		}
		$period = ($periods && isset($periods[(int) $lesson->period_id])) ? $periods[(int) $lesson->period_id] : null;
		$date = isset($lesson->_date) ? $lesson->_date : ($week ? ADS_Calendar::date_for_day_index($week->week_start, (int) $lesson->day_index) : '');
		$days = array('понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье');
		return array(
			'id' => isset($lesson->id) ? (int) $lesson->id : null,
			'day_index' => (int) $lesson->day_index,
			'weekday' => $days[(int) $lesson->day_index] ?? '',
			'date' => $date,
			'period_id' => (int) $lesson->period_id,
			'pair_no' => $period ? (int) $period->pair_no : null,
			'group_id' => (int) $lesson->group_id,
			'group_name' => $labels['groups'][(int) $lesson->group_id] ?? '',
			'subject_id' => (int) $lesson->subject_id,
			'subject_name' => $labels['subjects'][(int) $lesson->subject_id] ?? '',
			'teacher_id' => (int) $lesson->teacher_id,
			'teacher_name' => $labels['teachers'][(int) $lesson->teacher_id] ?? '',
			'room_id' => (int) $lesson->room_id,
			'room_code' => $labels['rooms'][(int) $lesson->room_id] ?? '',
			'status' => $lesson->status,
		);
	}
}
