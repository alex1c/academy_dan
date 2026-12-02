<?php
/**
 * Explicit demo seed — never auto-runs on production; WP-CLI / admin tool only.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Repeatable fictional dataset for density testing.
 */
class ADS_Seed {
	/**
	 * Register WP-CLI if available.
	 */
	public static function init() {
		if (defined('WP_CLI') && WP_CLI) {
			WP_CLI::add_command('ads seed-demo', array(__CLASS__, 'cli_seed'));
		}
		add_action('admin_post_ads_seed_demo', array(__CLASS__, 'admin_seed'));
	}

	/**
	 * Admin POST handler (capability-gated).
	 *
	 * Safe by default: does not rebuild an already-dense demo week unless the
	 * operator explicitly checks «перезаписать» (ads_seed_force=1).
	 */
	public static function admin_seed() {
		if (!ADS_Caps::can('ads_manage_settings') && !current_user_can('manage_options')) {
			wp_die('Недостаточно прав.');
		}
		check_admin_referer('ads_seed_demo');
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$force = !empty($_POST['ads_seed_force']);
		try {
			$result = self::run($force);
			wp_safe_redirect(
				add_query_arg(
					array(
						'page' => 'ads-schedule',
						'ads_seed' => '1',
						'lessons' => $result['lessons'],
						'forced' => $force ? '1' : '0',
					),
					admin_url('admin.php')
				)
			);
			exit;
		} catch (Throwable $e) {
			wp_die(esc_html($e->getMessage()));
		}
	}

