<?php
/**
 * JSON list of images available for the current user's profile picture.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();

require_once __DIR__ . '/../lib/pic-list-helpers.php';

$pics = getUserPics($user);
$tagMap = array();
$items = array();
foreach ($pics as $pic) {
	$pid = (int) ($pic['id'] ?? 0);
	if ($pid < 1) {
		continue;
	}
	$cat = trim((string) ($pic['cat'] ?? ''));
	$tags = choosology_account_pic_tags($cat);
	foreach ($tags as $tag) {
		if ($tag !== '') {
			$tagMap[$tag] = true;
		}
	}
	$items[] = array(
		'id' => $pid,
		'title' => (string) ($pic['imagename'] ?? $pic['filename'] ?? ('#' . $pid)),
		'filename' => (string) ($pic['filename'] ?? ''),
		'cat' => $cat,
		'tags' => $tags,
		'thumbUrl' => choosology_site_url('ajax/pic.php?id=' . $pid . '&thumb=1'),
		'imageUrl' => choosology_site_url('ajax/pic.php?id=' . $pid),
	);
}

$tagOptions = array_keys($tagMap);
natcasesort($tagOptions);
$tagOptions = array_values($tagOptions);

choosology_json_answer(array(
	'ok' => 1,
	'items' => $items,
	'tagOptions' => $tagOptions,
));
