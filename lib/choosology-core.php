<?php
/**
 * Pure / mostly-pure Choosology helpers (safe to load without connect.php).
 */
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/date-format-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/screen-schema.php';

/** Where a new experiment's starting screen sits on the graph editor canvas. */
const CHOOSOLOGY_START_SCREEN_X = 37;
const CHOOSOLOGY_START_SCREEN_Y = 149;

/**
 * Legacy password digest: md5("cYo" . password).
 */
function choosology_legacy_password_hash(string $password): string
{
	return md5('cYo' . $password);
}

/**
 * Basic email validation for signup / legacy registerCheck.
 */
function checkEmail($email): bool
{
	$email = trim((string) $email);
	if ($email === '' || strlen($email) > 45) {
		return false;
	}
	return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function nicedatetime($date, $mode = 'datetime')
{
	if (!function_exists('choosology_format_user_date')) {
		require_once __DIR__ . '/date-format-helpers.php';
	}
	return choosology_format_user_date($date, (string) $mode);
}

function decode($str, $strip = 0)
{
	$str = (string) ($str ?? '');
	$str = html_entity_decode($str);
	if ($strip) {
		$str = strip_tags($str);
	}
	return html_entity_decode($str);
}

/** Choice payload delimiter used in advscreens.choice1..8 ("label|Q-D-|targetId"). */
function choosology_choice_delimiter(): string
{
	return '|Q-D-|';
}

/**
 * True when a screen has no valid outgoing choices (terminal / ending node).
 * Loops that only point back to the adventure begin are ignored (same as player).
 *
 * @param array<string,mixed> $screen
 */
function choosology_screen_is_ending(array $screen, $beginId): bool
{
	$begin = (string) $beginId;
	$delim = choosology_choice_delimiter();
	for ($i = 1; $i <= 8; $i++) {
		$raw = $screen['choice' . $i] ?? '';
		if ($raw === '' || $raw === null) {
			continue;
		}
		$parts = explode($delim, (string) $raw);
		if (empty($parts[0]) || empty($parts[1])) {
			continue;
		}
		if ((string) $parts[1] === $begin) {
			continue;
		}
		return false;
	}
	return true;
}

/**
 * A redirect target that stays on this site: a path ("/lite/view.php?id=3")
 * or a relative page ("view.php"). Anything with a scheme, a host ("//x"),
 * a backslash (browsers read "/\\x" as "//x") or control characters gives ''.
 */
function choosology_safe_redirect_path(string $next): string
{
	$next = trim($next, " \t");
	if ($next === '' || preg_match('/[\\\\\x00-\x1f\x7f]/', $next)) {
		return '';
	}
	if (strpos($next, '//') === 0 || preg_match('#^[a-z][a-z0-9+.-]*:#i', $next)) {
		return '';
	}
	return $next;
}

/**
 * A Lite page to return to: "view.php?id=3", also given as "lite/view.php?id=3"
 * or "/lite/view.php?id=3". Built on choosology_safe_redirect_path(), and only
 * a plain page name inside lite/ (no folders, no "..") passes; else $default.
 * Callers add the Lite base with choosology_lite_url().
 */
function choosology_safe_lite_page(string $next, string $default = 'index.php'): string
{
	$next = choosology_safe_redirect_path($next);
	$next = ltrim($next, '/');
	if (strpos($next, 'lite/') === 0) {
		$next = substr($next, 5);
	}
	if ($next === '' || !preg_match('/^[a-z0-9][a-z0-9_-]*\.php(?:[?#][^\s"\'<>]*)?$/i', $next) || strpos($next, '..') !== false) {
		return $default;
	}
	return $next;
}

/**
 * Undo connect.php's htmlspecialchars(mysqli_real_escape_string(...)) mutation of POST/GET strings.
 */
function choosology_undo_connect_string_mutation(string $value): string
{
	/* Pages that opted out of the escaping (CHOOSOLOGY_RAW_REQUEST) already hold the value as sent. */
	if (function_exists('choosology_request_is_raw') && choosology_request_is_raw()) {
		return $value;
	}
	return stripslashes(htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5));
}

/**
 * The editor puts a newline between block tags (</p>\n<p>). Play views run
 * screen text through nl2br() for older plain-text screens, which would turn
 * those into extra blank lines, so drop newlines that sit between two tags.
 */
function choosology_screen_html_trim_tag_newlines(string $html): string
{
	return (string) preg_replace('/>[ \t]*\r?\n[ \t\r\n]*</', '><', $html);
}

/**
 * Parse an urlencoded form body or query string into plain string fields.
 *
 * connect.php rewrites $_POST/$_GET with SQL and HTML escaping, which corrupts
 * multi-line text and markup. Pages that store what was typed read the
 * original request through this instead; callers must still escape for SQL/HTML.
 *
 * @return array<string,string>
 */
function choosology_raw_form_fields(string $raw): array
{
	$parsed = array();
	parse_str($raw, $parsed);
	$out = array();
	foreach ($parsed as $key => $value) {
		if (is_string($value)) {
			$out[(string) $key] = $value;
		}
	}
	return $out;
}

