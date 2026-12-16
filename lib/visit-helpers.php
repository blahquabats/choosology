<?php
/**
 * Returning members: each new session records the previous visit (users.prev_login)
 * so the Clipboard can open itself only after a few days away and show what's new
 * since then. Schema: sql/visit_setup.sql (also applied by choosology_visit_ensure_schema()).
 *
 * A "visit" starts with any sign-in: the Classic or Lite form, or the Remember-me cookie
 * (which signs a member back in without the form).
 */

require_once __DIR__ . '/choosology-core.php';

/** Days away after which the Clipboard opens by itself and shows "Since your last visit". */
const CHOOSOLOGY_CLIPBOARD_AWAY_DAYS = 3;

function choosology_visit_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$have = array();
	$res = @mysqli_query($db, "SHOW COLUMNS FROM users WHERE Field IN ('prev_login', 'clipboard_auto')");
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$have[(string) $row['Field']] = true;
	}
	$adds = array();
	if (empty($have['prev_login'])) {
		$adds[] = 'ADD COLUMN prev_login DATETIME NULL DEFAULT NULL';
	}
	if (empty($have['clipboard_auto'])) {
		$adds[] = 'ADD COLUMN clipboard_auto TINYINT(1) NOT NULL DEFAULT 1';
	}
	if ($adds) {
		choosology_users_alter_with_relaxed_sql_mode($db, 'ALTER TABLE users ' . implode(', ', $adds));
	}
}

/** A stored login time as a timestamp, or null for empty / legacy zero dates. */
function choosology_visit_time(?string $stored): ?int
{
	$stored = trim((string) $stored);
	if ($stored === '' || strpos($stored, '0000-00-00') === 0) {
		return null;
	}
	$ts = strtotime($stored);
	return ($ts !== false && $ts > 86400) ? $ts : null;
}

/** Days since the previous visit, or null when there was none (a first visit). */
function choosology_visit_away_days(?string $prev, ?int $now = null): ?float
{
	$ts = choosology_visit_time($prev);
	if ($ts === null) {
		return null;
	}
	return max(0.0, (($now ?? time()) - $ts) / 86400);
}

/** Whether the Clipboard should open by itself: on a first visit, or after a few days away. */
function choosology_clipboard_auto_open_due(?float $awayDays, bool $enabled): bool
{
	if (!$enabled) {
		return false;
	}
	return $awayDays === null || $awayDays >= CHOOSOLOGY_CLIPBOARD_AWAY_DAYS;
}

/** Whether a member's "open the Clipboard by itself" setting is on (default on). */
function choosology_clipboard_auto_flag($value): bool
{
	return $value === null || $value === '' || (int) $value !== 0;
}

/**
 * Start a visit for a member who just signed in: keep the previous login time, stamp
 * this one, and note in the session whether the Clipboard should open by itself and
 * since when "what's new" counts.
 *
 * @param array<string,mixed> $userRow the member's users row as read before this sign-in
 */
function choosology_record_visit(mysqli $db, array $userRow): void
{
	$name = (string) ($userRow['name'] ?? '');
	if ($name === '') {
		return;
	}
	choosology_visit_ensure_schema($db);
	$prev = choosology_visit_time(isset($userRow['lastlogin']) ? (string) $userRow['lastlogin'] : null);
	$esc = mysqli_real_escape_string($db, $name);
	@mysqli_query(
		$db,
		"UPDATE users SET prev_login = IF(lastlogin > '1971-01-01', lastlogin, NULL), lastlogin = NOW() WHERE name = '$esc' LIMIT 1"
	);
	$away = $prev === null ? null : max(0.0, (time() - $prev) / 86400);
	$_SESSION['visit_prev'] = $prev === null ? '' : date('Y-m-d H:i:s', $prev);
	$_SESSION['visit_away_days'] = $away;
	$enabled = choosology_clipboard_auto_flag($userRow['clipboard_auto'] ?? null);
	$_SESSION['clipboard_auto_pending'] = choosology_clipboard_auto_open_due($away, $enabled) ? 1 : 0;
}

/**
 * When this visit follows a few days away, the previous visit's time ('Y-m-d H:i:s');
 * otherwise null. What the Clipboard's "Since your last visit" counts from.
 */
function choosology_visit_since(): ?string
{
	$prev = (string) ($_SESSION['visit_prev'] ?? '');
	$away = $_SESSION['visit_away_days'] ?? null;
	if ($prev === '' || $away === null || (float) $away < CHOOSOLOGY_CLIPBOARD_AWAY_DAYS) {
		return null;
	}
	return $prev;
}
