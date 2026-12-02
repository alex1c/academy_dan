<?php
/**
 * Render dispatcher guide and print errors.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('memory_limit', '256M');

require '/var/www/html/wp-load.php';

$path = ADS_PLUGIN_DIR . 'docs/DISPATCHER_GUIDE_RU.md';
echo "path-readable:" . (is_readable($path) ? 'yes' : 'no') . "\n";
$raw = file_get_contents($path);
echo "bytes:" . strlen($raw) . "\n";

try {
	$html = ADS_Help::markdown_basic($raw);
	echo "html-bytes:" . strlen($html) . "\n";
	echo "ok\n";
} catch (Throwable $e) {
	echo "ERR:" . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
