<?php
/**
 * Permanently delete an experiment owned by the signed-in user.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/experiment-delete.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();

$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_json')));
}

$advid = isset($data['advid']) ? (int) $data['advid'] : 0;
if ($advid < 1) {
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.error.experiment_id')));
}

if (choosology_db_value($db, 'SELECT id FROM advs WHERE id = ? AND user = ?', array($advid, $user)) === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.error.experiment_not_yours')));
}

try {
	choosology_experiment_delete($db, $advid, $user);
} catch (Throwable $e) {
	error_log('[choosology] deleting experiment ' . $advid . ' failed: ' . $e->getMessage());
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.experiments.delete_failed')));
}
choosology_json_answer(array('ok' => 1, 'id' => $advid));
