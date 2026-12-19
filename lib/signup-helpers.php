<?php
/**
 * Shared signup rules. Age is never written to the database.
 */

function choosology_signup_under13_refusal(): string
{
	return 'Choosology does not create accounts for anyone under 13. A 13-year-old may sign up. Nothing you entered was kept.';
}

function choosology_signup_under13_policy(): string
{
	return 'Choosology does not create accounts for anyone under 13. A 13-year-old may sign up. Choosology does not keep the information entered to ask.';
}

/**
 * @return 'ok'|'under13'|'invalid'
 */
function choosology_signup_age_status($raw): string
{
	$raw = trim((string) $raw);
	if ($raw === '' || !preg_match('/^\d{1,3}$/', $raw)) {
		return 'invalid';
	}
	$age = (int) $raw;
	if ($age < 13) {
		return 'under13';
	}
	if ($age > 120) {
		return 'invalid';
	}
	return 'ok';
}

/**
 * Refusal or validation message. Null when this age may sign up.
 * Does not read or write the database.
 */
function choosology_signup_age_block_message($raw): ?string
{
	$status = choosology_signup_age_status($raw);
	if ($status === 'under13') {
		return choosology_signup_under13_refusal();
	}
	if ($status === 'invalid') {
		return 'Enter your age in whole years.';
	}
	return null;
}

/**
 * Ensure signup preference columns exist (newsletter, welcome_pending).
 */
function choosology_users_ensure_signup_columns(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$have = array();
	$r = @mysqli_query($db, 'SHOW COLUMNS FROM users');
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$have[(string) ($row['Field'] ?? '')] = true;
		}
	}
	if (empty($have['newsletter'])) {
		@mysqli_query($db, 'ALTER TABLE users ADD COLUMN newsletter tinyint(1) NOT NULL DEFAULT 0');
	}
	if (empty($have['welcome_pending'])) {
		@mysqli_query($db, 'ALTER TABLE users ADD COLUMN welcome_pending tinyint(1) NOT NULL DEFAULT 0');
	}
}

/**
 * Create an account for someone already known to be 13 or older.
 * The age is not a parameter and is not stored.
 *
 * @return array{ok:int,error?:string,name?:string,id?:int,newsletter?:int,welcome_requested?:int,welcome_sent?:int}
 */
function choosology_signup_create_account(
	mysqli $db,
	string $name,
	string $email,
	string $pass1,
	string $pass2,
	bool $wantWelcome,
	bool $wantNewsletter
): array {
	$name = trim($name);
	$email = trim($email);
	if ($name === '' || preg_match('/[^a-z0-9 ._-]/i', $name)) {
		return array('ok' => 0, 'error' => 'Lab handle must use letters, numbers, spaces, dots, underscores, or hyphens.');
	}
	if (strlen($name) > 45) {
		return array('ok' => 0, 'error' => 'Lab handle is too long (45 characters max).');
	}
	if (!function_exists('checkEmail') || !checkEmail($email)) {
		return array('ok' => 0, 'error' => 'Enter a valid contact address.');
	}
	if ($pass1 !== $pass2) {
		return array('ok' => 0, 'error' => 'Passwords do not match.');
	}
	require_once __DIR__ . '/signin-helpers.php';
	$passError = choosology_password_length_error($pass1, 5);
	if ($passError !== '') {
		return array('ok' => 0, 'error' => $passError);
	}

	choosology_users_ensure_signup_columns($db);

	$escName = mysqli_real_escape_string($db, $name);
	$escEmail = mysqli_real_escape_string($db, $email);
	$dup = mysqli_query($db, "SELECT name, email FROM users WHERE name = '$escName' OR email = '$escEmail' LIMIT 1");
	if ($dup && ($match = mysqli_fetch_assoc($dup))) {
		if (strcasecmp((string) $match['email'], $email) === 0) {
			return array('ok' => 0, 'error' => 'That contact address is already on file.');
		}
		return array('ok' => 0, 'error' => 'That lab handle is already taken.');
	}

	choosology_password_ensure_schema($db);
	$hash = choosology_password_hash($pass1);
	$authent = md5((string) random_int(10000, 99999999) . 'cyo');
	$newsletter = $wantNewsletter ? 1 : 0;
	$welcomePending = $wantWelcome ? 1 : 0;

	$colOk = false;
	$colCheck = @mysqli_query($db, "SHOW COLUMNS FROM users LIKE 'newsletter'");
	if ($colCheck && mysqli_num_rows($colCheck) > 0) {
		$colOk = true;
	}

	if ($colOk) {
		$stmt = mysqli_prepare(
			$db,
			'INSERT INTO users (name, pass, email, authent, joined, hint, newsletter, welcome_pending, lastlogin, usertype, view_restricted, pic, fbshow)
			 VALUES (?, ?, ?, ?, NOW(), \'\', ?, ?, NOW(), 0, 0, 0, 0)'
		);
		if (!$stmt) {
			return array('ok' => 0, 'error' => 'Could not file application (database).');
		}
		mysqli_stmt_bind_param($stmt, 'ssssii', $name, $hash, $email, $authent, $newsletter, $welcomePending);
	} else {
		$stmt = mysqli_prepare(
			$db,
			'INSERT INTO users (name, pass, email, authent, joined, hint, lastlogin, usertype, view_restricted, pic, fbshow)
			 VALUES (?, ?, ?, ?, NOW(), \'\', NOW(), 0, 0, 0, 0)'
		);
		if (!$stmt) {
			return array('ok' => 0, 'error' => 'Could not file application (database).');
		}
		mysqli_stmt_bind_param($stmt, 'ssss', $name, $hash, $email, $authent);
	}
	if (!mysqli_stmt_execute($stmt)) {
		mysqli_stmt_close($stmt);
		return array('ok' => 0, 'error' => 'Could not file application. Try a different handle or address.');
	}
	$userId = (int) mysqli_insert_id($db);
	mysqli_stmt_close($stmt);

	$welcomeSent = false;
	if ($wantWelcome && function_exists('choosology_send_welcome_email')) {
		$welcomeSent = choosology_send_welcome_email($name, $email);
		if ($welcomeSent) {
			@mysqli_query($db, "UPDATE users SET welcome_pending = 0 WHERE id = $userId LIMIT 1");
		}
	}

	/* A first visit: no previous login, so the Clipboard opens with the new-researcher checklist. */
	choosology_signin_start_session($db, array(
		'name' => $name,
		'usertype' => 0,
		'view_restricted' => 0,
		'joined' => date('Y-m-d H:i:s'),
		'lastlogin' => date('Y-m-d H:i:s'),
	), array('first_visit' => true));

	return array(
		'ok' => 1,
		'name' => $name,
		'id' => $userId,
		'newsletter' => $newsletter,
		'welcome_requested' => $wantWelcome ? 1 : 0,
		'welcome_sent' => $welcomeSent ? 1 : 0,
	);
}
