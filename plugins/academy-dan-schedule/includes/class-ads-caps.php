<?php
/**
 * Capabilities and role mapping.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Registers schedule caps without granting manage_options to dispatcher.
 */
class ADS_Caps {
	const ALL = array(
		'ads_view_schedule_admin',
		'ads_manage_directories',
		'ads_edit_schedule',
		'ads_publish_schedule',
		'ads_manage_replacements',
		'ads_manage_settings',
		'ads_restore_versions',
	);

	const DISPATCHER = array(
		'ads_view_schedule_admin',
		'ads_manage_directories',
		'ads_edit_schedule',
		'ads_publish_schedule',
		'ads_manage_replacements',
	);

	/**
	 * Activation-time capability install.
	 */
	public static function install() {
		self::ensure_roles();
	}

	/**
	 * Ensure administrator and dispatcher caps stay aligned.
	 */
	public static function ensure_roles() {
		$admin = get_role('administrator');
		if ($admin) {
			foreach (self::ALL as $cap) {
				$admin->add_cap($cap);
			}
		}

		$dispatcher = get_role('dispatcher');
		if (!$dispatcher) {
			add_role(
				'dispatcher',
				'Диспетчер',
				array(
					'read' => true,
				)
			);
			$dispatcher = get_role('dispatcher');
		}
		if ($dispatcher) {
			foreach (self::DISPATCHER as $cap) {
				$dispatcher->add_cap($cap);
			}
			// Explicitly avoid elevated WP admin powers.
			$dispatcher->remove_cap('manage_options');
			$dispatcher->remove_cap('install_plugins');
			$dispatcher->remove_cap('activate_plugins');
			$dispatcher->remove_cap('edit_users');
		}
	}

	/**
	 * @param string $cap Capability.
	 */
	public static function can($cap) {
		return current_user_can($cap);
	}
}
