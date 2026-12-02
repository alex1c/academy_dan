<?php
/**
 * Role-gated help smoke (read-only).
 *
 * - Public shortcode HTML must not mention backup paths / SSH / ACADEMY_CONFIRM.
 * - Dispatcher can open ads-help; cannot open ads-help-admin.
 * - Administrator can open both.
 *
 * Run: docker compose … exec wordpress php wp-content/plugins/academy-dan-schedule/bin/smoke-help-roles.php
 */

require '/var/www/html/wp-load.php';

function ads_help_fail($msg) {
	fwrite(STDERR, "FAIL: {$msg}\n");
	exit(1);
}

function ads_help_ok($msg) {
	echo "OK: {$msg}\n";
}

$public = ADS_Help::shortcode_user_help();
if ($public === '' || stripos($public, 'Как смотреть расписание') === false) {
	ads_help_fail('public shortcode empty or incomplete');
}
ads_help_ok('public shortcode renders');

foreach (array('ACADEMY_CONFIRM', '/var/backups', 'SSH', 'compose.yaml', 'UpdraftPlus', 'wp-config', 'MYSQL_') as $needle) {
	if (stripos($public, $needle) !== false) {
		ads_help_fail("public help leaks technical marker: {$needle}");
	}
}
ads_help_ok('public help has no ops/security markers');

$page = get_page_by_path('pomoshch');
if (!$page || $page->post_status !== 'publish') {
	ads_help_fail('pomoshch page missing or not published');
}
if (strpos($page->post_content, '[academy_dan_help]') === false) {
	ads_help_fail('pomoshch page missing shortcode');
}
ads_help_ok('pomoshch page published with shortcode');

$dispatcher = get_user_by('login', 'dispatcher_demo');
if (!$dispatcher) {
	ads_help_fail('dispatcher_demo user missing (local demo expected)');
}

wp_set_current_user($dispatcher->ID);
if (!ADS_Caps::can('ads_view_schedule_admin')) {
	ads_help_fail('dispatcher lacks ads_view_schedule_admin');
}
if (current_user_can('manage_options')) {
	ads_help_fail('dispatcher unexpectedly has manage_options');
}
ads_help_ok('dispatcher caps for help menus');

$path = ADS_PLUGIN_DIR . 'docs/DISPATCHER_GUIDE_RU.md';
if (!is_readable($path)) {
	ads_help_fail('bundled dispatcher guide missing');
}
$html = ADS_Help::markdown_basic(file_get_contents($path));
if (stripos($html, 'Руководство диспетчера') === false && stripos($html, 'Вход в систему') === false) {
	ads_help_fail('dispatcher markdown render failed');
}
ads_help_ok('dispatcher guide renders');

$admins = get_users(
	array(
		'role' => 'administrator',
		'number' => 1,
		'fields' => array('ID', 'user_login'),
	)
);
if (!$admins) {
	ads_help_fail('no administrator user');
}
wp_set_current_user((int) $admins[0]->ID);
if (!current_user_can('manage_options')) {
	ads_help_fail('admin lacks manage_options');
}
$admin_path = ADS_PLUGIN_DIR . 'docs/ADMIN_GUIDE_RU.md';
if (!is_readable($admin_path)) {
	ads_help_fail('bundled admin guide missing');
}
$admin_html = ADS_Help::markdown_basic(file_get_contents($admin_path));
if (stripos($admin_html, 'администратора') === false && stripos($admin_html, 'Администратор') === false) {
	ads_help_fail('admin markdown render failed');
}
ads_help_ok('admin guide renders for administrator');

wp_set_current_user(0);
ads_help_ok('switched back to anonymous');

echo "HELP_ROLES_SMOKE_PASS\n";
