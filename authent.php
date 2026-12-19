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
	$escName = mysqli_real_escape_string($db, (string) $name);

	$days = (int) CHOOSOLOGY_REMEMBER_DAYS;
	mysqli_query($db, "DELETE FROM oven WHERE assigned < NOW() - INTERVAL $days DAY");
	mysqli_query($db, "INSERT INTO oven (user, code1, code2, assigned) VALUES ('$escName', '$code1', '$code2', NOW())");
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

function eatCookies($user, $c1 = "", $c2 = "")
{
	global $db;
	$escUser = mysqli_real_escape_string($db, (string) $user);
	if ($c1 && $c2)
	{
		$esc1 = mysqli_real_escape_string($db, (string) $c1);
		$esc2 = mysqli_real_escape_string($db, (string) $c2);
		$q = "DELETE FROM oven WHERE user = '$escUser' AND code1 = '$esc1' AND code2 = '$esc2'";
	}
	else
		$q = "DELETE FROM oven WHERE user = '$escUser'";
	mysqli_query($db, $q);
}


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
		$escCuser = mysqli_real_escape_string($db, $cuser[0]);
		$days = (int) CHOOSOLOGY_REMEMBER_DAYS;
		$q = "SELECT users.* FROM oven JOIN users ON oven.user = users.name"
			. " WHERE oven.user = '$escCuser' AND oven.code1 = '{$cuser[1]}' AND oven.code2 = '{$cuser[2]}'"
			. " AND oven.assigned > NOW() - INTERVAL $days DAY LIMIT 1";
		$cres = mysqli_query($db, $q);
		$cresult = $cres ? mysqli_fetch_array($cres) : null;
		if ($cresult)
		{
			session_regenerate_id(true);
			$alluserinfo = $cresult;
			$_SESSION['user'] = $cresult['name'];
			$_SESSION['usertype'] = $cresult['usertype'];
			$_SESSION['view_restricted'] = (int) ($cresult['view_restricted'] ?? 0);
			/* Signing back in with the Remember-me cookie starts a visit too. */
			require_once __DIR__ . '/lib/visit-helpers.php';
			choosology_record_visit($db, $cresult);
			$alluserinfo['newmessages'] = getNewMessages();
		}
	}
}

//else echo "no submit";

if (($_GET['logout'] ?? null) == 1 && !isset($_POST['loginsubmit']))
{
	if (!empty($_SESSION['user'])) {
		eatCookies($_SESSION['user']);
	}
	$_SESSION['user'] = false;
	$_SESSION['usertype'] = false;
	session_destroy();
}
if (!isset($error))
	$error = "";

$result2 = null;
if (!empty($_SESSION['user']))
{
	$escSessionUser = mysqli_real_escape_string($db, (string) $_SESSION['user']);
	$result = mysqli_query($db, "SELECT * FROM users WHERE name = '$escSessionUser' LIMIT 1");
	$result2 = $result ? mysqli_fetch_array($result) : null;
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

?>