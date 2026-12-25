<?php
/**
 * Content labels, from the reader's side. POST op=save (the form on labels.php) or op=read (go on
 * to a story after its heads-up; id), visitors too. Members: op=suggest (a label a story is missing;
 * id, content_labels[], screen, here) and op=decline (its author: a suggested label doesn't apply;
 * id, label) and op=report (the story breaks the Terms; id, note, screen; lib/story-reports.php).
 * Answers {ok}, with {said} where there is something to say.
 * See lib/content-labels.php and lib/label-reports.php.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/content-labels.php';
require_once __DIR__ . '/../lib/label-reports.php';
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
} elseif ($op === 'suggest' && !empty($_SESSION['user'])) {
	$out = choosology_label_report_send($db, (string) $_SESSION['user'], choosology_post_int('id'), $_POST['content_labels'] ?? array(), choosology_post('here') === '1' ? choosology_post_int('screen') : 0);
} elseif ($op === 'report' && !empty($_SESSION['user'])) {
	$out = choosology_story_report_send($db, (string) $_SESSION['user'], choosology_post_int('id'), choosology_post('note'), choosology_post_int('screen'));
} elseif ($op === 'decline' && !empty($_SESSION['user']) && choosology_label_report_decline($db, (string) $_SESSION['user'], choosology_post_int('id'), choosology_post('label'))) {
	$out = array('ok' => 1, 'said' => t('labels.author.declined'));
} else {
	$out = array('ok' => 0, 'error' => t('common.invalid_request'));
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
