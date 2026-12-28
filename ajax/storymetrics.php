<?php
/**
 * Admins only. GET: measure every listed story and report how the length and
 * shape labels spread (nothing is saved). POST {"op":"measure_all"}: measure
 * and save them all (for stories published before measuring existed).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/story-metrics-report.php';
ob_end_clean();

choosology_json_start();

if (!choosology_restricted_is_admin()) {
	choosology_json_answer(array('ok' => 0, 'error' => 'Admins only.'), 403);
}
$save = false;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$save = (choosology_json_body()['op'] ?? '') === 'measure_all';
}
$report = choosology_story_metrics_report($db, $save);
if (empty($_GET['stories'])) {
	unset($report['stories']);
}
choosology_json_answer(array('ok' => 1, 'saved' => $save ? 1 : 0) + $report);
