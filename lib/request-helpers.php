<?php
/**
 * Reading the request, and refusing cross-site posts. Loaded by connect.php.
 *
 * Request escaping is being retired gradually (AGENTS.md "Request input"):
 * connect.php still HTML- and SQL-escapes every $_GET/$_POST string for older
 * pages, but keeps the values as sent. A page that defines
 * CHOOSOLOGY_RAW_REQUEST before loading connect.php gets $_GET/$_POST as sent;
 * any page can read the original values with choosology_get()/choosology_post()
 * and must then escape at the query (lib/db-helpers.php) and at output.
 */

/** @var array{get:array<string,mixed>,post:array<string,mixed>}|null */
$GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] = $GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] ?? null;

/** Remember the request as sent. connect.php calls this before escaping anything. */
function choosology_request_capture(): void
{
	if ($GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] === null) {
		$GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] = array('get' => $_GET, 'post' => $_POST);
	}
}

/** True when this page reads $_GET/$_POST unescaped (it defined CHOOSOLOGY_RAW_REQUEST). */
function choosology_request_is_raw(): bool
{
	return defined('CHOOSOLOGY_RAW_REQUEST') && CHOOSOLOGY_RAW_REQUEST;
}

/** @return mixed */
function choosology_request_value(string $source, string $key)
{
	$data = $GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'];
	if ($data === null) {
		$data = array('get' => $_GET, 'post' => $_POST);
	}
	return $data[$source][$key] ?? null;
}

/** A query-string value exactly as sent; $default when missing or not a string. */
function choosology_get(string $key, string $default = ''): string
{
	$v = choosology_request_value('get', $key);
	return is_string($v) ? $v : $default;
}

/** A form field exactly as sent; $default when missing or not a string. */
function choosology_post(string $key, string $default = ''): string
{
	$v = choosology_request_value('post', $key);
	return is_string($v) ? $v : $default;
}

/** A whole-number query-string value; $default when missing or not a number. */
function choosology_get_int(string $key, int $default = 0): int
{
	$v = trim(choosology_get($key));
	return preg_match('/^-?\d{1,18}$/', $v) ? (int) $v : $default;
}

/** A whole-number form field; $default when missing or not a number. */
function choosology_post_int(string $key, int $default = 0): int
{
	$v = trim(choosology_post($key));
	return preg_match('/^-?\d{1,18}$/', $v) ? (int) $v : $default;
}

/**
 * Pure: "host[:port]" in lower case, without the scheme's default port.
 * '' when the value has no host.
 */
function choosology_normalize_host(string $host, string $scheme = ''): string
{
	$host = strtolower(trim($host));
	if ($host === '') {
		return '';
	}
	if (($scheme === 'http' && substr($host, -3) === ':80') || ($scheme === 'https' && substr($host, -4) === ':443')) {
		$host = substr($host, 0, strrpos($host, ':'));
	}
	return $host;
}

/**
 * Pure: may a browser POST from $origin (its Origin header, or null when it
 * sent none) reach this site, known as $allowedHosts ("host[:port]")?
 * No header: not a browser page (scripts, mail providers' one-click
 * unsubscribe), allowed. "null" or another site: refused.
 *
 * @param list<string> $allowedHosts
 */
function choosology_origin_allowed(?string $origin, array $allowedHosts): bool
{
	if ($origin === null || trim($origin) === '') {
		return true;
	}
	$parts = parse_url(trim($origin));
	if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
		return false;
	}
	$scheme = strtolower((string) $parts['scheme']);
	$host = choosology_normalize_host($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''), $scheme);
	foreach ($allowedHosts as $allowed) {
		$a = choosology_normalize_host((string) $allowed, $scheme);
		if ($a !== '' && hash_equals($a, $host)) {
			return true;
		}
	}
	return false;
}

/** The names this site answers to: the request's Host and the configured public_url. */
function choosology_request_allowed_hosts(): array
{
	$hosts = array();
	if (!empty($_SERVER['HTTP_HOST'])) {
		$hosts[] = (string) $_SERVER['HTTP_HOST'];
	}
	$cfg = function_exists('choosology_config') ? choosology_config() : array();
	$public = trim((string) ($cfg['public_url'] ?? ''));
	if ($public !== '') {
		$p = parse_url($public);
		if (is_array($p) && !empty($p['host'])) {
			$hosts[] = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
		}
	}
	return $hosts;
}

/**
 * Refuse a state-changing request that a page on another site sent
 * (cross-site request forgery). Runs for every page that loads connect.php.
 */
function choosology_enforce_same_origin(): void
{
	if (PHP_SAPI === 'cli') {
		return;
	}
	$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
	if (in_array($method, array('GET', 'HEAD', 'OPTIONS'), true)) {
		return;
	}
	$origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null;
	if (choosology_origin_allowed($origin, choosology_request_allowed_hosts())) {
		return;
	}
	error_log('[choosology] refused cross-site ' . $method . ' from ' . substr((string) $origin, 0, 100)
		. ' to ' . (string) ($_SERVER['REQUEST_URI'] ?? ''));
	if (function_exists('choosology_wants_json_error_response') && choosology_wants_json_error_response()) {
		choosology_exit_json_error(403, 'cross_site', 'This request came from another site and was refused.');
	}
	http_response_code(403);
	header('Content-Type: text/plain; charset=utf-8');
	exit('This request came from another site and was refused.');
}
