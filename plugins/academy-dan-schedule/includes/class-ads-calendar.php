<?php
/**
 * Academic calendar helpers: Monday weeks, 5/6-day rules, exceptions.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Calendar service — rules are data, not hard-coded academy policy in core APIs.
 */
class ADS_Calendar {
	/**
	 * Normalize any date to Monday of that ISO week (WordPress timezone date string Y-m-d).
	 *
	 * @param string $date Y-m-d.
	 */
	public static function monday_of($date) {
		$tz = wp_timezone();
		$dt = date_create($date, $tz);
		if (!$dt) {
			throw new InvalidArgumentException('Некорректная дата.');
		}
		// ISO: Monday = 1 … Sunday = 7.
		$n = (int) $dt->format('N');
		if ($n !== 1) {
			$dt->modify('-' . ($n - 1) . ' days');
		}
		return $dt->format('Y-m-d');
	}

	/**
	 * Default calendar id (create if missing).
	 */
	public static function default_calendar_id() {
		global $wpdb;
		$table = ADS_DB::table('calendars');
		$id = (int) $wpdb->get_var("SELECT id FROM {$table} WHERE is_default = 1 ORDER BY id ASC LIMIT 1");
		if ($id) {
			return $id;
		}
		$id = (int) $wpdb->get_var("SELECT id FROM {$table} ORDER BY id ASC LIMIT 1");
		if ($id) {
			return $id;
		}
		$now = ADS_DB::now();
		$ok = $wpdb->insert(
			$table,
			array(
				'name' => 'Основной учебный календарь',
				'timezone' => wp_timezone_string() ?: 'Europe/Moscow',
				'is_default' => 1,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if (false === $ok) {
			throw new RuntimeException('Не удалось создать календарь: ' . $wpdb->last_error);
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Days count for a Monday week_start based on month rules (majority month of week) + demo defaults.
	 *
	 * @param int    $calendar_id Calendar.
	 * @param string $week_start Monday Y-m-d.
	 */
	public static function days_count_for_week($calendar_id, $week_start) {
		$month = (int) substr($week_start, 5, 2);
		global $wpdb;
		$table = ADS_DB::table('calendar_rules');
		$rule = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT days_count FROM {$table} WHERE calendar_id = %d AND month = %d",
				$calendar_id,
				$month
			)
		);
		if ($rule) {
			return (int) $rule;
		}
		// Fallback demo academy pattern when no rule row: Sep/May = 5, else 6.
		if (in_array($month, array(5, 9), true)) {
			return 5;
		}
		return 6;
	}

	/**
	 * Working day indexes for week (0..days_count-1) minus exception no_lessons/holiday days.
	 *
	 * @param int    $calendar_id Calendar.
	 * @param string $week_start Monday.
	 * @return array<int,string> day_index => Y-m-d
	 */
	public static function teaching_days($calendar_id, $week_start) {
		$days_count = self::days_count_for_week($calendar_id, $week_start);
		$tz = wp_timezone();
		$out = array();
		for ($i = 0; $i < $days_count; $i++) {
			$dt = date_create($week_start, $tz);
			$dt->modify('+' . $i . ' days');
			$ymd = $dt->format('Y-m-d');
			if (self::is_non_teaching_day($calendar_id, $ymd)) {
				continue;
			}
			$out[$i] = $ymd;
		}
		return $out;
	}

	/**
	 * @param int    $calendar_id Calendar.
	 * @param string $day Y-m-d.
	 */
	public static function is_non_teaching_day($calendar_id, $day) {
		global $wpdb;
		$table = ADS_DB::table('calendar_exceptions');
		$kind = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT kind FROM {$table} WHERE calendar_id = %d AND day = %s",
				$calendar_id,
				$day
			)
		);
		return in_array($kind, array('holiday', 'no_lessons'), true);
	}

	/**
	 * Whether day_index is teachable for the week.
	 *
	 * @param int    $calendar_id Calendar.
	 * @param string $week_start Monday.
	 * @param int    $day_index 0=Mon.
	 */
	public static function is_teaching_day_index($calendar_id, $week_start, $day_index) {
		$days = self::teaching_days($calendar_id, $week_start);
		return isset($days[(int) $day_index]);
	}

	/**
	 * Date for day_index.
	 *
	 * @param string $week_start Monday.
	 * @param int    $day_index Index.
	 */
	public static function date_for_day_index($week_start, $day_index) {
		$tz = wp_timezone();
		$dt = date_create($week_start, $tz);
		$dt->modify('+' . (int) $day_index . ' days');
		return $dt->format('Y-m-d');
	}

	/**
	 * Seed month rules for academy demo calendar (Sep/May=5, other months=6).
	 *
	 * @param int $calendar_id Calendar.
	 */
	public static function ensure_demo_month_rules($calendar_id) {
		global $wpdb;
		$table = ADS_DB::table('calendar_rules');
		for ($m = 1; $m <= 12; $m++) {
			$days = in_array($m, array(5, 9), true) ? 5 : 6;
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE calendar_id = %d AND month = %d",
					$calendar_id,
					$m
				)
			);
			if ($exists) {
				$wpdb->update($table, array('days_count' => $days), array('id' => (int) $exists));
			} else {
				$ok = $wpdb->insert(
					$table,
					array(
						'calendar_id' => $calendar_id,
						'month' => $m,
						'days_count' => $days,
					),
					array('%d', '%d', '%d')
				);
				if (false === $ok) {
					throw new RuntimeException('Не удалось сохранить правило календаря: ' . $wpdb->last_error);
				}
			}
		}
	}

	/**
	 * Validate period set: start < end, no overlaps.
	 *
	 * @param int $period_set_id Set id.
	 */
	public static function assert_period_set_valid($period_set_id) {
		global $wpdb;
		$table = ADS_DB::table('periods');
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE period_set_id = %d ORDER BY start_time ASC",
				$period_set_id
			)
		);
		if (!$rows) {
			throw new InvalidArgumentException('Временная сетка не содержит пар.');
		}
		$prev_end = null;
		foreach ($rows as $row) {
			if ($row->start_time >= $row->end_time) {
				throw new InvalidArgumentException(
					sprintf('Пара %d: время начала должно быть меньше времени окончания.', (int) $row->pair_no)
				);
			}
			if ($prev_end !== null && $row->start_time < $prev_end) {
				throw new InvalidArgumentException(
					sprintf('Пара %d пересекается с предыдущей по времени.', (int) $row->pair_no)
				);
			}
			$prev_end = $row->end_time;
		}
	}

	/**
	 * @param int $period_set_id Set.
	 * @return array<int,object>
	 */
	public static function periods_for_set($period_set_id) {
		global $wpdb;
		$table = ADS_DB::table('periods');
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE period_set_id = %d ORDER BY pair_no ASC",
				$period_set_id
			)
		);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Default period set id.
	 */
	public static function default_period_set_id() {
		global $wpdb;
		$table = ADS_DB::table('period_sets');
		$id = (int) $wpdb->get_var("SELECT id FROM {$table} WHERE is_default = 1 ORDER BY id ASC LIMIT 1");
		if ($id) {
			return $id;
		}
		return (int) $wpdb->get_var("SELECT id FROM {$table} ORDER BY id ASC LIMIT 1");
	}
}
