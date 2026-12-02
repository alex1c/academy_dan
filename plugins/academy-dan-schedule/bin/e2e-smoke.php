<?php
/**
 * CLI smoke checks for schedule P1 invariants (run via wp eval-file).
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run via WP-CLI eval-file inside WordPress.\n");
	exit(1);
}

// Refuse to pollute the owner's working database unless explicitly allowed.
// Prefer disposable WordPress / compose projects for automated schedule tests.
if (getenv('ADS_ALLOW_WORKING_DB_TESTS') !== '1') {
	fwrite(
		STDERR,
		"Refusing e2e-smoke on working DB. Use a disposable environment or set ADS_ALLOW_WORKING_DB_TESTS=1.\n"
	);
	exit(2);
}

function ads_e2e_assert($cond, $msg) {
	if (!$cond) {
		throw new RuntimeException('ASSERT FAIL: ' . $msg);
	}
	echo "OK: {$msg}\n";
}

$calendar_id = ADS_Calendar::default_calendar_id();
$set_id = ADS_Calendar::default_period_set_id();
ads_e2e_assert($set_id > 0, 'period set exists');

// Isolate on a far future week to avoid colliding with demo seed week.
$week_start = '2030-01-06'; // Monday
$week = ADS_Schedule::ensure_week($calendar_id, $week_start, $set_id);
$groups = ADS_Directories::list_items('groups', array('active_only' => true));
$teachers = ADS_Directories::list_items('teachers', array('active_only' => true));
$subjects = ADS_Directories::list_items('subjects', array('active_only' => true));
$rooms = ADS_Directories::list_items('rooms', array('active_only' => true));
$periods = ADS_Calendar::periods_for_set($set_id);
ads_e2e_assert(count($groups) >= 2 && count($teachers) >= 3 && count($rooms) >= 2 && count($periods) >= 1, 'directories available');

// Reset draft.
ADS_Schedule::reset_draft_from_published((int) $week->id);
$week = ADS_Schedule::get_week((int) $week->id);
if (!$week->draft_version_id) {
	$d = ADS_Schedule::ensure_draft((int) $week->id);
	ads_e2e_assert(!is_wp_error($d), 'draft created');
}
$week = ADS_Schedule::get_week((int) $week->id);
$draft = ADS_Schedule::get_version((int) $week->draft_version_id);
$rev = (int) $draft->revision;

// Clear lessons.
foreach (ADS_Schedule::get_lessons((int) $draft->id) as $l) {
	ADS_Schedule::delete_lesson((int) $week->id, $rev, (int) $l->id);
	$draft = ADS_Schedule::get_version((int) $week->draft_version_id);
	$rev = (int) $draft->revision;
}

$r1 = ADS_Schedule::upsert_lesson(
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
ads_e2e_assert(!is_wp_error($r1), 'lesson 1 saved');
$rev = (int) $r1['revision'];

// Conflict: same teacher same slot different group.
$r2 = ADS_Schedule::upsert_lesson(
	(int) $week->id,
	$rev,
	array(
		'day_index' => 0,
		'period_id' => (int) $periods[0]->id,
		'group_id' => (int) $groups[1]->id,
		'subject_id' => (int) $subjects[1]->id,
		'teacher_id' => (int) $teachers[0]->id,
		'room_id' => (int) $rooms[1]->id,
	)
);
ads_e2e_assert(!is_wp_error($r2), 'conflicting lesson saved to draft');
$rev = (int) $r2['revision'];
ads_e2e_assert(!empty($r2['conflicts']['blocking']), 'conflict detected on save');

// Fix conflict.
$r3 = ADS_Schedule::upsert_lesson(
	(int) $week->id,
	$rev,
	array(
		'id' => (int) $r2['lesson_id'],
		'day_index' => 0,
		'period_id' => (int) $periods[0]->id,
		'group_id' => (int) $groups[1]->id,
		'subject_id' => (int) $subjects[1]->id,
		'teacher_id' => (int) $teachers[1]->id,
		'room_id' => (int) $rooms[1]->id,
	)
);
ads_e2e_assert(!is_wp_error($r3), 'conflict fixed');
$rev = (int) $r3['revision'];

// Stale revision rejected.
$stale = ADS_Schedule::upsert_lesson(
	(int) $week->id,
	$rev - 1,
	array(
		'day_index' => 1,
		'period_id' => (int) $periods[0]->id,
		'group_id' => (int) $groups[0]->id,
		'subject_id' => (int) $subjects[1]->id,
		'teacher_id' => (int) $teachers[0]->id,
		'room_id' => (int) $rooms[0]->id,
	)
);
ads_e2e_assert(is_wp_error($stale) && (int) $stale->get_error_data()['status'] === 409, 'stale revision → 409');

$pub = ADS_Schedule::publish((int) $week->id, $rev);
ads_e2e_assert(!is_wp_error($pub), 'publish ok');
$week = ADS_Schedule::get_week((int) $week->id);
$snap = ADS_Schedule::get_snapshot((int) $week->published_version_id);
ads_e2e_assert(!empty($snap['lessons']), 'snapshot stored');

$old_name = $snap['lessons'][0]['teacher_name'];
$tid = (int) $snap['lessons'][0]['teacher_id'];
ADS_Directories::update('teachers', $tid, array('full_name' => 'ПЕРЕИМЕНОВАННЫЙ ДЛЯ ТЕСТА'));
$snap2 = ADS_Schedule::get_snapshot((int) $week->published_version_id);
ads_e2e_assert($snap2['lessons'][0]['teacher_name'] === $old_name, 'P1-1 rename does not alter snapshot');
// restore name
ADS_Directories::update('teachers', $tid, array('full_name' => $old_name));

// Replacement creates new published version.
$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
$prev_pub = (int) $week->published_version_id;
$rep = ADS_Schedule::apply_replacement(
	(int) $week->id,
	array(
		'lesson_id' => (int) $lessons[0]->id,
		'change_type' => 'teacher',
		'teacher_id' => (int) $teachers[2]->id,
		'reason' => 'e2e',
	)
);
ads_e2e_assert(!is_wp_error($rep), 'replacement published: ' . (is_wp_error($rep) ? $rep->get_error_message() : ''));
$week = ADS_Schedule::get_week((int) $week->id);
ads_e2e_assert((int) $week->published_version_id !== $prev_pub, 'new published version after replacement');

// Stale draft cannot publish over replacement.
$draft2 = ADS_Schedule::ensure_draft((int) $week->id);
ads_e2e_assert(!is_wp_error($draft2), 'draft after replacement');
$week = ADS_Schedule::get_week((int) $week->id);
ads_e2e_assert(!empty($week->draft_version_id), 'draft pointer set');
// Force stale source by pointing at pre-replacement publication.
global $wpdb;
$wpdb->update(
	ADS_DB::table('schedule_versions'),
	array('source_published_version_id' => $prev_pub),
	array('id' => (int) $week->draft_version_id)
);
$d = ADS_Schedule::get_version((int) $week->draft_version_id);
ads_e2e_assert((int) $d->source_published_version_id === (int) $prev_pub, 'draft source forced stale');
ads_e2e_assert((int) $d->source_published_version_id !== (int) $week->published_version_id, 'draft source != current pub');
$bad = ADS_Schedule::publish((int) $week->id, (int) $d->revision);
$bad_data = is_wp_error($bad) ? $bad->get_error_data() : array();
ads_e2e_assert(is_wp_error($bad) && !empty($bad_data['stale_draft']), 'stale draft blocked after replacement');

$payload = ADS_Public::schedule_payload(array());
ads_e2e_assert(isset($payload['source']) && $payload['source'] === 'academy-dan-schedule', 'public DTO from plugin');
ads_e2e_assert(!empty($payload['weeks']), 'public weeks present');

echo "ALL E2E SMOKE CHECKS PASSED\n";
