<?php
$_GET['project_lazarus'] = "go";
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once("../lib/datascrip-helpers.php");

if (isset($_POST['loginsubmit']))
{
    $user = $_POST['logname'];
    //mysqli_real_escape_string($db, $_POST['login']);
    //$password = mysqli_real_escape_string($db, $_POST['logpass']);
    $password = $_POST['logpass'];
    $user = strip_tags($user);
    $encrypted_pswd = md5($sel . $password);

    $query = "select * from users where (name='$user' or email='$user') and pass='$encrypted_pswd'";
    $result = mysqli_query($db, $query);
    $result2 = $result ? mysqli_fetch_array($result) : false;

    if ($result2)
    {
        session_destroy();
        @session_start();
        /* Keeps the previous login time and stamps this one (lib/visit-helpers.php). */
        require_once __DIR__ . '/../lib/visit-helpers.php';
        choosology_record_visit($db, $result2);
        if ($_POST['rememberlogin'])
        {
            eatCookies($result2['name']);
            makeCookies($result2['name']);
        }

        $alluserinfo = $result2;
        $_SESSION['user'] = $result2['name'];
        $_SESSION['usertype'] = $result2['usertype'];
        $_SESSION['view_restricted'] = (int) ($result2['view_restricted'] ?? 0);
        if (!function_exists('choosology_guide_arm_first_login')) {
            require_once __DIR__ . '/../lib/guide-helpers.php';
        }
        choosology_guide_arm_first_login($db, $result2);
        $alluserinfo['newmessages'] = getNewMessages();
        choosology_datascrip_try_daily_login($db, (string) $result2['name']);
        echo $result2['name'];
    }
    else
    {

        $error = "<br /><span style='color:red; font-weight:bold'>Wrong username or password.</span><br />";
        echo "2";
        $_SESSION['user'] = false;
        $_SESSION['usertype'] = false;
        $_SESSION['view_restricted'] = 0;

        //echo "{$_POST['login']}";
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