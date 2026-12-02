<?php
/**
 * Schema migrator and table name helpers.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Database layer: versioned migrations, InnoDB tables, no drop on deactivate.
 */
class ADS_DB {
	/**
	 * Prefixed table name.
	 *
	 * @param string $suffix Short name without ads_ prefix, e.g. "weeks".
	 */
	public static function table($suffix) {
		global $wpdb;
		return $wpdb->prefix . 'ads_' . $suffix;
	}

	/**
	 * Run migrations when option lags behind ADS_DB_VERSION.
	 */
	public static function maybe_upgrade() {
		$current = (string) get_option('ads_db_version', '0');
		if (version_compare($current, ADS_DB_VERSION, '<')) {
			self::migrate();
		}
	}

	/**
	 * Create / update schema. Updates ads_db_version only after success.
	 */
	public static function migrate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$statements = self::schema_sql($charset);

		foreach ($statements as $sql) {
			// dbDelta expects one CREATE TABLE per call for reliable diffs.
			$result = dbDelta($sql);
			if ($result === false) {
				throw new RuntimeException('ADS migration failed for statement.');
			}
		}

		// Verify critical tables exist before bumping version.
		$required = array(
			'buildings', 'rooms', 'teachers', 'groups', 'subjects', 'subject_rooms',
			'period_sets', 'periods', 'calendars', 'calendar_rules', 'calendar_exceptions',
			'availability', 'weeks', 'schedule_versions', 'lessons', 'change_log', 'audit_log',
		);
		foreach ($required as $suffix) {
			$name = self::table($suffix);
			$exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name));
			if ($exists !== $name) {
				throw new RuntimeException('ADS migration missing table: ' . $name);
			}
		}

		// dbDelta is unreliable for nullable TEXT adds — ensure explicitly.
		self::ensure_internal_note_columns();

		update_option('ads_db_version', ADS_DB_VERSION, true);
	}

	/**
	 * Staff-only free-text notes on directories and calendar objects.
	 * Never copied into public DTOs or published snapshots.
	 */
	private static function ensure_internal_note_columns() {
		global $wpdb;
		$tables = array(
			'buildings',
			'rooms',
			'teachers',
			'groups',
			'subjects',
			'period_sets',
			'periods',
			'calendars',
		);
		foreach ($tables as $suffix) {
			$table = self::table($suffix);
			$exists = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE %s', 'internal_note'));
			if (!$exists) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from controlled map.
				$ok = $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN internal_note TEXT NULL");
				if (false === $ok) {
					throw new RuntimeException('Failed to add internal_note on ' . $table . ': ' . $wpdb->last_error);
				}
			}
		}
	}

	/**
	 * @param string $charset Collation clause from $wpdb.
	 * @return array<int, string>
	 */
	private static function schema_sql($charset) {
		$t = array(
			'buildings' => self::table('buildings'),
			'rooms' => self::table('rooms'),
			'teachers' => self::table('teachers'),
			'groups' => self::table('groups'),
			'subjects' => self::table('subjects'),
			'subject_rooms' => self::table('subject_rooms'),
			'period_sets' => self::table('period_sets'),
			'periods' => self::table('periods'),
			'calendars' => self::table('calendars'),
			'calendar_rules' => self::table('calendar_rules'),
			'calendar_exceptions' => self::table('calendar_exceptions'),
			'availability' => self::table('availability'),
			'weeks' => self::table('weeks'),
			'versions' => self::table('schedule_versions'),
			'lessons' => self::table('lessons'),
			'change_log' => self::table('change_log'),
			'audit_log' => self::table('audit_log'),
		);

		return array(
			"CREATE TABLE {$t['buildings']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				code VARCHAR(32) NOT NULL,
				name VARCHAR(191) NOT NULL,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				sort INT NOT NULL DEFAULT 0,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_building_code (code)
			) $charset;",

			"CREATE TABLE {$t['rooms']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				building_id BIGINT UNSIGNED NOT NULL,
				code VARCHAR(64) NOT NULL,
				name VARCHAR(191) NOT NULL DEFAULT '',
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_room_building_code (building_id, code),
				KEY idx_room_building (building_id),
				KEY idx_room_active (is_active)
			) $charset;",

			"CREATE TABLE {$t['teachers']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				code VARCHAR(64) NOT NULL,
				full_name VARCHAR(191) NOT NULL,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_teacher_code (code),
				KEY idx_teacher_name (full_name),
				KEY idx_teacher_active (is_active)
			) $charset;",

			"CREATE TABLE {$t['groups']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				code VARCHAR(64) NOT NULL,
				name VARCHAR(191) NOT NULL,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_group_code (code),
				KEY idx_group_name (name),
				KEY idx_group_active (is_active)
			) $charset;",

			"CREATE TABLE {$t['subjects']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				code VARCHAR(64) NOT NULL,
				name VARCHAR(191) NOT NULL,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_subject_code (code),
				KEY idx_subject_name (name),
				KEY idx_subject_active (is_active)
			) $charset;",

			"CREATE TABLE {$t['subject_rooms']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				subject_id BIGINT UNSIGNED NOT NULL,
				room_id BIGINT UNSIGNED NOT NULL,
				constraint_type VARCHAR(16) NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_subject_room (subject_id, room_id),
				KEY idx_sr_subject (subject_id),
				KEY idx_sr_room (room_id)
			) $charset;",

			"CREATE TABLE {$t['period_sets']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(191) NOT NULL,
				is_default TINYINT(1) NOT NULL DEFAULT 0,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id)
			) $charset;",

			"CREATE TABLE {$t['periods']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				period_set_id BIGINT UNSIGNED NOT NULL,
				pair_no SMALLINT UNSIGNED NOT NULL,
				start_time TIME NOT NULL,
				end_time TIME NOT NULL,
				internal_note TEXT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_period_pair (period_set_id, pair_no),
				KEY idx_period_set (period_set_id)
			) $charset;",

			"CREATE TABLE {$t['calendars']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(191) NOT NULL,
				timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Moscow',
				is_default TINYINT(1) NOT NULL DEFAULT 0,
				internal_note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id)
			) $charset;",

			"CREATE TABLE {$t['calendar_rules']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				calendar_id BIGINT UNSIGNED NOT NULL,
				month TINYINT UNSIGNED NOT NULL,
				days_count TINYINT UNSIGNED NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_cal_month (calendar_id, month),
				KEY idx_cal_rules (calendar_id)
			) $charset;",

			"CREATE TABLE {$t['calendar_exceptions']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				calendar_id BIGINT UNSIGNED NOT NULL,
				day DATE NOT NULL,
				kind VARCHAR(32) NOT NULL,
				note VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY (id),
				UNIQUE KEY uq_cal_day (calendar_id, day),
				KEY idx_cal_exc (calendar_id)
			) $charset;",

			"CREATE TABLE {$t['availability']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				entity_type VARCHAR(16) NOT NULL,
				entity_id BIGINT UNSIGNED NOT NULL,
				day DATE NOT NULL,
				start_time TIME NOT NULL,
				end_time TIME NOT NULL,
				kind VARCHAR(32) NOT NULL DEFAULT 'unavailable',
				note VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY (id),
				KEY idx_avail_entity_day (entity_type, entity_id, day)
			) $charset;",

			"CREATE TABLE {$t['weeks']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				calendar_id BIGINT UNSIGNED NOT NULL,
				week_start DATE NOT NULL,
				period_set_id BIGINT UNSIGNED NOT NULL,
				published_version_id BIGINT UNSIGNED NULL,
				draft_version_id BIGINT UNSIGNED NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_week_cal_start (calendar_id, week_start),
				KEY idx_week_published (published_version_id),
				KEY idx_week_draft (draft_version_id)
			) $charset;",

			"CREATE TABLE {$t['versions']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				week_id BIGINT UNSIGNED NOT NULL,
				status VARCHAR(16) NOT NULL,
				revision INT UNSIGNED NOT NULL DEFAULT 1,
				based_on_version_id BIGINT UNSIGNED NULL,
				source_published_version_id BIGINT UNSIGNED NULL,
				operation_type VARCHAR(32) NOT NULL DEFAULT 'create',
				operation_note TEXT NULL,
				snapshot_json LONGTEXT NULL,
				published_at DATETIME NULL,
				published_by BIGINT UNSIGNED NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				created_by BIGINT UNSIGNED NULL,
				PRIMARY KEY (id),
				KEY idx_ver_week_status (week_id, status),
				KEY idx_ver_published_at (published_at)
			) $charset;",

			"CREATE TABLE {$t['lessons']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				version_id BIGINT UNSIGNED NOT NULL,
				day_index TINYINT UNSIGNED NOT NULL,
				period_id BIGINT UNSIGNED NOT NULL,
				group_id BIGINT UNSIGNED NOT NULL,
				subject_id BIGINT UNSIGNED NOT NULL,
				teacher_id BIGINT UNSIGNED NOT NULL,
				room_id BIGINT UNSIGNED NOT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'planned',
				note VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY (id),
				UNIQUE KEY uq_lesson_slot_group (version_id, day_index, period_id, group_id),
				KEY idx_lesson_teacher (version_id, day_index, teacher_id),
				KEY idx_lesson_room (version_id, day_index, room_id),
				KEY idx_lesson_group (version_id, day_index, group_id),
				KEY idx_lesson_period (period_id)
			) $charset;",

			"CREATE TABLE {$t['change_log']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				version_id BIGINT UNSIGNED NOT NULL,
				actor_id BIGINT UNSIGNED NULL,
				operation_type VARCHAR(32) NOT NULL,
				lesson_key VARCHAR(128) NOT NULL DEFAULT '',
				before_json LONGTEXT NULL,
				after_json LONGTEXT NULL,
				reason VARCHAR(255) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_change_version (version_id),
				KEY idx_change_created (created_at)
			) $charset;",

			"CREATE TABLE {$t['audit_log']} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				actor_id BIGINT UNSIGNED NULL,
				action VARCHAR(64) NOT NULL,
				entity_type VARCHAR(64) NOT NULL,
				entity_id BIGINT UNSIGNED NULL,
				payload LONGTEXT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_audit_created (created_at),
				KEY idx_audit_entity (entity_type, entity_id)
			) $charset;",
		);
	}

	/**
	 * Current UTC datetime string for MySQL.
	 */
	public static function now() {
		return gmdate('Y-m-d H:i:s');
	}

	/**
	 * Write audit row; throws on SQL failure.
	 *
	 * @param string               $action Action key.
	 * @param string               $entity_type Entity type.
	 * @param int|null             $entity_id Entity id.
	 * @param array<string,mixed>  $payload Structured payload.
	 */
	public static function audit($action, $entity_type, $entity_id = null, $payload = array()) {
		global $wpdb;
		$table = self::table('audit_log');
		$ok = $wpdb->insert(
			$table,
			array(
				'actor_id' => get_current_user_id() ?: null,
				'action' => $action,
				'entity_type' => $entity_type,
				'entity_id' => $entity_id,
				'payload' => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
				'created_at' => self::now(),
			),
			array('%d', '%s', '%s', '%d', '%s', '%s')
		);
		if (false === $ok) {
			throw new RuntimeException('ADS audit insert failed: ' . $wpdb->last_error);
		}
	}
}
