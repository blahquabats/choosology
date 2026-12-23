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

function choosology_resource_delete_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (empty($_SESSION['user'])) {
	choosology_resource_delete_json(array('ok' => 0, 'error' => t('common.not_signed_in')));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	choosology_resource_delete_json(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$id = isset($data['id']) ? (int) $data['id'] : 0;
if ($id < 1) {
	choosology_resource_delete_json(array('ok' => 0, 'error' => t('resources.error.invalid_id')));
}

$user = (string) $_SESSION['user'];
$row = choosology_db_one($db, 'SELECT * FROM pics WHERE id = ? AND user = ?', array($id, $user));
if ($row === null) {
	choosology_resource_delete_json(array('ok' => 0, 'error' => t('resources.error.not_found_yours')));
}
$files = array(choosology_pic_filesystem_path($row, false), choosology_pic_filesystem_path($row, true));

try {
	/* The picture and every place it is used, together; its files only after that is saved. */
	$shared = choosology_db_transaction($db, static function () use ($db, $id, $user, $row): bool {
		choosology_db_must($db, 'DELETE FROM pics WHERE id = ? AND user = ?', array($id, $user));
		choosology_db_must($db, 'UPDATE users SET pic = 0 WHERE pic = ? AND name = ?', array($id, $user));
		choosology_db_must($db, 'UPDATE advs SET pic = NULL WHERE pic = ? AND user = ?', array((string) $id, $user));
		choosology_db_must($db, 'UPDATE advs SET bgpic = 0 WHERE bgpic = ? AND user = ?', array($id, $user));
		return choosology_db_value($db, 'SELECT id FROM pics WHERE filename = ? AND user = ? LIMIT 1', array((string) $row['filename'], $user)) !== null;
	});
} catch (Throwable $e) {
	error_log('[choosology] deleting picture ' . $id . ' failed: ' . $e->getMessage());
	choosology_resource_delete_json(array('ok' => 0, 'error' => t('resources.error.delete')));
}
/* A file another of their pictures still uses stays, and so do the site's own ("catalog:"). */
if (!$shared && strncmp((string) $row['filename'], 'catalog:', 8) !== 0) {
	foreach ($files as $path) {
		if (is_string($path) && is_file($path)) {
			@unlink($path);
		}
	}
}

choosology_resource_delete_json(array('ok' => 1));
