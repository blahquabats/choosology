<?php
/**
 * Create a new lab account (signup), then establish a session (instant login).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/signup-helpers.php';
require_once __DIR__ . '/../lib/try-draft-save.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

function choosology_signup_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (!empty($_SESSION['user'])) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Already signed in.'));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Invalid application payload.'));
}

/* Age is checked before any account lookup or insert, and is not stored. */
$ageBlock = choosology_signup_age_block_message($data['age'] ?? '');
if ($ageBlock !== null) {
	$code = choosology_signup_age_status($data['age'] ?? '') === 'under13' ? 'under13' : 'age';
	choosology_signup_json(array('ok' => 0, 'error' => $ageBlock, 'code' => $code));
}

/* ---- Anti-spam: honeypot ---- */
$honeypot = trim((string) ($data['lab_fax'] ?? $data['website'] ?? ''));
if ($honeypot !== '') {
	choosology_signup_json(array('ok' => 0, 'error' => 'Application rejected.'));
}

/* ---- Anti-spam: time trap + math challenge ---- */
$challenge = $_SESSION['signup_challenge'] ?? null;
if (!is_array($challenge) || empty($challenge['opened']) || !isset($challenge['answer'])) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Application form expired. Close and reopen the intake window.'));
}
$elapsed = time() - (int) $challenge['opened'];
if ($elapsed < 2) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Application filed too quickly. Pause a moment and try again.'));
}
if ($elapsed > 7200) {
	unset($_SESSION['signup_challenge']);
	choosology_signup_json(array('ok' => 0, 'error' => 'Application form expired. Close and reopen the intake window.'));
}
$nonce = (string) ($data['nonce'] ?? '');
if ($nonce === '' || !hash_equals((string) ($challenge['nonce'] ?? ''), $nonce)) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Application form expired. Close and reopen the intake window.'));
}
$humanAnswer = trim((string) ($data['human_check'] ?? ''));
if ($humanAnswer === '' || (int) $humanAnswer !== (int) $challenge['answer']) {
	choosology_signup_json(array('ok' => 0, 'error' => 'Human verification failed. Recheck the arithmetic and try again.'));
}

unset($_SESSION['signup_challenge']);
$result = choosology_signup_create_account(
	$db,
	trim((string) ($data['name'] ?? '')),
	trim((string) ($data['email'] ?? '')),
	(string) ($data['pass1'] ?? ''),
	(string) ($data['pass2'] ?? ''),
	!empty($data['welcome_email']),
	!empty($data['newsletter'])
);
if (!empty($result['ok'])) {
	/* An older form without the checkbox keeps the draft. */
	$keepDraft = !array_key_exists('keep_draft', $data) || !empty($data['keep_draft']);
	$draftId = choosology_try_draft_keep_after_signup($db, (string) $result['name'], $keepDraft);
	if ($draftId > 0) {
		$result['draft_id'] = $draftId;
	}
}
choosology_signup_json($result);
