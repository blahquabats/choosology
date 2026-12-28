<?php
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/account-removal.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();

$data = choosology_json_body() ?? $_POST;
$password = (string) ($data['password'] ?? '');
$confirmed = !empty($data['confirm']);
if (!$confirmed) {
	choosology_json_answer(array('ok' => 0, 'error' => t('account.remove.error_confirm')));
}

$result = choosology_account_remove($db, $user, $password);
if (!empty($result['ok'])) {
	session_destroy();
}
choosology_json_answer($result);
