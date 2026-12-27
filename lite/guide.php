<?php
/**
 * Lite: an answer to the Lab guide, or Help in the menu ("help" = the page's feature), which starts
 * it over. A form post, then back to the page; lite/menu.js asks with "panel" and puts what comes
 * back on the page it's on.
 */
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;
require_once dirname(__DIR__) . '/lib/guide-helpers.php';

$next = choosology_safe_lite_page(choosology_post('next', 'index.php'));
$goto = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$help = choosology_post('help');
	$result = $help !== '' ? array('offer' => choosology_guide_help($db, $help, 'lite')) : choosology_guide_respond(
		$db,
		choosology_post('interaction_key'),
		choosology_post('choice'),
		'lite'
	);
	$goto = (string) ($result['goto'] ?? '');
	if (choosology_post('panel') !== '') {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('goto' => $goto, 'html' => is_array($result['offer'] ?? null)
			? choosology_guide_render_panel($result['offer'], 'lite', array('action' => choosology_lite_url('guide.php'), 'next' => $next)) : ''));
		exit;
	}
}

if ($goto !== '') {
	header('Location: ' . $goto);
	exit;
}

header('Location: ' . choosology_lite_url($next));
exit;
