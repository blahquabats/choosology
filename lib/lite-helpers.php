<?php
/**
 * Choosology Lite: preference plumbing, URLs, ASCII structure, light ending panel.
 */

require_once __DIR__ . '/choosology-core.php';

const CHOOSOLOGY_UI_COOKIE = 'choosology_ui';
const CHOOSOLOGY_UI_SUGGEST_DISMISS = 'choosology_ui_suggest_dismiss';
const CHOOSOLOGY_LITE_BTN_DISMISS = 'choosology_lite_btn_dismiss';

function choosology_ui_mode_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	try {
		$chk = mysqli_query($db, "SHOW COLUMNS FROM users LIKE 'ui_mode'");
		if ($chk && mysqli_num_rows($chk) > 0) {
			return;
		}
		if (!function_exists('choosology_users_alter_with_relaxed_sql_mode')) {
			require_once __DIR__ . '/choosology-core.php';
		}
		choosology_users_alter_with_relaxed_sql_mode(
			$db,
			"ALTER TABLE users ADD COLUMN ui_mode varchar(16) NOT NULL DEFAULT 'classic'"
		);
	} catch (Throwable $e) {
		$done = false;
	}
}

function choosology_ui_normalize(?string $mode): string
{
	$mode = strtolower(trim((string) $mode));
	return ($mode === 'lite') ? 'lite' : 'classic';
}

function choosology_is_lite_host(): bool
{
	$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
	$host = preg_replace('/:\d+$/', '', $host);
	if ($host === '') {
		return false;
	}
	return (bool) preg_match('/^lite(\.|$)/', $host);
}

function choosology_is_lite_path(): bool
{
	$sn = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
	return strpos($sn, '/lite/') !== false || preg_match('#/lite$#', rtrim($sn, '/')) === 1;
}

/** True when this request should render Lite chrome. */
function choosology_is_lite_request(): bool
{
	return choosology_is_lite_host() || choosology_is_lite_path();
}

function choosology_ui_cookie_get(): string
{
	if (!isset($_COOKIE[CHOOSOLOGY_UI_COOKIE])) {
		return '';
	}
	return choosology_ui_normalize((string) $_COOKIE[CHOOSOLOGY_UI_COOKIE]);
}

function choosology_ui_cookie_set(string $mode): void
{
	$mode = choosology_ui_normalize($mode);
	$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	setcookie(CHOOSOLOGY_UI_COOKIE, $mode, array(
		'expires' => time() + 60 * 60 * 24 * 365,
		'path' => '/',
		'secure' => $secure,
		'httponly' => false,
		'samesite' => 'Lax',
	));
	$_COOKIE[CHOOSOLOGY_UI_COOKIE] = $mode;
}

/** True when the Classic header Lite button was dismissed via its × control. */
function choosology_lite_btn_dismissed(): bool
{
	return isset($_COOKIE[CHOOSOLOGY_LITE_BTN_DISMISS])
		&& (string) $_COOKIE[CHOOSOLOGY_LITE_BTN_DISMISS] === '1';
}

/**
 * Effective preferred mode: account setting > cookie > classic.
 * Defaults always classic for new users / no preference.
 */
function choosology_ui_preferred_mode(mysqli $db): string
{
	choosology_ui_mode_ensure_schema($db);
	if (!empty($_SESSION['user'])) {
		$esc = mysqli_real_escape_string($db, (string) $_SESSION['user']);
		$r = @mysqli_query($db, "SELECT ui_mode FROM users WHERE name='$esc' LIMIT 1");
		if ($r && ($row = mysqli_fetch_assoc($r)) && isset($row['ui_mode']) && (string) $row['ui_mode'] !== '') {
			return choosology_ui_normalize((string) $row['ui_mode']);
		}
	}
	$cookie = choosology_ui_cookie_get();
	return $cookie !== '' ? $cookie : 'classic';
}

