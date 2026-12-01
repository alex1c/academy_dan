<?php
/**
 * Organization branding helpers — editable via WP settings, not hard-coded schedule logic.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Return configurable branding values with safe demo defaults.
 *
 * @return array<string, string>
 */
function academy_dan_branding() {
	$defaults = array(
		'org_short' => 'СПб МТА им. адм. Д. Н. Сенявина',
		'org_short_mobile' => 'СПб МТА',
		'org_full' => 'Санкт-Петербургская Морская техническая академия имени адмирала Д. Н. Сенявина',
		'portal_name' => 'Портал расписания',
		'tagline' => 'Оперативная информация для студентов и преподавателей',
		'official_url' => 'https://spbmta.com/',
		'phone' => '+7 (812) 620-87-08',
		'email' => 'info.spbmta@obr.gov.spb.ru',
		'demo_notice' => 'Демонстрационная площадка портала. Не является официальным сайтом академии. Демонстрационное расписание не является официальным расписанием.',
	);

	/**
	 * Allow mu-plugins / future settings screens to override branding.
	 *
	 * @param array<string, string> $defaults Branding map.
	 */
	return apply_filters('academy_dan_branding', $defaults);
}

/**
 * URL to the temporary maritime mark (not an official emblem).
 *
 * @return string
 */
function academy_dan_mark_url() {
	return get_stylesheet_directory_uri() . '/assets/img/mark.svg';
}
