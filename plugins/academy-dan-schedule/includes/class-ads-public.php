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
		wp_register_style(
			'ads-public-schedule',
			ADS_PLUGIN_URL . 'assets/css/public.css',
			array(),
			ADS_VERSION
		);
		wp_register_script(
			'ads-public-schedule',
			ADS_PLUGIN_URL . 'assets/js/public-schedule.js',
			array(),
			ADS_VERSION,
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
	 * Recent replacement operations for weeks that still have a live publication.
	 *
	 * Includes archived replacement versions: each successful replacement archives
	 * the previous publication, so limiting to status=published would hide prior
	 * operational cards from the homepage after the next replacement.
	 *
	 * Never includes internal reasons from change_log.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function replacements_payload() {
		global $wpdb;
		$clog = ADS_DB::table('change_log');
		$ver = ADS_DB::table('schedule_versions');
		$weeks = ADS_DB::table('weeks');
		$rows = $wpdb->get_results(
			"SELECT c.*, v.published_at, v.week_id, v.status AS version_status
			FROM {$clog} c
			INNER JOIN {$ver} v ON v.id = c.version_id
			INNER JOIN {$weeks} w ON w.id = v.week_id
			WHERE c.operation_type = 'replacement'
				AND w.published_version_id IS NOT NULL
				AND v.status IN ('published', 'archived')
				AND v.operation_type = 'replacement'
			ORDER BY c.created_at DESC
			LIMIT 40"
		);
		$out = array();
		$weekday = array();
		foreach ((array) $rows as $row) {
			$after = $row->after_json ? json_decode($row->after_json, true) : array();
			$before = $row->before_json ? json_decode($row->before_json, true) : array();
			$snap = ADS_Schedule::get_snapshot((int) $row->version_id);
			$group_name = '';
			$pair = '';
			$detail = '';
			$date = $row->created_at ? wp_date('d.m.Y', strtotime($row->created_at . ' UTC')) : '';
			$change = '';
			$note = is_array($after) ? (string) ($after['note'] ?? '') : '';

			// day_index 0 (Monday) is valid — do not use empty().
			// Skip rows that do not identify a real lesson change so a reason-only
			// log cannot surface as a generic «Замена» card.
			if ($snap && is_array($after) && array_key_exists('day_index', $after)) {
				foreach ($snap['lessons'] as $lesson) {
					if ((int) $lesson['day_index'] === (int) $after['day_index']
						&& (int) $lesson['period_id'] === (int) ($after['period_id'] ?? 0)
						&& (int) $lesson['group_id'] === (int) ($after['group_id'] ?? 0)
					) {
						$group_name = $lesson['group_name'];
						$pair = (string) $lesson['pair_no'];
						$date = wp_date('d.m.Y', strtotime($lesson['date']));
						if (($after['status'] ?? '') === 'cancelled' || $note === 'replace:cancel') {
							$detail = $lesson['subject_name'] . ' — отмена занятия';
							$change = 'Отмена занятия';
						} elseif ($note === 'replace:room' || (isset($after['room_id']) && (int) $after['room_id'] !== (int) ($before['room_id'] ?? 0))) {
							$detail = $lesson['subject_name'] . ' — кабинет: ' . $lesson['room_code'];
							$change = 'Замена кабинета';
						} elseif ($note === 'replace:subject' || (isset($after['subject_id']) && (int) $after['subject_id'] !== (int) ($before['subject_id'] ?? 0))) {
							$detail = 'Дисциплина: ' . $lesson['subject_name'];
							$change = 'Замена дисциплины';
						} elseif ($note === 'replace:teacher' || (isset($after['teacher_id']) && (int) $after['teacher_id'] !== (int) ($before['teacher_id'] ?? 0))) {
							$detail = $lesson['subject_name'] . ' — преподаватель: ' . $lesson['teacher_name'];
							$change = 'Замена преподавателя';
						}
						break;
					}
				}
			}
			if ($change === '' || $group_name === '') {
				continue;
			}
			$out[] = array(
				'date' => $date,
				'group' => $group_name ?: '—',
				'pair' => $pair ?: '—',
				'change' => $change,
				'detail' => $detail,
				'url' => home_url('/raspisanie/'),
			);
			if (count($out) >= 20) {
				break;
			}
		}
		return $out;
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
			$change_marks = array();
			global $wpdb;
			$change_rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT before_json, after_json FROM ' . ADS_DB::table('change_log') . ' WHERE version_id = %d AND operation_type = %s',
					(int) $ver->id,
					'replacement'
				)
			);
			foreach ((array) $change_rows as $change_row) {
				$after_change = $change_row->after_json ? json_decode($change_row->after_json, true) : null;
				$before_change = $change_row->before_json ? json_decode($change_row->before_json, true) : array();
				if (!is_array($after_change) || !array_key_exists('day_index', $after_change)) {
					continue;
				}
				$key = (int) $after_change['day_index'] . ':' . (int) ($after_change['period_id'] ?? 0) . ':' . (int) ($after_change['group_id'] ?? 0);
				if (($after_change['status'] ?? '') === 'cancelled' || (($after_change['note'] ?? '') === 'replace:cancel')) {
					$change_marks[$key] = 'cancel';
				} elseif ((int) ($after_change['room_id'] ?? 0) !== (int) ($before_change['room_id'] ?? 0)) {
					$change_marks[$key] = 'room';
				} elseif ((int) ($after_change['subject_id'] ?? 0) !== (int) ($before_change['subject_id'] ?? 0)) {
					$change_marks[$key] = 'subject';
				} else {
					$change_marks[$key] = 'teacher';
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
					$status = 'normal';
					$status_label = '';
					$mark_key = (int) $lesson['day_index'] . ':' . (int) $lesson['period_id'] . ':' . (int) $lesson['group_id'];
					$mark = $change_marks[$mark_key] ?? '';
					$note = (string) ($lesson['note'] ?? '');
					if ($mark === 'room' && !str_starts_with($note, 'replace:')) {
						$note = 'replace:room';
					} elseif ($mark === 'subject' && !str_starts_with($note, 'replace:')) {
						$note = 'replace:subject';
					} elseif ($mark === 'teacher' && !str_starts_with($note, 'replace:')) {
						$note = 'replace:teacher';
					} elseif ($mark === 'cancel') {
						$note = 'replace:cancel';
					}
					if (($lesson['status'] ?? '') === 'cancelled' || $note === 'replace:cancel') {
						$status = 'cancel';
						$status_label = 'Отмена занятия';
					} elseif ($note === 'replace:room') {
						$status = 'replace_room';
						$status_label = 'Замена кабинета';
					} elseif ($note === 'replace:subject') {
						$status = 'replace_teacher';
						$status_label = 'Замена дисциплины';
					} elseif ($note === 'replace:teacher' || str_starts_with($note, 'replace:')) {
						$status = 'replace_teacher';
						$status_label = 'Замена преподавателя';
					}
					$lessons[] = array(
						'pair' => (int) $lesson['pair_no'],
						'title' => $lesson['subject_name'],
						'teacher' => $lesson['teacher_name'],
						'room' => $lesson['room_code'],
						'status' => $status,
						'status_label' => $status_label,
						'entities' => array(
							(string) $lesson['group_id'],
							(string) $lesson['teacher_id'],
							(string) $lesson['room_id'],
						),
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
	 * Mark lessons that differ from previous archived version as replacements.
	 *
	 * @param array<int,array<string,mixed>> $weeks_out Weeks DTO by ref.
	 */
	private static function annotate_replacement_statuses(array &$weeks_out) {
		// Effective published snapshot already contains post-replacement state.
		// Visual chips for cancelled are set; other chips rely on change_log home block.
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
		$items = self::replacements_payload();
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
