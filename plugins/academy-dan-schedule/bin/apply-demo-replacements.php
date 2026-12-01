<?php
/**
 * Apply two conflict-safe demo replacements on the latest published week.
 *
 * @package AcademyDanSchedule
 */

$weeks = ADS_Schedule::list_weeks(ADS_Calendar::default_calendar_id());
if (!$weeks) {
	fwrite(STDERR, "No weeks\n");
	exit(1);
}
$week = $weeks[0];
if (!$week->published_version_id) {
	fwrite(STDERR, "No publication\n");
	exit(1);
}

$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
$teachers = ADS_Directories::list_items('teachers', array('active_only' => true));
$rooms = ADS_Directories::list_items('rooms', array('active_only' => true));

$l0 = $lessons[0];
$busy_t = array();
$busy_r = array();
foreach ($lessons as $l) {
	if ((int) $l->day_index !== (int) $l0->day_index || (int) $l->period_id !== (int) $l0->period_id) {
		continue;
	}
	if ($l->status === 'cancelled') {
		continue;
	}
	$busy_t[ (int) $l->teacher_id ] = 1;
	$busy_r[ (int) $l->room_id ] = 1;
}
$free_t = null;
foreach ($teachers as $t) {
	if (empty($busy_t[ (int) $t->id ])) {
		$free_t = (int) $t->id;
		break;
	}
}
$r1 = ADS_Schedule::apply_replacement(
	(int) $week->id,
	array(
		'lesson_id' => (int) $l0->id,
		'change_type' => 'teacher',
		'teacher_id' => $free_t,
		'reason' => 'Демо-замена преподавателя',
	)
);
echo is_wp_error($r1) ? ('R1 ERR ' . $r1->get_error_message() . "\n") : ("R1 OK\n");

$week = ADS_Schedule::get_week((int) $week->id);
$lessons = ADS_Schedule::get_lessons((int) $week->published_version_id);
$l1 = $lessons[1];
$busy_r = array();
foreach ($lessons as $l) {
	if ((int) $l->day_index !== (int) $l1->day_index || (int) $l->period_id !== (int) $l1->period_id) {
		continue;
	}
	if ($l->status === 'cancelled') {
		continue;
	}
	$busy_r[ (int) $l->room_id ] = 1;
}
$free_r = null;
foreach ($rooms as $r) {
	if (empty($busy_r[ (int) $r->id ])) {
		$free_r = (int) $r->id;
		break;
	}
}
$r2 = ADS_Schedule::apply_replacement(
	(int) $week->id,
	array(
		'lesson_id' => (int) $l1->id,
		'change_type' => 'room',
		'room_id' => $free_r,
		'reason' => 'Демо-замена кабинета',
	)
);
echo is_wp_error($r2) ? ('R2 ERR ' . $r2->get_error_message() . "\n") : ("R2 OK\n");
