<?php
/**
 * Lite lab-guide choices. Form post, then redirect back to the page.
 */
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;
require_once dirname(__DIR__) . '/lib/guide-helpers.php';

$next = choosology_guide_safe_return((string) ($_POST['next'] ?? 'index.php'));
$goto = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$result = choosology_guide_respond(
		$db,
		(string) ($_POST['interaction_key'] ?? ''),
		(string) ($_POST['choice'] ?? ''),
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
