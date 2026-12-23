<?php
/**
 * Saves the graph editor's canvas. JSON body: { "advid": 12, "boxes": { ... } } (lib/graph-save.php).
 * Answers { ok, error? }, with a 4xx or 5xx status when nothing was saved.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/graph-save.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$data = json_decode((string) file_get_contents('php://input'), true);
if (empty($_SESSION['user'])) {
	$out = array('ok' => 0, 'status' => 401, 'error' => t('editor.graph.save_signed_out'));
} elseif (!is_array($data) || !is_array($data['boxes'] ?? null)) {
	$out = array('ok' => 0, 'status' => 400, 'error' => t('common.invalid_request'));
} else {
	$out = choosology_graph_save($db, (int) ($data['advid'] ?? 0), (string) $_SESSION['user'], $data['boxes']);
}
http_response_code($out['status']);
unset($out['status']);
echo json_encode($out);
