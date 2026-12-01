<?php
/**
 * Academy Dan wp-config extras loaded by the official image via WORDPRESS_CONFIG_EXTRA.
 * Kept as a bind-mounted file so Compose does not interpolate PHP `$` variables.
 *
 * @package AcademyDan
 */

// Configurable home/site URLs from container environment.
if (!defined('WP_HOME') && getenv('WP_HOME')) {
	define('WP_HOME', getenv('WP_HOME'));
}
if (!defined('WP_SITEURL') && getenv('WP_SITEURL')) {
	define('WP_SITEURL', getenv('WP_SITEURL'));
}
if (!defined('WP_ENVIRONMENT_TYPE') && getenv('WP_ENVIRONMENT_TYPE')) {
	define('WP_ENVIRONMENT_TYPE', getenv('WP_ENVIRONMENT_TYPE'));
}

// Disable theme/plugin PHP file editor in wp-admin.
if (!defined('DISALLOW_FILE_EDIT')) {
	define('DISALLOW_FILE_EDIT', true);
}

/*
 * Debug defaults for server-oriented compose.yaml.
 * compose.local.yaml may still set WORDPRESS_DEBUG / override via a different mount later;
 * display stays off to avoid leaking errors to clients.
 */
if (!defined('WP_DEBUG')) {
	define('WP_DEBUG', false);
}
if (!defined('WP_DEBUG_DISPLAY')) {
	define('WP_DEBUG_DISPLAY', false);
}
if (!defined('WP_DEBUG_LOG')) {
	define('WP_DEBUG_LOG', false);
}
@ini_set('display_errors', '0');

/*
 * Trust X-Forwarded-Proto only in this topology: WordPress is bound to loopback
 * and the sole expected client is the host Apache reverse proxy.
 */
if (
	isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
	&& $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'
) {
	$_SERVER['HTTPS'] = 'on';
}

// Force SSL admin when running behind HTTPS on the server compose file.
// Local overlay sets ACADEMY_FORCE_SSL_ADMIN=0.
$forceSslAdmin = getenv('ACADEMY_FORCE_SSL_ADMIN');
if ($forceSslAdmin === false || $forceSslAdmin === '') {
	$forceSslAdmin = '1';
}
if (!defined('FORCE_SSL_ADMIN')) {
	define('FORCE_SSL_ADMIN', $forceSslAdmin === '1');
}

date_default_timezone_set('Europe/Moscow');
