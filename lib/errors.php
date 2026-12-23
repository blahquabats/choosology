<?php
declare(strict_types=1);

/**
 * What happens when a page fails. connect.php loads this before anything else.
 *
 * An error nothing caught (since PHP 8.1 that includes every failed query, with or without
 * "@") is written to the error log under a short reference, and the visitor gets a plain
 * sentence with that reference in the form the request was made in: a page, a piece of a
 * Classic window, or JSON. Details are shown only outside production.
 *
 * Code that can do something better about a failure still catches it itself.
 */

/** Pure: a short code to find an error by, easy to read aloud (no 0/O or 1/I). */
function choosology_error_reference(): string
{
	$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	$ref = '';
	for ($i = 0; $i < 6; $i++) {
		$ref .= $letters[random_int(0, 31)];
	}
	return $ref;
}

/** Pure: one log line. File names and functions only: arguments can hold passwords. */
function choosology_error_log_line(Throwable $e, string $ref, string $where): string
{
	$at = array(basename($e->getFile()) . ':' . $e->getLine());
	foreach (array_slice($e->getTrace(), 0, 6) as $f) {
		$at[] = ($f['function'] ?? '?') . '() ' . basename((string) ($f['file'] ?? '')) . ':' . ($f['line'] ?? 0);
	}
	return "[choosology] error $ref on $where: " . get_class($e) . ': ' . $e->getMessage() . ' at ' . implode(' < ', $at);
}

/** Pure: 'json', 'fragment' (part of a Classic window) or 'page', from the request. */
function choosology_error_format(array $server, bool $wantsJson): string
{
	if ($wantsJson) {
		return 'json';
	}
	return strcasecmp((string) ($server['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0 ? 'fragment' : 'page';
}

/** Pure: the answer's body. $detail is '' in production. */
function choosology_error_body(string $format, string $title, string $text, string $refText, string $detail, string $home): string
{
	if ($format === 'json') {
		$out = array('ok' => 0, 'error' => trim($text . ' ' . $refText));
		if ($detail !== '') {
			$out['detail'] = $detail;
		}
		return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}
	$esc = static function (string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
	$box = '<div class="site-error" role="alert"><h2>' . $esc($title) . '</h2><p>' . $esc($text) . '</p>'
		. ($refText !== '' ? '<p class="site-error-ref">' . $esc($refText) . '</p>' : '')
		. ($detail !== '' ? '<pre class="site-error-detail">' . $esc($detail) . '</pre>' : '');
	if ($format === 'fragment') {
		return $box . '</div>';
	}
	/* Its own few styles: whatever failed may be what the stylesheets depend on. */
	return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
		. $esc($title) . '</title><style>body{margin:0;padding:3rem 1rem;background:#d4ded4;color:#222;font:16px/1.5 Verdana,Geneva,sans-serif}'
		. '.site-error{max-width:32rem;margin:0 auto;padding:1rem 1.5rem;background:#fffef6;border:2px solid #333}h2{margin:0 0 .5rem;font-size:1.25rem}'
		. '.site-error-ref{color:#555;font-size:.85rem}pre{overflow:auto;font-size:.8rem;white-space:pre-wrap}</style></head><body>'
		. $box . '<p><a href="' . $esc($home) . '">' . $esc(choosology_error_text('common.error.home', 'Back to Choosology')) . '</a></p></div></body></html>';
}

/** Catalog text, or $plain when the catalog itself can't be read. */
function choosology_error_text(string $key, string $plain, array $params = array()): string
{
	try {
		require_once __DIR__ . '/i18n.php';
		$text = t($key, $params);
		return $text === $key ? $plain : $text;
	} catch (Throwable $e) {
		return $plain;
	}
}

/** Answer this request with an error and stop. */
function choosology_error_respond(int $status, string $title, string $text, string $ref, string $detail): void
{
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, "$title" . ($detail !== '' ? ": $detail" : '') . "\n");
		exit(1);
	}
	$production = !function_exists('choosology_is_production') || choosology_is_production();
	$refText = $ref === '' ? '' : choosology_error_text('common.error.reference', "Reference: $ref", array('ref' => $ref));
	$format = choosology_error_format($_SERVER, function_exists('choosology_wants_json_error_response') && choosology_wants_json_error_response());
	while (ob_get_level() > 0 && @ob_end_clean()) {
		/* drop what the page had written so far */
	}
	if (headers_sent()) {
		/* Too late for a clean answer: add the notice where the page stopped. */
		$format = $format === 'json' ? 'json' : 'fragment';
	} else {
		http_response_code($status);
		header('Content-Type: ' . ($format === 'json' ? 'application/json' : 'text/html') . '; charset=utf-8');
		header('Cache-Control: no-store');
	}
	$home = preg_replace('#/(?:lite|ajax|mystuff|vised)/[^/]*$|/[^/]*$#', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
	echo choosology_error_body($format, $title, $text, $refText, $production ? '' : $detail, (string) $home);
	exit(1);
}

/** An error nothing caught. */
function choosology_error_uncaught(Throwable $e): void
{
	$ref = choosology_error_reference();
	/* The path only: query strings can carry reset and unsubscribe codes. */
	$where = PHP_SAPI === 'cli'
		? basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'script'))
		: ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
	$line = choosology_error_log_line($e, $ref, $where);
	if (PHP_SAPI !== 'cli') {
		error_log($line);
	}
	choosology_error_respond(
		500,
		choosology_error_text('common.error.title', 'Something went wrong'),
		choosology_error_text('common.error.body', 'That was our fault, not yours. It has been noted. Please try again in a moment.'),
		$ref,
		PHP_SAPI === 'cli' ? $line : get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()
	);
}

set_exception_handler('choosology_error_uncaught');

/* Errors PHP doesn't throw (out of memory, out of time, a page that doesn't compile). */
register_shutdown_function(static function (): void {
	$last = error_get_last();
	if ($last !== null && in_array($last['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)
		&& strpos((string) $last['message'], 'Uncaught ') !== 0) {
		choosology_error_uncaught(new ErrorException((string) $last['message'], 0, (int) $last['type'], (string) $last['file'], (int) $last['line']));
	}
});
