<?php
/**
 * Screen editor: add a choice to the current screen that leads to a new screen.
 * JSON body: { "screen": 12, "label": "Open the door", "name": "Behind the door", "x": 400, "y": 120 }
 * (name, x and y optional). Answers { ok, screen_id, slot } or { ok: 0, error, field? }.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/screen-choice-add.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	choosology_json_answer(array('ok' => 0, 'error' => t('editor.error.post_only')), 405);
}
$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => t('common.invalid_request')));
}
$res = choosology_add_choice_screen(
	$db,
	$user,
	(int) ($data['screen'] ?? 0),
	(string) ($data['label'] ?? ''),
	(string) ($data['name'] ?? ''),
	$data['x'] ?? null,
	$data['y'] ?? null
);
$res['ok'] = $res['ok'] ? 1 : 0;
choosology_json_answer($res);
