<?php
/**
 * Update experiment-level fields (advs) for the owner, or with request_rereview: 1 ask for another
 * look at a Restricted one (lib/restricted-mark.php), or with new_private_link: 1 replace a Private
 * one's link (lib/private-link.php). JSON body to avoid connect.php mutating POST strings.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/experiment-save.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$advid = isset($data['advid']) ? (int) $data['advid'] : 0;
if ($advid < 1) {
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.settings.error_id')));
}

if (!empty($data['request_rereview'])) {
	require_once __DIR__ . '/../lib/restricted-mark.php';
	choosology_json_answer(choosology_rereview_request($db, $user, $advid)
		? array('ok' => 1, 'said' => t('editor.settings.rereview_asked'))
		: array('ok' => 0, 'error' => t('common.invalid_request')));
}

if (!empty($data['new_private_link'])) {
	require_once __DIR__ . '/../lib/private-link.php';
	choosology_json_answer(choosology_private_link_reset($db, $user, $advid)
		? array('ok' => 1, 'said' => t('editor.settings.new_link_done'), 'private_link' => choosology_private_link_url($db, (array) choosology_db_one($db, 'SELECT id, avail, review_hold, takedown_at, share_key FROM advs WHERE id = ?', array($advid))))
		: array('ok' => 0, 'error' => t('common.invalid_request')));
}

choosology_json_answer(choosology_experiment_settings_save($db, $user, $advid, $data));
