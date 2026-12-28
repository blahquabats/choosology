<?php
/**
 * Session draft for Try it yourself. JSON in, JSON out. No advs / advscreens writes.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/try-draft.php';
require_once __DIR__ . '/../lib/screen-choice-add.php';
ob_end_clean();

choosology_json_start();

$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('0', t('common.invalid_request')));
}

$op = (string) ($data['op'] ?? '');

/* Signed in since, in another tab: scripts/sign-in-again.js takes them to My Experiments. */
if (choosology_try_visitor_is_logged_in()) {
	if ($op === 'load') {
		choosology_json_answer(array('0', t('common.invalid_request')));
	}
	choosology_json_answer(array(
		'ok' => 0,
		'logged_in' => 1,
		'account' => 0,
		'error' => t('common.invalid_request'),
	));
}

if ($op === 'load') {
	$draft = choosology_try_draft_get(true);
	require_once __DIR__ . '/../lib/visitor-pictures.php';
	choosology_visitor_pictures_tidy($db);
	require_once __DIR__ . '/../lib/graph-save.php';
	choosology_json_answer(array($draft['adv'], array_map('choosology_graph_screen', $draft['screens'])));
}

if ($op === 'sync') {
	$boxes = $data['boxes'] ?? array();
	if (!is_array($boxes)) {
		choosology_json_answer(array('ok' => 0, 'account' => 0, 'error' => t('editor.try.invalid')));
	}
	unset($boxes['advid']);
	$draft = choosology_try_draft_get(true);
	$result = choosology_try_apply_boxes($draft, $boxes);
	if (!empty($result['ok'])) {
		choosology_try_draft_store($result['draft']);
	}
	choosology_json_answer(array(
		'ok' => (int) $result['ok'],
		'account' => (int) $result['account'],
		'error' => (string) $result['error'],
	));
}

if ($op === 'savetext') {
	$id = (string) ($data['id'] ?? '');
	$draft = choosology_try_draft_get(true);
	$labels = array();
	if (isset($data['choices']) && is_array($data['choices'])) {
		$labels = $data['choices'];
	}
	$result = choosology_try_save_screen(
		$draft,
		$id,
		(string) ($data['name'] ?? ''),
		(string) ($data['text'] ?? ''),
		$labels
	);
	if (!empty($result['ok'])) {
		choosology_try_draft_store($result['draft']);
	}
	choosology_json_answer(array(
		'ok' => (int) $result['ok'],
		'account' => 0,
		'error' => (string) $result['error'],
	));
}

if ($op === 'addchoice') {
	$result = choosology_try_add_choice_screen(
		choosology_try_draft_get(true),
		(string) ($data['id'] ?? ''),
		(string) ($data['label'] ?? ''),
		(string) ($data['name'] ?? ''),
		$data['x'] ?? null,
		$data['y'] ?? null
	);
	if (!empty($result['ok'])) {
		choosology_try_draft_store($result['draft']);
	}
	choosology_json_answer(array(
		'ok' => empty($result['ok']) ? 0 : 1,
		'account' => (int) ($result['account'] ?? 0),
		'error' => (string) ($result['error'] ?? ''),
		'field' => (string) ($result['field'] ?? ''),
		'screen_id' => (string) ($result['screen_id'] ?? ''),
		'slot' => (int) ($result['slot'] ?? 0),
	));
}

choosology_json_answer(array('0', t('editor.error.unknown_request')));
