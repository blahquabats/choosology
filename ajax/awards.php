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

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 1, 'awards' => array()));
	exit;
}
echo json_encode(array('ok' => 1, 'awards' => choosology_awards_collect($db, (string) $_SESSION['user'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
