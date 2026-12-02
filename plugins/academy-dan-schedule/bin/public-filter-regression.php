<?php
/**
 * Read-only regression: public schedule filters by stable entity ids.
 *
 * Does not write to the database. Safe on the owner working portal.
 *
 * Run: wp eval-file wp-content/plugins/academy-dan-schedule/bin/public-filter-regression.php
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run via WP-CLI eval-file inside WordPress.\n");
	exit(1);
}

function ads_pub_assert($cond, $msg) {
	if (!$cond) {
		throw new RuntimeException('ASSERT FAIL: ' . $msg);
	}
	echo "OK: {$msg}\n";
}

$payload = ADS_Public::schedule_payload(array('view' => 'groups', 'entity' => '1'));
ads_pub_assert(!empty($payload['weeks']), 'published week present');
$week = $payload['weeks'][0];
$all = array();
foreach ($week['days'] as $day) {
	foreach ($day['lessons'] as $lesson) {
		$all[] = $lesson;
		ads_pub_assert(isset($lesson['group_id'], $lesson['teacher_id'], $lesson['room_id']), 'lesson exposes stable ids');
		ads_pub_assert(!isset($lesson['entities']), 'mixed entities[] bag removed from DTO');
	}
}
ads_pub_assert(count($all) > 0, 'lessons exist');

$samples = array(
	'groups' => array(),
	'teachers' => array(),
	'rooms' => array(),
);
foreach ($all as $lesson) {
	if (count($samples['groups']) < 3 && !isset($samples['groups'][$lesson['group_id']])) {
		$samples['groups'][$lesson['group_id']] = $lesson['group'];
	}
	if (count($samples['teachers']) < 3 && !isset($samples['teachers'][$lesson['teacher_id']])) {
		$samples['teachers'][$lesson['teacher_id']] = $lesson['teacher'];
	}
	if (count($samples['rooms']) < 3 && !isset($samples['rooms'][$lesson['room_id']])) {
		$samples['rooms'][$lesson['room_id']] = $lesson['room'];
	}
}

foreach ($samples as $view => $map) {
	ads_pub_assert(count($map) >= 3, $view . ' has 3 sample entities');
	foreach ($map as $id => $label) {
		$filtered = ADS_Public::filter_lessons_for_entity($all, $view, (string) $id);
		ads_pub_assert(count($filtered) > 0, "{$view} #{$id} ({$label}) has lessons");
		foreach ($filtered as $lesson) {
			$field = $view === 'teachers' ? 'teacher_id' : ($view === 'rooms' ? 'room_id' : 'group_id');
			ads_pub_assert((string) $lesson[$field] === (string) $id, "{$view} filter keeps only #{$id}");
		}
		// Negative: teacher view must not include foreign teachers via group/room id collision.
		if ($view === 'teachers') {
			foreach ($filtered as $lesson) {
				ads_pub_assert((string) $lesson['teacher_id'] === (string) $id, 'no cross-entity teacher leak');
			}
		}
	}
}

// Synthetic collision case that reproduced owner bug (id 12 in all three fields).
$synthetic = array(
	array('pair' => 1, 'title' => 'A', 'group_id' => '12', 'teacher_id' => '12', 'room_id' => '12', 'group' => 'G12', 'teacher' => 'T12', 'room' => 'R12'),
	array('pair' => 2, 'title' => 'B', 'group_id' => '12', 'teacher_id' => '39', 'room_id' => '39', 'group' => 'G12', 'teacher' => 'T39', 'room' => 'R39'),
	array('pair' => 3, 'title' => 'C', 'group_id' => '8', 'teacher_id' => '12', 'room_id' => '62', 'group' => 'G8', 'teacher' => 'T12', 'room' => 'R62'),
	array('pair' => 3, 'title' => 'D', 'group_id' => '12', 'teacher_id' => '16', 'room_id' => '66', 'group' => 'G12', 'teacher' => 'T16', 'room' => 'R66'),
);
$t12 = ADS_Public::filter_lessons_for_entity($synthetic, 'teachers', '12');
ads_pub_assert(count($t12) === 2, 'synthetic teacher 12 → exactly 2 lessons');
foreach ($t12 as $lesson) {
	ads_pub_assert($lesson['teacher_id'] === '12', 'synthetic teacher rows are T12 only');
}

$cards = ADS_Public::replacements_payload(array('limit' => 5));
ads_pub_assert(count($cards) <= 5, 'home replacements ≤ 5');
$seen = array();
foreach ($cards as $card) {
	$key = $card['date'] . '|' . $card['group'] . '|' . $card['pair'];
	ads_pub_assert(!isset($seen[$key]), 'no duplicate live cards for same slot: ' . $key);
	$seen[$key] = true;
	$blob = wp_json_encode($card, JSON_UNESCAPED_UNICODE);
	ads_pub_assert(strpos($blob, 'illness') === false, 'no private reason leak');
	ads_pub_assert(strpos($blob, 'internal_note') === false, 'no internal_note leak');
}

echo "PUBLIC_FILTER_REGRESSION_PASS\n";
