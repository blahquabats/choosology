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

choosology_json_start();

$user = choosology_json_user();

$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$out = choosology_account_save($db, $user, $data);
if (!empty($out['ok']) && ($out['ui_mode'] ?? '') === 'lite') {
	$out['switch_url'] = choosology_lite_url('switch.php?to=lite');
}
choosology_json_answer($out);
