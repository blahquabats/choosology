<?php
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

function choosology_resource_save_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (empty($_SESSION['user'])) {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('common.not_signed_in')));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$id = isset($data['id']) ? (int) $data['id'] : 0;
if ($id < 1) {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('resources.error.invalid_id')));
}

$name = isset($data['imagename']) ? trim((string) $data['imagename']) : '';
$cat = isset($data['cat']) ? trim((string) $data['cat']) : '';
if ($name === '') {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('resources.error.name_required')));
}
$name = choosology_text_clip($name, 75);
$cat = choosology_text_clip($cat, 75);

$user = (string) $_SESSION['user'];
if (choosology_db_value($db, 'SELECT id FROM pics WHERE id = ? AND user = ?', array($id, $user)) === null) {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('resources.error.not_found')));
}
if (choosology_db_exec($db, 'UPDATE pics SET imagename = ?, cat = ? WHERE id = ? AND user = ?', array($name, $cat, $id, $user)) < 0) {
	choosology_resource_save_json(array('ok' => 0, 'error' => t('resources.error.save_info')));
}

choosology_resource_save_json(array('ok' => 1));
