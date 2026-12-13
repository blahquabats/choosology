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

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (!choosology_restricted_is_admin()) {
	http_response_code(403);
	echo json_encode(array('ok' => 0, 'error' => 'Admins only.'));
	exit;
}
$save = false;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$data = json_decode((string) file_get_contents('php://input'), true);
	$save = is_array($data) && ($data['op'] ?? '') === 'measure_all';
}
$report = choosology_story_metrics_report($db, $save);
if (empty($_GET['stories'])) {
	unset($report['stories']);
}
echo json_encode(array('ok' => 1, 'saved' => $save ? 1 : 0) + $report, JSON_UNESCAPED_UNICODE);
