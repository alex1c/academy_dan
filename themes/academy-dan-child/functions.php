<?php
/**
 * Academy Dan child theme bootstrap.
 *
 * Loads after Kadence. Keep schedule/domain logic out of this file —
 * branding and presentation only.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Enqueue child styles. Kadence relies mainly on global styles; keep this light.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_style(
			'academy-dan-child',
			get_stylesheet_uri(),
			array(),
			wp_get_theme()->get('Version')
		);
	},
	20
);

/**
 * Demo/staging identity helper: discourage presenting the site as official
 * until branding is approved. Editors can change the tagline in Settings.
 */
add_filter(
	'document_title_parts',
	static function ($parts) {
		$env = getenv('WP_ENVIRONMENT_TYPE') ?: '';
		if ($env !== '' && $env !== 'production' && empty($parts['tagline'])) {
			$parts['tagline'] = 'Демонстрационная площадка';
		}
		return $parts;
	}
);
