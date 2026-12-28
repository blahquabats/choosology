<?php
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
$rows = choosology_db_all($db, 'SELECT id, filename, imagename, cat, size, uploaded, type FROM pics WHERE user = ? ORDER BY uploaded DESC, id DESC', array($user));

$items = array();
foreach ($rows as $row) {
	$id = (int) ($row['id'] ?? 0);
	if ($id < 1) {
		continue;
	}
	$uploadedRaw = (string) ($row['uploaded'] ?? '');
	$uploaded = $uploadedRaw;
	$uploadedDate = '';
	$ts = strtotime($uploadedRaw);
	if ($ts > 0) {
		$uploaded = date('M j, Y g:ia', $ts);
		$uploadedDate = date('M j, Y', $ts);
	}
	$items[] = array(
		'id' => $id,
		'filename' => (string) ($row['filename'] ?? ''),
		'imagename' => (string) ($row['imagename'] ?? ''),
		'cat' => (string) ($row['cat'] ?? ''),
		'size' => (string) ($row['size'] ?? ''),
		'uploaded' => $uploaded,
		'uploadedDate' => $uploadedDate,
		'type' => (string) ($row['type'] ?? ''),
		'thumbUrl' => choosology_site_url('ajax/pic.php?id=' . $id . '&thumb=1'),
		'imageUrl' => choosology_site_url('ajax/pic.php?id=' . $id),
	);
}

choosology_json_answer(array('ok' => 1, 'items' => $items));
