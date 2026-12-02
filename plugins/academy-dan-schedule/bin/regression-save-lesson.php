<?php
/**
 * Regression: saving a lesson must not treat the lesson id as the week id.
 *
 * WordPress REST merges JSON before URL params, so a body field "id" used to
 * overwrite the route week id and fail with "Неделя не найдена: {lesson id}".
 *
 * Uses an isolated future week and does not modify the owner's published weeks.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit(1);
}

// Refuse to pollute the owner's working database unless explicitly allowed.
if (getenv('ADS_ALLOW_WORKING_DB_TESTS') !== '1') {
	fwrite(
		STDERR,
		"Refusing regression-save-lesson on working DB. Use a disposable environment or set ADS_ALLOW_WORKING_DB_TESTS=1.\n"
	);
	exit(2);
}

function ads_reg_assert($cond, $msg) {
	if (!$cond) {
		throw new RuntimeException('ASSERT FAIL: ' . $msg);
	}
	echo "OK: {$msg}\n";
}

wp_set_current_user(1);

$calendar_id = ADS_Calendar::default_calendar_id();
$set_id = ADS_Calendar::default_period_set_id();
$week = ADS_Schedule::ensure_week($calendar_id, '2033-01-03', $set_id);
$draft = ADS_Schedule::ensure_draft((int) $week->id, null, 'create');
ads_reg_assert(!is_wp_error($draft), 'isolated draft');
$week = ADS_Schedule::get_week((int) $week->id);
$rev = (int) ADS_Schedule::get_version((int) $week->draft_version_id)->revision;

$groups = ADS_Directories::list_items('groups', array('active_only' => true));
$teachers = ADS_Directories::list_items('teachers', array('active_only' => true));
$subjects = ADS_Directories::list_items('subjects', array('active_only' => true));
$rooms = ADS_Directories::list_items('rooms', array('active_only' => true));
$periods = ADS_Calendar::periods_for_set($set_id);

$meteo = null;
foreach ($subjects as $subject) {
	if (str_contains($subject->name, 'Метеорология')) {
		$meteo = $subject;
		break;
	}
}
ads_reg_assert($meteo !== null, 'meteorology subject exists');

$created = ADS_Schedule::upsert_lesson(
	(int) $week->id,
	$rev,
	array(
		'day_index' => 0,
		'period_id' => (int) $periods[0]->id,
		'group_id' => (int) $groups[0]->id,
		'subject_id' => (int) $subjects[1]->id,
		'teacher_id' => (int) $teachers[0]->id,
		'room_id' => (int) $rooms[0]->id,
	)
);
ads_reg_assert(!is_wp_error($created), 'seed lesson on isolated week');
$lesson_id = (int) $created['lesson_id'];
$rev = (int) $created['revision'];

$probe = new WP_REST_Request('POST', '/academy-dan/v1/admin/weeks/' . (int) $week->id . '/lessons');
$probe->set_url_params(array('id' => (string) $week->id));
$probe->set_header('Content-Type', 'application/json');
$probe->set_body(wp_json_encode(array('id' => $lesson_id)));
ads_reg_assert((int) $probe['id'] === $lesson_id, 'core still prefers JSON id over the route id');
ads_reg_assert(ADS_REST::route_int($probe, 'id') === (int) $week->id, 'handler reads the week id from the URL');

$body = array(
	'id' => $lesson_id,
	'lesson_id' => $lesson_id,
	'revision' => $rev,
	'day_index' => 0,
	'period_id' => (int) $periods[0]->id,
	'group_id' => (int) $groups[0]->id,
	'subject_id' => (int) $meteo->id,
	'teacher_id' => (int) $teachers[12]->id,
	'room_id' => (int) $rooms[15]->id,
	'status' => 'planned',
);
$request = new WP_REST_Request('POST', '/academy-dan/v1/admin/weeks/' . (int) $week->id . '/lessons');
$request->set_url_params(array('id' => (string) $week->id));
$request->set_header('Content-Type', 'application/json');
$request->set_body(wp_json_encode($body));
$response = rest_do_request($request);
$data = $response->get_data();
ads_reg_assert(
	$response->get_status() === 200,
	'save existing lesson via REST, status ' . $response->get_status() . ' ' . (is_array($data) ? ($data['message'] ?? '') : '')
);
ads_reg_assert(empty($data['message']) || !str_contains((string) $data['message'], 'Неделя не найдена'), 'week id was not replaced by lesson id ' . $lesson_id);

global $wpdb;
$saved = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . ADS_DB::table('lessons') . ' WHERE id = %d', $lesson_id));
ads_reg_assert($saved && (int) $saved->subject_id === (int) $meteo->id, 'edited lesson kept the requested subject');
ads_reg_assert((int) $saved->version_id === (int) $week->draft_version_id, 'lesson stayed on the isolated draft');

$rev = (int) $data['revision'];
$add = new WP_REST_Request('POST', '/academy-dan/v1/admin/weeks/' . (int) $week->id . '/lessons');
$add->set_url_params(array('id' => (string) $week->id));
$add->set_header('Content-Type', 'application/json');
$add->set_body(
	wp_json_encode(
		array(
			'revision' => $rev,
			'day_index' => 0,
			'period_id' => (int) $periods[1]->id,
			'group_id' => (int) $groups[0]->id,
			'subject_id' => (int) $subjects[2]->id,
			'teacher_id' => (int) $teachers[3]->id,
			'room_id' => (int) $rooms[3]->id,
			'status' => 'planned',
		)
	)
);
$add_res = rest_do_request($add);
ads_reg_assert($add_res->get_status() === 200, 'add lesson via REST');
$new_id = (int) $add_res->get_data()['lesson_id'];
$rev = (int) $add_res->get_data()['revision'];

$del = new WP_REST_Request('DELETE', '/academy-dan/v1/admin/weeks/' . (int) $week->id . '/lessons/' . $new_id);
$del->set_url_params(array('id' => (string) $week->id, 'lesson_id' => (string) $new_id));
$del->set_header('Content-Type', 'application/json');
$del->set_body(wp_json_encode(array('revision' => $rev)));
$del_res = rest_do_request($del);
ads_reg_assert($del_res->get_status() === 200, 'delete lesson via REST');

// Monday replacement: day_index 0 must still locate the copied lesson.
// Publish stays on this isolated 2033 week and is withdrawn afterwards.
$rev = (int) $del_res->get_data()['revision'];
$published = ADS_Schedule::publish((int) $week->id, $rev);
ads_reg_assert(!is_wp_error($published), 'publish isolated week');

$replace = new WP_REST_Request('POST', '/academy-dan/v1/admin/weeks/' . (int) $week->id . '/replace');
$replace->set_url_params(array('id' => (string) $week->id));
$replace->set_header('Content-Type', 'application/json');
$replace->set_body(
	wp_json_encode(
		array(
			'lesson_id' => $lesson_id,
			'day_index' => 0,
			'period_id' => (int) $periods[0]->id,
			'group_id' => (int) $groups[0]->id,
			'change_type' => 'room',
			'room_id' => (int) $rooms[20]->id,
			'reason' => 'regression monday',
		)
	)
);
$replace_res = rest_do_request($replace);
$replace_data = $replace_res->get_data();
ads_reg_assert(
	$replace_res->get_status() === 200,
	'monday replacement via REST, status ' . $replace_res->get_status() . ' ' . (is_array($replace_data) ? ($replace_data['message'] ?? '') : '')
);
ads_reg_assert(
	empty($replace_data['message']) || !str_contains((string) $replace_data['message'], 'не найдено'),
	'monday lesson was found after copy'
);

// Keep the isolated week out of the public portal.
$wpdb->update(
	ADS_DB::table('weeks'),
	array(
		'published_version_id' => null,
		'draft_version_id' => null,
		'updated_at' => ADS_DB::now(),
	),
	array('id' => (int) $week->id),
	array('%s', '%s', '%s'),
	array('%d')
);
$wpdb->query(
	$wpdb->prepare(
		'UPDATE ' . ADS_DB::table('schedule_versions') . " SET status = 'archived', updated_at = %s WHERE week_id = %d AND status = 'published'",
		ADS_DB::now(),
		(int) $week->id
	)
);

echo "REGRESSION SAVE LESSON PASSED\n";
