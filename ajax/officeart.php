<?php
/**
 * Serves office art uploaded from Admin → Office Shop. The files live in the
 * storage folder (outside the code, so deploys leave them alone).
 */
require_once __DIR__ . '/../paths-config.php';
require_once __DIR__ . '/../lib/office-admin-helpers.php';

$file = (string) ($_GET['f'] ?? '');
if (!preg_match('/^[a-z0-9_]+(\.thumb)?\.png$/', $file)) {
	http_response_code(404);
	exit;
}
$path = choosology_office_upload_dir() . DIRECTORY_SEPARATOR . $file;
if (!is_file($path)) {
	http_response_code(404);
	exit;
}
$etag = '"' . md5_file($path) . '"';
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
/* The stored URL carries a content version (&v=), so a long cache is safe. */
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
	http_response_code(304);
	exit;
}
header('Content-Length: ' . filesize($path));
readfile($path);
