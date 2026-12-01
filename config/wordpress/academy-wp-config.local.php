<?php
/**
 * Local development wp-config extras (used with compose.local.yaml).
 *
 * @package AcademyDan
 */

if (!defined('WP_HOME') && getenv('WP_HOME')) {
	define('WP_HOME', getenv('WP_HOME'));
}
if (!defined('WP_SITEURL') && getenv('WP_SITEURL')) {
	define('WP_SITEURL', getenv('WP_SITEURL'));
}
if (!defined('WP_ENVIRONMENT_TYPE') && getenv('WP_ENVIRONMENT_TYPE')) {
	define('WP_ENVIRONMENT_TYPE', getenv('WP_ENVIRONMENT_TYPE'));
}

if (!defined('DISALLOW_FILE_EDIT')) {
	define('DISALLOW_FILE_EDIT', true);
}

/* Local: log errors to file, never print to HTTP clients. */
if (!defined('WP_DEBUG')) {
	define('WP_DEBUG', true);
}
if (!defined('WP_DEBUG_DISPLAY')) {
	define('WP_DEBUG_DISPLAY', false);
}
if (!defined('WP_DEBUG_LOG')) {
	define('WP_DEBUG_LOG', true);
}
@ini_set('display_errors', '0');

if (
	isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
	&& $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'
) {
	$_SERVER['HTTPS'] = 'on';
}

if (!defined('FORCE_SSL_ADMIN')) {
	define('FORCE_SSL_ADMIN', false);
}

date_default_timezone_set('Europe/Moscow');
