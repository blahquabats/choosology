<?php
/**
 * New Degrees and granted office items for the signed-in member, for the Classic
 * "Degree granted" toast. Each is returned once.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/office-admin-helpers.php';
ob_end_clean();

choosology_json_start();

if (empty($_SESSION['user'])) {
	choosology_json_answer(array('ok' => 1, 'awards' => array()));
}
choosology_json_answer(array('ok' => 1, 'awards' => choosology_awards_new($db, (string) $_SESSION['user'])));
