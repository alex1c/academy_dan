<?php
/**
 * Force-rebuild demo week so each weekday has distinct subjects.
 * Local / owner-operated only — refuses without explicit confirmation.
 *
 * docker compose exec -T wordpress env ADS_CONFIRM_FORCE_SEED=YES \
 *   php wp-content/plugins/academy-dan-schedule/bin/force-seed-demo.php
 *
 * @package AcademyDanSchedule
 */

$wp_load = dirname(__DIR__, 4) . '/wp-load.php';
if (!is_readable($wp_load)) {
	$wp_load = '/var/www/html/wp-load.php';
}
if (!is_readable($wp_load)) {
	fwrite(STDERR, "wp-load.php not found\n");
	exit(1);
}
require $wp_load;

if (!class_exists('ADS_Seed')) {
	fwrite(STDERR, "ADS_Seed missing — activate academy-dan-schedule\n");
	exit(1);
}

// Hard gate: never silently wipe an existing dense demo week.
if (getenv('ADS_CONFIRM_FORCE_SEED') !== 'YES') {
	fwrite(
		STDERR,
		"Refusing force seed. Re-run with ADS_CONFIRM_FORCE_SEED=YES to rebuild demo lessons.\n"
	);
	exit(2);
}

$result = ADS_Seed::run(true);
echo 'OK seed ' . wp_json_encode($result) . PHP_EOL;

$payload = ADS_Public::schedule_payload(array('view' => 'groups'));
$entity = (string) ($payload['entity'] ?? '');
$week = $payload['weeks'][0] ?? null;
if (!$week) {
	fwrite(STDERR, "No published week after seed\n");
	exit(3);
}
foreach ($week['days'] as $i => $day) {
	$lessons = ADS_Public::filter_lessons_for_entity($day['lessons'], 'groups', $entity);
	$titles = array_map(
		static function ($l) {
			return (string) ($l['title'] ?? '');
		},
		$lessons
	);
	echo $i . ' ' . $day['weekday'] . ' ' . implode(' | ', $titles) . PHP_EOL;
}

$sigs = array();
foreach ($week['days'] as $day) {
	$lessons = ADS_Public::filter_lessons_for_entity($day['lessons'], 'groups', $entity);
	$sigs[] = implode('|', array_map(static function ($l) {
		return (string) ($l['title'] ?? '');
	}, $lessons));
}
$unique = count(array_unique($sigs));
echo 'unique_day_signatures=' . $unique . '/' . count($sigs) . PHP_EOL;
if ($unique < 2) {
	fwrite(STDERR, "FAIL: days still identical after force seed\n");
	exit(4);
}
echo "FORCE_SEED_DISTINCT_DAYS_OK\n";