function choosology_ui_save_preference(mysqli $db, string $mode): void
{
	$mode = choosology_ui_normalize($mode);
	choosology_ui_mode_ensure_schema($db);
	choosology_ui_cookie_set($mode);
	if (!empty($_SESSION['user'])) {
		$esc = mysqli_real_escape_string($db, (string) $_SESSION['user']);
		@mysqli_query($db, "UPDATE users SET ui_mode='$mode' WHERE name='$esc' LIMIT 1");
	}
}

/**
 * Absolute path URL into Lite.
 * Always under /lite/ so lite.choosology.com can share the same app root as Classic.
 */
function choosology_lite_url(string $path = ''): string
{
	$path = ltrim(str_replace('\\', '/', $path), '/');
	if ($path === '' || $path === 'index.php') {
		return choosology_site_url('lite/index.php');
	}
	if (strpos($path, 'lite/') === 0) {
		return choosology_site_url($path);
	}
	return choosology_site_url('lite/' . $path);
}

/** Classic SPA entry, optionally with hash route. */
function choosology_classic_url(string $hash = ''): string
{
	$base = choosology_site_url('index.php');
	$hash = ltrim($hash, '#');
	if ($hash === '') {
		return $base;
	}
	return $base . '#/' . ltrim($hash, '/');
}

/**
 * Rewrite img tags in adventure HTML for Lite: force max dimensions, prefer lazy loading.
 */
