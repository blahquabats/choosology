<?php
/**
 * Returns experiment + screens as JSON. Must never emit HTML/notices before the payload.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

$advid = null;
if (!empty($_GET['advid'])) {
	$advid = $_GET['advid'];
} elseif (!empty($_POST['advid'])) {
	$advid = $_POST['advid'];
}

if ($advid === null || $advid === '') {
	echo json_encode(array('0', t('editor.error.experiment_missing')), $jsonFlags);
	exit;
}

if (!is_numeric($advid)) {
	echo json_encode(array('0', t('editor.error.experiment_id')), $jsonFlags);
	exit;
}

if (empty($_SESSION['user'])) {
	echo json_encode(array('0', t('common.not_signed_in')), $jsonFlags);
	exit;
}

$infos = getAdv($advid);
if ($infos === false) {
	echo json_encode(array('0', t('editor.error.experiment_not_found')), $jsonFlags);
	exit;
}

$adv = $infos[0];
$screens = $infos[1];
$owner = (string) ($adv['user'] ?? '');
$sessionUser = (string) $_SESSION['user'];
$isAdmin = !empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1;
if ($owner !== $sessionUser && !$isAdmin) {
	echo json_encode(array('0', t('editor.error.not_allowed')), $jsonFlags);
	exit;
}

$payload = json_encode(array($adv, $screens), $jsonFlags);
if ($payload === false) {
	echo json_encode(array('0', t('editor.error.encode', array('reason' => json_last_error_msg()))), $jsonFlags);
	exit;
}

echo $payload;
