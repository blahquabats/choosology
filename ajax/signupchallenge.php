<?php
/**
 * Issue a short-lived signup anti-bot challenge (time trap + simple arithmetic).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/try-draft-save.php';
ob_end_clean();

choosology_json_start();

if (!empty($_SESSION['user'])) {
	choosology_json_answer(array('ok' => 0, 'error' => t('auth.error.already_signed_in')));
}

$a = random_int(2, 9);
$b = random_int(1, 8);
$_SESSION['signup_challenge'] = array(
	'opened' => time(),
	'answer' => $a + $b,
	'nonce' => bin2hex(random_bytes(8)),
);

choosology_json_answer(array(
	'ok' => 1,
	'prompt' => t('auth.signup.challenge', array('a' => $a, 'b' => $b)),
	'nonce' => $_SESSION['signup_challenge']['nonce'],
	'has_draft' => choosology_try_session_draft_with_work() !== null ? 1 : 0,
));
