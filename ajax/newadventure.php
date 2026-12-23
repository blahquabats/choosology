<?php
/**
 * Create a new adventure (advs + first advscreen + begin) for the signed-in user.
 * JSON body: { "title": "..." } — avoids connect.php mutating POST strings.
 */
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

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')), $jsonFlags);
	exit;
}

$user = (string) $_SESSION['user'];
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	echo json_encode(array('ok' => 0, 'error' => t('common.invalid_json')), $jsonFlags);
	exit;
}

/* Titles are plain text; styling comes from the experiment's title settings. */
$title = isset($data['title']) ? trim(strip_tags((string) $data['title'])) : '';
if ($title === '') {
	echo json_encode(array('ok' => 0, 'error' => t('editor.experiments.name_required')), $jsonFlags);
	exit;
}
$title = choosology_text_clip($title, 255);

try {
	$newAdvId = choosology_db_transaction($db, static function () use ($db, $user, $title): int {
		choosology_db_must(
			$db,
			"INSERT INTO advs (user, created, edited, title, totalwordcount, avail) VALUES (?, NOW(), NOW(), ?, 0, 'none')",
			array($user, $title)
		);
		$advid = choosology_db_insert_id();
		choosology_db_must(
			$db,
			"INSERT INTO advscreens (user, title, name, text, screenbgcolor, screenboxcolor, screenbordercolor, screenborderwidth,
				use_defaults, created, advused, xpos, ypos, deleted, wordcount)
			 VALUES (?, '', ?, '', '#ffffff', '#ccddff', '#9999cc', 2, 1, NOW(), ?, ?, ?, 0, 0)",
			array($user, choosology_text_clip($title, 60), (string) $advid, CHOOSOLOGY_START_SCREEN_X, CHOOSOLOGY_START_SCREEN_Y)
		);
		choosology_db_must($db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array((string) choosology_db_insert_id(), $advid));
		return $advid;
	});

	require_once __DIR__ . '/../lib/clipboard-helpers.php';
	choosology_award_achievement($db, $user, 'lab_initiate');
	choosology_clipboard_set_checklist_flag($db, $user, 'create_experiment', 'completed', 1);
	echo json_encode(array('ok' => 1, 'id' => $newAdvId), $jsonFlags);
} catch (Throwable $e) {
	error_log('[choosology] creating an experiment failed: ' . $e->getMessage());
	echo json_encode(array('ok' => 0, 'error' => t('editor.experiments.create_failed')), $jsonFlags);
}
exit;
