<?php
/**
 * Per-environment site configuration. Secrets never live in the repository.
 *
 * Sources (later wins, key by key):
 *  1. Server config file OUTSIDE the web root:
 *       env CHOOSOLOGY_CONFIG_FILE, else <parent of app dir>/choosology-config/<app dir name>.php
 *       e.g. app in /home/USER/choosology.com         -> /home/USER/choosology-config/choosology.com.php
 *            app in /home/USER/staging.choosology.com -> /home/USER/choosology-config/staging.choosology.com.php
 *  2. connect.local.php in the app dir (git-ignored; local dev and cloud sessions).
 * CHOOSOLOGY_* environment variables still override individual settings where supported.
 *
 * Each source is a PHP file returning an array. Keys:
 *   env              'production' | 'staging' | 'dev' (default 'dev' when nothing says otherwise)
 *   host, user, password   database connection (no defaults: unconfigured copies fail closed)
 *   database         main app database name (default 'choosology'); test DBs are never overridden
 *   pics_root, pics_universal, web_base   see paths-config.php
 *   mail_redirect_to non-production only: send every outgoing email to this address instead
 *   session_dir      where sign-ins are kept (default: beside this file; see session-helpers.php)
 *   staging_key      staging only: visitors need ?staging_key=<value> once (sets a cookie)
 */

function choosology_app_dir(): string
{
	return dirname(__DIR__);
}

/** Path of the server-side config file for this copy of the app (may not exist). */
function choosology_server_config_path(): string
{
	$env = getenv('CHOOSOLOGY_CONFIG_FILE');
	if ($env !== false && $env !== '') {
		return $env;
	}
	$app = choosology_app_dir();
	return dirname($app) . DIRECTORY_SEPARATOR . 'choosology-config' . DIRECTORY_SEPARATOR . basename($app) . '.php';
}

/**
 * Merged configuration array (cached).
 *
 * @param bool $reset Clear the cache (tests).
 */
function choosology_config(bool $reset = false): array
{
	static $cached = null;
	if ($reset) {
		$cached = null;
	}
	if ($cached !== null) {
		return $cached;
	}
	$cfg = array();
	foreach (array(choosology_server_config_path(), choosology_app_dir() . DIRECTORY_SEPARATOR . 'connect.local.php') as $file) {
		if (is_readable($file)) {
			$part = include $file;
			if (is_array($part)) {
				$cfg = array_merge($cfg, $part);
			}
		}
	}
	$cached = $cfg;
	return $cached;
}

/** 'production', 'staging' or 'dev'. Anything unrecognised is treated as 'dev'. */
function choosology_env(): string
{
	$env = getenv('CHOOSOLOGY_ENV');
	if ($env === false || $env === '') {
		$env = (string) (choosology_config()['env'] ?? 'dev');
	}
	$env = strtolower(trim($env));
	return in_array($env, array('production', 'staging', 'dev'), true) ? $env : 'dev';
}

function choosology_is_production(): bool
{
	return choosology_env() === 'production';
}

/**
 * Decide where an outgoing email really goes.
 * Production: unchanged. Elsewhere: redirected to mail_redirect_to, or null (do not send).
 *
 * @return array{to:string,subject:string,body:string}|null
 */
function choosology_mail_route(string $to, string $subject, string $body): ?array
{
	$env = choosology_env();
	if ($env === 'production') {
		return array('to' => $to, 'subject' => $subject, 'body' => $body);
	}
	$redirect = trim((string) (choosology_config()['mail_redirect_to'] ?? ''));
	if ($redirect === '') {
		return null;
	}
	return array(
		'to' => $redirect,
		'subject' => '[' . $env . ' -> ' . $to . '] ' . $subject,
		'body' => '(' . $env . ' copy; originally addressed to ' . $to . ")\n\n" . $body,
	);
}

/**
 * Send a plain-text email, honouring the environment's mail policy.
 * Returns true only if mail() accepted a message.
 */
function choosology_send_mail(string $to, string $subject, string $body, string $headers): bool
{
	$route = choosology_mail_route($to, $subject, $body);
	if ($route === null) {
		error_log('[choosology] ' . choosology_env() . ': email to ' . $to . ' not sent (set mail_redirect_to to receive it): ' . $subject);
		return false;
	}
	if (!function_exists('mail')) {
		return false;
	}
	return (bool) @mail($route['to'], '=?UTF-8?B?' . base64_encode($route['subject']) . '?=', $route['body'], $headers);
}

/**
 * Staging protection for web requests: never indexed, and gated by staging_key when set.
 * Works under FastCGI (no reliance on HTTP basic auth headers).
 */
function choosology_staging_gate(): void
{
	if (PHP_SAPI === 'cli' || choosology_env() !== 'staging') {
		return;
	}
	if (!headers_sent()) {
		header('X-Robots-Tag: noindex, nofollow');
	}
	$key = (string) (choosology_config()['staging_key'] ?? '');
	if ($key === '') {
		return;
	}
	$expected = hash_hmac('sha256', 'choosology-staging', $key);
	if (isset($_GET['staging_key']) && hash_equals($key, (string) $_GET['staging_key'])) {
		setcookie('choosology_staging', $expected, array(
			'expires' => time() + 60 * 60 * 24 * 90,
			'path' => '/',
			'httponly' => true,
			'samesite' => 'Lax',
			'secure' => choosology_request_is_https(),
		));
		return;
	}
	if (isset($_COOKIE['choosology_staging']) && hash_equals($expected, (string) $_COOKIE['choosology_staging'])) {
		return;
	}
	http_response_code(403);
	header('Content-Type: text/plain; charset=utf-8');
	echo "Staging site. Access requires the staging key.\n";
	exit;
}
