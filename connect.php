<?php
require_once __DIR__ . '/lib/errors.php';
require_once __DIR__ . '/db-config.php';
require_once __DIR__ . '/lib/request-helpers.php';
require_once __DIR__ . '/lib/db-helpers.php';

choosology_staging_gate();
choosology_enforce_same_origin();

$s = choosology_db_settings('choosology');

/** Stop with a 503 (lib/errors.php); details only outside production. */
function choosology_db_bootstrap_fail(string $detail): void
{
	choosology_error_respond(
		503,
		choosology_error_text('common.error.closed_title', 'The lab is closed for a moment'),
		choosology_error_text('common.error.closed_body', "We can't reach our records right now. Please try again shortly."),
		'',
		"Could not connect to the database: $detail\nDatabase settings come from the site config file outside the web root, the optional git-ignored connect.local.php in this folder, or CHOOSOLOGY_DB_* environment variables (see lib/site-config.php). For local dev, copy connect.local.php.example to connect.local.php."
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

/* PHP and MySQL share one clock: Pacific time, following daylight saving. */
date_default_timezone_set('America/Los_Angeles');
choosology_db_setup_connection($db);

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
	require_once __DIR__ . '/lib/session-helpers.php';
	choosology_session_prepare();
	session_start();
}

/* Here, not in authent.php, so that no page can miss it. */
if (!empty($_SESSION['user'])) {
	require_once __DIR__ . '/lib/suspension.php';
	choosology_suspension_check_session($db);
}
