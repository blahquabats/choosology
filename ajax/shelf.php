<?php
/**
 * How the member arranges and colours the binders in My Experiments.
 * JSON body: { "sort": "hand|color|title|edited", "order": [ids] } (order only with "hand"),
 * or { "id": 12, "color": "#rrggbb" } for one binder's colour ("" = match the experiment).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/shelf-helpers.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')), JSON_UNESCAPED_UNICODE);
	exit;
}
$data = json_decode((string) file_get_contents('php://input'), true);
if (is_array($data) && isset($data['id'], $data['color'])) {
	$look = is_string($data['color']) ? choosology_shelf_save_color($db, (string) $_SESSION['user'], (int) $data['id'], $data['color']) : null;
	echo json_encode($look !== null ? array('ok' => 1) + $look : array('ok' => 0, 'error' => t('editor.shelf.save_failed')), JSON_UNESCAPED_UNICODE);
	exit;
}
$order = is_array($data) && is_array($data['order'] ?? null) ? $data['order'] : array();
$ok = is_array($data) && choosology_shelf_save($db, (string) $_SESSION['user'], (string) ($data['sort'] ?? ''), $order);
echo json_encode($ok ? array('ok' => 1) : array('ok' => 0, 'error' => t('editor.shelf.save_failed')), JSON_UNESCAPED_UNICODE);
