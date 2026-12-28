<?php
/**
 * Add a starting structure to a one-screen experiment.
 * JSON body: { "advid": 12, "structure": "quick" | "standard" | "larger" }
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/structure-templates.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_request')));
}
$advid = (int) ($data['advid'] ?? 0);
if ($advid < 1) {
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.error.invalid_experiment')));
}
choosology_json_answer(choosology_structure_apply($db, $advid, $user, (string) ($data['structure'] ?? '')));
