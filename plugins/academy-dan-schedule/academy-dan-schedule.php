<?php
/**
 * Plugin Name: Academy Dan Schedule
 * Description: Учебное расписание: справочники, редактор, конфликты, публикация, замены и публичный просмотр.
 * Version: 0.2.4
 * Author: Academy Dan
 * Text Domain: academy-dan-schedule
 * Requires at least: 6.4
 * Requires PHP: 8.1
 *
 * Theme-independent schedule engine. No Kadence / child-theme PHP coupling.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

define('ADS_VERSION', '0.2.4');
define('ADS_DB_VERSION', '2');
define('ADS_PLUGIN_FILE', __FILE__);
define('ADS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ADS_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once ADS_PLUGIN_DIR . 'includes/class-ads-db.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-caps.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-directories.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-calendar.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-conflicts.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-schedule.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-public.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-rest.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-admin.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-help.php';
require_once ADS_PLUGIN_DIR . 'includes/class-ads-seed.php';

/**
 * Run activations: schema + capabilities.
 */
function ads_activate() {
	ADS_DB::migrate();
	ADS_Caps::install();
}
register_activation_hook(__FILE__, 'ads_activate');

/**
 * Bootstrap runtime hooks.
 */
function ads_boot() {
	ADS_DB::maybe_upgrade();
	ADS_Caps::ensure_roles();
	ADS_Admin::init();
	ADS_Help::init();
	ADS_REST::init();
	ADS_Public::init();
	ADS_Seed::init();
}
add_action('plugins_loaded', 'ads_boot');
