<?php
/**
 * Screen editor: add a choice to the current screen that leads to a new screen.
 * JSON body: { "screen": 12, "label": "Open the door", "name": "Behind the door", "x": 400, "y": 120 }
 * (name, x and y optional). Answers { ok, screen_id, slot } or { ok: 0, error, field? }.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/screen-choice-add.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')));
	exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	echo json_encode(array('ok' => 0, 'error' => t('editor.error.post_only')));
	exit;
}
$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
	echo json_encode(array('ok' => 0, 'error' => t('common.invalid_request')));
	exit;
}
$res = choosology_add_choice_screen(
	$db,
	(string) $_SESSION['user'],
	(int) ($data['screen'] ?? 0),
	(string) ($data['label'] ?? ''),
	(string) ($data['name'] ?? ''),
	$data['x'] ?? null,
	$data['y'] ?? null
);
$res['ok'] = $res['ok'] ? 1 : 0;
echo json_encode($res, JSON_UNESCAPED_UNICODE);
