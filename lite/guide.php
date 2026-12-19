<?php
/**
 * Lite lab-guide choices. Form post, then redirect back to the page.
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
	$result = choosology_guide_respond(
		$db,
		choosology_post('interaction_key'),
		choosology_post('choice'),
		'lite'
	);
	$goto = (string) ($result['goto'] ?? '');
}

if ($goto !== '') {
	header('Location: ' . $goto);
	exit;
}

header('Location: ' . choosology_lite_url($next));
exit;
