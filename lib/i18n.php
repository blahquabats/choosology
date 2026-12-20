<?php
/**
 * User-facing text: message catalogs under lang/<locale>/<namespace>.json.
 *
 * Keys are "<namespace>.<rest>" (e.g. "reader.nav.start_over"); the namespace names the file.
 * A catalog entry is either a string or {"message": "...", "context": "where/when it shows"}.
 * Keys starting with "_" (like "_meta") are ignored.
 *
 * Message syntax (a small subset of ICU MessageFormat, shared with scripts/i18n.js):
 *   {name}                                   a value
 *   {count, plural, =0 {…} one {…} other {…}}  # inside a branch is the number
 *   {kind, select, public {…} other {…}}
 * Apostrophes are plain text (no ICU quoting).
 *
 * t()  -> plain text (escape it yourself for HTML).
 * th() -> HTML element content: the message is escaped except <strong>, <em>, <b>, <i>, <br>;
 *         values are escaped; pass markup that must go in unescaped (links, bylines) as $html values.
 * ta() -> plain text escaped for an attribute value (single- or double-quoted).
 *
 * Missing keys fall back to English, then to the key itself (logged once per request).
 */

if (!defined('CHOOSOLOGY_I18N_DEFAULT')) {
	define('CHOOSOLOGY_I18N_DEFAULT', 'en');
}

function choosology_i18n_dir(): string
{
	return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lang';
}

/** Locale codes that have a folder under lang/ (e.g. en, es, pt-BR). */
function choosology_i18n_supported(): array
{
	static $list = null;
	if ($list !== null) {
		return $list;
	}
	$list = array();
	foreach ((array) @scandir(choosology_i18n_dir()) as $d) {
		if (is_string($d) && preg_match('/^[a-z]{2,3}(-[A-Z]{2})?$/', $d) && is_dir(choosology_i18n_dir() . DIRECTORY_SEPARATOR . $d)) {
			$list[] = $d;
		}
	}
	if (!in_array(CHOOSOLOGY_I18N_DEFAULT, $list, true)) {
		$list[] = CHOOSOLOGY_I18N_DEFAULT;
	}
	return $list;
}

/**
 * Best supported locale for an Accept-Language header, or '' when none matches.
 * "pt-BR" matches pt-BR, then pt; "pt" also matches the first pt-XX folder.
 */
function choosology_i18n_match_accept(string $header, array $supported): string
{
	$wanted = array();
	foreach (explode(',', $header) as $i => $part) {
		$bits = explode(';', trim($part));
		$tag = trim($bits[0]);
		if ($tag === '' || $tag === '*') {
			continue;
		}
		$q = 1.0;
		if (isset($bits[1]) && preg_match('/q\s*=\s*([0-9.]+)/', $bits[1], $m)) {
			$q = (float) $m[1];
		}
		if ($q <= 0) {
			continue;
		}
		$wanted[] = array($tag, $q, $i);
	}
	usort($wanted, function ($a, $b) {
		return $a[1] === $b[1] ? $a[2] <=> $b[2] : ($a[1] < $b[1] ? 1 : -1);
	});
	foreach ($wanted as $w) {
		$tag = $w[0];
		$parts = explode('-', str_replace('_', '-', $tag));
		$lang = strtolower($parts[0]);
		$full = isset($parts[1]) ? $lang . '-' . strtoupper($parts[1]) : $lang;
		foreach (array($full, $lang) as $cand) {
			if (in_array($cand, $supported, true)) {
				return $cand;
			}
		}
		foreach ($supported as $s) {
			if (strpos($s, $lang . '-') === 0) {
				return $s;
			}
		}
	}
	return '';
}

/**
 * The visitor's locale: an explicit choice (cookie choosology_lang), then the browser's
 * Accept-Language, then English. Tests and scripts can force one with choosology_i18n_set_locale().
 */
