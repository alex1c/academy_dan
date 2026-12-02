<?php
/**
 * Public read-only DTO and shortcode renderer.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Public schedule presentation — published snapshots only.
 */
class ADS_Public {
	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode('academy_dan_schedule', array(__CLASS__, 'shortcode_schedule'));
		add_shortcode('academy_dan_replacements', array(__CLASS__, 'shortcode_replacements'));
		add_action('wp_enqueue_scripts', array(__CLASS__, 'register_assets'));
	}

	/**
	 * Register public assets (enqueued on shortcode render).
	 */
	public static function register_assets() {
		$css = ADS_PLUGIN_DIR . 'assets/css/public.css';
		$js = ADS_PLUGIN_DIR . 'assets/js/public-schedule.js';
		// Bust caches on file change (hosting/CDN may ignore query soft bumps).
		$css_ver = ADS_VERSION . '.' . (string) (is_readable($css) ? filemtime($css) : 0);
		$js_ver = ADS_VERSION . '.' . (string) (is_readable($js) ? filemtime($js) : 0);
		wp_register_style(
			'ads-public-schedule',
			ADS_PLUGIN_URL . 'assets/css/public.css',
			array(),
			$css_ver
		);
		wp_register_script(
			'ads-public-schedule',
			ADS_PLUGIN_URL . 'assets/js/public-schedule.js',
			array(),
			$js_ver,
			true
		);
	}

	/**
	 * Active directories for public selects (ids as strings for JS parity).
	 *
	 * @return array<string,array<int,array{id:string,label:string}>>
	 */
	public static function directories_payload() {
		$groups = array();
		foreach (ADS_Directories::list_items('groups', array('active_only' => true)) as $g) {
			$groups[] = array('id' => (string) $g->id, 'label' => $g->name);
		}
		$teachers = array();
		foreach (ADS_Directories::list_items('teachers', array('active_only' => true)) as $t) {
			$teachers[] = array('id' => (string) $t->id, 'label' => $t->full_name);
		}
		$rooms = array();
		foreach (ADS_Directories::list_items('rooms', array('active_only' => true)) as $r) {
			$rooms[] = array('id' => (string) $r->id, 'label' => $r->code . ($r->name ? ' — ' . $r->name : ''));
		}
		return array(
			'groups' => $groups,
			'teachers' => $teachers,
			'rooms' => $rooms,
		);
	}

	/**
	 * Public «актуальные замены»: one card per lesson slot that currently differs
	 * from the pre-replacement baseline of that week (published snapshot truth).
	 *
	 * Sequential operations on the same slot are merged. Stale intermediate values
	 * (e.g. D02 then D03) are not shown as separate live cards. Full operation
	 * history remains in admin change_log / versions. Never exposes private reasons.
	 *
	 * @param array<string,mixed> $args Optional: limit (default 5 for home teaser).
	 * @return array<int,array<string,string>>
	 */
	public static function replacements_payload($args = array()) {
		$limit = isset($args['limit']) ? max(1, (int) $args['limit']) : 5;
		$today = wp_date('Y-m-d');
		$cards = array();

		foreach (ADS_Schedule::list_weeks(ADS_Calendar::default_calendar_id()) as $week) {
			if (!$week->published_version_id) {
				continue;
			}
			$current = ADS_Schedule::get_snapshot((int) $week->published_version_id);
			if (!$current || empty($current['lessons'])) {
				continue;
			}
			$baseline = self::baseline_snapshot_before_replacements($week);
			$base_map = array();
			if ($baseline && !empty($baseline['lessons'])) {
				foreach ($baseline['lessons'] as $lesson) {
					$key = self::lesson_slot_key($lesson);
					$base_map[$key] = $lesson;
				}
			}
			foreach ($current['lessons'] as $lesson) {
				$key = self::lesson_slot_key($lesson);
				$base = $base_map[$key] ?? null;
				$card = self::current_replacement_card($lesson, $base);
				if (!$card) {
					continue;
				}
				$cards[] = $card;
			}
		}

		usort(
			$cards,
			function ($a, $b) use ($today) {
				$a_past = $a['date_iso'] < $today ? 1 : 0;
				$b_past = $b['date_iso'] < $today ? 1 : 0;
				if ($a_past !== $b_past) {
					return $a_past - $b_past;
				}
				$cmp = strcmp($a['date_iso'], $b['date_iso']);
				if ($cmp !== 0) {
					return $cmp;
				}
				return ((int) $a['pair']) - ((int) $b['pair']);
			}
		);

		$out = array();
		foreach ($cards as $card) {
			unset($card['date_iso']);
			$out[] = $card;
			if (count($out) >= $limit) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Originally published plan for the week (earliest snapshot).
	 *
	 * Current live cards are diffs against this plan, so sequential ops on one
	 * slot collapse to the values in the current published snapshot. A later
	 * full republish that keeps those values still shows them as replacements
	 * until the slot matches the original plan again (e.g. after undo).
	 *
	 * @param object $week Week row.
	 * @return array<string,mixed>|null
	 */
	private static function baseline_snapshot_before_replacements($week) {
		global $wpdb;
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . ADS_DB::table('schedule_versions') . '
				WHERE week_id = %d
					AND status IN (\'published\', \'archived\')
					AND snapshot_json IS NOT NULL
					AND snapshot_json != \'\'
				ORDER BY id ASC
				LIMIT 1',
				(int) $week->id
			)
		);
		if (!$id) {
			return null;
		}
		return ADS_Schedule::get_snapshot($id);
	}

	/**
	 * @param array<string,mixed> $lesson Snapshot lesson.
	 */
	private static function lesson_slot_key(array $lesson) {
		return (int) ($lesson['day_index'] ?? -1) . ':' . (int) ($lesson['period_id'] ?? 0) . ':' . (int) ($lesson['group_id'] ?? 0);
	}

	/**
	 * Build one public card from current vs baseline lesson, or null if unchanged.
	 *
	 * @param array<string,mixed>      $lesson Current.
	 * @param array<string,mixed>|null $base Baseline.
	 * @return array<string,string>|null
	 */
	private static function current_replacement_card(array $lesson, $base) {
		$date = (string) ($lesson['date'] ?? '');
		$group = (string) ($lesson['group_name'] ?? '—');
		$pair = (string) ($lesson['pair_no'] ?? '—');
		$subject = (string) ($lesson['subject_name'] ?? 'Занятие');
		$url = home_url('/raspisanie/');

		$cur_status = (string) ($lesson['status'] ?? 'planned');
		$base_status = is_array($base) ? (string) ($base['status'] ?? 'planned') : 'planned';
		$teacher_changed = !is_array($base) || (int) ($base['teacher_id'] ?? 0) !== (int) ($lesson['teacher_id'] ?? 0);
		$room_changed = !is_array($base) || (int) ($base['room_id'] ?? 0) !== (int) ($lesson['room_id'] ?? 0);
		$subject_changed = !is_array($base) || (int) ($base['subject_id'] ?? 0) !== (int) ($lesson['subject_id'] ?? 0);
		$status_changed = $cur_status !== $base_status;

		if (!$teacher_changed && !$room_changed && !$subject_changed && !$status_changed) {
			return null;
		}

		$parts = array();
		$labels = array();
		if ($cur_status === 'cancelled' && $base_status !== 'cancelled') {
			$parts[] = 'отмена занятия';
			$labels[] = 'Отмена занятия';
		} else {
			if ($cur_status !== 'cancelled' && $base_status === 'cancelled') {
				// Restored after cancel — treat like a live assignment change.
				$parts[] = 'занятие восстановлено';
			}
			if ($subject_changed) {
				$parts[] = 'дисциплина: ' . $subject;
				$labels[] = 'Замена дисциплины';
			}
			if ($teacher_changed) {
				$parts[] = 'преподаватель: ' . (string) ($lesson['teacher_name'] ?? '—');
				$labels[] = 'Замена преподавателя';
			}
			if ($room_changed) {
				$parts[] = 'кабинет: ' . (string) ($lesson['room_code'] ?? '—');
				$labels[] = 'Замена кабинета';
			}
		}
		if (!$parts) {
			return null;
		}
		$change = count($labels) > 1 ? 'Замена' : ($labels[0] ?? 'Замена');
		$detail = $subject . ' — ' . implode('; ', $parts);
		return array(
			'date' => $date ? wp_date('d.m.Y', strtotime($date)) : '',
			'date_iso' => $date,
			'group' => $group,
			'pair' => $pair,
			'change' => $change,
			'detail' => $detail,
			'url' => $url,
		);
	}

	/**
	 * Full public schedule payload from published snapshots only.
	 *
	 * @param array<string,mixed> $args Request args.
	 * @return array<string,mixed>
	 */
	public static function schedule_payload($args = array()) {
		$view = isset($args['view']) ? sanitize_key($args['view']) : 'groups';
		if (!in_array($view, array('groups', 'teachers', 'rooms'), true)) {
			$view = 'groups';
		}
		$entity = isset($args['entity']) ? sanitize_text_field((string) $args['entity']) : '';
		$dirs = self::directories_payload();
		if ($entity === '' && !empty($dirs[$view][0]['id'])) {
			$entity = $dirs[$view][0]['id'];
		}

		$weeks_out = array();
		$periods_out = array();
		$today = wp_date('Y-m-d');
		$today_monday = ADS_Calendar::monday_of($today);
		$week_rows = ADS_Schedule::list_weeks(ADS_Calendar::default_calendar_id());
		// Prefer chronological order for public navigation.
		usort(
			$week_rows,
			function ($a, $b) {
				return strcmp($a->week_start, $b->week_start);
			}
		);
		foreach ($week_rows as $week) {
			if (!$week->published_version_id) {
				continue;
			}
			$ver = ADS_Schedule::get_version((int) $week->published_version_id);
			if (!$ver || $ver->status !== 'published' || empty($ver->snapshot_json)) {
				continue;
			}
			$snap = json_decode($ver->snapshot_json, true);
			if (!is_array($snap)) {
				continue;
			}
			if (!$periods_out && !empty($snap['periods'])) {
				foreach ($snap['periods'] as $p) {
					$periods_out[] = array(
						'pair' => (int) $p['pair_no'],
						'start' => $p['start_time'],
						'end' => $p['end_time'],
					);
				}
			}
			$days_count = (int) ($snap['days_count'] ?? 6);
			$tz = wp_timezone();
			$end_dt = date_create($week->week_start, $tz);
			$end_dt->modify('+' . max(0, $days_count - 1) . ' days');
			// Status chips reflect current snapshot vs pre-replacement baseline,
			// not a single change_log row (sequential ops on one slot must merge).
			$baseline = self::baseline_snapshot_before_replacements($week);
			$base_map = array();
			if ($baseline && !empty($baseline['lessons'])) {
				foreach ($baseline['lessons'] as $base_lesson) {
					$base_map[self::lesson_slot_key($base_lesson)] = $base_lesson;
				}
			}
			$day_names = array('Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс');
			$day_full = array('Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье');
			$days = array();
			for ($i = 0; $i < $days_count; $i++) {
				$dt = date_create($week->week_start, $tz);
				$dt->modify('+' . $i . ' days');
				$ymd = $dt->format('Y-m-d');
				$lessons = array();
				foreach ($snap['lessons'] as $lesson) {
					if ((int) $lesson['day_index'] !== $i) {
						continue;
					}
					$base = $base_map[self::lesson_slot_key($lesson)] ?? null;
					$status_meta = self::lesson_public_status($lesson, $base);
					$lessons[] = array(
						'pair' => (int) $lesson['pair_no'],
						'title' => $lesson['subject_name'],
						'group' => $lesson['group_name'],
						'teacher' => $lesson['teacher_name'],
						'room' => $lesson['room_code'],
						'group_id' => (string) $lesson['group_id'],
						'teacher_id' => (string) $lesson['teacher_id'],
						'room_id' => (string) $lesson['room_id'],
						'status' => $status_meta['status'],
						'status_label' => $status_meta['status_label'],
					);
				}
				$days[] = array(
					'date' => $ymd,
					'weekday' => $day_names[$i] ?? '',
					'weekday_full' => $day_full[$i] ?? '',
					'lessons' => $lessons,
				);
			}
			$weeks_out[] = array(
				'id' => 'week-' . $week->week_start,
				'published' => true,
				'days_count' => $days_count,
				'start' => $week->week_start,
				'end' => $end_dt->format('Y-m-d'),
				'today' => $today,
				'range_label' => wp_date('d.m.Y', strtotime($week->week_start)) . ' — ' . wp_date('d.m.Y', strtotime($end_dt->format('Y-m-d'))),
				'days' => $days,
			);
		}

		self::annotate_replacement_statuses($weeks_out);

		$notice = empty($weeks_out)
			? 'На выбранный период опубликованное расписание пока отсутствует.'
			: '';

		$week_id = isset($args['week']) ? sanitize_text_field((string) $args['week']) : '';
		if ($week_id === '') {
			$preferred = 'week-' . $today_monday;
			$found = false;
			foreach ($weeks_out as $w) {
				if ($w['id'] === $preferred) {
					$week_id = $preferred;
					$found = true;
					break;
				}
			}
			if (!$found && !empty($weeks_out[0]['id'])) {
				// Fall back to nearest published week at/before today, else first.
				$week_id = $weeks_out[0]['id'];
				foreach ($weeks_out as $w) {
					if ($w['start'] <= $today_monday) {
						$week_id = $w['id'];
					}
				}
			}
		}

		return array(
			'view' => $view,
			'entity' => $entity,
			'week' => $week_id,
			'entities' => $dirs,
			'periods' => $periods_out,
			'weeks' => $weeks_out,
			'notice' => $notice,
			'source' => 'academy-dan-schedule',
		);
	}

	/**
	 * Public cell status from current lesson vs baseline (before replacement chain).
	 *
	 * @param array<string,mixed>      $lesson Current snapshot lesson.
	 * @param array<string,mixed>|null $base Baseline lesson.
	 * @return array{status:string,status_label:string}
	 */
	private static function lesson_public_status(array $lesson, $base) {
		$cur_status = (string) ($lesson['status'] ?? 'planned');
		if ($cur_status === 'cancelled') {
			return array('status' => 'cancel', 'status_label' => 'Отмена занятия');
		}
		if (!is_array($base)) {
			return array('status' => 'normal', 'status_label' => '');
		}
		$teacher_changed = (int) ($base['teacher_id'] ?? 0) !== (int) ($lesson['teacher_id'] ?? 0);
		$room_changed = (int) ($base['room_id'] ?? 0) !== (int) ($lesson['room_id'] ?? 0);
		$subject_changed = (int) ($base['subject_id'] ?? 0) !== (int) ($lesson['subject_id'] ?? 0);
		$restored = (string) ($base['status'] ?? '') === 'cancelled';
		$changes = (int) $teacher_changed + (int) $room_changed + (int) $subject_changed;
		if (!$changes && !$restored) {
			return array('status' => 'normal', 'status_label' => '');
		}
		if ($changes > 1 || ($restored && $changes >= 1)) {
			return array('status' => 'replace_teacher', 'status_label' => 'Замена');
		}
		if ($room_changed) {
			return array('status' => 'replace_room', 'status_label' => 'Замена кабинета');
		}
		if ($subject_changed) {
			return array('status' => 'replace_teacher', 'status_label' => 'Замена дисциплины');
		}
		if ($teacher_changed || $restored) {
			return array('status' => 'replace_teacher', 'status_label' => 'Замена преподавателя');
		}
		return array('status' => 'normal', 'status_label' => '');
	}

	/**
	 * Mark lessons that differ from previous archived version as replacements.
	 *
	 * @param array<int,array<string,mixed>> $weeks_out Weeks DTO by ref.
	 */
	private static function annotate_replacement_statuses(array &$weeks_out) {
		// Status chips are assigned while building days from baseline diff.
	}

	/**
	 * Filter lessons for a public view by stable entity id (server-side helper / tests).
	 *
	 * @param array<int,array<string,mixed>> $lessons Lessons.
	 * @param string                         $view groups|teachers|rooms.
	 * @param string                         $entity_id Entity id as string.
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter_lessons_for_entity(array $lessons, $view, $entity_id) {
		$id = (string) $entity_id;
		$field = 'group_id';
		if ($view === 'teachers') {
			$field = 'teacher_id';
		} elseif ($view === 'rooms') {
			$field = 'room_id';
		}
		$out = array();
		foreach ($lessons as $lesson) {
			if ((string) ($lesson[$field] ?? '') === $id) {
				$out[] = $lesson;
			}
		}
		return $out;
	}

	/**
	 * Shortcode output.
	 *
	 * @param array<string,string> $atts Atts.
	 */
	public static function shortcode_schedule($atts = array()) {
		wp_enqueue_style('ads-public-schedule');
		// Prefer portal theme schedule CSS when present for visual continuity.
		if (wp_style_is('academy-dan-schedule', 'registered') || wp_style_is('academy-dan-schedule', 'enqueued')) {
			wp_enqueue_style('academy-dan-schedule');
		}
		wp_enqueue_script('ads-public-schedule');

		$payload = self::schedule_payload(
			array(
				'view' => isset($_GET['view']) ? wp_unslash($_GET['view']) : 'groups', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'entity' => isset($_GET['entity']) ? wp_unslash($_GET['entity']) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'week' => isset($_GET['week']) ? wp_unslash($_GET['week']) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);

		ob_start();
		include ADS_PLUGIN_DIR . 'templates/public-schedule.php';
		return ob_get_clean();
	}

	/**
	 * Replacements shortcode / helper HTML.
	 *
	 * @param array<string,string> $atts Atts.
	 */
	public static function shortcode_replacements($atts = array()) {
		$atts = shortcode_atts(array('limit' => '20'), $atts, 'academy_dan_replacements');
		$items = self::replacements_payload(array('limit' => (int) $atts['limit']));
		ob_start();
		if (!$items) {
			echo '<div class="ad-alert ad-alert--empty" role="status">На данный момент опубликованных замен нет</div>';
		} else {
			echo '<div class="ad-repl-list">';
			foreach ($items as $item) {
				echo '<article class="ad-repl-item"><div><div class="ad-repl-item__top"><p class="ad-meta">';
				echo '<time>' . esc_html($item['date']) . '</time> ';
				echo '<span>' . esc_html($item['group']) . '</span> ';
				echo '<span>' . esc_html($item['pair']) . ' пара</span></p>';
				echo '<span class="ad-chip ad-chip--replace">' . esc_html($item['change']) . '</span></div>';
				echo '<h3 class="ad-repl-item__title">' . esc_html($item['detail']) . '</h3></div>';
				echo '<a href="' . esc_url($item['url']) . '">Подробнее</a></article>';
			}
			echo '</div>';
		}
		return ob_get_clean();
	}
}
