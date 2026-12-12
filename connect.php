<?php
require_once __DIR__ . '/db-config.php';

choosology_staging_gate();

$s = choosology_db_settings('choosology');

/** Stop with a 503; details only outside production. */
function choosology_db_bootstrap_fail(string $detail): void
{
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
mysqli_query($db, "SET time_zone='-07:00'");

foreach ($_POST as & $post)
{
	if(!is_array($post)) $post = htmlspecialchars(mysqli_real_escape_string($db, $post));
}
foreach ($_COOKIE as & $cookie)
{
	//$cookie = htmlspecialchars(mysqli_real_escape_string($db, $cookie));
}
foreach ($_GET as & $get)
{
	$get = htmlspecialchars(mysqli_real_escape_string($db, $get));
}

$sel = "cYo";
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
if (!isset($_SESSION['user']) || $_SESSION['user'] == "")
{
    if (($_GET['project_lazarus'] ?? null) != "go") 
    {
        //echo "Not yet! :)<META http-equiv='refresh' content='0;URL=http://www.cyocyoa.com'>";
        //die();
    }
}
?>