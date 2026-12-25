<?php
/**
 * Content labels, from the reader's side. POST op=save (the form on labels.php) or op=read (go on
 * to a story after its heads-up; id). Answers {ok}, and {said} after a save. Visitors too. See lib/content-labels.php.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/content-labels.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$op = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? choosology_post('op') : '';
if ($op === 'save') {
	choosology_label_settings_save($db, $_POST);
	$out = array('ok' => 1, 'said' => t('labels.settings.saved'));
} elseif ($op === 'read') {
	choosology_labels_read_on($db, choosology_post_int('id'));
	$out = array('ok' => 1);
} else {
	$out = array('ok' => 0, 'error' => t('common.invalid_request'));
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
