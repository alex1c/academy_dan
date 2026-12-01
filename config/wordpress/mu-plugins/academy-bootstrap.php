<?php
/**
 * Academy Dan must-use bootstrap.
 *
 * Loaded automatically from wp-content/mu-plugins.
 * Keeps environment defaults out of themes/plugins that editors can disable.
 *
 * @package AcademyDan
 */

// Prevent direct HTTP access to this file.
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Prefer Russian UI strings when WordPress language packs are available.
 * Actual language pack download still happens via wp-admin or WP-CLI.
 */
add_filter(
	'locale',
	static function ($locale) {
		// During very early bootstrap options may be unavailable.
		if (!function_exists('get_option')) {
			return 'ru_RU';
		}

		// Do not override an explicitly configured site language after install.
		$stored = get_option('WPLANG');
		if (is_string($stored) && $stored !== '') {
			return $locale;
		}

		$env = getenv('WP_ENVIRONMENT_TYPE') ?: 'staging';
		if (in_array($env, array('staging', 'production', 'local'), true)) {
			return 'ru_RU';
		}

		return $locale;
	}
);

/**
 * Default timezone for new installs / empty options.
 */
add_action(
	'init',
	static function () {
		if (defined('WP_INSTALLING') && WP_INSTALLING) {
			return;
		}
		if (!function_exists('get_option') || !function_exists('update_option')) {
			return;
		}

		$tz = get_option('timezone_string');
		if (!is_string($tz) || $tz === '') {
			// Soft default only when unset; do not fight intentional admin changes.
			update_option('timezone_string', 'Europe/Moscow');
		}
	},
	1
);

/**
 * Discourage search-engine indexing on non-production environments.
 * Complements Apache access controls on the test portal.
 */
add_filter(
	'pre_option_blog_public',
	static function ($pre) {
		$env = getenv('WP_ENVIRONMENT_TYPE') ?: 'staging';
		if ($env !== 'production') {
			return '0';
		}
		return $pre;
	}
);

/**
 * Emit a conservative robots response for staging/local.
 */
add_action(
	'do_robots',
	static function () {
		$env = getenv('WP_ENVIRONMENT_TYPE') ?: 'staging';
		if ($env === 'production') {
			return;
		}
		echo "User-agent: *\nDisallow: /\n";
	},
	1
);
