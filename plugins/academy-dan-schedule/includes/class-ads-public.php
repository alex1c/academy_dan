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

		// Resolve active week + day for SSR consumers / shortcode.
		$active_week = null;
		foreach ($weeks_out as $w) {
			if (($w['id'] ?? '') === $week_id) {
				$active_week = $w;
				break;
			}
		}
		if (!$active_week && !empty($weeks_out[0])) {
			$active_week = $weeks_out[0];
			$week_id = (string) ($active_week['id'] ?? $week_id);
		}
		$day_arg = array_key_exists('day', $args) ? $args['day'] : null;
		$day_index = $active_week
			? self::resolve_day_index($active_week, $day_arg)
			: 0;

		return array(
			'view' => $view,
			'entity' => $entity,
			'week' => $week_id,
			'day' => $day_index,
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
	 * Build public schedule page URL for SSR navigation (GET params).
	 *
	 * @param array<string,string|int> $args view|entity|week|day (day → ads_day in URL;
	 *                                       plain `day` is a reserved WP query var and 404s).
	 * @param string                   $base Absolute page URL without query.
	 * @return string
	 */
	public static function schedule_url(array $args, $base = '') {
		if ($base === '') {
			$base = get_permalink();
			if (!$base) {
				$base = home_url('/raspisanie/');
			}
		}
		$query = array();
		$view = isset($args['view']) ? sanitize_key((string) $args['view']) : 'groups';
		if (!in_array($view, array('groups', 'teachers', 'rooms'), true)) {
			$view = 'groups';
		}
		$query['view'] = $view;
		if (isset($args['entity']) && (string) $args['entity'] !== '') {
			$query['entity'] = (string) $args['entity'];
		}
		if (isset($args['week']) && (string) $args['week'] !== '') {
			$query['week'] = (string) $args['week'];
		}
		if (isset($args['day']) && $args['day'] !== '' && $args['day'] !== null) {
			// Never use WP-reserved `day` — it breaks page routes (404).
			$query['ads_day'] = (string) (int) $args['day'];
		}
		return add_query_arg($query, $base);
	}

	/**
	 * Pick day index for a week (explicit GET, else today, else 0).
	 *
	 * @param array<string,mixed> $week Week DTO.
	 * @param int|null            $requested Requested day index or null.
	 * @return int
	 */
	public static function resolve_day_index(array $week, $requested = null) {
		$days = isset($week['days']) && is_array($week['days']) ? $week['days'] : array();
		$max = count($days);
		if ($max < 1) {
			return 0;
		}
		if ($requested !== null && $requested !== '') {
			$idx = (int) $requested;
			if ($idx >= 0 && $idx < $max) {
				return $idx;
			}
		}
		$today = isset($week['today']) ? (string) $week['today'] : '';
		foreach ($days as $i => $day) {
			if (!empty($day['date']) && (string) $day['date'] === $today) {
				return (int) $i;
			}
		}
		return 0;
	}

	/**
	 * Format ISO date as dd.mm for public UI.
	 *
	 * @param string $iso Y-m-d.
	 * @return string
	 */
	public static function format_ru_date($iso) {
		$parts = explode('-', (string) $iso);
		if (count($parts) < 3) {
			return (string) $iso;
		}
		return $parts[2] . '.' . $parts[1];
	}

	/**
	 * Secondary lines on a lesson card by view.
	 *
	 * @param array<string,mixed> $lesson Lesson.
	 * @param string              $view groups|teachers|rooms.
	 * @return array{line1:string,line2:string}
	 */
	public static function lesson_lines(array $lesson, $view) {
		if ($view === 'teachers') {
			return array(
				'line1' => (string) ($lesson['group'] ?? '—'),
				'line2' => 'каб. ' . (string) ($lesson['room'] ?? '—'),
			);
		}
		if ($view === 'rooms') {
			return array(
				'line1' => (string) ($lesson['group'] ?? '—'),
				'line2' => (string) ($lesson['teacher'] ?? '—'),
			);
		}
		return array(
			'line1' => (string) ($lesson['teacher'] ?? '—'),
			'line2' => 'каб. ' . (string) ($lesson['room'] ?? '—'),
		);
	}

	/**
	 * Status chip HTML (escaped).
	 *
	 * @param array<string,mixed> $lesson Lesson.
	 * @return string
	 */
	public static function render_status_chip(array $lesson) {
		$status = (string) ($lesson['status'] ?? 'normal');
		if ($status === '' || $status === 'normal') {
			return '';
		}
		$label = (string) ($lesson['status_label'] ?? 'Изменение');
		$cls = 'academy-chip academy-chip--replace';
		if ($status === 'cancel') {
			$cls = 'academy-chip academy-chip--cancel';
		} elseif ($status === 'practice') {
			$cls = 'academy-chip academy-chip--practice';
		}
		return '<span class="' . esc_attr($cls) . '">' . esc_html($label) . '</span>';
	}

	/**
	 * Mobile lesson card HTML.
	 *
	 * @param array<string,mixed>              $lesson Lesson.
	 * @param string                           $view View.
	 * @param array<int,array<string,mixed>>   $periods Periods list.
	 * @return string
	 */
	public static function render_lesson_card_html(array $lesson, $view, array $periods) {
		$pmap = array();
		foreach ($periods as $p) {
			$pmap[(string) ($p['pair'] ?? '')] = $p;
		}
		$pair = (string) ($lesson['pair'] ?? '');
		$p = $pmap[$pair] ?? array('start' => '—', 'end' => '—');
		$lines = self::lesson_lines($lesson, $view);
		$cls = 'academy-lesson-card';
		$status = (string) ($lesson['status'] ?? 'normal');
		if ($status === 'replace_teacher' || $status === 'replace_room') {
			$cls .= ' is-replace';
		} elseif ($status === 'cancel') {
			$cls .= ' is-cancel';
		} elseif ($status === 'practice') {
			$cls .= ' is-practice';
		}
		$html = '<article class="' . esc_attr($cls) . '">';
		$html .= '<div class="academy-lesson-card__head">';
		$html .= '<span class="academy-lesson-card__pair">' . esc_html($pair) . ' пара</span>';
		$html .= '<span class="academy-lesson-card__time">' . esc_html(($p['start'] ?? '—') . '–' . ($p['end'] ?? '—')) . '</span>';
		$html .= '</div>';
		$html .= '<div class="academy-status-line">' . self::render_status_chip($lesson) . '</div>';
		$html .= '<h3 class="academy-lesson-card__title">' . esc_html((string) ($lesson['title'] ?? '')) . '</h3>';
		$html .= '<p class="academy-lesson-card__teacher">' . esc_html($lines['line1']) . '</p>';
		$html .= '<span class="academy-lesson-card__room">' . esc_html($lines['line2']) . '</span>';
		$html .= '</article>';
		return $html;
	}

	/**
	 * Desktop cell HTML.
	 *
	 * @param array<string,mixed>|null $lesson Lesson or null.
	 * @param string                   $view View.
	 * @return string
	 */
	public static function render_cell_html($lesson, $view) {
		if (!$lesson) {
			return '<span class="academy-cell-empty"></span>';
		}
		$lines = self::lesson_lines($lesson, $view);
		$html = '<div class="academy-cell-lesson">';
		$html .= '<div class="academy-cell-lesson__title">' . esc_html((string) ($lesson['title'] ?? '')) . '</div>';
		$html .= '<div class="academy-cell-lesson__teacher">' . esc_html($lines['line1']) . '</div>';
		$html .= '<span class="academy-cell-lesson__room">' . esc_html($lines['line2']) . '</span>';
		$html .= self::render_status_chip($lesson);
		$html .= '</div>';
		return $html;
	}

	/**
	 * SSR mobile day tabs + all day panels (inactive panels use hidden).
	 *
	 * @param array<string,mixed>            $week Week.
	 * @param string                         $view View.
	 * @param string                         $entity Entity id.
	 * @param int                            $day_index Active day.
	 * @param array<int,array<string,mixed>> $periods Periods.
	 * @param string                         $base_url Page URL.
	 * @param array<string,string>           $nav_args view/entity/week for links.
	 * @return string
	 */
	public static function render_mobile_html(array $week, $view, $entity, $day_index, array $periods, $base_url, array $nav_args) {
		if (empty($week['published'])) {
			return '<div class="academy-unpublished" role="status"><h2>Расписание не опубликовано</h2><p>На выбранную неделю расписание ещё не опубликовано.</p></div>';
		}
		$days = isset($week['days']) && is_array($week['days']) ? $week['days'] : array();
		if (!$days) {
			return '<div class="academy-alert academy-alert--empty">Нет учебных дней</div>';
		}
		if ($day_index < 0 || $day_index >= count($days)) {
			$day_index = 0;
		}

		$tabs = '<div class="academy-day-tabs" role="tablist" aria-label="Учебные дни">';
		foreach ($days as $idx => $day) {
			$selected = ((int) $idx === (int) $day_index);
			$today_cls = (!empty($week['today']) && ($day['date'] ?? '') === $week['today']) ? ' is-today' : '';
			$href = self::schedule_url(
				array_merge(
					$nav_args,
					array('day' => (int) $idx)
				),
				$base_url
			);
			// Anchors work without JavaScript; progressive JS may intercept.
			$tabs .= '<a role="tab" class="academy-day-tab' . esc_attr($today_cls) . '" href="' . esc_url($href) . '" data-academy-day-index="' . (int) $idx . '" aria-selected="' . ($selected ? 'true' : 'false') . '">';
			$tabs .= esc_html((string) ($day['weekday'] ?? ''));
			$tabs .= '<small>' . esc_html(self::format_ru_date((string) ($day['date'] ?? ''))) . '</small>';
			$tabs .= '</a>';
		}
		$tabs .= '</div>';

		$panels = '';
		foreach ($days as $idx => $day) {
			$active = ((int) $idx === (int) $day_index);
			$lessons = self::filter_lessons_for_entity(
				isset($day['lessons']) && is_array($day['lessons']) ? $day['lessons'] : array(),
				$view,
				$entity
			);
			usort(
				$lessons,
				static function ($a, $b) {
					return ((int) ($a['pair'] ?? 0)) <=> ((int) ($b['pair'] ?? 0));
				}
			);
			$panels .= '<div class="academy-schedule-panel" role="tabpanel" data-academy-day-panel="' . (int) $idx . '"' . ($active ? '' : ' hidden') . '>';
			$panels .= '<h2 class="academy-day-heading">' . esc_html((string) ($day['weekday_full'] ?? '')) . ' <span class="academy-day-heading__date">' . esc_html(self::format_ru_date((string) ($day['date'] ?? ''))) . '</span></h2>';
			if (!$lessons) {
				$panels .= '<div class="academy-alert academy-alert--empty">Нет занятий</div>';
			} else {
				foreach ($lessons as $lesson) {
					$panels .= self::render_lesson_card_html($lesson, $view, $periods);
				}
			}
			$panels .= '</div>';
		}

		return $tabs . $panels;
	}

	/**
	 * SSR desktop week table.
	 *
	 * @param array<string,mixed>            $week Week.
	 * @param string                         $view View.
	 * @param string                         $entity Entity id.
	 * @param array<int,array<string,mixed>> $periods Periods.
	 * @return string
	 */
	public static function render_desktop_html(array $week, $view, $entity, array $periods) {
		if (empty($week['published'])) {
			return '<div class="academy-unpublished" role="status"><h2>Расписание не опубликовано</h2><p>На выбранную неделю расписание ещё не опубликовано.</p></div>';
		}
		$days = isset($week['days']) && is_array($week['days']) ? $week['days'] : array();
		$pmap = array();
		foreach ($periods as $p) {
			$pmap[(string) ($p['pair'] ?? '')] = $p;
		}
		$pairs = array();
		foreach ($periods as $p) {
			$pairs[] = (int) ($p['pair'] ?? 0);
		}

		$html = '<div class="academy-week-table-wrap" tabindex="0"><table class="academy-week-table"><colgroup>';
		$html .= '<col class="academy-time-col" style="width:5.75rem">';
		foreach ($days as $_d) {
			$html .= '<col class="academy-day-col">';
		}
		$html .= '</colgroup><thead><tr><th scope="col">Пара</th>';
		foreach ($days as $day) {
			$today_cls = (!empty($week['today']) && ($day['date'] ?? '') === $week['today']) ? ' is-today' : '';
			$html .= '<th scope="col" class="' . esc_attr(trim($today_cls)) . '">';
			$html .= esc_html((string) ($day['weekday_full'] ?? '')) . '<br><span>';
			$html .= esc_html(self::format_ru_date((string) ($day['date'] ?? '')) . '.' . substr((string) ($day['date'] ?? ''), 0, 4));
			$html .= '</span></th>';
		}
		$html .= '</tr></thead><tbody>';

		foreach ($pairs as $pair) {
			$p = $pmap[(string) $pair] ?? array('start' => '—', 'end' => '—');
			$html .= '<tr><th scope="row" class="academy-time-col">' . esc_html((string) $pair) . '<br>' . esc_html(($p['start'] ?? '—') . '–' . ($p['end'] ?? '—')) . '</th>';
			foreach ($days as $day) {
				$filtered = self::filter_lessons_for_entity(
					isset($day['lessons']) && is_array($day['lessons']) ? $day['lessons'] : array(),
					$view,
					$entity
				);
				$lesson = null;
				foreach ($filtered as $item) {
					if ((int) ($item['pair'] ?? 0) === (int) $pair) {
						$lesson = $item;
						break;
					}
				}
				$td_class = array();
				if (!empty($week['today']) && ($day['date'] ?? '') === $week['today']) {
					$td_class[] = 'is-today';
				}
				if ($lesson && in_array(($lesson['status'] ?? ''), array('replace_teacher', 'replace_room'), true)) {
					$td_class[] = 'is-replace';
				}
				if ($lesson && ($lesson['status'] ?? '') === 'cancel') {
					$td_class[] = 'is-cancel';
				}
				$html .= '<td class="' . esc_attr(implode(' ', $td_class)) . '">';
				$html .= self::render_cell_html($lesson, $view);
				$html .= '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table></div>';
		return $html;
	}

	/**
	 * Compact «today» list HTML for home finder (SSR fallback).
	 *
	 * @param array<string,mixed>            $payload Schedule payload.
	 * @param string                         $view View.
	 * @param string                         $entity Entity id.
	 * @return string
	 */
	public static function render_today_html(array $payload, $view, $entity) {
		$weeks = isset($payload['weeks']) && is_array($payload['weeks']) ? $payload['weeks'] : array();
		if (!$weeks) {
			return '<div class="academy-alert academy-alert--empty" role="status">Опубликованное расписание пока отсутствует.</div>';
		}
		$today = (string) ($weeks[0]['today'] ?? wp_date('Y-m-d'));
		$week = null;
		foreach ($weeks as $w) {
			if (($w['start'] ?? '') <= $today && ($w['end'] ?? '') >= $today) {
				$week = $w;
			}
		}
		if (!$week) {
			$week = $weeks[0];
		}
		$day = null;
		foreach (($week['days'] ?? array()) as $d) {
			if (($d['date'] ?? '') === $today) {
				$day = $d;
				break;
			}
		}
		if (!$day) {
			return '<div class="academy-alert academy-alert--empty" role="status">Сегодня неучебный день или нет опубликованного дня.</div>';
		}
		$lessons = self::filter_lessons_for_entity(
			isset($day['lessons']) && is_array($day['lessons']) ? $day['lessons'] : array(),
			$view,
			$entity
		);
		usort(
			$lessons,
			static function ($a, $b) {
				return ((int) ($a['pair'] ?? 0)) <=> ((int) ($b['pair'] ?? 0));
			}
		);
		if (!$lessons) {
			return '<div class="academy-alert academy-alert--empty" role="status">На сегодня занятий нет.</div>';
		}
		$periods = isset($payload['periods']) && is_array($payload['periods']) ? $payload['periods'] : array();
		$pmap = array();
		foreach ($periods as $p) {
			$pmap[(string) ($p['pair'] ?? '')] = $p;
		}
		$html = '<ul class="academy-today-list">';
		foreach ($lessons as $lesson) {
			$pair = (string) ($lesson['pair'] ?? '');
			$p = $pmap[$pair] ?? array('start' => '—', 'end' => '—');
			$lines = self::lesson_lines($lesson, $view);
			$html .= '<li class="academy-today-item">';
			$html .= '<div class="academy-today-item__time">' . esc_html($pair) . ' пара · ' . esc_html(($p['start'] ?? '—') . '–' . ($p['end'] ?? '—')) . '</div>';
			$html .= '<div class="academy-today-item__title">' . esc_html((string) ($lesson['title'] ?? '—')) . '</div>';
			$html .= '<div class="academy-today-item__meta">' . esc_html($lines['line1'] . ' · ' . $lines['line2']) . '</div>';
			$html .= '</li>';
		}
		$html .= '</ul>';
		return $html;
	}

	/**
	 * Shortcode output — server-rendered HTML with progressive JS enhancement.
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

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public GET navigation.
		// Prefer ads_day; never rely on reserved WP `day` (date archive collision → 404).
		$day_raw = null;
		if (isset($_GET['ads_day'])) {
			$day_raw = wp_unslash($_GET['ads_day']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$payload = self::schedule_payload(
			array(
				'view' => isset($_GET['view']) ? wp_unslash($_GET['view']) : 'groups', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'entity' => isset($_GET['entity']) ? wp_unslash($_GET['entity']) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'week' => isset($_GET['week']) ? wp_unslash($_GET['week']) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'day' => $day_raw,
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
			echo '<div class="academy-alert academy-alert--empty" role="status">На данный момент опубликованных замен нет</div>';
		} else {
			echo '<div class="academy-repl-list">';
			foreach ($items as $item) {
				echo '<article class="academy-repl-item"><div><div class="academy-repl-item__top"><p class="academy-meta">';
				echo '<time>' . esc_html($item['date']) . '</time> ';
				echo '<span>' . esc_html($item['group']) . '</span> ';
				echo '<span>' . esc_html($item['pair']) . ' пара</span></p>';
				echo '<span class="academy-chip academy-chip--replace">' . esc_html($item['change']) . '</span></div>';
				echo '<h3 class="academy-repl-item__title">' . esc_html($item['detail']) . '</h3></div>';
				echo '<a href="' . esc_url($item['url']) . '">Подробнее</a></article>';
			}
			echo '</div>';
		}
		return ob_get_clean();
	}
}
