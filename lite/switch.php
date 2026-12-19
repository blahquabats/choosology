<?php
/**
 * Switch Classic ↔ Lite preference and redirect.
 * GET: to=lite|classic, optional next= (path or full relative URL on this host)
 */
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;

$to = choosology_ui_normalize(choosology_get('to', 'lite'));
choosology_ui_save_preference($db, $to);

$next = choosology_safe_redirect_path(choosology_get('next'));
if ($next !== '') {
	if ($next[0] !== '/') {
		$next = '/' . $next;
	}
} else {
	$next = '';
}

if ($to === 'lite') {
	if ($next === '' || strpos($next, '/lite') === false) {
		$next = choosology_lite_url('index.php');
	}
} else {
	if ($next === '' || strpos($next, '/lite') !== false) {
		$next = choosology_site_url('index.php') . '?stay=1#/home';
	} elseif (strpos($next, 'stay=') === false && strpos($next, 'index.php') !== false) {
		/* Insert before any #route so it stays a query parameter. */
		$hashPos = strpos($next, '#');
		$path = $hashPos === false ? $next : substr($next, 0, $hashPos);
		$hash = $hashPos === false ? '' : substr($next, $hashPos);
		$next = $path . (strpos($path, '?') !== false ? '&' : '?') . 'stay=1' . $hash;
	}
}

header('Location: ' . $next);
exit;
