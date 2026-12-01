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

		foreach ($lessons as $lesson) {
			$period_id = (int) $lesson->period_id;
			if (!isset($periods[$period_id])) {
				$blocking[] = self::msg(
					'bad_period',
					sprintf(
						'Занятие группы #%d использует период вне сетки недели.',
						(int) $lesson->group_id
					),
					$lesson
				);
				continue;
			}
			if (!ADS_Calendar::is_teaching_day_index((int) $week->calendar_id, $week->week_start, (int) $lesson->day_index)) {
				$blocking[] = self::msg(
					'non_teaching_day',
					sprintf(
						'Занятие назначено на неучебный день (день %d недели %s).',
						(int) $lesson->day_index + 1,
						$week->week_start
					),
					$lesson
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
				$blocking[] = self::msg(
					'required_room',
					'Нарушено обязательное ограничение кабинета для дисциплины.',
					$lesson
				);
			} elseif ($preferred_ids && !in_array((int) $lesson->room_id, $preferred_ids, true) && !$required_ids) {
				$warnings[] = self::msg(
					'preferred_room',
					'Кабинет не входит в предпочтительные для дисциплины.',
					$lesson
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

			if (self::availability_blocked('teacher', (int) $lesson->teacher_id, $date, $p->start_time, $p->end_time)) {
				$blocking[] = self::msg('teacher_unavailable', 'Преподаватель недоступен в выбранный интервал.', $lesson);
			}
			if (self::availability_blocked('room', (int) $lesson->room_id, $date, $p->start_time, $p->end_time)) {
				$blocking[] = self::msg('room_unavailable', 'Кабинет недоступен в выбранный интервал.', $lesson);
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
							'Группа одновременно на двух занятиях (%s %s–%s).',
							$a->_date,
							substr($a->_start, 0, 5),
							substr($a->_end, 0, 5)
						),
						$a,
						$b
					);
				}
				if ((int) $a->teacher_id === (int) $b->teacher_id) {
					$blocking[] = self::msg(
						'teacher_overlap',
						sprintf(
							'Преподаватель одновременно ведёт два занятия (%s %s–%s).',
							$a->_date,
							substr($a->_start, 0, 5),
							substr($a->_end, 0, 5)
						),
						$a,
						$b
					);
				}
				if ((int) $a->room_id === (int) $b->room_id) {
					$blocking[] = self::msg(
						'room_overlap',
						sprintf(
							'Кабинет одновременно занят двумя занятиями (%s %s–%s).',
							$a->_date,
							substr($a->_start, 0, 5),
							substr($a->_end, 0, 5)
						),
						$a,
						$b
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
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string      $code Code.
	 * @param string      $message Russian message.
	 * @param object      $lesson Lesson.
	 * @param object|null $other Other lesson.
	 * @return array<string,mixed>
	 */
	private static function msg($code, $message, $lesson, $other = null) {
		return array(
			'code' => $code,
			'message' => $message,
			'lesson' => self::lesson_ref($lesson),
			'other' => $other ? self::lesson_ref($other) : null,
		);
	}

	/**
	 * @param object $lesson Lesson.
	 * @return array<string,mixed>
	 */
	private static function lesson_ref($lesson) {
		return array(
			'id' => isset($lesson->id) ? (int) $lesson->id : null,
			'day_index' => (int) $lesson->day_index,
			'period_id' => (int) $lesson->period_id,
			'group_id' => (int) $lesson->group_id,
			'teacher_id' => (int) $lesson->teacher_id,
			'room_id' => (int) $lesson->room_id,
			'subject_id' => (int) $lesson->subject_id,
			'status' => $lesson->status,
		);
	}
}
