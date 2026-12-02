<?php
/**
 * Ensure public «Помощь» page + menu item exist (local/demo seed helper).
 *
 * Does not mutate schedule weeks.
 */

require '/var/www/html/wp-load.php';

if (!function_exists('wp_insert_post')) {
	fwrite(STDERR, "WordPress bootstrap failed\n");
	exit(1);
}

$slug = 'pomoshch';
$existing = get_page_by_path($slug);
$content = "<p>Краткая инструкция по просмотру расписания.</p>\n[academy_dan_help]";

if ($existing) {
	wp_update_post(
		array(
			'ID' => $existing->ID,
			'post_title' => 'Помощь',
			'post_content' => $content,
			'post_status' => 'publish',
		)
	);
	$page_id = (int) $existing->ID;
	echo "updated-help-page:{$page_id}\n";
} else {
	$page_id = (int) wp_insert_post(
		array(
			'post_type' => 'page',
			'post_name' => $slug,
			'post_title' => 'Помощь',
			'post_content' => $content,
			'post_status' => 'publish',
		),
		true
	);
	if (is_wp_error($page_id) || $page_id <= 0) {
		fwrite(STDERR, "create failed\n");
		exit(1);
	}
	echo "created-help-page:{$page_id}\n";
}

update_post_meta($page_id, '_wp_page_template', 'page-templates/portal-content.php');

$menus = wp_get_nav_menus();
$menu_id = 0;
foreach ($menus as $menu) {
	if (false !== stripos($menu->name, 'Academy Portal')) {
		$menu_id = (int) $menu->term_id;
		break;
	}
}

if ($menu_id > 0) {
	$items = wp_get_nav_menu_items($menu_id);
	$has = false;
	if ($items) {
		foreach ($items as $item) {
			if ((int) $item->object_id === $page_id) {
				$has = true;
				break;
			}
		}
	}
	if (!$has) {
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title' => 'Помощь',
				'menu-item-object' => 'page',
				'menu-item-object-id' => $page_id,
				'menu-item-type' => 'post_type',
				'menu-item-status' => 'publish',
			)
		);
		echo "menu-item-added\n";
	} else {
		echo "menu-item-exists\n";
	}
} else {
	echo "menu-missing\n";
}

echo "done\n";
