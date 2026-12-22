<?php
/**
 * Lite: follow or stop following a member, or mark the follow notices on Home read,
 * then go back to the page the form was on.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/follow-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $user !== '' && hash_equals(choosology_follow_token(), choosology_post('token'))) {
	$op = choosology_post('op');
	if ($op === 'read') {
		choosology_follow_ensure_schema($db);
		choosology_follow_mark_read($db, $user);
	} elseif ($op === 'follow' || $op === 'stop') {
		choosology_follow_set($db, $user, choosology_post('user'), $op === 'follow');
	}
}
/* The button's own wording shows whether it worked; an expired form leaves it as it was. */
header('Location: ' . choosology_lite_url(choosology_safe_lite_page(choosology_post('next'))), true, 303);
exit;
