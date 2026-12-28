<?php
/**
 * Shared signup rules. Age is never written to the database.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';

function choosology_signup_under13_refusal(): string
{
	return t('auth.signup.error_under13');
}

function choosology_signup_under13_policy(): string
{
	return t('auth.signup.error_under13_ask');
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
	if ($age > 100) {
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
		return t('auth.signup.error_age');
	}
	return null;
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
		return array('ok' => 0, 'error' => t('auth.signup.error_handle_chars'));
	}
	if (strlen($name) > 45) {
		return array('ok' => 0, 'error' => t('auth.signup.error_handle_long'));
	}
	if (!function_exists('checkEmail') || !checkEmail($email)) {
		return array('ok' => 0, 'error' => t('auth.signup.error_email'));
	}
	if ($pass1 !== $pass2) {
		return array('ok' => 0, 'error' => t('auth.error.pass_mismatch'));
	}
	require_once __DIR__ . '/signin-helpers.php';
	$passError = choosology_password_length_error($pass1);
	if ($passError !== '') {
		return array('ok' => 0, 'error' => $passError);
	}


	$escName = mysqli_real_escape_string($db, $name);
	$escEmail = mysqli_real_escape_string($db, $email);
	$dup = mysqli_query($db, "SELECT name, email FROM users WHERE name = '$escName' OR email = '$escEmail' LIMIT 1");
	if ($dup && ($match = mysqli_fetch_assoc($dup))) {
		if (strcasecmp((string) $match['email'], $email) === 0) {
			return array('ok' => 0, 'error' => t('auth.signup.error_email_taken'));
		}
		return array('ok' => 0, 'error' => t('auth.signup.error_handle_taken'));
	}

	$hash = choosology_password_hash($pass1);
	$authent = md5((string) random_int(10000, 99999999) . 'cyo');
	$newsletter = $wantNewsletter ? 1 : 0;
	$welcomePending = $wantWelcome ? 1 : 0;

	$stmt = mysqli_prepare(
		$db,
		'INSERT INTO users (name, pass, email, authent, joined, hint, newsletter, welcome_pending, lastlogin, usertype, view_restricted, pic, fbshow)
		 VALUES (?, ?, ?, ?, NOW(), \'\', ?, ?, NOW(), 0, 0, 0, 0)'
	);
	if (!$stmt) {
		return array('ok' => 0, 'error' => t('auth.signup.error_db'));
	}
	mysqli_stmt_bind_param($stmt, 'ssssii', $name, $hash, $email, $authent, $newsletter, $welcomePending);
	try {
		mysqli_stmt_execute($stmt);
	} catch (mysqli_sql_exception $e) {
		mysqli_stmt_close($stmt);
		/* 1062: someone took the name between the check above and here (users_name is unique). */
		return array('ok' => 0, 'error' => t($e->getCode() === 1062 ? 'auth.signup.error_handle_taken' : 'auth.signup.error_generic'));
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

/**
 * Attempt a plain-text welcome / confirmation email. Returns true if mail() accepted it.
 */
function choosology_send_welcome_email(string $name, string $email): bool
{
	if (!function_exists('mail')) {
		return false;
	}
	$name = trim($name);
	$email = trim($email);
	if ($name === '' || $email === '' || !checkEmail($email)) {
		return false;
	}
	$subject = t('auth.email.welcome_subject');
	$body = t('auth.email.welcome_body', array('name' => $name));
	$from = 'Choosology Lab <noreply@choosology.com>';
	$headers = 'MIME-Version: 1.0' . "\r\n"
		. 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
		. 'From: ' . $from . "\r\n"
		. 'Reply-To: ' . $from . "\r\n"
		. 'X-Mailer: Choosology';
	return choosology_send_mail($email, $subject, $body, $headers);
}
