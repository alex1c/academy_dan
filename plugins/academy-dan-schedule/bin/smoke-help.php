<?php
/**
 * Smoke-check help bootstrap (run inside WordPress container).
 *
 * docker compose exec wordpress php wp-content/plugins/academy-dan-schedule/bin/smoke-help.php
 */

require '/var/www/html/wp-load.php';

echo class_exists('ADS_Help') ? "help-ok\n" : "help-missing\n";
echo shortcode_exists('academy_dan_help') ? "shortcode-ok\n" : "shortcode-missing\n";
