<?php
/** Try it yourself in Lite: the visitor's draft, as a list of screens (lite/write.php). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

if (!empty($_SESSION['user'])) {
	header('Location: ' . choosology_lite_url('write.php'));
	exit;
}
$writeTry = true;
require __DIR__ . '/write.php';
