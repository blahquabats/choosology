<?php
/**
 * Lab guide API for Classic.
 * action=signal  { feature, surface }, or feature "story" with an experiment's id: what it has reached
 * action=respond { interaction_key, choice }
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/guide-helpers.php';
ob_end_clean();

choosology_json_start();

$data = choosology_json_body() ?? $_POST;

$action = (string) ($data['action'] ?? '');
if ($action === 'signal') {
	$feature = (string) ($data['feature'] ?? '');
	$surface = (string) ($data['surface'] ?? 'classic');
	if ($feature === 'story') {
		$feature = choosology_guide_story_feature($db, (string) ($_SESSION['user'] ?? ''), (int) ($data['id'] ?? 0));
	}
	$offer = choosology_guide_signal($db, $feature, $surface);
	if (is_array($offer)) {
		$offer['html'] = choosology_guide_render_panel($offer, 'classic');
	}
	choosology_json_answer(array(
		'ok' => 1,
		'feature' => strtolower(trim($feature)),
		'offer' => $offer,
	));
}

if ($action === 'respond') {
	$result = choosology_guide_respond(
		$db,
		(string) ($data['interaction_key'] ?? ''),
		(string) ($data['choice'] ?? ''),
		(string) ($data['surface'] ?? 'classic')
	);
	if (empty($result['ok'])) {
		choosology_json_answer(array(
			'ok' => 0,
			'error' => (string) ($result['error'] ?? 'That choice is not available.'),
			'feature' => (string) ($result['feature'] ?? ''),
			'offer' => null,
		));
	}
	$offer = $result['offer'] ?? null;
	if (is_array($offer)) {
		$offer['html'] = choosology_guide_render_panel($offer, 'classic');
	}
	choosology_json_answer(array(
		'ok' => 1,
		'feature' => (string) ($result['feature'] ?? ''),
		'offer' => $offer,
		'goto' => (string) ($result['goto'] ?? ''),
	));
}

choosology_json_answer(array('ok' => 0, 'error' => 'Unknown action.'));
