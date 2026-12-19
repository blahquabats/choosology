<?php
/**
 * Save date-format preference (cookie + account when signed in), then redirect.
 */
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (isset($_POST['date_format'])) {
		$fmt = choosology_date_format_normalize(choosology_post('date_format'));
		choosology_date_format_save($db, $fmt);
	}
	if (isset($_POST['guide_enabled'])) {
		choosology_guide_set_enabled($db, choosology_post('guide_enabled') !== '0');
	}
}

$next = choosology_safe_lite_page(choosology_post('next', choosology_get('next', 'index.php')));
header('Location: ' . choosology_lite_url($next));
exit;
