<?php
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once("../connect.php");
require_once("../auxfuncs.php");

/* Answers: the account name when signed in, "2" for a wrong name or password,
   "3" when too many attempts failed (scripts/index.js). */
if (isset($_POST['loginsubmit']))
{
    require_once __DIR__ . '/../lib/signin-helpers.php';
    $attempt = choosology_signin_attempt(
        $db,
        choosology_post('logname'),
        choosology_post('logpass')
    );
    if ($attempt['status'] === 'ok')
    {
        $remember = !in_array(choosology_post('rememberlogin'), array('', '0', 'false'), true);
        choosology_signin_start_session($db, $attempt['user'], array('remember' => $remember));
        echo $attempt['user']['name'];
    }
    else
    {
        $_SESSION['user'] = false;
        $_SESSION['usertype'] = false;
        $_SESSION['view_restricted'] = 0;
        unset($_SESSION['label_prefs']);
        echo $attempt['status'] === 'throttled' ? "3" : "2";
    }
    exit;
}


if (isset($_POST['logoutsubmit']))
{
	eatCookies($_SESSION['user']);
	$_SESSION['user'] = false;
	$_SESSION['usertype'] = false;
	session_destroy();
	echo "1";
}


?>