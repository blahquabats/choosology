<?php
/**
 * Password reset request (JSON). Always returns a generic success message
 * when the identity looks valid, so account existence is not leaked.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/password-reset-helpers.php';
ob_end_clean();

choosology_json_start();

if (!empty($_SESSION['user'])) {
	choosology_json_answer(array('ok' => 0, 'error' => t('auth.error.already_signed_in')));
}

$data = choosology_json_body() ?? $_POST;

/* Honeypot */
if (trim((string) ($data['lab_fax'] ?? '')) !== '') {
	choosology_json_answer(array(
		'ok' => 1,
		'message' => choosology_password_reset_generic_ok(),
		'mailed' => false,
	));
}

$identity = trim((string) ($data['identity'] ?? $data['email'] ?? $data['name'] ?? ''));

$result = choosology_password_reset_request($db, $identity);
if (empty($result['ok']) && !empty($result['error'])) {
	choosology_json_answer(array('ok' => 0, 'error' => $result['error']));
}
choosology_json_answer(array(
	'ok' => 1,
	'message' => $result['message'] ?? choosology_password_reset_generic_ok(),
	'mailed' => !empty($result['mailed']),
	'debug_url' => $result['debug_url'] ?? null,
));
