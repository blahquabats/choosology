<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db-config.php';
date_default_timezone_set('America/Los_Angeles');

/**
 * Remember-me cookie: two random 160-bit codes stored in `oven`, valid for
 * CHOOSOLOGY_REMEMBER_DAYS. Older cookies (md5 code1) no longer match the
 * format and are ignored, so their holders simply sign in again.
 */
const CHOOSOLOGY_REMEMBER_DAYS = 30;

function choosology_remember_code_ok($code): bool
{
	return is_string($code) && preg_match('/^[0-9a-f]{40}$/', $code) === 1;
}

function makeCookies($name, $c1 = "", $c2 = "")
{
	global $db;
	if ($c1 && $c2)
	{
		eatCookies($name, $c1, $c2);
	}
	$code1 = bin2hex(random_bytes(20));
	$code2 = bin2hex(random_bytes(20));

	$days = (int) CHOOSOLOGY_REMEMBER_DAYS;
	choosology_db_exec($db, 'DELETE FROM oven WHERE assigned < NOW() - INTERVAL ? DAY', array($days));
	choosology_db_exec($db, 'INSERT INTO oven (user, code1, code2, assigned) VALUES (?, ?, ?, NOW())', array((string) $name, $code1, $code2));
	$cookie = serialize(array((string) $name, $code1, $code2));
	$secure = choosology_request_is_https();
	$exp = time() + 60 * 60 * 24 * CHOOSOLOGY_REMEMBER_DAYS;
	setcookie('choosologyLogin', $cookie, array(
		'expires' => $exp,
		'path' => '/',
		'secure' => $secure,
		'httponly' => true,
		'samesite' => 'Lax',
	));
}

/** Forget this device's Remember-me codes, or (without codes) every device's. */
function eatCookies($user, $c1 = "", $c2 = "")
{
	global $db;
	if ($c1 && $c2) {
		choosology_db_exec($db, 'DELETE FROM oven WHERE user = ? AND code1 = ? AND code2 = ?', array((string) $user, (string) $c1, (string) $c2));
	} else {
		choosology_db_exec($db, 'DELETE FROM oven WHERE user = ?', array((string) $user));
	}
}


require_once __DIR__ . '/lib/suspension.php';
if (empty($_SESSION['user']) && array_key_exists('choosologyLogin', $_COOKIE))
{
	/* connect.php leaves cookies untouched: everything here is validated before use. */
	$cookieData = @unserialize((string) $_COOKIE['choosologyLogin'], ['allowed_classes' => false]);
	if (!is_array($cookieData) || count($cookieData) !== 3) {
		$cookieData = @unserialize(stripslashes((string) $_COOKIE['choosologyLogin']), ['allowed_classes' => false]);
	}
	$cuser = is_array($cookieData) && count($cookieData) === 3 ? array_values($cookieData) : null;
	if ($cuser !== null && is_string($cuser[0]) && $cuser[0] !== ''
		&& choosology_remember_code_ok($cuser[1]) && choosology_remember_code_ok($cuser[2]))
	{
		$cresult = choosology_db_one(
			$db,
			'SELECT users.* FROM oven JOIN users ON oven.user = users.name
			 WHERE oven.user = ? AND oven.code1 = ? AND oven.code2 = ? AND oven.assigned > NOW() - INTERVAL ? DAY LIMIT 1',
			array($cuser[0], $cuser[1], $cuser[2], CHOOSOLOGY_REMEMBER_DAYS)
		);
		if ($cresult && !choosology_is_suspended($cresult))
		{
			/* Signing back in with the Remember-me cookie is a sign-in like any other. */
			require_once __DIR__ . '/lib/signin-helpers.php';
			choosology_signin_start_session($db, $cresult);
		}
	}
}

if (!isset($error))
	$error = "";

$result2 = null;
if (!empty($_SESSION['user']))
{
	$result2 = choosology_db_one($db, 'SELECT * FROM users WHERE name = ?', array((string) $_SESSION['user']));
}
if ($result2)
{
	$alluserinfo = $result2;
	$name = $alluserinfo['name'];
	$loggedin = $name;
	$alluserinfo['newmessages'] = getNewMessages();
}
else
{
	/* Signed out, or the account behind this session no longer exists. */
	$_SESSION['usertype'] = false;
	$_SESSION['user'] = false;
	$loggedin = false;
	$name = '';
}

require_once __DIR__ . '/lib/session-helpers.php';
choosology_session_send_state();
