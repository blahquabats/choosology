<?php
/**
 * How the member arranges the binders in My Experiments.
 * JSON body: { "sort": "hand|color|title|edited", "order": [ids] } (order only with "hand").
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
$order = is_array($data) && is_array($data['order'] ?? null) ? $data['order'] : array();
$ok = is_array($data) && choosology_shelf_save($db, (string) $_SESSION['user'], (string) ($data['sort'] ?? ''), $order);
echo json_encode($ok ? array('ok' => 1) : array('ok' => 0, 'error' => t('editor.shelf.save_failed')), JSON_UNESCAPED_UNICODE);