function choosology_lite_constrain_html_images(string $html): string
{
	if ($html === '' || stripos($html, '<img') === false) {
		return $html;
	}
	return preg_replace_callback(
		'/<img\b([^>]*)>/i',
		static function (array $m): string {
			$attrs = $m[1];
			$attrs = preg_replace('/\s(width|height)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attrs);
			if (!preg_match('/\bstyle\s*=/i', $attrs)) {
				$attrs .= ' style="max-width:100%;height:auto;"';
			} else {
				$attrs = preg_replace(
					'/\sstyle\s*=\s*("|\')(.*?)\1/i',
					' style=$1$2;max-width:100%;height:auto;$1',
					$attrs,
					1
				);
			}
			if (!preg_match('/\bloading\s*=/i', $attrs)) {
				$attrs .= ' loading="lazy"';
			}
			return '<img' . $attrs . '>';
		},
		$html
	) ?? $html;
}

/**
 * Build a read-only ASCII map of adventure structure (active screens + choices).
 *
 * @return string plain text (escape on output)
 */
function choosology_lite_ascii_structure(mysqli $db, int $advid): string
{
	if ($advid < 1) {
		return t('editor.lite_structure.ascii_no_experiment');
	}
	$esc = (int) $advid;
	$advR = mysqli_query($db, "SELECT `begin`, title FROM advs WHERE id=$esc LIMIT 1");
	$adv = $advR ? mysqli_fetch_assoc($advR) : null;
	if (!$adv) {
		return t('editor.lite_structure.ascii_not_found');
	}
	$begin = (int) ($adv['begin'] ?? 0);
	$sr = mysqli_query(
		$db,
		"SELECT id, name, title, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8
		 FROM advscreens
		 WHERE advused='$esc' AND IFNULL(deleted,0) NOT IN (1,'1')
		 ORDER BY id ASC"
	);
	if (!$sr) {
		return t('editor.lite_structure.ascii_load_failed');
	}
	$screens = array();
	while ($row = mysqli_fetch_assoc($sr)) {
		$screens[(int) $row['id']] = $row;
	}
	if (!$screens) {
		return t('editor.lite_structure.ascii_no_screens');
	}

	/* Shorten by characters, not bytes, so a cut never splits an accented letter. */
	$cut = static function (string $s, int $max): string {
		if (preg_match('/^.{' . ($max + 1) . '}/us', $s) !== 1) {
			return $s;
		}
		preg_match('/^.{' . ($max - 1) . '}/us', $s, $m);
		return ($m[0] ?? substr($s, 0, $max - 1)) . '…';
	};
	$labelOf = static function (array $s) use ($cut): string {
		$name = trim((string) ($s['name'] ?? ''));
		if ($name === '') {
			$name = trim((string) ($s['title'] ?? ''));
		}
		if ($name === '') {
			$name = t('editor.lite_structure.ascii_screen', array('id' => (int) $s['id']));
		}
		return $cut($name, 28);
	};

	$delim = choosology_choice_delimiter();
	$lines = array();
	$lines[] = t('reader.view.untitled', array('id' => $advid));
	$lines[] = '';

	foreach ($screens as $id => $s) {
		$mark = ($id === $begin) ? ' *' : '';
		$ending = choosology_screen_is_ending($s, $begin) ? ' ' . t('editor.lite_structure.ascii_end') : '';
		$lines[] = '[' . $labelOf($s) . ']' . $mark . $ending;
		$any = false;
		for ($i = 1; $i <= 8; $i++) {
			$raw = (string) ($s['choice' . $i] ?? '');
			if ($raw === '') {
				continue;
			}
			$parts = explode($delim, $raw);
			if (empty($parts[0]) || empty($parts[1])) {
				continue;
			}
			$tid = (int) $parts[1];
			if ($tid === $begin) {
				continue;
			}
			$any = true;
			$clabel = trim(html_entity_decode(strip_tags($parts[0])));
			$clabel = $cut($clabel, 24);
			$target = isset($screens[$tid]) ? $labelOf($screens[$tid]) : ('#' . $tid);
			$lines[] = '  +-- ' . $clabel . ' --> [' . $target . ']';
		}
		if (!$any && !choosology_screen_is_ending($s, $begin)) {
			$lines[] = '  ' . t('editor.lite_structure.ascii_no_choices');
		}
		$lines[] = '';
	}
	$lines[] = t('editor.lite_structure.ascii_legend');
	return implode("\n", $lines);
}

/**
 * Lite-friendly terminal outcome (no Classic rating/comment JS widgets).
 */
function choosology_lite_ending_panel_html(mysqli $db, int $advid, int $screenid): string
{
	if (function_exists('choosology_record_ending_find')) {
		$progress = choosology_record_ending_find($db, $advid, $screenid);
		$found = (int) ($progress['found'] ?? 0);
		$total = (int) ($progress['total'] ?? 0);
	} else {
		$found = 1;
		$total = 0;
	}
	$foundLabel = th('reader.ending.found', array('count' => $found));
	$outcomeNote = function_exists('choosology_ending_outcome_note')
		? choosology_ending_outcome_note($found, $total)
		: '';
	$moreHtml = $outcomeNote === ''
		? ''
		: '<p>' . htmlspecialchars($outcomeNote, ENT_QUOTES, 'UTF-8') . '</p>';

	$html = '<fieldset class="lite-ending" role="status">';
	if (!function_exists('choosology_hint')) {
		require_once __DIR__ . '/hints.php';
	}
	$html .= '<legend class="lite-ending-legend"><span class="lite-ending-pill">' . th('reader.ending.pill') . '</span>' . choosology_hint('end_node') . '</legend>';
	$html .= '<p>' . th('reader.ending.lede') . '</p>';
	$html .= '<p>' . $foundLabel . '</p>';
	$html .= $moreHtml;
	if (!function_exists('choosology_ending_comments_html')) {
		require_once __DIR__ . '/ending-helpers.php';
	}
	$html .= choosology_ending_tabs_html($db, $advid, $screenid, 'lite');
	$html .= choosology_ending_comments_html($db, $advid, $screenid);
	if (!function_exists('choosology_story_end_suggestions_html')) {
		require_once __DIR__ . '/story-suggestions.php';
	}
	if (!function_exists('choosology_lite_rating_form_html')) {
		require_once __DIR__ . '/rating-helpers.php';
	}
	$html .= choosology_lite_rating_form_html($db, $advid, $screenid, isset($_GET['from']) ? (int) $_GET['from'] : 0);
	$html .= choosology_story_end_suggestions_html($db, $advid, choosology_story_author($db, $advid), 'lite');
	$html .= '<p class="lite-muted">' . th('reader.ending.comments_in_classic', array(), array(
		'link_start' => '<a href="' . htmlspecialchars(choosology_classic_url('view/' . $advid), ENT_QUOTES, 'UTF-8') . '">',
		'link_end' => '</a>',
	)) . '</p>';
	$html .= '</fieldset>';
	return $html;
}
