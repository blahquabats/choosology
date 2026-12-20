<?php
/**
 * Add a starting structure to a one-screen experiment.
 * JSON body: { "advid": 12, "structure": "quick" | "standard" | "larger" }
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/structure-templates.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')));
	exit;
}
$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
	echo json_encode(array('ok' => 0, 'error' => t('common.invalid_request')));
	exit;
}
$advid = (int) ($data['advid'] ?? 0);
if ($advid < 1) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.error.invalid_experiment')));
	exit;
}
echo json_encode(choosology_structure_apply($db, $advid, (string) $_SESSION['user'], (string) ($data['structure'] ?? '')));
exit;