/**
 * Whether an <img src> is allowed in saved screen HTML.
 */
function choosology_screen_html_img_src_allowed(string $src): bool
{
	$src = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	if ($src === '') {
		return false;
	}
	if (stripos($src, 'data:') === 0 || stripos($src, 'javascript:') === 0) {
		return false;
	}
	$parts = parse_url($src);
	$path = isset($parts['path']) ? str_replace('\\', '/', (string) $parts['path']) : '';
	$query = isset($parts['query']) ? (string) $parts['query'] : '';

	if (preg_match('#(?:.*/)?ajax/pic\.php$#i', $path)) {
		parse_str($query, $qp);
		if (!empty($qp['id']) && is_numeric($qp['id']) && (int) $qp['id'] > 0) {
			return true;
		}
		return false;
	}

	$pathForExt = $path;
	if ($pathForExt === '' && (preg_match('#^https?://#i', $src) || strncmp($src, '//', 2) === 0)) {
		$abs = strncmp($src, '//', 2) === 0 ? 'https:' . $src : $src;
		$pathForExt = (string) (parse_url($abs, PHP_URL_PATH) ?? '');
	}
	if ($pathForExt === '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $src)) {
		$pathForExt = preg_replace('/[?#].*$/', '', str_replace('\\', '/', $src));
	}
	if ($pathForExt === '') {
		return false;
	}
	return (bool) preg_match('/\.(jpe?g|png|gif|webp|svg|avif|bmp|tiff?)(?:$|[?#])/i', $pathForExt);
}

/** Remove <img> tags whose src fails {@see choosology_screen_html_img_src_allowed}. */
function choosology_sanitize_screen_html_images(string $html): string
{
	return (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $m): string {
		$tag = $m[0];
		if (preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $sm)) {
			$src = $sm[1];
		} elseif (preg_match("/\bsrc\s*=\s*'([^']*)'/i", $tag, $sm)) {
			$src = $sm[1];
		} else {
			return '';
		}
		return choosology_screen_html_img_src_allowed($src) ? $tag : '';
	}, $html);
}

function makeStars($rating, $tiny = 0)
{
	if ($rating == 0) {
		$ratetext = ta('common.stars.none');
	} else {
		$ratetext = ta('common.stars.n', array('rating' => $rating));
	}
	$output = " <div class='tinystarsholder' title='$ratetext'>";
	if ($rating == 0) {
		return $output . '<span class="tinystarsholder-norating">' . th('common.stars.not_rated') . '</span></div>';
	}
	for ($x = 1.0; $x <= 5.0; $x = $x + 1.0) {
		if ($rating >= $x) {
			$w = 100;
		} else {
			$y = $rating - $x + 1;
			$w = $y * 100;
		}
		$output .= "<div class='star'><div class='avgstar' style='width: $w%'><img src=\"images/icons/ratings/greenstar-o-sm.png\"></div>
      <img src=\"images/icons/ratings/star-n-sm.png\" ></div>";
	}
	$output .= '</div>';
	return $output;
}

/**
 * Run an ALTER against `users` with session sql_mode relaxed so MySQL 8
 * does not fail on the legacy `lastlogin` DEFAULT '0000-00-00 00:00:00'.
 */
function choosology_users_alter_with_relaxed_sql_mode(mysqli $db, string $alterSql): bool
{
	$modeRow = mysqli_query($db, 'SELECT @@SESSION.sql_mode AS m');
	$oldMode = '';
	if ($modeRow && ($mr = mysqli_fetch_assoc($modeRow))) {
		$oldMode = (string) ($mr['m'] ?? '');
	}
	$relaxed = $oldMode;
	foreach (array('NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES') as $flag) {
		$relaxed = str_replace($flag, '', $relaxed);
	}
	$relaxed = trim((string) preg_replace('/,+/', ',', $relaxed), ',');
	if ($relaxed !== $oldMode) {
		mysqli_query($db, "SET SESSION sql_mode = '" . mysqli_real_escape_string($db, $relaxed) . "'");
	}
	try {
		return (bool) mysqli_query($db, $alterSql);
	} finally {
		if ($oldMode !== '' && $relaxed !== $oldMode) {
			mysqli_query($db, "SET SESSION sql_mode = '" . mysqli_real_escape_string($db, $oldMode) . "'");
		}
	}
}

/** Ratings a story needs before it can appear in Top Rated. */
const CHOOSOLOGY_TOP_RATED_MIN_RATINGS = 5;
/* Signed-out readers can rate too, with less say: each anonymous rating weighs half a
   signed-in one, and all of a story's anonymous ratings together never weigh more than
   CHOOSOLOGY_ANON_RATING_CAP of them (so at most 10 x 0.5 = 5 signed-in ratings' worth).
   Anonymous ratings never count toward the Top Rated minimum. */
const CHOOSOLOGY_ANON_RATING_WEIGHT = 0.5;
const CHOOSOLOGY_ANON_RATING_CAP = 10;

