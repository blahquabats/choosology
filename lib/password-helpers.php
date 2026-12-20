<?php
/**
 * Password storage. New and changed passwords use password_hash(); the old
 * md5("cYo" . password) digests still verify and are replaced with a modern
 * hash the next time their owner signs in (choosology_signin_attempt()).
 *
 * users.pass was VARCHAR(45), too short for password_hash(): every write goes
 * through choosology_password_ensure_schema() first (sql/password_hash_setup.sql
 * does the same by hand).
 */
require_once __DIR__ . '/choosology-core.php';

/** bcrypt reads only the first 72 bytes; longer passwords are refused at entry. */
const CHOOSOLOGY_PASSWORD_MAX_BYTES = 72;

/** Shortest password accepted anywhere (sign-up, password change, reset link). */
const CHOOSOLOGY_PASSWORD_MIN_BYTES = 6;

function choosology_password_hash(string $password): string
{
	return password_hash($password, PASSWORD_DEFAULT);
}

/** True for an old md5 digest (32 hex characters). */
function choosology_password_is_legacy(string $stored): bool
{
	return preg_match('/^[0-9a-f]{32}$/i', trim($stored)) === 1;
}

/**
 * The forms a password may have had when its md5 digest was made. Classic
 * sign-in used to hash the password after connect.php's escaping
 * (htmlspecialchars(mysqli_real_escape_string(...))), and before PHP 8.1
 * htmlspecialchars() left single quotes alone, so all three are tried.
 *
 * @return list<string>
 */
function choosology_password_legacy_variants(string $password): array
{
	$sqlEscaped = strtr($password, array(
		"\\" => "\\\\", "\0" => "\\0", "\n" => "\\n", "\r" => "\\r",
		"'" => "\\'", '"' => '\\"', "\x1a" => "\\Z",
	));
	return array_values(array_unique(array(
		$password,
		htmlspecialchars($sqlEscaped, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401),
		htmlspecialchars($sqlEscaped, ENT_COMPAT | ENT_HTML401),
	)));
}

function choosology_password_verify(string $password, string $stored): bool
{
	$stored = trim($stored);
	if ($stored === '' || $password === '') {
		return false;
	}
	if (choosology_password_is_legacy($stored)) {
		$stored = strtolower($stored);
		foreach (choosology_password_legacy_variants($password) as $candidate) {
			if (hash_equals($stored, choosology_legacy_password_hash($candidate))) {
				return true;
			}
		}
		return false;
	}
	if (strpos($stored, '$') !== 0) {
		return false; /* e.g. the unusable value a removed account is left with */
	}
	return password_verify($password, $stored);
}

/** True when a verified password should be stored again with today's hash. */
function choosology_password_needs_upgrade(string $stored): bool
{
	return choosology_password_is_legacy($stored) || password_needs_rehash(trim($stored), PASSWORD_DEFAULT);
}

/** '' when acceptable, else a sentence for the form. */
function choosology_password_length_error(string $password, int $min = CHOOSOLOGY_PASSWORD_MIN_BYTES): string
{
	if (strlen($password) < $min) {
		return t('auth.password.too_short', array('min' => $min));
	}
	if (strlen($password) > CHOOSOLOGY_PASSWORD_MAX_BYTES) {
		return t('auth.password.too_long', array('max' => CHOOSOLOGY_PASSWORD_MAX_BYTES));
	}
	return '';
}

/** Widen users.pass so it holds password_hash() output. Safe to call often. */
function choosology_password_ensure_schema(mysqli $db): void
{
	static $done = array();
	$key = spl_object_id($db);
	if (!empty($done[$key])) {
		return;
	}
	$res = @mysqli_query($db, "SHOW COLUMNS FROM users LIKE 'pass'");
	$row = $res ? mysqli_fetch_assoc($res) : null;
	if (is_array($row) && preg_match('/char\((\d+)\)/i', (string) $row['Type'], $m) && (int) $m[1] < 255) {
		mysqli_query($db, "ALTER TABLE users MODIFY pass VARCHAR(255) NOT NULL");
	}
	$done[$key] = true;
}

/** Store a new password for $name; false when nothing was updated. */
function choosology_password_store(mysqli $db, string $name, string $password): bool
{
	choosology_password_ensure_schema($db);
	$hash = choosology_password_hash($password);
	$stmt = mysqli_prepare($db, 'UPDATE users SET pass = ? WHERE name = ? LIMIT 1');
	if (!$stmt) {
		return false;
	}
	mysqli_stmt_bind_param($stmt, 'ss', $hash, $name);
	$ok = mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0;
	mysqli_stmt_close($stmt);
	return $ok;
}
