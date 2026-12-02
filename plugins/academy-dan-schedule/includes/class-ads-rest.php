<?php
/**
 * REST API: public read + authenticated admin mutations.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * REST routes under academy-dan/v1.
 */
class ADS_REST {
	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action('rest_api_init', array(__CLASS__, 'register_routes'));
	}

	/**
	 * Routes.
	 */
	public static function register_routes() {
		$ns = 'academy-dan/v1';

		register_rest_route(
			$ns,
			'/public/schedule',
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'public_schedule'),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			$ns,
			'/public/replacements',
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'public_replacements'),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			$ns,
			'/public/directories',
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'public_directories'),
				'permission_callback' => '__return_true',
			)
		);

		$admin_get = function () {
			return ADS_Caps::can('ads_view_schedule_admin');
		};
		$admin_edit = function () {
			return ADS_Caps::can('ads_edit_schedule');
		};
		$admin_dirs = function () {
			return ADS_Caps::can('ads_manage_directories');
		};
		$admin_pub = function () {
			return ADS_Caps::can('ads_publish_schedule');
		};
		$admin_repl = function () {
			return ADS_Caps::can('ads_manage_replacements');
		};
		$admin_restore = function () {
			return ADS_Caps::can('ads_restore_versions');
		};

		register_rest_route($ns, '/admin/bootstrap', array(
			'methods' => 'GET',
			'callback' => array(__CLASS__, 'admin_bootstrap'),
			'permission_callback' => $admin_get,
		));
		register_rest_route($ns, '/admin/directories/(?P<type>[a-z_]+)', array(
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'dir_list'),
				'permission_callback' => $admin_dirs,
			),
			array(
				'methods' => 'POST',
				'callback' => array(__CLASS__, 'dir_create'),
				'permission_callback' => $admin_dirs,
			),
		));
		register_rest_route($ns, '/admin/directories/(?P<type>[a-z_]+)/(?P<id>\d+)', array(
			array(
				'methods' => 'PUT',
				'callback' => array(__CLASS__, 'dir_update'),
				'permission_callback' => $admin_dirs,
			),
			array(
				'methods' => 'DELETE',
				'callback' => array(__CLASS__, 'dir_delete'),
				'permission_callback' => $admin_dirs,
			),
		));

		register_rest_route($ns, '/admin/weeks', array(
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'weeks_list'),
				'permission_callback' => $admin_get,
			),
			array(
				'methods' => 'POST',
				'callback' => array(__CLASS__, 'weeks_create'),
				'permission_callback' => $admin_edit,
			),
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/draft', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_ensure_draft'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/matrix', array(
			'methods' => 'GET',
			'callback' => array(__CLASS__, 'week_matrix'),
			'permission_callback' => $admin_get,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/lessons', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_upsert_lesson'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/lessons/(?P<lesson_id>\d+)', array(
			'methods' => 'DELETE',
			'callback' => array(__CLASS__, 'week_delete_lesson'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/validate', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_validate'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/publish', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_publish'),
			'permission_callback' => $admin_pub,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/copy', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_copy'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/replace', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_replace'),
			'permission_callback' => $admin_repl,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/reset-draft', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_reset_draft'),
			'permission_callback' => $admin_edit,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/history', array(
			'methods' => 'GET',
			'callback' => array(__CLASS__, 'week_history'),
			'permission_callback' => $admin_get,
		));
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/restore', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_restore'),
			'permission_callback' => $admin_restore,
		));
		register_rest_route($ns, '/admin/periods', array(
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'periods_get'),
				'permission_callback' => $admin_get,
			),
			array(
				'methods' => 'POST',
				'callback' => array(__CLASS__, 'periods_save'),
				'permission_callback' => $admin_dirs,
			),
		));
		register_rest_route($ns, '/admin/calendar', array(
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'calendar_get'),
				'permission_callback' => $admin_get,
			),
			array(
				'methods' => 'POST',
				'callback' => array(__CLASS__, 'calendar_save'),
				'permission_callback' => $admin_dirs,
			),
		));
	}

	/**
	 * Route parameter from the URL only.
	 *
	 * WordPress reads JSON body before URL params, so a body field named "id"
	 * (lesson id) would otherwise replace the week id from the route.
	 *
	 * @param WP_REST_Request $req Request.
	 * @param string          $key Route key.
	 */
	public static function route_int($req, $key) {
		$url = $req->get_url_params();
		return isset($url[$key]) ? (int) $url[$key] : 0;
	}

	/**
	 * @param mixed $result Result or WP_Error.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function respond($result) {
		if (is_wp_error($result)) {
			$status = (int) ($result->get_error_data()['status'] ?? 400);
			return new WP_Error($result->get_error_code(), $result->get_error_message(), array_merge((array) $result->get_error_data(), array('status' => $status)));
		}
		return rest_ensure_response($result);
	}

	/**
	 * Public schedule DTO.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function public_schedule($req) {
		return self::respond(ADS_Public::schedule_payload($req->get_params()));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function public_replacements($req) {
		return self::respond(ADS_Public::replacements_payload());
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function public_directories($req) {
		return self::respond(ADS_Public::directories_payload());
	}

	/**
	 * Admin bootstrap for editor.
	 */
	public static function admin_bootstrap() {
		$calendar_id = ADS_Calendar::default_calendar_id();
		return self::respond(
			array(
				'calendar_id' => $calendar_id,
				'period_set_id' => ADS_Calendar::default_period_set_id(),
				'groups' => ADS_Directories::list_items('groups', array('active_only' => true)),
				'teachers' => ADS_Directories::list_items('teachers', array('active_only' => true)),
				'subjects' => ADS_Directories::list_items('subjects', array('active_only' => true)),
				'rooms' => ADS_Directories::list_items('rooms', array('active_only' => true)),
				'buildings' => ADS_Directories::list_items('buildings', array('active_only' => true)),
				'weeks' => ADS_Schedule::list_weeks($calendar_id),
				'periods' => ADS_Calendar::default_period_set_id()
					? ADS_Calendar::periods_for_set(ADS_Calendar::default_period_set_id())
					: array(),
				'caps' => array(
					'edit' => ADS_Caps::can('ads_edit_schedule'),
					'publish' => ADS_Caps::can('ads_publish_schedule'),
					'replace' => ADS_Caps::can('ads_manage_replacements'),
					'restore' => ADS_Caps::can('ads_restore_versions'),
					'directories' => ADS_Caps::can('ads_manage_directories'),
				),
			)
		);
	}

	/**
	 * Map type to table suffix.
	 *
	 * @param string $type Type.
	 */
	private static function type_table($type) {
		$map = array(
			'groups' => 'groups',
			'teachers' => 'teachers',
			'subjects' => 'subjects',
			'rooms' => 'rooms',
			'buildings' => 'buildings',
		);
		return $map[$type] ?? null;
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function dir_list($req) {
		$table = self::type_table($req['type']);
		if (!$table) {
			return self::respond(ADS_Schedule::err('Неизвестный справочник.', 404));
		}
		$search = sanitize_text_field($req->get_param('search') ?? '');
		return self::respond(
			ADS_Directories::list_items(
				$table,
				array(
					'search' => $search,
					'active_only' => $req->get_param('active_only') === '1',
				)
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function dir_create($req) {
		$table = self::type_table($req['type']);
		if (!$table) {
			return self::respond(ADS_Schedule::err('Неизвестный справочник.', 404));
		}
		$p = $req->get_json_params();
		try {
			if ($table === 'teachers') {
				$name = sanitize_text_field($p['full_name'] ?? '');
				if ($name === '') {
					return self::respond(ADS_Schedule::err('Укажите имя преподавателя.'));
				}
				$code = sanitize_text_field($p['code'] ?? '');
				if ($code === '') {
					$code = ADS_Directories::suggest_code('teachers', $name);
				}
				$id = ADS_Directories::create('teachers', array('code' => $code, 'full_name' => $name, 'is_active' => 1));
			} elseif ($table === 'rooms') {
				$code = sanitize_text_field($p['code'] ?? $p['name'] ?? '');
				if ($code === '') {
					return self::respond(ADS_Schedule::err('Укажите номер или название кабинета.'));
				}
				$buildings = ADS_Directories::list_items('buildings', array('active_only' => true));
				$building_id = (int) ($p['building_id'] ?? ($buildings[0]->id ?? 0));
				if (!$building_id) {
					return self::respond(ADS_Schedule::err('Сначала создайте корпус.'));
				}
				$id = ADS_Directories::create(
					'rooms',
					array(
						'building_id' => $building_id,
						'code' => $code,
						'name' => sanitize_text_field($p['name'] ?? $code),
						'is_active' => 1,
					)
				);
			} elseif ($table === 'buildings') {
				$name = sanitize_text_field($p['name'] ?? '');
				if ($name === '') {
					return self::respond(ADS_Schedule::err('Укажите название корпуса.'));
				}
				$code = sanitize_text_field($p['code'] ?? '');
				if ($code === '') {
					$code = ADS_Directories::suggest_code('buildings', $name);
				}
				$id = ADS_Directories::create(
					'buildings',
					array(
						'code' => $code,
						'name' => $name,
						'sort' => (int) ($p['sort'] ?? 0),
						'is_active' => 1,
					)
				);
			} else {
				$name = sanitize_text_field($p['name'] ?? '');
				if ($name === '') {
					return self::respond(ADS_Schedule::err('Укажите название.'));
				}
				$code = sanitize_text_field($p['code'] ?? '');
				if ($code === '') {
					$code = ADS_Directories::suggest_code($table, $name);
				}
				$id = ADS_Directories::create($table, array('code' => $code, 'name' => $name, 'is_active' => 1));
				if ($table === 'subjects' && !empty($p['room_constraints']) && is_array($p['room_constraints'])) {
					ADS_Directories::set_subject_rooms($id, $p['room_constraints']);
				}
			}
			return self::respond(array('id' => $id, 'item' => ADS_Directories::get($table, $id)));
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function dir_update($req) {
		$table = self::type_table($req['type']);
		if (!$table) {
			return self::respond(ADS_Schedule::err('Неизвестный справочник.', 404));
		}
		$p = $req->get_json_params();
		$id = self::route_int($req, 'id');
		try {
			$data = array();
			if ($table === 'teachers' && isset($p['full_name'])) {
				$data['full_name'] = sanitize_text_field($p['full_name']);
			}
			if (isset($p['name'])) {
				$data['name'] = sanitize_text_field($p['name']);
			}
			if (isset($p['code'])) {
				$data['code'] = sanitize_text_field($p['code']);
			}
			if (isset($p['is_active'])) {
				$data['is_active'] = (int) (bool) $p['is_active'];
			}
			if ($table === 'rooms' && isset($p['building_id'])) {
				$data['building_id'] = (int) $p['building_id'];
			}
			if ($data) {
				ADS_Directories::update($table, $id, $data);
			}
			if ($table === 'subjects' && isset($p['room_constraints']) && is_array($p['room_constraints'])) {
				ADS_Directories::set_subject_rooms($id, $p['room_constraints']);
			}
			return self::respond(array('item' => ADS_Directories::get($table, $id)));
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function dir_delete($req) {
		$table = self::type_table($req['type']);
		if (!$table) {
			return self::respond(ADS_Schedule::err('Неизвестный справочник.', 404));
		}
		try {
			ADS_Directories::deactivate($table, self::route_int($req, 'id'), false);
			return self::respond(array('ok' => true));
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function weeks_list($req) {
		$calendar_id = (int) ($req->get_param('calendar_id') ?: ADS_Calendar::default_calendar_id());
		return self::respond(ADS_Schedule::list_weeks($calendar_id));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function weeks_create($req) {
		$p = $req->get_json_params();
		$calendar_id = (int) ($p['calendar_id'] ?? ADS_Calendar::default_calendar_id());
		$week_start = sanitize_text_field($p['week_start'] ?? '');
		$period_set_id = (int) ($p['period_set_id'] ?? ADS_Calendar::default_period_set_id());
		try {
			$week = ADS_Schedule::ensure_week($calendar_id, $week_start, $period_set_id);
			$draft = ADS_Schedule::ensure_draft((int) $week->id, null, 'create');
			if (is_wp_error($draft)) {
				return self::respond($draft);
			}
			return self::respond(
				array(
					'week' => ADS_Schedule::get_week((int) $week->id),
					'draft' => $draft,
				)
			);
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_ensure_draft($req) {
		$result = ADS_Schedule::ensure_draft(self::route_int($req, 'id'), null, 'create');
		return self::respond(is_wp_error($result) ? $result : array('draft' => $result));
	}

	/**
	 * Matrix payload for editor.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_matrix($req) {
		$week = ADS_Schedule::get_week(self::route_int($req, 'id'));
		if (!$week) {
			return self::respond(ADS_Schedule::err('Неделя не найдена.', 404));
		}
		$day_index = (int) ($req->get_param('day_index') ?? 0);
		$draft = $week->draft_version_id ? ADS_Schedule::get_version((int) $week->draft_version_id) : null;
		$version_id = $draft ? (int) $draft->id : ($week->published_version_id ? (int) $week->published_version_id : 0);
		$lessons = $version_id ? ADS_Schedule::get_lessons($version_id) : array();
		$day_lessons = array_values(
			array_filter(
				$lessons,
				function ($l) use ($day_index) {
					return (int) $l->day_index === $day_index;
				}
			)
		);
		$days_count = ADS_Calendar::days_count_for_week((int) $week->calendar_id, $week->week_start);
		$published_day = array();
		if ($week->published_version_id) {
			foreach (ADS_Schedule::get_lessons((int) $week->published_version_id) as $published_lesson) {
				if ((int) $published_lesson->day_index === $day_index) {
					$published_day[] = $published_lesson;
				}
			}
		}
		$tz = wp_timezone();
		$start = date_create($week->week_start, $tz);
		$end = date_create($week->week_start, $tz);
		$end->modify('+' . max(0, $days_count - 1) . ' days');
		return self::respond(
			array(
				'week' => $week,
				'draft' => $draft,
				'mode' => $draft ? 'draft' : ($week->published_version_id ? 'published' : 'empty'),
				'range_label' => wp_date('d.m.Y', $start->getTimestamp()) . ' – ' . wp_date('d.m.Y', $end->getTimestamp()),
				'published_version_id' => $week->published_version_id ? (int) $week->published_version_id : null,
				'day_index' => $day_index,
				'days_count' => $days_count,
				'teaching_days' => ADS_Calendar::teaching_days((int) $week->calendar_id, $week->week_start),
				'periods' => ADS_Calendar::periods_for_set((int) $week->period_set_id),
				'groups' => ADS_Directories::list_items('groups', array('active_only' => true)),
				'lessons' => $day_lessons,
				'published_lessons' => $published_day,
				'all_lessons' => $lessons,
				'revision' => $draft ? (int) $draft->revision : null,
				'stale_draft' => $draft && ((int) $draft->source_published_version_id !== (int) $week->published_version_id)
					&& !($draft->source_published_version_id === null && $week->published_version_id === null),
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_upsert_lesson($req) {
		$p = $req->get_json_params();
		$rev = (int) ($p['revision'] ?? 0);
		return self::respond(ADS_Schedule::upsert_lesson(self::route_int($req, 'id'), $rev, $p));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_delete_lesson($req) {
		$p = $req->get_json_params();
		$rev = (int) ($p['revision'] ?? $req->get_param('revision') ?? 0);
		return self::respond(ADS_Schedule::delete_lesson(self::route_int($req, 'id'), $rev, (int) $req['lesson_id']));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_validate($req) {
		$week = ADS_Schedule::get_week(self::route_int($req, 'id'));
		if (!$week || !$week->draft_version_id) {
			return self::respond(ADS_Schedule::err('Нет черновика для проверки.'));
		}
		return self::respond(ADS_Conflicts::check_version((int) $week->draft_version_id, (int) $week->id));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_publish($req) {
		$p = $req->get_json_params();
		return self::respond(ADS_Schedule::publish(self::route_int($req, 'id'), (int) ($p['revision'] ?? 0)));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_copy($req) {
		$p = $req->get_json_params();
		$target = (int) ($p['target_week_id'] ?? 0);
		if (!$target && !empty($p['target_week_start'])) {
			$cal = (int) ($p['calendar_id'] ?? ADS_Calendar::default_calendar_id());
			$period = (int) ($p['period_set_id'] ?? ADS_Calendar::default_period_set_id());
			try {
				$week = ADS_Schedule::ensure_week($cal, sanitize_text_field($p['target_week_start']), $period);
				$target = (int) $week->id;
			} catch (Throwable $e) {
				return self::respond(ADS_Schedule::err($e->getMessage(), 500));
			}
		}
		return self::respond(
			ADS_Schedule::copy_week(
				self::route_int($req, 'id'),
				$target,
				!empty($p['overwrite_draft']),
				isset($p['drop_day_indexes']) && is_array($p['drop_day_indexes']) ? $p['drop_day_indexes'] : array()
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_replace($req) {
		return self::respond(ADS_Schedule::apply_replacement(self::route_int($req, 'id'), $req->get_json_params()));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_reset_draft($req) {
		return self::respond(ADS_Schedule::reset_draft_from_published(self::route_int($req, 'id')));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_history($req) {
		$week_id = self::route_int($req, 'id');
		$versions = ADS_Schedule::list_versions($week_id);
		$with_snap = array();
		foreach ($versions as $v) {
			$item = (array) $v;
			if (in_array($v->status, array('published', 'archived'), true)) {
				$item['has_snapshot'] = !empty(ADS_Schedule::get_version((int) $v->id)->snapshot_json);
			}
			$with_snap[] = $item;
		}
		$version_id = (int) $req->get_param('version_id');
		$snapshot = $version_id ? ADS_Schedule::get_snapshot($version_id) : null;
		return self::respond(array('versions' => $with_snap, 'snapshot' => $snapshot));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function week_restore($req) {
		$p = $req->get_json_params();
		return self::respond(
			ADS_Schedule::restore_to_draft(
				self::route_int($req, 'id'),
				(int) ($p['version_id'] ?? 0),
				!empty($p['overwrite_draft'])
			)
		);
	}

	/**
	 * Periods GET.
	 */
	public static function periods_get() {
		$set_id = ADS_Calendar::default_period_set_id();
		return self::respond(
			array(
				'period_set_id' => $set_id,
				'periods' => $set_id ? ADS_Calendar::periods_for_set($set_id) : array(),
			)
		);
	}

	/**
	 * Save period set.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function periods_save($req) {
		global $wpdb;
		$p = $req->get_json_params();
		$now = ADS_DB::now();
		try {
			$set_id = (int) ($p['period_set_id'] ?? 0);
			$name = sanitize_text_field($p['name'] ?? 'Основная сетка');
			if (!$set_id) {
				$wpdb->update(ADS_DB::table('period_sets'), array('is_default' => 0), array('is_default' => 1));
				$ok = $wpdb->insert(
					ADS_DB::table('period_sets'),
					array(
						'name' => $name,
						'is_default' => 1,
						'created_at' => $now,
						'updated_at' => $now,
					)
				);
				if (false === $ok) {
					throw new RuntimeException($wpdb->last_error);
				}
				$set_id = (int) $wpdb->insert_id;
			}
			$periods = isset($p['periods']) && is_array($p['periods']) ? $p['periods'] : array();
			// Replace all periods for set (MVP).
			$wpdb->delete(ADS_DB::table('periods'), array('period_set_id' => $set_id), array('%d'));
			foreach ($periods as $row) {
				$start = sanitize_text_field($row['start_time']);
				$end = sanitize_text_field($row['end_time']);
				if ($start >= $end) {
					return self::respond(ADS_Schedule::err('Время начала пары должно быть меньше окончания.'));
				}
				$ok = $wpdb->insert(
					ADS_DB::table('periods'),
					array(
						'period_set_id' => $set_id,
						'pair_no' => (int) $row['pair_no'],
						'start_time' => $start,
						'end_time' => $end,
					)
				);
				if (false === $ok) {
					throw new RuntimeException($wpdb->last_error);
				}
			}
			ADS_Calendar::assert_period_set_valid($set_id);
			return self::respond(
				array(
					'period_set_id' => $set_id,
					'periods' => ADS_Calendar::periods_for_set($set_id),
				)
			);
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * Calendar GET.
	 */
	public static function calendar_get() {
		global $wpdb;
		$id = ADS_Calendar::default_calendar_id();
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . ADS_DB::table('calendar_rules') . ' WHERE calendar_id = %d ORDER BY month',
				$id
			)
		);
		$exc = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . ADS_DB::table('calendar_exceptions') . ' WHERE calendar_id = %d ORDER BY day',
				$id
			)
		);
		return self::respond(
			array(
				'calendar_id' => $id,
				'rules' => $rules,
				'exceptions' => $exc,
			)
		);
	}

	/**
	 * Save calendar rules / exceptions.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function calendar_save($req) {
		$p = $req->get_json_params();
		$id = (int) ($p['calendar_id'] ?? ADS_Calendar::default_calendar_id());
		try {
			if (!empty($p['ensure_demo_rules'])) {
				ADS_Calendar::ensure_demo_month_rules($id);
			}
			if (!empty($p['exceptions']) && is_array($p['exceptions'])) {
				global $wpdb;
				foreach ($p['exceptions'] as $ex) {
					$day = sanitize_text_field($ex['day']);
					$kind = sanitize_key($ex['kind']);
					$note = sanitize_text_field($ex['note'] ?? '');
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							'SELECT id FROM ' . ADS_DB::table('calendar_exceptions') . ' WHERE calendar_id = %d AND day = %s',
							$id,
							$day
						)
					);
					if ($exists) {
						$wpdb->update(
							ADS_DB::table('calendar_exceptions'),
							array('kind' => $kind, 'note' => $note),
							array('id' => (int) $exists)
						);
					} else {
						$wpdb->insert(
							ADS_DB::table('calendar_exceptions'),
							array(
								'calendar_id' => $id,
								'day' => $day,
								'kind' => $kind,
								'note' => $note,
							)
						);
					}
				}
			}
			return self::calendar_get();
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}
}
