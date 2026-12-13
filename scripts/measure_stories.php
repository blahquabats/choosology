#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: measure every listed story's length and shape (lib/story-metrics.php).
 * Usage: php scripts/measure_stories.php           measure and save
 *        php scripts/measure_stories.php --report  print the spread only
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/story-metrics-report.php';

$save = !in_array('--report', $argv, true);
$r = choosology_story_metrics_report($db, $save);
fwrite(STDOUT, ($save ? 'Measured and saved' : 'Measured (not saved)') . ': ' . $r['count'] . " stories\n");
foreach (array('length', 'shape') as $k) {
	fwrite(STDOUT, ucfirst($k) . ': ' . json_encode($r[$k]) . "\n");
}
foreach (array('minutes', 'ratio', 'endings') as $k) {
	fwrite(STDOUT, ucfirst($k) . ' percentiles: ' . json_encode($r[$k]) . "\n");
}
exit(0);
