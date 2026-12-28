<?php
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();

$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$id = isset($data['id']) ? (int) $data['id'] : 0;
if ($id < 1) {
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.invalid_id')));
}

$row = choosology_db_one($db, 'SELECT * FROM pics WHERE id = ? AND user = ?', array($id, $user));
if ($row === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.not_found_yours')));
}
$files = array(choosology_pic_filesystem_path($row, false), choosology_pic_filesystem_path($row, true));

try {
	/* The picture and every place it is used, together; its files only after that is saved. */
	$shared = choosology_db_transaction($db, static function () use ($db, $id, $user, $row): bool {
		choosology_db_must($db, 'DELETE FROM pics WHERE id = ? AND user = ?', array($id, $user));
		choosology_db_must($db, 'UPDATE users SET pic = 0 WHERE pic = ? AND name = ?', array($id, $user));
		choosology_db_must($db, 'UPDATE advs SET pic = NULL WHERE pic = ? AND user = ?', array((string) $id, $user));
		choosology_db_must($db, 'UPDATE advs SET bgpic = 0 WHERE bgpic = ? AND user = ?', array($id, $user));
		return choosology_db_value($db, 'SELECT id FROM pics WHERE filename = ? AND user = ? LIMIT 1', array((string) $row['filename'], $user)) !== null;
	});
} catch (Throwable $e) {
	error_log('[choosology] deleting picture ' . $id . ' failed: ' . $e->getMessage());
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.delete')));
}
/* A file another of their pictures still uses stays, and so do the site's own ("catalog:"). */
if (!$shared && strncmp((string) $row['filename'], 'catalog:', 8) !== 0) {
	foreach ($files as $path) {
		if (is_string($path) && is_file($path)) {
			@unlink($path);
		}
	}
}

choosology_json_answer(array('ok' => 1));
