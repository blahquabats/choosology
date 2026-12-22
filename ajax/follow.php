<?php
/**
 * Follow or stop following a member. POST JSON {"user": name, "follow": 1|0}.
 * Answers {ok, following, name} or {ok: 0, error}. See lib/follow-helpers.php.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/follow-helpers.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$data = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
	? json_decode((string) file_get_contents('php://input'), true)
	: null;
if (!is_array($data) || !is_string($data['user'] ?? null)) {
	$out = array('ok' => 0, 'error' => t('common.invalid_json'));
} else {
	$out = choosology_follow_set($db, (string) ($_SESSION['user'] ?? ''), $data['user'], !empty($data['follow']));
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