function choosology_locale(): string
{
	$forced = choosology_i18n_set_locale(null, true);
	if ($forced !== '') {
		return $forced;
	}
	static $cached = null;
	if ($cached !== null) {
		return $cached;
	}
	$supported = choosology_i18n_supported();
	$cookie = isset($_COOKIE['choosology_lang']) ? (string) $_COOKIE['choosology_lang'] : '';
	if ($cookie !== '' && in_array($cookie, $supported, true)) {
		return $cached = $cookie;
	}
	$accept = choosology_i18n_match_accept((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $supported);
	return $cached = ($accept !== '' ? $accept : CHOOSOLOGY_I18N_DEFAULT);
}

/** Force a locale ('' clears). Returns the forced locale. */
function choosology_i18n_set_locale(?string $locale, bool $read = false): string
{
	static $forced = '';
	if (!$read && $locale !== null) {
		$forced = $locale;
	}
	return $forced;
}

/**
 * One namespace's messages for a locale: key => message string ('' file missing → array()).
 *
 * @return array<string,string>
 */
function choosology_i18n_catalog(string $locale, string $ns): array
{
	static $cache = array();
	$k = $locale . '/' . $ns;
	if (isset($cache[$k])) {
		return $cache[$k];
	}
	$out = array();
	if (preg_match('/^[a-z]{2,3}(-[A-Z]{2})?$/', $locale) && preg_match('/^[a-z][a-z0-9_-]*$/', $ns)) {
		$path = choosology_i18n_dir() . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . $ns . '.json';
		$raw = is_file($path) ? file_get_contents($path) : false;
		$data = $raw !== false ? json_decode($raw, true) : null;
		if (is_array($data)) {
			foreach ($data as $key => $val) {
				if (!is_string($key) || $key === '' || $key[0] === '_') {
					continue;
				}
				if (is_array($val) && isset($val['message']) && is_string($val['message'])) {
					$out[$key] = $val['message'];
				} elseif (is_string($val)) {
					$out[$key] = $val;
				}
			}
		} elseif ($raw !== false) {
			error_log('choosology i18n: could not parse ' . $path);
		}
	}
	return $cache[$k] = $out;
}

/** The raw message for a key (locale, then English), or null. */
function choosology_i18n_message(string $key, ?string $locale = null): ?string
{
	$ns = strstr($key, '.', true);
	if ($ns === false || $ns === '') {
		return null;
	}
	$locale = $locale ?? choosology_locale();
	$cat = choosology_i18n_catalog($locale, $ns);
	if (isset($cat[$key])) {
		return $cat[$key];
	}
	if ($locale !== CHOOSOLOGY_I18N_DEFAULT) {
		$cat = choosology_i18n_catalog(CHOOSOLOGY_I18N_DEFAULT, $ns);
		if (isset($cat[$key])) {
			return $cat[$key];
		}
	}
	return null;
}

/** CLDR plural category for the locales we are likely to add; JS uses Intl.PluralRules. */
function choosology_i18n_plural_category(string $locale, float $n): string
{
	$lang = strtolower(explode('-', $locale)[0]);
	$i = (int) floor(abs($n));
	$isInt = floor($n) == $n;
	switch ($lang) {
		case 'ja': case 'zh': case 'ko': case 'vi': case 'th': case 'id':
			return 'other';
		case 'fr': case 'pt':
			if ($lang === 'pt' && $locale === 'pt-PT') {
				return ($n == 1 && $isInt) ? 'one' : 'other';
			}
			return ($i === 0 || $i === 1) ? 'one' : 'other';
		case 'ru': case 'uk':
			if (!$isInt) {
				return 'other';
			}
			if ($i % 10 === 1 && $i % 100 !== 11) {
				return 'one';
			}
			if ($i % 10 >= 2 && $i % 10 <= 4 && ($i % 100 < 12 || $i % 100 > 14)) {
				return 'few';
			}
			return 'many';
		case 'pl':
			if (!$isInt) {
				return 'other';
			}
			if ($i === 1) {
				return 'one';
			}
			if ($i % 10 >= 2 && $i % 10 <= 4 && ($i % 100 < 12 || $i % 100 > 14)) {
				return 'few';
			}
			return 'many';
		default: // en, es, de, it, nl, sv, ...
			return ($n == 1 && $isInt) ? 'one' : 'other';
	}
}

/**
 * Format a message. $text is applied to literal text (identity for plain, escaping for HTML),
 * $val to values; $html values go in as given.
 */
function choosology_i18n_format(string $msg, array $params, string $locale, callable $text, callable $val, array $html = array()): string
{
	$out = '';
	$len = strlen($msg);
	$buf = '';
	$i = 0;
	while ($i < $len) {
		$c = $msg[$i];
		if ($c !== '{') {
			$buf .= $c;
			$i++;
			continue;
		}
		// find the matching brace
		$depth = 0;
		$j = $i;
		for (; $j < $len; $j++) {
			if ($msg[$j] === '{') {
				$depth++;
			} elseif ($msg[$j] === '}') {
				$depth--;
				if ($depth === 0) {
					break;
				}
			}
		}
		if ($j >= $len) { // unbalanced: treat as text
			$buf .= substr($msg, $i);
			break;
		}
		$out .= $text($buf);
		$buf = '';
		$out .= choosology_i18n_format_arg(substr($msg, $i + 1, $j - $i - 1), $params, $locale, $text, $val, $html);
		$i = $j + 1;
	}
	return $out . $text($buf);
}

function choosology_i18n_format_arg(string $inner, array $params, string $locale, callable $text, callable $val, array $html): string
{
	$parts = explode(',', $inner, 3);
	$name = trim($parts[0]);
	if (count($parts) === 1) {
		if (array_key_exists($name, $html)) {
			return (string) $html[$name];
		}
		if (array_key_exists($name, $params)) {
			return $val((string) $params[$name]);
		}
		return $text('{' . $name . '}');
	}
	$type = trim($parts[1]);
	$branches = choosology_i18n_branches($parts[2] ?? '');
	$value = $params[$name] ?? '';
	$choice = null;
	if ($type === 'plural') {
		$n = (float) $value;
		$exact = '=' . (floor($n) == $n ? (string) (int) $n : (string) $n);
		if (isset($branches[$exact])) {
			$choice = $branches[$exact];
		} else {
			$cat = choosology_i18n_plural_category($locale, $n);
			$choice = $branches[$cat] ?? ($branches['other'] ?? '');
		}
		$num = floor($n) == $n ? (string) (int) $n : (string) $n;
		// # is the number (only at this level, not inside nested arguments)
		$choice = choosology_i18n_replace_hash($choice, $num);
	} elseif ($type === 'select') {
		$choice = $branches[(string) $value] ?? ($branches['other'] ?? '');
	} else {
		return $val((string) $value);
	}
	return choosology_i18n_format($choice, $params, $locale, $text, $val, $html);
}

/** Replace # outside nested {...} with the number. */
function choosology_i18n_replace_hash(string $s, string $num): string
{
	$out = '';
	$depth = 0;
	for ($i = 0, $n = strlen($s); $i < $n; $i++) {
		$c = $s[$i];
		if ($c === '{') {
			$depth++;
		} elseif ($c === '}') {
			$depth--;
		} elseif ($c === '#' && $depth === 0) {
			$out .= $num;
			continue;
		}
		$out .= $c;
	}
	return $out;
}

/** "one {a} other {b}" -> ['one' => 'a', 'other' => 'b']. */
function choosology_i18n_branches(string $s): array
{
	$out = array();
	$len = strlen($s);
	$i = 0;
	while ($i < $len) {
		while ($i < $len && ctype_space($s[$i])) {
			$i++;
		}
		$start = $i;
		while ($i < $len && $s[$i] !== '{' && !ctype_space($s[$i])) {
			$i++;
		}
		$sel = substr($s, $start, $i - $start);
		while ($i < $len && $s[$i] !== '{') {
			$i++;
		}
		if ($i >= $len || $sel === '') {
			break;
		}
		$depth = 0;
		$j = $i;
		for (; $j < $len; $j++) {
			if ($s[$j] === '{') {
				$depth++;
			} elseif ($s[$j] === '}') {
				$depth--;
				if ($depth === 0) {
					break;
				}
			}
		}
		$out[$sel] = substr($s, $i + 1, max(0, $j - $i - 1));
		$i = $j + 1;
	}
	return $out;
}

/** Escape literal message text for HTML, keeping a few inline tags. */
function choosology_i18n_escape_text(string $s): string
{
	/* Element content: apostrophes stay as typed; use ta() for attribute values. */
	$e = htmlspecialchars($s, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
	$kept = preg_replace_callback('#&lt;(/?)(strong|em|b|i)&gt;|&lt;br\s*/?&gt;#', function ($m) {
		return isset($m[2]) && $m[2] !== '' ? '<' . $m[1] . $m[2] . '>' : '<br>';
	}, $e);
	return $kept === null ? $e : $kept;
}

function choosology_i18n_missing(string $key): void
{
	static $logged = array();
	if (!isset($logged[$key])) {
		$logged[$key] = true;
		if (!getenv('CHOOSOLOGY_TESTING')) {
			error_log('choosology i18n: missing message ' . $key);
		}
	}
}

/** Plain-text message. */
function choosology_t(string $key, array $params = array()): string
{
	$msg = choosology_i18n_message($key);
	if ($msg === null) {
		choosology_i18n_missing($key);
		return $key;
	}
	$id = function (string $s): string {
		return $s;
	};
	return choosology_i18n_format($msg, $params, choosology_locale(), $id, $id);
}

/** HTML message: text escaped (inline <strong>/<em>/<b>/<i>/<br> kept), values escaped, $html values raw. */
function choosology_th(string $key, array $params = array(), array $html = array()): string
{
	$msg = choosology_i18n_message($key);
	if ($msg === null) {
		choosology_i18n_missing($key);
		return htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
	}
	$esc = function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	return choosology_i18n_format($msg, $params, choosology_locale(), 'choosology_i18n_escape_text', $esc, $html);
}

/** Plain-text message escaped for an HTML attribute value. */
function choosology_ta(string $key, array $params = array()): string
{
	return htmlspecialchars(choosology_t($key, $params), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!function_exists('t')) {
	function t(string $key, array $params = array()): string
	{
		return choosology_t($key, $params);
	}
}
if (!function_exists('th')) {
	function th(string $key, array $params = array(), array $html = array()): string
	{
		return choosology_th($key, $params, $html);
	}
}
if (!function_exists('ta')) {
	function ta(string $key, array $params = array()): string
	{
		return choosology_ta($key, $params);
	}
}

/**
 * Messages for scripts/i18n.js: a <script> that sets window.CHOOSOLOGY_I18N
 * (merging with any namespaces already sent on this page).
 *
 * @param list<string> $namespaces
 */
function choosology_i18n_script_html(array $namespaces): string
{
	$locale = choosology_locale();
	$messages = array();
	foreach ($namespaces as $ns) {
		$messages += choosology_i18n_catalog(CHOOSOLOGY_I18N_DEFAULT, $ns);
		if ($locale !== CHOOSOLOGY_I18N_DEFAULT) {
			$messages = choosology_i18n_catalog($locale, $ns) + $messages;
		}
	}
	$json = json_encode(array('locale' => $locale, 'messages' => (object) $messages), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
	return '<script>(function(w,d){var o=w.CHOOSOLOGY_I18N||{messages:{}};o.locale=d.locale;for(var k in d.messages){o.messages[k]=d.messages[k];}w.CHOOSOLOGY_I18N=o;})(window,' . $json . ');</script>';
}
