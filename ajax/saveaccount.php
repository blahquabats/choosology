<?php
/**
 * Save current user's profile/account settings.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/account-helpers.php';
require_once __DIR__ . '/../lib/date-format-helpers.php';
require_once __DIR__ . '/../lib/guide-helpers.php';
require_once __DIR__ . '/../lib/lite-helpers.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

function choosology_account_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (empty($_SESSION['user'])) {
	choosology_account_json(array('ok' => 0, 'error' => t('common.not_signed_in')));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	choosology_account_json(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$out = choosology_account_save($db, (string) $_SESSION['user'], $data);
if (!empty($out['ok']) && ($out['ui_mode'] ?? '') === 'lite') {
	$out['switch_url'] = choosology_lite_url('switch.php?to=lite');
}
choosology_account_json($out);
