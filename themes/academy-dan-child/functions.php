<?php
/**
 * Academy Dan child theme bootstrap (Phase 1.6 visual shell).
 *
 * Branding and presentation only — schedule domain logic stays out of this layer.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$academy_dan_inc = get_stylesheet_directory() . '/inc';
require_once $academy_dan_inc . '/branding.php';
require_once $academy_dan_inc . '/demo-schedule.php';

/**
 * Theme supports and menus.
 */
add_action(
	'after_setup_theme',
	static function () {
		add_theme_support('title-tag');
		add_theme_support('post-thumbnails');
		add_theme_support(
			'html5',
			array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script')
		);
		add_theme_support('custom-logo', array(
			'height' => 80,
			'width' => 240,
			'flex-height' => true,
			'flex-width' => true,
		));

		register_nav_menus(
			array(
				'academy_primary' => __('Основное меню портала', 'academy-dan-child'),
				'academy_footer' => __('Меню в подвале', 'academy-dan-child'),
			)
		);
	}
);

/**
 * Enqueue design-system assets (local fonts/CSS/JS only — no CDN).
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		$dir = get_stylesheet_directory();
		$uri = get_stylesheet_directory_uri();
		// Theme Version + filemtime so Chrome does not keep a stale portal.js/CSS after hotfix.
		$ver = wp_get_theme()->get('Version');
		$asset_ver = static function ($relative) use ($dir, $ver) {
			$path = $dir . $relative;
			return $ver . '.' . (string) (is_readable($path) ? filemtime($path) : 0);
		};

		// Parent Kadence styles remain; child adds the portal shell.
		wp_enqueue_style(
			'academy-dan-tokens',
			$uri . '/assets/css/design-tokens.css',
			array(),
			$asset_ver('/assets/css/design-tokens.css')
		);
		wp_enqueue_style(
			'academy-dan-components',
			$uri . '/assets/css/components.css',
			array('academy-dan-tokens'),
			$asset_ver('/assets/css/components.css')
		);
		wp_enqueue_style(
			'academy-dan-layout',
			$uri . '/assets/css/layout.css',
			array('academy-dan-components'),
			$asset_ver('/assets/css/layout.css')
		);
		wp_enqueue_style(
			'academy-dan-schedule',
			$uri . '/assets/css/schedule-demo.css',
			array('academy-dan-layout'),
			$asset_ver('/assets/css/schedule-demo.css')
		);
		wp_enqueue_style(
			'academy-dan-child',
			get_stylesheet_uri(),
			array('academy-dan-schedule'),
			$asset_ver('/style.css')
		);

		wp_enqueue_script(
			'academy-dan-portal',
			$uri . '/assets/js/portal.js',
			array(),
			$asset_ver('/assets/js/portal.js'),
			true
		);
	},
	20
);

/**
 * Body class for portal chrome scoping.
 *
 * @param array<int, string> $classes Body classes.
 * @return array<int, string>
 */
add_filter(
	'body_class',
	static function ($classes) {
		$classes[] = 'academy-dan-portal';
		return $classes;
	}
);

/**
 * Demo/staging identity helper in document title.
 *
 * @param array<string, string> $parts Title parts.
 * @return array<string, string>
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

/**
 * Register page templates that live outside page-templates/ naming quirks.
 *
 * @param array<string, string> $templates Templates map.
 * @return array<string, string>
 */
add_filter(
	'theme_page_templates',
	static function ($templates) {
		$templates['page-templates/schedule-demo.php'] = __('Расписание (демо-интерфейс)', 'academy-dan-child');
		$templates['page-templates/portal-content.php'] = __('Контентная страница портала', 'academy-dan-child');
		return $templates;
	}
);

/**
 * Resolve custom page template paths from the child theme.
 *
 * @param string $template Template path.
 * @return string
 */
add_filter(
	'template_include',
	static function ($template) {
		if (!is_page()) {
			return $template;
		}
		$slug = get_page_template_slug();
		if (!$slug) {
			return $template;
		}
		$candidate = get_stylesheet_directory() . '/' . ltrim($slug, '/');
		if (is_readable($candidate)) {
			return $candidate;
		}
		return $template;
	}
);

/**
 * Render a fallback primary menu when no menu is assigned yet.
 */
function academy_dan_fallback_primary_menu() {
	$items = array(
		home_url('/') => __('Главная', 'academy-dan-child'),
		home_url('/raspisanie/') => __('Расписание', 'academy-dan-child'),
		home_url('/zameny/') => __('Замены', 'academy-dan-child'),
		home_url('/novosti/') => __('Новости', 'academy-dan-child'),
		home_url('/obyavleniya/') => __('Объявления', 'academy-dan-child'),
		home_url('/kontakty/') => __('Контакты', 'academy-dan-child'),
		home_url('/pomoshch/') => __('Помощь', 'academy-dan-child'),
	);
	echo '<ul>';
	foreach ($items as $url => $label) {
		printf(
			'<li><a href="%s">%s</a></li>',
			esc_url($url),
			esc_html($label)
		);
	}
	echo '</ul>';
}
