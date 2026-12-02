<?php
/**
 * Regression: a required-room conflict names the lesson, the room and the allowed rooms.
 *
 * Uses an isolated week and removes the rows it creates. The owner's draft is not touched.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit(1);
}

function ads_room_assert($cond, $msg) {
	if (!$cond) {
		throw new RuntimeException('ASSERT FAIL: ' . $msg);
	}
	echo "OK: {$msg}\n";
}

wp_set_current_user(1);

$calendar_id = ADS_Calendar::default_calendar_id();
$set_id = ADS_Calendar::default_period_set_id();
$week = ADS_Schedule::ensure_week($calendar_id, '2034-08-06', $set_id);
$draft = ADS_Schedule::ensure_draft((int) $week->id, null, 'create');
ads_room_assert(!is_wp_error($draft), 'isolated draft');

$subject_id = ADS_Directories::create(
	'subjects',
	array(
		'code' => 'REG-ROOM-' . wp_rand(1000, 9999),
		'name' => 'Регрессия кабинетов',
		'is_active' => 1,
	)
);
$rooms = ADS_Directories::list_items('rooms', array('active_only' => true));
ads_room_assert(count($rooms) >= 2, 'two rooms exist');
ADS_Directories::set_subject_rooms(
	$subject_id,
	array(
		array('room_id' => (int) $rooms[0]->id, 'constraint_type' => 'required'),
	)
);

$groups = ADS_Directories::list_items('groups', array('active_only' => true));
$teachers = ADS_Directories::list_items('teachers', array('active_only' => true));
$periods = ADS_Calendar::periods_for_set($set_id);
$week = ADS_Schedule::get_week((int) $week->id);
$rev = (int) ADS_Schedule::get_version((int) $week->draft_version_id)->revision;
$saved = ADS_Schedule::upsert_lesson(
	(int) $week->id,
	$rev,
	array(
		'day_index' => 0,
		'period_id' => (int) $periods[0]->id,
		'group_id' => (int) $groups[0]->id,
		'subject_id' => $subject_id,
		'teacher_id' => (int) $teachers[0]->id,
		'room_id' => (int) $rooms[1]->id,
	)
);
ads_room_assert(!is_wp_error($saved), 'lesson saved into draft despite the constraint');
$report = ADS_Conflicts::check_version((int) $week->draft_version_id, (int) $week->id);
ads_room_assert(count($report['blocking']) === 1, 'one blocking conflict');
$item = $report['blocking'][0];
ads_room_assert($item['code'] === 'required_room', 'code is required_room');
ads_room_assert(str_contains($item['message'], 'Регрессия кабинетов'), 'message names the subject');
ads_room_assert(str_contains($item['message'], $rooms[1]->code), 'message names the assigned room');
ads_room_assert(str_contains($item['message'], $rooms[0]->code), 'message names the allowed room');
ads_room_assert($item['lesson']['pair_no'] === (int) $periods[0]->pair_no, 'lesson ref has the pair number');
ads_room_assert($item['allowed_rooms'][0] === $rooms[0]->code, 'allowed room list is present');

global $wpdb;
$wpdb->delete(ADS_DB::table('lessons'), array('version_id' => (int) $week->draft_version_id), array('%d'));
ADS_Directories::deactivate('subjects', $subject_id, true);
$gone = ADS_Directories::get('subjects', $subject_id);
ads_room_assert(!$gone, 'unused regression subject was deleted');

echo "REGRESSION REQUIRED ROOM PASSED\n";
