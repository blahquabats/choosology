<?php
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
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

function choosology_resource_upload_json(array $payload): void
{
	global $jsonFlags;
	echo json_encode($payload, $jsonFlags);
	exit;
}

require_once __DIR__ . '/../lib/resource-helpers.php';

if (empty($_SESSION['user'])) {
	choosology_resource_upload_json(array('ok' => 0, 'error' => t('common.not_signed_in')));
}

$user = (string) $_SESSION['user'];
/* The profile page's button: any size up to choosology_profile_picture_max_bytes(), and redrawn. */
$profile = choosology_post('use') === 'profile';

$files = array();
if (!empty($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name'])) {
	$count = count($_FILES['images']['name']);
	for ($i = 0; $i < $count; $i++) {
		$files[] = array(
			'name' => $_FILES['images']['name'][$i] ?? '',
			'type' => $_FILES['images']['type'][$i] ?? '',
			'tmp_name' => $_FILES['images']['tmp_name'][$i] ?? '',
			'error' => $_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
			'size' => $_FILES['images']['size'][$i] ?? 0,
		);
	}
} elseif (!empty($_FILES['image']) && is_array($_FILES['image'])) {
	$files[] = $_FILES['image'];
}

if (count($files) === 0) {
	/* More than the server takes arrives as nothing at all. */
	$tooMuch = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > choosology_ini_bytes((string) ini_get('post_max_size'));
	choosology_resource_upload_json(array('ok' => 0, 'error' => $tooMuch ? t('account.picture.too_large', array('mb' => choosology_profile_picture_max_mb())) : t('resources.error.no_image')));
}

$names = isset($_POST['imagename']) && is_array($_POST['imagename']) ? $_POST['imagename'] : array($_POST['imagename'] ?? '');
$cats = isset($_POST['cat']) && is_array($_POST['cat']) ? $_POST['cat'] : array($_POST['cat'] ?? '');
$ids = array();

foreach ($files as $idx => $file) {
	$stored = choosology_picture_store($db, $user, $file, $profile, (string) ($names[$idx] ?? ''), (string) ($cats[$idx] ?? ''));
	if (!$stored['ok']) {
		choosology_resource_upload_json(array('ok' => 0, 'error' => $stored['error']));
	}
	$ids[] = $stored['id'];
}

choosology_resource_upload_json(array('ok' => 1, 'id' => $ids[0] ?? 0, 'ids' => $ids, 'thumbUrl' => getPicUrl($ids[0] ?? 0, true)));
