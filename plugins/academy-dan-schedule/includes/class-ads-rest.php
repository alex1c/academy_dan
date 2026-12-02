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
		register_rest_route($ns, '/admin/weeks/(?P<id>\d+)/undo-replacement', array(
			'methods' => 'POST',
			'callback' => array(__CLASS__, 'week_undo_replacement'),
			'permission_callback' => $admin_repl,
		));
		register_rest_route($ns, '/admin/replacements', array(
			'methods' => 'GET',
			'callback' => array(__CLASS__, 'replacements_history'),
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
		register_rest_route($ns, '/admin/availability', array(
			array(
				'methods' => 'GET',
				'callback' => array(__CLASS__, 'availability_list'),
				'permission_callback' => $admin_dirs,
			),
			array(
				'methods' => 'POST',
				'callback' => array(__CLASS__, 'availability_save'),
				'permission_callback' => $admin_dirs,
			),
		));
		register_rest_route($ns, '/admin/availability/(?P<id>\d+)', array(
			'methods' => 'DELETE',
			'callback' => array(__CLASS__, 'availability_delete'),
			'permission_callback' => $admin_dirs,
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
		$limit = (int) $req->get_param('limit');
		$args = array();
		if ($limit > 0) {
			$args['limit'] = min(50, $limit);
		} else {
			$args['limit'] = 20;
		}
		return self::respond(ADS_Public::replacements_payload($args));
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
		$weeks = array();
		foreach (ADS_Schedule::list_weeks($calendar_id) as $week) {
			$item = (array) $week;
			$days = ADS_Calendar::days_count_for_week((int) $week->calendar_id, $week->week_start);
			$end = ADS_Calendar::date_for_day_index($week->week_start, max(0, $days - 1));
			$item['days_count'] = $days;
			$item['week_end'] = $end;
			$item['range_label'] = wp_date('d.m.Y', strtotime($week->week_start)) . ' — ' . wp_date('d.m.Y', strtotime($end));
			$weeks[] = $item;
		}
		return self::respond(
			array(
				'calendar_id' => $calendar_id,
				'period_set_id' => ADS_Calendar::default_period_set_id(),
				'today' => wp_date('Y-m-d'),
				'current_monday' => ADS_Calendar::monday_of(wp_date('Y-m-d')),
				'groups' => ADS_Directories::list_items('groups'),
				'teachers' => ADS_Directories::list_items('teachers'),
				'subjects' => ADS_Directories::list_items('subjects'),
				'rooms' => ADS_Directories::list_items('rooms'),
				'buildings' => ADS_Directories::list_items('buildings'),
				'subject_rooms' => self::all_subject_rooms(),
				'availability' => self::all_availability(),
				'weeks' => $weeks,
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
		$rows = ADS_Directories::list_items(
			$table,
			array(
				'search' => $search,
				'active_only' => $req->get_param('active_only') === '1',
			)
		);
		$out = array();
		foreach ($rows as $row) {
			$item = (array) $row;
			$item['referenced'] = ADS_Directories::is_referenced($table, (int) $row->id);
			if ($table === 'subjects') {
				$item['room_constraints'] = ADS_Directories::subject_rooms((int) $row->id);
			}
			$out[] = $item;
		}
		return self::respond($out);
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
				$id = ADS_Directories::create(
					'teachers',
					array(
						'code' => $code,
						'full_name' => $name,
						'is_active' => 1,
						'internal_note' => sanitize_textarea_field((string) ($p['internal_note'] ?? '')),
					)
				);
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
						'internal_note' => sanitize_textarea_field((string) ($p['internal_note'] ?? '')),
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
						'internal_note' => sanitize_textarea_field((string) ($p['internal_note'] ?? '')),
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
				$id = ADS_Directories::create(
					$table,
					array(
						'code' => $code,
						'name' => $name,
						'is_active' => 1,
						'internal_note' => sanitize_textarea_field((string) ($p['internal_note'] ?? '')),
					)
				);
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
			if ($table === 'teachers' && isset($p['full_name']) && $p['full_name'] !== '') {
				$data['full_name'] = sanitize_text_field($p['full_name']);
			}
			if (isset($p['name']) && $p['name'] !== '') {
				$data['name'] = sanitize_text_field($p['name']);
			}
			if (isset($p['code']) && $p['code'] !== '') {
				$data['code'] = sanitize_text_field($p['code']);
			}
			if (isset($p['is_active'])) {
				$data['is_active'] = (int) (bool) $p['is_active'];
			}
			if ($table === 'rooms' && isset($p['building_id'])) {
				$data['building_id'] = (int) $p['building_id'];
			}
			if (array_key_exists('internal_note', $p)) {
				$data['internal_note'] = sanitize_textarea_field((string) $p['internal_note']);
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
			$id = self::route_int($req, 'id');
			$hard = $req->get_param('hard') === '1';
			if ($hard && ADS_Directories::is_referenced($table, $id)) {
				return self::respond(ADS_Schedule::err('Запись используется в расписании или ограничениях. Её можно только деактивировать.'));
			}
			ADS_Directories::deactivate($table, $id, $hard);
			return self::respond(array('ok' => true, 'deleted' => $hard && !ADS_Directories::get($table, $id)));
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
		$source = sanitize_key($req->get_param('source') ?? '');
		$draft = $week->draft_version_id ? ADS_Schedule::get_version((int) $week->draft_version_id) : null;
		// Operational replacements always read the published snapshot, not an open draft.
		if ($source === 'published') {
			$version_id = $week->published_version_id ? (int) $week->published_version_id : 0;
		} else {
			$version_id = $draft ? (int) $draft->id : ($week->published_version_id ? (int) $week->published_version_id : 0);
		}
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
				'range_label' => wp_date('d.m.Y', $start->getTimestamp()) . ' — ' . wp_date('d.m.Y', $end->getTimestamp()),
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
	public static function week_undo_replacement($req) {
		$p = $req->get_json_params();
		return self::respond(
			ADS_Schedule::undo_replacement(
				self::route_int($req, 'id'),
				(int) ($p['change_log_id'] ?? 0),
				!empty($p['ack_stale_draft'])
			)
		);
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function replacements_history($req) {
		return self::respond(
			array(
				'items' => ADS_Schedule::list_replacements(
					array(
						'week_id' => (int) ($req->get_param('week_id') ?: 0),
						'group_id' => (int) ($req->get_param('group_id') ?: 0),
						'change_type' => sanitize_key($req->get_param('change_type') ?? ''),
					)
				),
			)
		);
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
		global $wpdb;
		$set_id = ADS_Calendar::default_period_set_id();
		$set_note = '';
		if ($set_id) {
			$set_note = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT internal_note FROM ' . ADS_DB::table('period_sets') . ' WHERE id = %d',
					$set_id
				)
			);
		}
		return self::respond(
			array(
				'period_set_id' => $set_id,
				'period_set_note' => $set_note,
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
			// Validate the proposed grid before writing so a bad save cannot
			// drop period ids that published lessons still reference.
			$normalized = array();
			$seen_pairs = array();
			foreach ($periods as $row) {
				$start = sanitize_text_field($row['start_time'] ?? '');
				$end = sanitize_text_field($row['end_time'] ?? '');
				$pair = (int) ($row['pair_no'] ?? 0);
				if ($pair < 1) {
					return self::respond(ADS_Schedule::err('Номер пары должен быть положительным.'));
				}
				if (isset($seen_pairs[$pair])) {
					return self::respond(ADS_Schedule::err('Номер пары повторяется: ' . $pair));
				}
				$seen_pairs[$pair] = true;
				if ($start === '' || $end === '' || $start >= $end) {
					return self::respond(ADS_Schedule::err('Пара ' . $pair . ': время начала должно быть меньше окончания.'));
				}
				$normalized[] = array(
					'id' => (int) ($row['id'] ?? 0),
					'pair_no' => $pair,
					'start_time' => strlen($start) === 5 ? $start . ':00' : $start,
					'end_time' => strlen($end) === 5 ? $end . ':00' : $end,
					'internal_note' => sanitize_textarea_field((string) ($row['internal_note'] ?? '')),
				);
			}
			usort(
				$normalized,
				function ($a, $b) {
					return strcmp($a['start_time'], $b['start_time']);
				}
			);
			$prev_end = null;
			foreach ($normalized as $row) {
				if ($prev_end !== null && $row['start_time'] < $prev_end) {
					return self::respond(ADS_Schedule::err('Пара ' . $row['pair_no'] . ' пересекается с предыдущей по времени.'));
				}
				$prev_end = $row['end_time'];
			}
			if (array_key_exists('period_set_note', $p) && $set_id) {
				$wpdb->update(
					ADS_DB::table('period_sets'),
					array(
						'internal_note' => sanitize_textarea_field((string) $p['period_set_note']),
						'updated_at' => $now,
					),
					array('id' => $set_id)
				);
			}
			$keep = array();
			$ptable = ADS_DB::table('periods');
			foreach ($normalized as $row) {
				if ($row['id']) {
					$ok = $wpdb->update(
						$ptable,
						array(
							'pair_no' => $row['pair_no'],
							'start_time' => $row['start_time'],
							'end_time' => $row['end_time'],
							'internal_note' => $row['internal_note'],
						),
						array('id' => $row['id'], 'period_set_id' => $set_id)
					);
					if (false === $ok) {
						throw new RuntimeException($wpdb->last_error);
					}
					$keep[] = $row['id'];
				} else {
					$ok = $wpdb->insert(
						$ptable,
						array(
							'period_set_id' => $set_id,
							'pair_no' => $row['pair_no'],
							'start_time' => $row['start_time'],
							'end_time' => $row['end_time'],
							'internal_note' => $row['internal_note'],
						)
					);
					if (false === $ok) {
						throw new RuntimeException($wpdb->last_error);
					}
					$keep[] = (int) $wpdb->insert_id;
				}
			}
			$existing = ADS_Calendar::periods_for_set($set_id);
			$lessons = ADS_DB::table('lessons');
			foreach ($existing as $ex) {
				if (in_array((int) $ex->id, $keep, true)) {
					continue;
				}
				$used = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$lessons} WHERE period_id = %d", (int) $ex->id));
				if ($used > 0) {
					return self::respond(ADS_Schedule::err('Пара ' . (int) $ex->pair_no . ' используется в расписании и не может быть удалена.'));
				}
				$wpdb->delete($ptable, array('id' => (int) $ex->id), array('%d'));
			}
			ADS_Calendar::assert_period_set_valid($set_id);
			$set_note = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT internal_note FROM ' . ADS_DB::table('period_sets') . ' WHERE id = %d',
					$set_id
				)
			);
			return self::respond(
				array(
					'period_set_id' => $set_id,
					'period_set_note' => $set_note,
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
	public static function calendar_get($req = null) {
		global $wpdb;
		$id = 0;
		if (is_int($req)) {
			$id = $req;
		} elseif ($req instanceof WP_REST_Request) {
			$id = (int) $req->get_param('calendar_id');
		}
		if (!$id) {
			$id = ADS_Calendar::default_calendar_id();
		}
		$calendars = $wpdb->get_results('SELECT * FROM ' . ADS_DB::table('calendars') . ' ORDER BY is_default DESC, name ASC');
		$current = null;
		foreach ((array) $calendars as $cal) {
			if ((int) $cal->id === $id) {
				$current = $cal;
			}
		}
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
		$week_count = (int) $wpdb->get_var(
			$wpdb->prepare('SELECT COUNT(*) FROM ' . ADS_DB::table('weeks') . ' WHERE calendar_id = %d', $id)
		);
		return self::respond(
			array(
				'calendar_id' => $id,
				'calendar' => $current,
				'calendars' => $calendars,
				'rules' => $rules,
				'exceptions' => $exc,
				'referenced' => $week_count > 0,
			)
		);
	}

	/**
	 * Save calendar rules / exceptions.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function calendar_save($req) {
		global $wpdb;
		$p = $req->get_json_params();
		$id = (int) ($p['calendar_id'] ?? 0);
		try {
			$now = ADS_DB::now();
			if (!empty($p['create'])) {
				$name = sanitize_text_field($p['name'] ?? '');
				if ($name === '') {
					return self::respond(ADS_Schedule::err('Укажите название календаря.'));
				}
				$ok = $wpdb->insert(
					ADS_DB::table('calendars'),
					array(
						'name' => $name,
						'timezone' => sanitize_text_field($p['timezone'] ?? (wp_timezone_string() ?: 'Europe/Moscow')),
						'is_default' => 0,
						'created_at' => $now,
						'updated_at' => $now,
					)
				);
				if (false === $ok) {
					throw new RuntimeException($wpdb->last_error);
				}
				$id = (int) $wpdb->insert_id;
			}
			if (!$id) {
				$id = ADS_Calendar::default_calendar_id();
			}
			if (isset($p['name']) && $p['name'] !== '' && empty($p['create'])) {
				$cal_update = array(
					'name' => sanitize_text_field($p['name']),
					'timezone' => sanitize_text_field($p['timezone'] ?? (wp_timezone_string() ?: 'Europe/Moscow')),
					'updated_at' => $now,
				);
				if (array_key_exists('internal_note', $p)) {
					$cal_update['internal_note'] = sanitize_textarea_field((string) $p['internal_note']);
				}
				$wpdb->update(
					ADS_DB::table('calendars'),
					$cal_update,
					array('id' => $id)
				);
			} elseif (array_key_exists('internal_note', $p) && $id) {
				$wpdb->update(
					ADS_DB::table('calendars'),
					array(
						'internal_note' => sanitize_textarea_field((string) $p['internal_note']),
						'updated_at' => $now,
					),
					array('id' => $id)
				);
			}
			if (!empty($p['rules']) && is_array($p['rules'])) {
				$rules_table = ADS_DB::table('calendar_rules');
				foreach ($p['rules'] as $rule) {
					$month = (int) ($rule['month'] ?? 0);
					$days = (int) ($rule['days_count'] ?? 0);
					if ($month < 1 || $month > 12 || $days < 1 || $days > 7) {
						return self::respond(ADS_Schedule::err('Правило месяца должно содержать месяц 1–12 и число дней 1–7.'));
					}
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$rules_table} WHERE calendar_id = %d AND month = %d",
							$id,
							$month
						)
					);
					if ($exists) {
						$wpdb->update($rules_table, array('days_count' => $days), array('id' => (int) $exists));
					} else {
						$wpdb->insert(
							$rules_table,
							array(
								'calendar_id' => $id,
								'month' => $month,
								'days_count' => $days,
							)
						);
					}
				}
			}
			if (!empty($p['ensure_demo_rules'])) {
				ADS_Calendar::ensure_demo_month_rules($id);
			}
			if (!empty($p['delete_exception_id'])) {
				$wpdb->delete(
					ADS_DB::table('calendar_exceptions'),
					array(
						'id' => (int) $p['delete_exception_id'],
						'calendar_id' => $id,
					),
					array('%d', '%d')
				);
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
			return self::calendar_get($id);
		} catch (Throwable $e) {
			return self::respond(ADS_Schedule::err($e->getMessage(), 500));
		}
	}

	/**
	 * Every subject-room row, so the editor can filter rooms without a second request.
	 *
	 * @return array<int,object>
	 */
	private static function all_subject_rooms() {
		global $wpdb;
		$rows = $wpdb->get_results('SELECT subject_id, room_id, constraint_type FROM ' . ADS_DB::table('subject_rooms'));
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Availability windows. The table stays small in the MVP.
	 *
	 * @return array<int,object>
	 */
	private static function all_availability() {
		global $wpdb;
		$rows = $wpdb->get_results('SELECT * FROM ' . ADS_DB::table('availability') . ' ORDER BY day, start_time');
		return is_array($rows) ? $rows : array();
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function availability_list($req) {
		global $wpdb;
		$where = array('1=1');
		$params = array();
		$type = sanitize_key($req->get_param('entity_type') ?? '');
		if ($type !== '') {
			$where[] = 'entity_type = %s';
			$params[] = $type;
		}
		if ($req->get_param('entity_id')) {
			$where[] = 'entity_id = %d';
			$params[] = (int) $req->get_param('entity_id');
		}
		$sql = 'SELECT * FROM ' . ADS_DB::table('availability') . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY day, start_time';
		if ($params) {
			$sql = $wpdb->prepare($sql, $params);
		}
		$rows = $wpdb->get_results($sql);
		return self::respond(is_array($rows) ? $rows : array());
	}

	/**
	 * Create or update one unavailable window.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function availability_save($req) {
		global $wpdb;
		$p = $req->get_json_params();
		$type = sanitize_key($p['entity_type'] ?? '');
		if (!in_array($type, array('teacher', 'room'), true)) {
			return self::respond(ADS_Schedule::err('Укажите преподавателя или кабинет.'));
		}
		$entity_id = (int) ($p['entity_id'] ?? 0);
		$day = sanitize_text_field($p['day'] ?? '');
		$start = sanitize_text_field($p['start_time'] ?? '');
		$end = sanitize_text_field($p['end_time'] ?? '');
		if (!$entity_id || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
			return self::respond(ADS_Schedule::err('Укажите ресурс и дату.'));
		}
		if ($start === '' || $end === '' || $start >= $end) {
			return self::respond(ADS_Schedule::err('Время начала недоступности должно быть меньше окончания.'));
		}
		$row = array(
			'entity_type' => $type,
			'entity_id' => $entity_id,
			'day' => $day,
			'start_time' => strlen($start) === 5 ? $start . ':00' : $start,
			'end_time' => strlen($end) === 5 ? $end . ':00' : $end,
			'kind' => 'unavailable',
			'note' => sanitize_text_field($p['note'] ?? ''),
		);
		$id = (int) ($p['id'] ?? 0);
		if ($id) {
			$ok = $wpdb->update(ADS_DB::table('availability'), $row, array('id' => $id));
		} else {
			$ok = $wpdb->insert(ADS_DB::table('availability'), $row);
			$id = (int) $wpdb->insert_id;
		}
		if (false === $ok) {
			return self::respond(ADS_Schedule::err('Не удалось сохранить недоступность: ' . $wpdb->last_error, 500));
		}
		return self::respond(array('id' => $id));
	}

	/**
	 * @param WP_REST_Request $req Request.
	 */
	public static function availability_delete($req) {
		global $wpdb;
		$ok = $wpdb->delete(ADS_DB::table('availability'), array('id' => self::route_int($req, 'id')), array('%d'));
		if (false === $ok) {
			return self::respond(ADS_Schedule::err('Не удалось удалить недоступность.', 500));
		}
		return self::respond(array('ok' => true));
	}
}