	/**
	 * WP-CLI: wp ads seed-demo
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public static function cli_seed($args, $assoc) {
		$force = !empty($assoc['force']);
		$result = self::run($force);
		WP_CLI::success(
			sprintf(
				'Demo seed OK: groups=%d teachers=%d rooms=%d lessons=%d replacements=%d',
				$result['groups'],
				$result['teachers'],
				$result['rooms'],
				$result['lessons'],
				$result['replacements']
			)
		);
	}

	/**
	 * Idempotent seed: skips creating duplicate codes; does not wipe user data.
	 *
	 * @param bool $force When true, rebuild demo week lessons even if already dense
	 *                    (needed so each weekday has visibly different subjects).
	 * @return array<string,int>
	 */
	public static function run($force = false) {
		global $wpdb;

		ADS_DB::migrate();
		ADS_Caps::install();

		$now = ADS_DB::now();
		$calendar_id = ADS_Calendar::default_calendar_id();
		ADS_Calendar::ensure_demo_month_rules($calendar_id);

		// Building.
		$buildings = ADS_Directories::list_items('buildings');
		if (!$buildings) {
			$building_id = ADS_Directories::create(
				'buildings',
				array(
					'code' => 'MAIN',
					'name' => 'Главный корпус (демо)',
					'sort' => 1,
					'is_active' => 1,
				)
			);
		} else {
			$building_id = (int) $buildings[0]->id;
		}

		// Period set.
		$set_id = ADS_Calendar::default_period_set_id();
		if (!$set_id) {
			$wpdb->insert(
				ADS_DB::table('period_sets'),
				array(
					'name' => 'Демо-сетка',
					'is_default' => 1,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			$set_id = (int) $wpdb->insert_id;
			$bells = array(
				array(1, '09:00:00', '10:30:00'),
				array(2, '10:45:00', '12:15:00'),
				array(3, '13:00:00', '14:30:00'),
				array(4, '14:45:00', '16:15:00'),
				array(5, '16:30:00', '18:00:00'),
			);
			foreach ($bells as $b) {
				$wpdb->insert(
					ADS_DB::table('periods'),
					array(
						'period_set_id' => $set_id,
						'pair_no' => $b[0],
						'start_time' => $b[1],
						'end_time' => $b[2],
					)
				);
			}
		}

		// Groups 27.
		$group_ids = array();
		for ($i = 1; $i <= 27; $i++) {
			$code = sprintf('DEMO-G%02d', $i);
			$existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . ADS_DB::table('groups') . ' WHERE code = %s', $code));
			if ($existing) {
				$group_ids[] = (int) $existing;
				continue;
			}
			$group_ids[] = ADS_Directories::create(
				'groups',
				array(
					'code' => $code,
					'name' => sprintf('СВ-%d (демо)', 100 + $i),
					'is_active' => 1,
				)
			);
		}

		// Teachers 50.
		$teacher_ids = array();
		for ($i = 1; $i <= 50; $i++) {
			$code = sprintf('DEMO-T%02d', $i);
			$existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . ADS_DB::table('teachers') . ' WHERE code = %s', $code));
			if ($existing) {
				$teacher_ids[] = (int) $existing;
				continue;
			}
			$teacher_ids[] = ADS_Directories::create(
				'teachers',
				array(
					'code' => $code,
					'full_name' => sprintf('Преподаватель Демо %02d', $i),
					'is_active' => 1,
				)
			);
		}

		// Rooms 70.
		$room_ids = array();
		for ($i = 1; $i <= 70; $i++) {
			$code = sprintf('D%02d', $i);
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM ' . ADS_DB::table('rooms') . ' WHERE building_id = %d AND code = %s',
					$building_id,
					$code
				)
			);
			if ($existing) {
				$room_ids[] = (int) $existing;
				continue;
			}
			$room_ids[] = ADS_Directories::create(
				'rooms',
				array(
					'building_id' => $building_id,
					'code' => $code,
					'name' => sprintf('Кабинет %d (демо)', $i),
					'is_active' => 1,
				)
			);
		}

		// Subjects ~20.
		$subject_names = array(
			'Математика', 'Физика', 'Английский язык', 'Судовождение', 'Навигация',
			'Информатика', 'Метеорология', 'Электротехника', 'Безопасность жизнедеятельности',
			'Теория корабля', 'Радиосвязь', 'Химия', 'История', 'Физическая культура',
			'Право', 'Экономика', 'Механика', 'География', 'Материаловедение', 'Иностранный язык (второй)',
		);
		$subject_ids = array();
		foreach ($subject_names as $idx => $name) {
			$code = sprintf('DEMO-S%02d', $idx + 1);
			$existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . ADS_DB::table('subjects') . ' WHERE code = %s', $code));
			if ($existing) {
				$subject_ids[] = (int) $existing;
				continue;
			}
			$sid = ADS_Directories::create(
				'subjects',
				array(
					'code' => $code,
					'name' => $name . ' (демо)',
					'is_active' => 1,
				)
			);
			$subject_ids[] = $sid;
			// Required room for first subject.
			if ($idx === 0) {
				ADS_Directories::set_subject_rooms($sid, array(array('room_id' => $room_ids[0], 'constraint_type' => 'required')));
			}
		}

		// Week: Monday of current week (or fixed demo week).
		$week_start = ADS_Calendar::monday_of(wp_date('Y-m-d'));
		$week = ADS_Schedule::ensure_week($calendar_id, $week_start, $set_id);
		$draft = ADS_Schedule::ensure_draft((int) $week->id, null, 'create');
		if (is_wp_error($draft)) {
			throw new RuntimeException($draft->get_error_message());
		}

		// If draft already has many lessons, skip refill unless --force (Phase 2.3:
		// demo days must differ so mobile day tabs show real lesson changes).
		$existing_lessons = ADS_Schedule::get_lessons((int) $draft->id);
		$lesson_count = count($existing_lessons);
		if ($force || $lesson_count < 50) {
			// Clear partial / stale seed drafts before refill (demo week only).
			$wpdb->delete(ADS_DB::table('lessons'), array('version_id' => (int) $draft->id), array('%d'));
			$lesson_count = 0;
			$periods = ADS_Calendar::periods_for_set((int) $week->period_set_id);
			$days_count = ADS_Calendar::days_count_for_week($calendar_id, $week->week_start);
			$ltable = ADS_DB::table('lessons');
			$subject_n = max(1, count($subject_ids));
			$teacher_n = max(1, count($teacher_ids));
			$room_n = max(1, count($room_ids));
			// Bulk insert (seed only) — conflict-free by construction; one publish validates.
			foreach ($group_ids as $gi => $gid) {
				for ($d = 0; $d < $days_count; $d++) {
					$pairs = min(3, count($periods));
					for ($pi = 0; $pi < $pairs; $pi++) {
						$period = $periods[$pi];
						// Rotate teacher/room/subject by weekday so each day looks different
						// for the same group (required for public day-tab acceptance tests).
						$teacher_id = $teacher_ids[($gi + $d) % $teacher_n];
						$room_id = $room_ids[($gi + $d + $pi) % $room_n];
						$subject_id = $subject_ids[($gi + $pi + $d) % $subject_n];
						if ($subject_id === $subject_ids[0] && $room_id !== $room_ids[0] && $subject_n > 1) {
							$subject_id = $subject_ids[1];
						}
						$ok = $wpdb->insert(
							$ltable,
							array(
								'version_id' => (int) $draft->id,
								'day_index' => $d,
								'period_id' => (int) $period->id,
								'group_id' => $gid,
								'subject_id' => $subject_id,
								'teacher_id' => $teacher_id,
								'room_id' => $room_id,
								'status' => 'planned',
								'note' => '',
							),
							array('%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s')
						);
						if (false === $ok) {
							throw new RuntimeException('Seed lesson insert failed: ' . $wpdb->last_error);
						}
						$lesson_count++;
					}
				}
			}
			$wpdb->update(
				ADS_DB::table('schedule_versions'),
				array(
					'revision' => (int) $draft->revision + 1,
					'updated_at' => ADS_DB::now(),
					'operation_type' => 'edit',
				),
				array('id' => (int) $draft->id)
			);
			$draft = ADS_Schedule::get_version((int) $draft->id);
			$pub = ADS_Schedule::publish((int) $week->id, (int) $draft->revision);
			if (is_wp_error($pub)) {
				$extra = '';
				$data = $pub->get_error_data();
				if (!empty($data['conflicts']['blocking'][0]['message'])) {
					$extra = ' — ' . $data['conflicts']['blocking'][0]['message'];
				}
				throw new RuntimeException('Seed publish failed: ' . $pub->get_error_message() . $extra);
			}
		} elseif (!$week->published_version_id) {
			$draft = ADS_Schedule::get_version((int) $week->draft_version_id);
			$pub = ADS_Schedule::publish((int) $week->id, (int) $draft->revision);
			if (is_wp_error($pub)) {
				throw new RuntimeException('Seed publish failed: ' . $pub->get_error_message());
			}
		}

		// A couple of replacements (only if none yet for this week lineage).
		$replacements = 0;
		$week = ADS_Schedule::get_week((int) $week->id);
		$existing_repl = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . ADS_DB::table('change_log') . ' c
				INNER JOIN ' . ADS_DB::table('schedule_versions') . ' v ON v.id = c.version_id
				WHERE v.week_id = %d AND c.operation_type = %s',
				(int) $week->id,
				'replacement'
			)
		);
		if ($week->published_version_id && $existing_repl === 0) {
			$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
			if (count($lessons) >= 2) {
				$pick_free = function ($lessons, $anchor, $ids, $field) {
					$busy = array();
					foreach ($lessons as $l) {
						if ((int) $l->day_index !== (int) $anchor->day_index || (int) $l->period_id !== (int) $anchor->period_id) {
							continue;
						}
						if ($l->status === 'cancelled') {
							continue;
						}
						$busy[ (int) $l->$field ] = 1;
					}
					foreach ($ids as $id) {
						if (empty($busy[ (int) $id ])) {
							return (int) $id;
						}
					}
					return null;
				};
				$l0 = $lessons[0];
				$free_teacher = $pick_free($lessons, $l0, $teacher_ids, 'teacher_id');
				if ($free_teacher) {
					$r1 = ADS_Schedule::apply_replacement(
						(int) $week->id,
						array(
							'lesson_id' => (int) $l0->id,
							'change_type' => 'teacher',
							'teacher_id' => $free_teacher,
							'reason' => 'Демо-замена преподавателя',
						)
					);
					if (!is_wp_error($r1)) {
						$replacements++;
					}
				}
				$week = ADS_Schedule::get_week((int) $week->id);
				$lessons2 = ADS_Schedule::get_lessons((int) $week->published_version_id);
				$l1 = $lessons2[1] ?? null;
				if ($l1) {
					$free_room = $pick_free($lessons2, $l1, $room_ids, 'room_id');
					if ($free_room) {
						$r2 = ADS_Schedule::apply_replacement(
							(int) $week->id,
							array(
								'lesson_id' => (int) $l1->id,
								'change_type' => 'room',
								'room_id' => $free_room,
								'reason' => 'Демо-замена кабинета',
							)
						);
						if (!is_wp_error($r2)) {
							$replacements++;
						}
					}
				}
			}
		}

		ADS_DB::audit('seed_demo', 'system', null, array('week_start' => $week_start));

		return array(
			'groups' => count($group_ids),
			'teachers' => count($teacher_ids),
			'rooms' => count($room_ids),
			'lessons' => $lesson_count,
			'replacements' => $replacements,
		);
	}
}
