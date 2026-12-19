<?php
/**
 * Signing in, shared by Classic (ajax/authentajax.php), Lite (lite/login.php),
 * the Remember-me cookie (authent.php) and signup (lib/signup-helpers.php).
 *
 * choosology_signin_attempt() checks the password (upgrading old md5 digests)
 * and limits failed attempts; choosology_signin_start_session() is the one
 * place a session becomes signed in.
 */
require_once __DIR__ . '/password-helpers.php';

/** Failed attempts are counted over this many minutes. */
const CHOOSOLOGY_SIGNIN_WINDOW_MINUTES = 15;
/** Failed attempts allowed per account name/email in the window. */
const CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT = 8;
/** Failed attempts allowed from one network address in the window. */
const CHOOSOLOGY_SIGNIN_MAX_PER_IP = 30;

const CHOOSOLOGY_SIGNIN_THROTTLED_MESSAGE = 'Too many sign-in attempts. Wait a few minutes and try again.';

/** Pure: whether these failure counts stop further attempts. */
function choosology_signin_throttle_decision(int $accountFailures, int $ipFailures): bool
{
	return $accountFailures >= CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT || $ipFailures >= CHOOSOLOGY_SIGNIN_MAX_PER_IP;
}

/** What the visitor typed, reduced to a key (the typed name or email is not stored). */
function choosology_signin_ident_key(string $identity): string
{
	return hash('sha256', strtolower(trim($identity)));
}

function choosology_signin_client_ip(): string
{
	return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function choosology_signin_ensure_schema(mysqli $db): void
{
	static $done = array();
	$key = spl_object_id($db);
	if (!empty($done[$key])) {
		return;
	}
	mysqli_query(
		$db,
		"CREATE TABLE IF NOT EXISTS signin_failures (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			ident CHAR(64) NOT NULL,
			ip VARCHAR(45) NOT NULL DEFAULT '',
			failed_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY ident_time (ident, failed_at),
			KEY ip_time (ip, failed_at)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
	);
	$done[$key] = true;
}

/** @return array{account:int,ip:int} */
function choosology_signin_failure_counts(mysqli $db, string $identity, string $ip): array
{
	choosology_signin_ensure_schema($db);
	$ident = choosology_signin_ident_key($identity);
	$escIp = mysqli_real_escape_string($db, $ip);
	$mins = (int) CHOOSOLOGY_SIGNIN_WINDOW_MINUTES;
	$since = "failed_at > NOW() - INTERVAL $mins MINUTE";
	$a = mysqli_query($db, "SELECT COUNT(*) AS c FROM signin_failures WHERE ident = '$ident' AND $since");
	$i = $ip === '' ? false : mysqli_query($db, "SELECT COUNT(*) AS c FROM signin_failures WHERE ip = '$escIp' AND $since");
	return array(
		'account' => $a ? (int) (mysqli_fetch_assoc($a)['c'] ?? 0) : 0,
		'ip' => $i ? (int) (mysqli_fetch_assoc($i)['c'] ?? 0) : 0,
	);
}

function choosology_signin_record_failure(mysqli $db, string $identity, string $ip): void
{
	choosology_signin_ensure_schema($db);
	$ident = choosology_signin_ident_key($identity);
	$escIp = mysqli_real_escape_string($db, $ip);
	mysqli_query($db, "INSERT INTO signin_failures (ident, ip, failed_at) VALUES ('$ident', '$escIp', NOW())");
	/* Keep the table small: anything older than a day no longer matters. */
	if (random_int(1, 50) === 1) {
		mysqli_query($db, "DELETE FROM signin_failures WHERE failed_at < NOW() - INTERVAL 1 DAY");
	}
}

function choosology_signin_clear_failures(mysqli $db, string $identity): void
{
	choosology_signin_ensure_schema($db);
	$ident = choosology_signin_ident_key($identity);
	mysqli_query($db, "DELETE FROM signin_failures WHERE ident = '$ident'");
}

/**
 * The account whose name or email is $identity and whose password matches.
 * A matching old md5 digest is replaced with a modern hash on the spot.
 *
 * @return array<string,mixed>|null the users row
 */
function choosology_signin_find_account(mysqli $db, string $identity, string $password): ?array
{
	$stmt = mysqli_prepare($db, 'SELECT * FROM users WHERE name = ? OR email = ? LIMIT 5');
	if (!$stmt) {
		return null;
	}
	mysqli_stmt_bind_param($stmt, 'ss', $identity, $identity);
	mysqli_stmt_execute($stmt);
	$res = mysqli_stmt_get_result($stmt);
	$found = null;
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		if (choosology_password_verify($password, (string) ($row['pass'] ?? ''))) {
			$found = $row;
			break;
		}
	}
	mysqli_stmt_close($stmt);
	if ($found !== null && choosology_password_needs_upgrade((string) $found['pass'])) {
		choosology_password_store($db, (string) $found['name'], $password);
	}
	return $found;
}

