<?php
/**
 * Isolated public-ops checks on a disposable future week.
 * Requires ADS_ALLOW_WORKING_DB_TESTS=1 and deletes the week afterwards.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit(1);
}
if (getenv('ADS_ALLOW_WORKING_DB_TESTS') !== '1') {
	fwrite(STDERR, "Set ADS_ALLOW_WORKING_DB_TESTS=1 for isolated public ops test.\n");
	exit(2);
}

function ads_iso_assert($cond, $msg) {
	if (!$cond) {
		throw new RuntimeException('ASSERT FAIL: ' . $msg);
	}
	echo "OK: {$msg}\n";
}

wp_set_current_user(1);
$calendar_id = ADS_Calendar::default_calendar_id();
$set_id = ADS_Calendar::default_period_set_id();
$week_start = '2035-06-04'; // Monday
$week = ADS_Schedule::ensure_week($calendar_id, $week_start, $set_id);
$week_id = (int) $week->id;
$week_start = $week->week_start; // normalized Monday from engine

$groups = ADS_Directories::list_items('groups', array('active_only' => true));
$teachers = ADS_Directories::list_items('teachers', array('active_only' => true));
$subjects = ADS_Directories::list_items('subjects', array('active_only' => true));
$rooms = ADS_Directories::list_items('rooms', array('active_only' => true));
$periods = ADS_Calendar::periods_for_set($set_id);

$draft = ADS_Schedule::ensure_draft($week_id, null, 'create');
ads_iso_assert(!is_wp_error($draft), 'draft');
$week = ADS_Schedule::get_week($week_id);
$ver = ADS_Schedule::get_version((int) $week->draft_version_id);
$rev = (int) $ver->revision;
foreach (ADS_Schedule::get_lessons((int) $ver->id) as $existing) {
	ADS_Schedule::delete_lesson($week_id, $rev, (int) $existing->id);
	$rev = (int) ADS_Schedule::get_version((int) ADS_Schedule::get_week($week_id)->draft_version_id)->revision;
}

$g1 = (int) $groups[0]->id;
$g2 = (int) $groups[1]->id;
$t1 = (int) $teachers[0]->id;
$t2 = (int) $teachers[1]->id;
$t3 = (int) $teachers[2]->id;
$s1 = (int) $subjects[1]->id;
$r1 = (int) $rooms[0]->id;
$r2 = (int) $rooms[1]->id;
$r3 = (int) $rooms[2]->id;
$p1 = (int) $periods[0]->id;

$r_a = ADS_Schedule::upsert_lesson(
	$week_id,
	$rev,
	array(
		'day_index' => 0,
		'period_id' => $p1,
		'group_id' => $g1,
		'subject_id' => $s1,
		'teacher_id' => $t1,
		'room_id' => $r1,
	)
);
ads_iso_assert(!is_wp_error($r_a), 'lesson1 ' . (is_wp_error($r_a) ? $r_a->get_error_message() : ''));
$rev = (int) $r_a['revision'];
$r_b = ADS_Schedule::upsert_lesson(
	$week_id,
	$rev,
	array(
		'day_index' => 0,
		'period_id' => $p1,
		'group_id' => $g2,
		'subject_id' => $s1,
		'teacher_id' => $t2,
		'room_id' => $r2,
	)
);
ads_iso_assert(!is_wp_error($r_b), 'lesson2');
$rev = (int) $r_b['revision'];
$pub = ADS_Schedule::publish($week_id, $rev);
ads_iso_assert(!is_wp_error($pub), 'publish ' . (is_wp_error($pub) ? $pub->get_error_message() : ''));

$week = ADS_Schedule::get_week($week_id);
$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
$target = null;
foreach ($lessons as $l) {
	if ((int) $l->group_id === $g1) {
		$target = $l;
		break;
	}
}

$rep_t = ADS_Schedule::apply_replacement(
	$week_id,
	array(
		'lesson_id' => (int) $target->id,
		'day_index' => 0,
		'period_id' => $p1,
		'group_id' => $g1,
		'change_type' => 'teacher',
		'teacher_id' => $t3,
		'reason' => 'private illness',
	)
);
ads_iso_assert(!is_wp_error($rep_t), 'teacher replace ' . (is_wp_error($rep_t) ? $rep_t->get_error_message() : ''));

$payload = ADS_Public::schedule_payload(array());
$week_dto = null;
foreach ($payload['weeks'] as $w) {
	if ($w['start'] === $week_start) {
		$week_dto = $w;
		break;
	}
}
ads_iso_assert($week_dto !== null, 'isolated week in public DTO');
$day0 = $week_dto['days'][0]['lessons'];
$for_t1 = ADS_Public::filter_lessons_for_entity($day0, 'teachers', (string) $t1);
$for_t3 = ADS_Public::filter_lessons_for_entity($day0, 'teachers', (string) $t3);
ads_iso_assert(count($for_t1) === 0, 'old teacher schedule empty for replaced slot');
ads_iso_assert(count($for_t3) === 1, 'new teacher has the lesson');

$week = ADS_Schedule::get_week($week_id);
$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
foreach ($lessons as $l) {
	if ((int) $l->group_id === $g1) {
		$target = $l;
		break;
	}
}
$rep_r = ADS_Schedule::apply_replacement(
	$week_id,
	array(
		'lesson_id' => (int) $target->id,
		'day_index' => 0,
		'period_id' => $p1,
		'group_id' => $g1,
		'change_type' => 'room',
		'room_id' => $r3,
		'reason' => 'private room',
	)
);
ads_iso_assert(!is_wp_error($rep_r), 'room replace ' . (is_wp_error($rep_r) ? $rep_r->get_error_message() : ''));

$payload = ADS_Public::schedule_payload(array());
foreach ($payload['weeks'] as $w) {
	if ($w['start'] === $week_start) {
		$week_dto = $w;
		break;
	}
}
$day0 = $week_dto['days'][0]['lessons'];
$for_r1 = ADS_Public::filter_lessons_for_entity($day0, 'rooms', (string) $r1);
$for_r3 = ADS_Public::filter_lessons_for_entity($day0, 'rooms', (string) $r3);
ads_iso_assert(count($for_r1) === 0, 'old room empty for replaced slot');
ads_iso_assert(count($for_r3) === 1, 'new room has the lesson');

$cards = ADS_Public::replacements_payload(array('limit' => 50));
$match = null;
$lesson_date = wp_date('d.m.Y', strtotime($week_start));
foreach ($cards as $card) {
	if ($card['group'] === $groups[0]->name && $card['date'] === $lesson_date) {
		$match = $card;
		break;
	}
}
ads_iso_assert($match !== null, 'merged live card present');
ads_iso_assert(
	strpos($match['detail'], 'преподаватель') !== false && strpos($match['detail'], 'кабинет') !== false,
	'card merges teacher+room'
);
ads_iso_assert(strpos(wp_json_encode($match), 'private') === false, 'no private reason');

$hist = ADS_Schedule::list_replacements(array('week_id' => $week_id));
ads_iso_assert(!empty($hist[0]['can_undo']), 'undo available');
$undo = ADS_Schedule::undo_replacement($week_id, (int) $hist[0]['id'], false);
ads_iso_assert(!is_wp_error($undo), 'undo ' . (is_wp_error($undo) ? $undo->get_error_message() : ''));

global $wpdb;
$prefix = $wpdb->prefix . 'ads_';
$vids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$prefix}schedule_versions WHERE week_id=%d", $week_id));
if ($vids) {
	$in = implode(',', array_map('intval', $vids));
	$wpdb->query("DELETE FROM {$prefix}change_log WHERE version_id IN ({$in})");
	$wpdb->query("DELETE FROM {$prefix}lessons WHERE version_id IN ({$in})");
	$wpdb->query("DELETE FROM {$prefix}schedule_versions WHERE week_id={$week_id}");
}
$wpdb->delete("{$prefix}weeks", array('id' => $week_id), array('%d'));
$wpdb->delete("{$prefix}audit_log", array('entity_type' => 'week', 'entity_id' => $week_id), array('%s', '%d'));
$left = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}weeks WHERE id=%d", $week_id));
ads_iso_assert($left === 0, 'isolated week removed');
$owner = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}weeks WHERE week_start='2026-11-30'");
ads_iso_assert($owner === 1, 'owner week intact');

echo "PUBLIC_OPS_ISOLATED_PASS\n";
