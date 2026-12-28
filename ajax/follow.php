<?php
/**
 * Follow or stop following a member. POST JSON {"user": name, "follow": 1|0}.
 * Answers {ok, following, name} or {ok: 0, error}. See lib/follow-helpers.php.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/follow-helpers.php';
ob_end_clean();

choosology_json_start();

$data = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
	? choosology_json_body()
	: null;
if (!is_array($data) || !is_string($data['user'] ?? null)) {
	$out = array('ok' => 0, 'error' => t('common.invalid_json'));
} else {
	$out = choosology_follow_set($db, (string) ($_SESSION['user'] ?? ''), $data['user'], !empty($data['follow']));
}
choosology_json_answer($out);
