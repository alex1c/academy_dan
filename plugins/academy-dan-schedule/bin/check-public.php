<?php
$p = ADS_Public::schedule_payload(array());
echo 'weeks=' . count($p['weeks']) . "\n";
echo 'notice=' . $p['notice'] . "\n";
echo 'source=' . ($p['source'] ?? '') . "\n";
echo 'groups=' . count($p['entities']['groups']) . "\n";
$r = ADS_Public::replacements_payload();
echo 'replacements=' . count($r) . "\n";
