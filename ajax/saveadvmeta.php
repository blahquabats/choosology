<?php
/**
 * Update experiment-level fields (advs) for the owner, or with request_rereview: 1 ask for another
 * look at a Restricted one (lib/restricted-mark.php), or with new_private_link: 1 replace a Private
 * one's link (lib/private-link.php). JSON body to avoid connect.php mutating POST strings.
 */
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/experiment-save.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')), $jsonFlags);
	exit;
}

$user = (string) $_SESSION['user'];
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	echo json_encode(array('ok' => 0, 'error' => t('common.invalid_json')), $jsonFlags);
	exit;
}

$advid = isset($data['advid']) ? (int) $data['advid'] : 0;
if ($advid < 1) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_id')), $jsonFlags);
	exit;
}

if (!empty($data['request_rereview'])) {
	require_once __DIR__ . '/../lib/restricted-mark.php';
	echo json_encode(choosology_rereview_request($db, $user, $advid)
		? array('ok' => 1, 'said' => t('editor.settings.rereview_asked'))
		: array('ok' => 0, 'error' => t('common.invalid_request')), $jsonFlags);
	exit;
}

if (!empty($data['new_private_link'])) {
	require_once __DIR__ . '/../lib/private-link.php';
	echo json_encode(choosology_private_link_reset($db, $user, $advid)
		? array('ok' => 1, 'said' => t('editor.settings.new_link_done'), 'private_link' => choosology_private_link_url($db, (array) choosology_db_one($db, 'SELECT id, avail, review_hold, takedown_at, share_key FROM advs WHERE id = ?', array($advid))))
		: array('ok' => 0, 'error' => t('common.invalid_request')), $jsonFlags);
	exit;
}

echo json_encode(choosology_experiment_settings_save($db, $user, $advid, $data), $jsonFlags);
