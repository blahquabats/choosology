<?php
/**
 * Permanently delete an experiment owned by the signed-in user.
 */
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/experiment-delete.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

function choosology_delete_adventure_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (empty($_SESSION['user'])) {
	choosology_delete_adventure_json(array('ok' => 0, 'error' => t('common.not_signed_in')));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	choosology_delete_adventure_json(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$advid = isset($data['advid']) ? (int) $data['advid'] : 0;
if ($advid < 1) {
	choosology_delete_adventure_json(array('ok' => 0, 'error' => t('editor.error.experiment_id')));
}

$user = (string) $_SESSION['user'];
if (choosology_db_value($db, 'SELECT id FROM advs WHERE id = ? AND user = ?', array($advid, $user)) === null) {
	choosology_delete_adventure_json(array('ok' => 0, 'error' => t('editor.error.experiment_not_yours')));
}

try {
	choosology_experiment_delete($db, $advid, $user);
} catch (Throwable $e) {
	error_log('[choosology] deleting experiment ' . $advid . ' failed: ' . $e->getMessage());
	choosology_delete_adventure_json(array('ok' => 0, 'error' => t('editor.experiments.delete_failed')));
}
choosology_delete_adventure_json(array('ok' => 1, 'id' => $advid));
