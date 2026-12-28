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

$name = isset($data['imagename']) ? trim((string) $data['imagename']) : '';
$cat = isset($data['cat']) ? trim((string) $data['cat']) : '';
if ($name === '') {
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.name_required')));
}
$name = choosology_text_clip($name, 75);
$cat = choosology_text_clip($cat, 75);

if (choosology_db_value($db, 'SELECT id FROM pics WHERE id = ? AND user = ?', array($id, $user)) === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.not_found')));
}
if (choosology_db_exec($db, 'UPDATE pics SET imagename = ?, cat = ? WHERE id = ? AND user = ?', array($name, $cat, $id, $user)) < 0) {
	choosology_json_answer(array('ok' => 0, 'error' => t('resources.error.save_info')));
}

choosology_json_answer(array('ok' => 1));
