<?php
/**
 * Database connection settings for Choosology.
 *
 * Resolution order (each step overrides the previous):
 * 1. No defaults: an unconfigured copy has an empty host and refuses to connect
 *    (so dev, tests and fresh clones can never fall back to the production database).
 * 2. Site config (lib/site-config.php): the server config file outside the web root, then
 *    the optional git-ignored connect.local.php. Keys host / user / password, and
 *    `database` for the main app database only (requested default 'choosology').
 * 3. Environment variables (CHOOSOLOGY_DB_*).
 *
 * CHOOSOLOGY_JSON_ERRORS=1 forces JSON (instead of HTML) for database bootstrap failures in connect.php.
 */

require_once __DIR__ . '/lib/site-config.php';

function choosology_db_settings(string $defaultDatabase): array
{
	$cfg = [
		'host' => '',
		'user' => '',
		'password' => '',
		'database' => $defaultDatabase,
	];

	$site = choosology_config();
	foreach (['host', 'user', 'password'] as $k) {
		if (array_key_exists($k, $site)) {
			$cfg[$k] = (string) $site[$k];
		}
	}
	if ($defaultDatabase === 'choosology' && !empty($site['database'])) {
		$cfg['database'] = (string) $site['database'];
	}

	$envKeys = [
		'host' => 'CHOOSOLOGY_DB_HOST',
		'user' => 'CHOOSOLOGY_DB_USER',
		'password' => 'CHOOSOLOGY_DB_PASSWORD',
		'database' => 'CHOOSOLOGY_DB_DATABASE',
	];
	foreach ($envKeys as $key => $envName) {
		$v = getenv($envName);
		if ($v !== false && $v !== '') {
			$cfg[$key] = $v;
		}
	}

	return $cfg;
}

/**
 * True when the request is served over HTTPS (including common reverse-proxy headers).
 */
function choosology_request_is_https(): bool
{
	if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
		return true;
	}
	if (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443') {
		return true;
	}
	$fp = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
	return $fp === 'https';
}

/**
 * Prefer JSON for fatal DB bootstrap errors (e.g. ajax/ or Accept: application/json).
 */
function choosology_wants_json_error_response(): bool
{
	if (getenv('CHOOSOLOGY_JSON_ERRORS') === '1') {
		return true;
	}
	if (!empty($_GET['format']) && (string) $_GET['format'] === 'json') {
		return true;
	}
	$accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
	if (stripos($accept, 'application/json') !== false) {
		return true;
	}
	$scr = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? ''));
	if ($scr !== '' && stripos($scr, '/ajax/') !== false) {
		return true;
	}
	return false;
}

/**
 * Emit a JSON error body and exit (used when DB is unavailable).
 */
function choosology_exit_json_error(int $httpCode, string $errorCode, string $message): void
{
	http_response_code($httpCode);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(
		array(
			'ok' => false,
			'error' => $errorCode,
			'code' => $httpCode,
			'message' => $message,
		),
		JSON_UNESCAPED_SLASHES
	);
	exit;
}