/**
 * Rounded rating count shown next to averages: exact counts are never displayed.
 * 0 -> '' (no ratings), 1-9 -> '< 10 ratings', 10-49 -> '10–50 ratings',
 * 50-99 -> '50–100 ratings', 100+ -> '100+ ratings'.
 */
function choosology_rating_count_label(int $count): string
{
	if ($count < 1) {
		return '';
	}
	if ($count < 10) {
		return t('reader.rating.count_under_10');
	}
	if ($count < 50) {
		return t('reader.rating.count_10_50');
	}
	if ($count < 100) {
		return t('reader.rating.count_50_100');
	}
	return t('reader.rating.count_100_plus');
}

/**
 * SQL condition: the row in $table (with an `adv` column) was not made by that
 * experiment's author. Authors previewing their own story never count toward its
 * stats, so their ratings and ending finds are left out of every count.
 */
function choosology_not_author_sql(string $table, string $userColumn): string
{
	return 'NOT EXISTS (SELECT 1 FROM advs au WHERE au.id = ' . $table . '.adv AND au.user = ' . $table . '.' . $userColumn . ')';
}

/** SQL condition: the story (table alias $alias) has enough signed-in readers' ratings for Top Rated. */
function choosology_top_rated_min_sql(string $alias = 'a'): string
{
	return '(SELECT COUNT(*) FROM ratings rc WHERE rc.adv = ' . $alias . ".id AND rc.who <> '' AND rc.who <> " . $alias . '.user) >= ' . CHOOSOLOGY_TOP_RATED_MIN_RATINGS;
}

/**
 * SQL expression: a story's title as readers see it. Older titles are stored encoded and carry
 * font markup, so searching or sorting the column itself would match "span" and "color".
 */
function choosology_title_plain_sql(string $alias = 'a'): string
{
	/* Encoded once more in the oldest rows, hence "&amp;" twice. */
	$sql = "REPLACE($alias.title, '&amp;', '&')";
	foreach (array('&amp;' => '&', '&lt;' => '<', '&gt;' => '>', '&quot;' => '"', '&#039;' => "\\'", '&#39;' => "\\'", '&nbsp;' => ' ') as $entity => $char) {
		$sql = "REPLACE($sql, '$entity', '$char')";
	}
	return "TRIM(REGEXP_REPLACE($sql, '<[^>]*>', ''))";
}

/** SQL condition: the title readers see contains (or with $start, begins with) $term, taken as plain text. */
function choosology_title_search_sql(mysqli $db, string $term, string $alias = 'a', bool $start = false): string
{
	$like = mysqli_real_escape_string($db, addcslashes(mb_substr($term, 0, 100), '\\%_'));
	return choosology_title_plain_sql($alias) . " LIKE '" . ($start ? '' : '%') . $like . "%'";
}

/**
 * SQL condition for "From the Archives": stories no reader has rated yet (the author's own
 * rating doesn't count). Counts the ratings rows rather than trusting the stored advs.rating,
 * which older rows may have set from a self-rating or left as ''.
 */
function choosology_archives_sql(string $alias = 'a'): string
{
	return choosology_rating_count_sql($alias) . ' = 0';
}

/** SQL expression: number of readers' ratings for the story (table alias $alias), signed-in and anonymous; the author's own don't count. */
function choosology_rating_count_sql(string $alias = 'a'): string
{
	return '(SELECT COUNT(*) FROM ratings rc WHERE rc.adv = ' . $alias . '.id AND rc.who <> ' . $alias . '.user)';
}

/** SQL expression: a rating row's weight (anonymous rows, who = '', count for less). For averages across many stories, where the per-story cap isn't applied. */
function choosology_rating_weight_sql(string $alias = 'r'): string
{
	return "IF($alias.who = '', " . CHOOSOLOGY_ANON_RATING_WEIGHT . ', 1)';
}

/**
 * A story's composite rating from its signed-in and anonymous ratings: anonymous
 * ratings weigh CHOOSOLOGY_ANON_RATING_WEIGHT each, capped at CHOOSOLOGY_ANON_RATING_CAP
 * ratings' worth in total (their average still uses every anonymous rating).
 *
 * @return array{average:float,count:int,signed:int,anonymous:int}
 */
function choosology_rating_composite(float $signedSum, int $signedCount, float $anonSum, int $anonCount): array
{
	$signedCount = max(0, $signedCount);
	$anonCount = max(0, $anonCount);
	$anonWeight = CHOOSOLOGY_ANON_RATING_WEIGHT * min($anonCount, CHOOSOLOGY_ANON_RATING_CAP);
	$weight = $signedCount + $anonWeight;
	$average = 0.0;
	if ($weight > 0) {
		$anonAverage = $anonCount > 0 ? $anonSum / $anonCount : 0.0;
		$average = round(($signedSum + $anonWeight * $anonAverage) / $weight, 1);
	}
	return array('average' => $average, 'count' => $signedCount + $anonCount, 'signed' => $signedCount, 'anonymous' => $anonCount);
}
