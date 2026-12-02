<?php
/**
 * Directory CRUD helpers (groups, teachers, subjects, rooms, buildings).
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Soft-delete oriented directory repository.
 */
class ADS_Directories {
	/**
	 * List rows with optional search / active filter.
	 *
	 * @param string              $table_suffix Table suffix.
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,object>
	 */
	public static function list_items($table_suffix, $args = array()) {
		global $wpdb;
		$table = ADS_DB::table($table_suffix);
		$where = array('1=1');
		$params = array();

		if (isset($args['active_only']) && $args['active_only']) {
			$where[] = 'is_active = 1';
		}
		if (!empty($args['search'])) {
			$like = '%' . $wpdb->esc_like($args['search']) . '%';
			if ($table_suffix === 'teachers') {
				$where[] = '(full_name LIKE %s OR code LIKE %s OR internal_note LIKE %s)';
			} else {
				$where[] = '(name LIKE %s OR code LIKE %s OR internal_note LIKE %s)';
			}
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ($table_suffix === 'rooms' && !empty($args['building_id'])) {
			$where[] = 'building_id = %d';
			$params[] = (int) $args['building_id'];
		}

		$order = 'id ASC';
		if ($table_suffix === 'buildings') {
			$order = 'sort ASC, name ASC';
		} elseif ($table_suffix === 'teachers') {
			$order = 'full_name ASC';
		} else {
			$order = 'name ASC';
		}

		$sql = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . " ORDER BY {$order}";
		if ($params) {
			$sql = $wpdb->prepare($sql, $params);
		}
		$rows = $wpdb->get_results($sql);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * @param string $table_suffix Suffix.
	 * @param int    $id Row id.
	 * @return object|null
	 */
	public static function get($table_suffix, $id) {
		global $wpdb;
		$table = ADS_DB::table($table_suffix);
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
		return $row ?: null;
	}

	/**
	 * Insert directory row.
	 *
	 * @param string               $table_suffix Suffix.
	 * @param array<string,mixed>  $data Columns.
	 * @return int
	 */
	public static function create($table_suffix, $data) {
		global $wpdb;
		$table = ADS_DB::table($table_suffix);
		$now = ADS_DB::now();
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		if (!isset($data['is_active'])) {
			$data['is_active'] = 1;
		}
		$ok = $wpdb->insert($table, $data);
		if (false === $ok) {
			throw new RuntimeException('Не удалось создать запись: ' . $wpdb->last_error);
		}
		$id = (int) $wpdb->insert_id;
		ADS_DB::audit('create', $table_suffix, $id, $data);
		return $id;
	}

	/**
	 * Update directory row.
	 *
	 * @param string               $table_suffix Suffix.
	 * @param int                  $id Id.
	 * @param array<string,mixed>  $data Columns.
	 */
	public static function update($table_suffix, $id, $data) {
		global $wpdb;
		$table = ADS_DB::table($table_suffix);
		$data['updated_at'] = ADS_DB::now();
		$ok = $wpdb->update($table, $data, array('id' => $id));
		if (false === $ok) {
			throw new RuntimeException('Не удалось обновить запись: ' . $wpdb->last_error);
		}
		ADS_DB::audit('update', $table_suffix, $id, $data);
	}

	/**
	 * Soft-deactivate; hard delete only when unused.
	 *
	 * @param string $table_suffix Suffix.
	 * @param int    $id Id.
	 * @param bool   $hard Attempt hard delete when unused.
	 */
	public static function deactivate($table_suffix, $id, $hard = false) {
		if ($hard && !self::is_referenced($table_suffix, $id)) {
			global $wpdb;
			if ($table_suffix === 'subjects') {
				$wpdb->delete(ADS_DB::table('subject_rooms'), array('subject_id' => $id), array('%d'));
			}
			$table = ADS_DB::table($table_suffix);
			$ok = $wpdb->delete($table, array('id' => $id), array('%d'));
			if (false === $ok) {
				throw new RuntimeException('Не удалось удалить запись: ' . $wpdb->last_error);
			}
			ADS_DB::audit('delete', $table_suffix, $id, array());
			return;
		}
		self::update($table_suffix, $id, array('is_active' => 0));
	}

	/**
	 * Whether directory id is used by lessons or subject_rooms.
	 *
	 * @param string $table_suffix Suffix.
	 * @param int    $id Id.
	 */
	public static function is_referenced($table_suffix, $id) {
		global $wpdb;
		$lessons = ADS_DB::table('lessons');
		$map = array(
			'groups' => 'group_id',
			'teachers' => 'teacher_id',
			'subjects' => 'subject_id',
			'rooms' => 'room_id',
		);
		if (isset($map[$table_suffix])) {
			$col = $map[$table_suffix];
			$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$lessons} WHERE {$col} = %d", $id));
			if ($n > 0) {
				return true;
			}
		}
		if ($table_suffix === 'buildings') {
			$rooms = ADS_DB::table('rooms');
			$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$rooms} WHERE building_id = %d", $id));
			return $n > 0;
		}
		// A subject's own room list is configuration, not usage. A room that
		// appears in that list is still in use and cannot be hard-deleted.
		if ($table_suffix === 'rooms') {
			$sr = ADS_DB::table('subject_rooms');
			$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$sr} WHERE room_id = %d", $id));
			return $n > 0;
		}
		return false;
	}

	/**
	 * Subject room constraints.
	 *
	 * @param int $subject_id Subject.
	 * @return array<int,object>
	 */
	public static function subject_rooms($subject_id) {
		global $wpdb;
		$table = ADS_DB::table('subject_rooms');
		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE subject_id = %d", $subject_id));
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Replace subject room constraints.
	 *
	 * @param int                  $subject_id Subject.
	 * @param array<int,array>     $rows List of room_id + constraint_type.
	 */
	public static function set_subject_rooms($subject_id, $rows) {
		global $wpdb;
		$table = ADS_DB::table('subject_rooms');
		$wpdb->delete($table, array('subject_id' => $subject_id), array('%d'));
		foreach ($rows as $row) {
			$ok = $wpdb->insert(
				$table,
				array(
					'subject_id' => $subject_id,
					'room_id' => (int) $row['room_id'],
					'constraint_type' => $row['constraint_type'] === 'required' ? 'required' : 'preferred',
				),
				array('%d', '%d', '%s')
			);
			if (false === $ok) {
				throw new RuntimeException('Не удалось сохранить ограничения кабинетов: ' . $wpdb->last_error);
			}
		}
	}

	/**
	 * Generate unique code from label when caller omits code.
	 *
	 * @param string $table_suffix Suffix.
	 * @param string $label Label.
	 */
	public static function suggest_code($table_suffix, $label) {
		$base = strtoupper(sanitize_title($label));
		$base = substr(preg_replace('/[^A-Z0-9]+/', '', strtoupper($base)) ?: 'X', 0, 24);
		$code = $base;
		$i = 1;
		while (self::code_exists($table_suffix, $code)) {
			$code = substr($base, 0, 20) . $i;
			$i++;
		}
		return $code;
	}

	/**
	 * @param string $table_suffix Suffix.
	 * @param string $code Code.
	 */
	public static function code_exists($table_suffix, $code) {
		global $wpdb;
		$table = ADS_DB::table($table_suffix);
		$found = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE code = %s", $code));
		return !empty($found);
	}
}
