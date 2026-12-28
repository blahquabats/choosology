<?php
/**
 * Create a new adventure (advs + first advscreen + begin) for the signed-in user.
 * JSON body: { "title": "..." } — avoids connect.php mutating POST strings.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/experiment-save.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_json')));
}

choosology_json_answer(choosology_experiment_create($db, $user, (string) ($data['title'] ?? '')));
