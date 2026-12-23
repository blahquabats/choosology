<?php
require_once __DIR__ . '/db-config.php';
require_once __DIR__ . '/lib/request-helpers.php';
require_once __DIR__ . '/lib/db-helpers.php';

choosology_staging_gate();
choosology_enforce_same_origin();

$s = choosology_db_settings('choosology');

/** Stop with a 503; details only outside production. */
function choosology_db_bootstrap_fail(string $detail): void
{
	if (PHP_SAPI === 'cli') {
		/* A failing exit code, so a script (the deploy's database upgrade) can't pass for done. */
		fwrite(STDERR, "Could not connect to the database: $detail\n");
		exit(1);
	}
	if (choosology_wants_json_error_response()) {
		choosology_exit_json_error(503, 'database_connection', 'Could not connect to the database.');
	}
	http_response_code(503);
	if (choosology_is_production()) {
		die('<p><strong>The lab is temporarily unavailable.</strong> Please try again shortly.</p>');
	}
	die(
		'<p><strong>Could not connect to the database.</strong></p>'
		. '<p><code>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</code></p>'
		. '<p>Database settings come from the site config file outside the web root, the optional git-ignored <code>connect.local.php</code> in this folder, or <code>CHOOSOLOGY_DB_*</code> environment variables (see <code>lib/site-config.php</code>). For local dev, copy <code>connect.local.php.example</code> to <code>connect.local.php</code>.</p>'
	);
}

if ($s['host'] === '') {
	error_log('[choosology] database is not configured (no host); see lib/site-config.php');
	choosology_db_bootstrap_fail('Database is not configured for this copy of the site (no host set).');
}
try {
	$db = mysqli_connect($s['host'], $s['user'], $s['password'], $s['database']);
} catch (mysqli_sql_exception $e) {
	error_log('[choosology] database connection failed: ' . $e->getMessage());
	choosology_db_bootstrap_fail($e->getMessage() . ' (host: ' . $s['host'] . ')');
}
if (!$db) {
	choosology_db_bootstrap_fail('mysqli_connect returned no connection (host: ' . $s['host'] . ')');
}

mysqli_set_charset($db, 'utf8mb4');
/* PHP and MySQL share one clock: Pacific time, following daylight saving. */
date_default_timezone_set('America/Los_Angeles');
mysqli_query($db, "SET time_zone='" . date('P') . "'");

/* Columns and tables this version needs (one small query when nothing is due). */
if (!defined('CHOOSOLOGY_SKIP_SCHEMA_CHECK')) {
	require_once __DIR__ . '/lib/schema.php';
	choosology_schema_check($db);
}

/* Legacy request escaping, being retired page by page (AGENTS.md "Request input").
   The request as sent stays readable through choosology_get()/choosology_post();
   pages that define CHOOSOLOGY_RAW_REQUEST skip the escaping altogether. Nested
   arrays and cookies are never escaped: code that uses them escapes them itself. */
choosology_request_capture();
if (!choosology_request_is_raw())
{
	foreach ($_POST as & $post)
	{
		if (is_string($post)) $post = htmlspecialchars(mysqli_real_escape_string($db, $post));
	}
	unset($post);
	foreach ($_GET as & $get)
	{
		if (is_string($get)) $get = htmlspecialchars(mysqli_real_escape_string($db, $get));
	}
	unset($get);
}

/* Same in every environment (PHP sets them, so php -S and Apache match). */
if (!headers_sent()) {
	header('X-Content-Type-Options: nosniff');
	header('X-Frame-Options: SAMEORIGIN');
	header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (session_status() === PHP_SESSION_NONE) {
	ini_set('session.cookie_httponly', '1');
	ini_set('session.use_strict_mode', '1');
	if (PHP_VERSION_ID >= 70300) {
		ini_set('session.cookie_samesite', 'Lax');
	}
	if (choosology_request_is_https()) {
		ini_set('session.cookie_secure', '1');
	}
	session_start();
}