/**
 * Check a sign-in. status: 'ok' (with 'user'), 'empty', 'wrong' or 'throttled'.
 * Wrong and throttled answers say nothing about whether the account exists.
 *
 * @return array{status:string,user?:array<string,mixed>,message:string}
 */
function choosology_signin_attempt(mysqli $db, string $identity, string $password): array
{
	$identity = trim(strip_tags($identity));
	if ($identity === '' || $password === '') {
		return array('status' => 'empty', 'message' => 'Enter a username and password.');
	}
	$ip = choosology_signin_client_ip();
	$counts = choosology_signin_failure_counts($db, $identity, $ip);
	if (choosology_signin_throttle_decision($counts['account'], $counts['ip'])) {
		return array('status' => 'throttled', 'message' => CHOOSOLOGY_SIGNIN_THROTTLED_MESSAGE);
	}
	$row = choosology_signin_find_account($db, $identity, $password);
	if ($row === null) {
		choosology_signin_record_failure($db, $identity, $ip);
		return array('status' => 'wrong', 'message' => 'Wrong username or password.');
	}
	choosology_signin_clear_failures($db, $identity);
	return array('status' => 'ok', 'user' => $row, 'message' => '');
}

/**
 * Make this session signed in as $row (a users row, or at least name/usertype).
 *
 * Options:
 *  - remember (bool, false): issue a Remember-me cookie (replacing older ones).
 *  - daily_login (bool, true): the once-a-day DataScrip check-in.
 *  - first_visit (bool, false): signup; the visit has no previous login.
 *
 * @param array<string,mixed> $row
 * @param array<string,mixed> $opts
 */
function choosology_signin_start_session(mysqli $db, array $row, array $opts = array()): void
{
	$name = (string) ($row['name'] ?? '');
	if ($name === '') {
		return;
	}
	if (session_status() === PHP_SESSION_ACTIVE) {
		@session_regenerate_id(true);
	}
	$_SESSION['user'] = $name;
	$_SESSION['usertype'] = (int) ($row['usertype'] ?? 0);
	$_SESSION['view_restricted'] = (int) ($row['view_restricted'] ?? 0);

	/* Keeps the previous login time and stamps this one; sets the Clipboard flags. */
	require_once __DIR__ . '/visit-helpers.php';
	if (!empty($opts['first_visit'])) {
		choosology_record_visit($db, array('name' => $name, 'lastlogin' => null, 'clipboard_auto' => 1));
	} else {
		choosology_record_visit($db, $row);
	}

	if (!function_exists('choosology_guide_arm_first_login')) {
		require_once __DIR__ . '/guide-helpers.php';
	}
	choosology_guide_arm_first_login($db, $row);

	if (!empty($opts['remember']) && function_exists('makeCookies')) {
		if (function_exists('eatCookies')) {
			eatCookies($name);
		}
		makeCookies($name);
	}

	if (!array_key_exists('daily_login', $opts) || !empty($opts['daily_login'])) {
		if (!function_exists('choosology_datascrip_try_daily_login')) {
			require_once __DIR__ . '/datascrip-helpers.php';
		}
		choosology_datascrip_try_daily_login($db, $name);
	}
}
