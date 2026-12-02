<?php
/**
 * WordPress admin UI: single «Расписание» menu with Russian subsections.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Admin menus and asset loading.
 */
class ADS_Admin {
	/**
	 * Init.
	 */
	public static function init() {
		add_action('admin_menu', array(__CLASS__, 'menu'));
		add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
	}

	/**
	 * Register menu tree.
	 */
	public static function menu() {
		add_menu_page(
			'Расписание',
			'Расписание',
			'ads_view_schedule_admin',
			'ads-schedule',
			array(__CLASS__, 'render_editor'),
			'dashicons-calendar-alt',
			3
		);
		add_submenu_page('ads-schedule', 'Редактор расписания', 'Редактор расписания', 'ads_edit_schedule', 'ads-schedule', array(__CLASS__, 'render_editor'));
		add_submenu_page('ads-schedule', 'Учебные группы', 'Учебные группы', 'ads_manage_directories', 'ads-groups', array(__CLASS__, 'render_dir_groups'));
		add_submenu_page('ads-schedule', 'Преподаватели', 'Преподаватели', 'ads_manage_directories', 'ads-teachers', array(__CLASS__, 'render_dir_teachers'));
		add_submenu_page('ads-schedule', 'Дисциплины', 'Дисциплины', 'ads_manage_directories', 'ads-subjects', array(__CLASS__, 'render_dir_subjects'));
		add_submenu_page('ads-schedule', 'Кабинеты', 'Кабинеты', 'ads_manage_directories', 'ads-rooms', array(__CLASS__, 'render_dir_rooms'));
		add_submenu_page('ads-schedule', 'Корпуса', 'Корпуса', 'ads_manage_directories', 'ads-buildings', array(__CLASS__, 'render_dir_buildings'));
		add_submenu_page('ads-schedule', 'Время занятий', 'Время занятий', 'ads_manage_directories', 'ads-periods', array(__CLASS__, 'render_periods'));
		add_submenu_page('ads-schedule', 'Учебный календарь', 'Учебный календарь', 'ads_manage_directories', 'ads-calendar', array(__CLASS__, 'render_calendar'));
		add_submenu_page('ads-schedule', 'Доступность', 'Доступность', 'ads_manage_directories', 'ads-availability', array(__CLASS__, 'render_availability'));
		add_submenu_page('ads-schedule', 'Замены', 'Замены', 'ads_manage_replacements', 'ads-replacements', array(__CLASS__, 'render_replacements'));
		add_submenu_page('ads-schedule', 'История', 'История', 'ads_view_schedule_admin', 'ads-history', array(__CLASS__, 'render_history'));
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function assets($hook) {
		$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ads_pages = array(
			'ads-schedule', 'ads-groups', 'ads-teachers', 'ads-subjects', 'ads-rooms',
			'ads-buildings', 'ads-periods', 'ads-calendar', 'ads-availability', 'ads-replacements', 'ads-history',
		);
		if (!in_array($page, $ads_pages, true)) {
			return;
		}
		wp_enqueue_style('ads-admin', ADS_PLUGIN_URL . 'assets/css/admin.css', array(), ADS_VERSION);
		wp_enqueue_script('ads-admin', ADS_PLUGIN_URL . 'assets/js/admin.js', array(), ADS_VERSION, true);
		wp_localize_script(
			'ads-admin',
			'ADS_ADMIN',
			array(
				'root' => esc_url_raw(rest_url('academy-dan/v1')),
				'nonce' => wp_create_nonce('wp_rest'),
				'page' => isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
	}

	/**
	 * Shared wrapper.
	 *
	 * @param string $title Title.
	 * @param string $panel Panel id for JS.
	 * @param string $extra Extra HTML.
	 */
	private static function shell($title, $panel, $extra = '') {
		if (!ADS_Caps::can('ads_view_schedule_admin')) {
			wp_die('Недостаточно прав.');
		}
		echo '<div class="wrap ads-wrap" data-ads-panel="' . esc_attr($panel) . '">';
		echo '<h1>' . esc_html($title) . '</h1>';
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div id="ads-app" class="ads-app"></div>';
		echo '</div>';
	}

	public static function render_editor() {
		self::shell('Редактор расписания', 'editor');
	}

	public static function render_dir_groups() {
		self::shell('Учебные группы', 'dir-groups');
	}

	public static function render_dir_teachers() {
		self::shell('Преподаватели', 'dir-teachers');
	}

	public static function render_dir_subjects() {
		self::shell('Дисциплины', 'dir-subjects');
	}

	public static function render_dir_rooms() {
		self::shell('Кабинеты', 'dir-rooms');
	}

	public static function render_dir_buildings() {
		self::shell('Корпуса', 'dir-buildings');
	}

	public static function render_periods() {
		self::shell('Время занятий', 'periods');
	}

	public static function render_calendar() {
		self::shell('Учебный календарь', 'calendar');
	}

	public static function render_availability() {
		self::shell('Доступность преподавателей и кабинетов', 'availability');
	}

	public static function render_replacements() {
		self::shell('Оперативные замены', 'replacements');
	}

	public static function render_history() {
		self::shell('История публикаций', 'history');
	}
}
