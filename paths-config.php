<?php
require_once __DIR__ . '/lib/site-config.php';
/**
 * Filesystem paths for uploaded pictures / icons (production vs local dev).
 *
 * Override for local Windows/Mac/Linux:
 * - Set CHOOSOLOGY_PICS_ROOT (and optionally CHOOSOLOGY_PICS_UNIVERSAL), or
 * - Add to connect.local.php (or the server config file, see lib/site-config.php): 'pics_root' => 'C:/path/to/pics', optionally 'pics_universal'.
 *
 * Defaults match legacy DreamHost/Linux layout.
 */

function choosology_pics_root(): string
{
	$default = '/home/abombmcgee/choosology.com/pics';

	$v = getenv('CHOOSOLOGY_PICS_ROOT');
	if ($v !== false && $v !== '') {
		return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $v), DIRECTORY_SEPARATOR);
	}

	$local = choosology_config();
	if (!empty($local['pics_root'])) {
		return rtrim(str_replace('/', DIRECTORY_SEPARATOR, (string) $local['pics_root']), DIRECTORY_SEPARATOR);
	}

	return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $default), DIRECTORY_SEPARATOR);
}

function choosology_pics_universal_dir(): string
{
	$v = getenv('CHOOSOLOGY_PICS_UNIVERSAL');
	if ($v !== false && $v !== '') {
		return rtrim(str_replace('/', DIRECTORY_SEPARATOR, $v), DIRECTORY_SEPARATOR);
	}

	$local = choosology_config();
	if (!empty($local['pics_universal'])) {
		return rtrim(str_replace('/', DIRECTORY_SEPARATOR, (string) $local['pics_universal']), DIRECTORY_SEPARATOR);
	}

	return choosology_pics_root() . DIRECTORY_SEPARATOR . 'universal';
}

/**
 * Clear cached web base (for tests that change env / SCRIPT_NAME).
 */
function choosology_web_base_reset(): void
{
	choosology_web_base(true);
}

/**
 * Web path prefix for the app (e.g. "" at domain root, "/choosology" in a subfolder).
 * Used to build absolute-style paths for JSON and Location headers.
 * Override: env CHOOSOLOGY_WEB_BASE, connect.local.php key web_base, or infer from SCRIPT_NAME.
 *
 * @param bool $reset When true, clear the static cache and return "".
 */
function choosology_web_base(bool $reset = false): string
{
	static $cached = null;
	if ($reset) {
		$cached = null;
		return '';
	}
	if ($cached !== null) {
		return $cached;
	}
	$local = choosology_config();
	if (array_key_exists('web_base', $local)) {
		$cached = rtrim(str_replace('\\', '/', (string) $local['web_base']), '/');
		return $cached;
	}
	$env = getenv('CHOOSOLOGY_WEB_BASE');
	if ($env !== false && $env !== '') {
		$cached = rtrim(str_replace('\\', '/', (string) $env), '/');
		return $cached;
	}
	if (!empty($_SERVER['SCRIPT_NAME'])) {
		$sn = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
		$trim = trim($sn, '/');
		if ($trim !== '') {
			$parts = explode('/', $trim);
			foreach (array('ajax', 'vised', 'mystuff', 'lite') as $appDir) {
				$i = array_search($appDir, $parts, true);
				if ($i !== false) {
					if ($i === 0) {
						$cached = '';
						return $cached;
					}
					$cached = '/' . implode('/', array_slice($parts, 0, $i));
					return $cached;
				}
			}
		}
		$d = rtrim(str_replace('\\', '/', dirname($sn)), '/');
		$cached = ($d === '' || $d === '.' || $d === '/') ? '' : $d;
		return $cached;
	}
	$cached = '';
	return $cached;
}

/**
 * A script or stylesheet of ours with its version, e.g. "scripts/index.js?v=t8k2f1": browsers
 * keep it for a year (.htaccess) and fetch it again as soon as the file changes. Use this for
 * every one of them, so nobody has to remember to change a number.
 */
function choosology_asset(string $path): string
{
	$changed = @filemtime(__DIR__ . '/' . $path);
	return $path . '?v=' . ($changed ? base_convert((string) $changed, 10, 36) : '0');
}

/** The browser's icon for the site, for every page's <head>. Drawn in tools/icons/. */
function choosology_icon_links(): string
{
	$url = static fn(string $file): string => htmlspecialchars(choosology_site_url(choosology_asset($file)), ENT_QUOTES, 'UTF-8');
	return '<link rel="icon" href="' . $url('favicon.ico') . '" sizes="16x16 32x32 48x48">' . "\n"
		. '<link rel="apple-touch-icon" href="' . $url('images/apple-touch-icon.png') . '">' . "\n";
}

/** Site-root URL path (leading slash, no trailing slash on base). */
function choosology_site_url(string $path): string
{
	$path = ltrim(str_replace('\\', '/', $path), '/');
	$b = choosology_web_base();
	if ($b === '' || $b === '/') {
		return '/' . $path;
	}
	return $b . '/' . $path;
}
