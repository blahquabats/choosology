<?php
/**
 * Returns experiment + screens as JSON. Must never emit HTML/notices before the payload.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

choosology_json_start();

$advid = choosology_get('advid', choosology_post('advid'));
if ($advid === '' || $advid === '0') {
	choosology_json_answer(array('0', t('editor.error.experiment_missing')));
}

if (!is_numeric($advid)) {
	choosology_json_answer(array('0', t('editor.error.experiment_id')));
}

if (empty($_SESSION['user'])) {
	choosology_json_answer(array('0', t('common.not_signed_in')));
}

require_once __DIR__ . '/../lib/graph-save.php';
$infos = choosology_graph_load($db, (int) $advid);
if ($infos === null) {
	choosology_json_answer(array('0', t('editor.error.experiment_not_found')));
}

$adv = $infos[0];
$screens = $infos[1];
$owner = (string) ($adv['user'] ?? '');
$sessionUser = (string) $_SESSION['user'];
$isAdmin = !empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1;
if ($owner !== $sessionUser && !$isAdmin) {
	choosology_json_answer(array('0', t('editor.error.not_allowed')));
}

choosology_json_answer(array($adv, $screens));
