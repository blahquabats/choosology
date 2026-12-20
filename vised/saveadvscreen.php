<?php
include ('../connect.php');
include ('../auxfuncs.php');
if (!isset($_SESSION['user']))
{
	session_start();
}
if (isset($_SESSION['user']))
{

	$user = $_SESSION['user'];
}
else
{
	exit;
}
/*
function addNew($name, $title)
{
    global $boxgroups, $user;
    $vals = array("name"=>$title, "user"=>$user, "advused"=>":".addslashes($_POST['advid']).":");
    $newid = insert("advscreens", $vals);
    $newname = $newid;
    foreach($boxgroups as $k=>&$v) // go through everything and update the id
    {
        if(!count($v['connections'])) continue;
        foreach ($v['connections'] as $kk => &$c)
        {
            if(strpos($c, substr($name, 4))) 
            {
                $c = str_replace(substr($name, 4), $newname, $c);
                break;
            }
        }
    }
    return $newid;
}*/

/* connect.php escapes $_POST (newlines become "\\n" and then a stray "n"),
   so read what the editor sent from the raw body. */
$rawBody = file_get_contents('php://input');
$form = choosology_raw_form_fields($rawBody === false ? '' : $rawBody);

$sid = isset($_POST['sid']) ? preg_replace('/\D/', '', (string) $_POST['sid']) : '';
if ($sid === '') {
	exit;
}
$content = choosology_screen_html_trim_tag_newlines((string) ($form['content'] ?? ''));
/* Only what the editor's formatting can produce is kept (lib/html-sanitizer.php). */
$content = choosology_html_sanitize($content, 'block');
$content = mysqli_real_escape_string($db, $content);
$screenlabel = (string) ($form['screenlabel'] ?? '');
$screenlabel = trim(strip_tags(preg_replace('/\<br(\s*)?\/?\>/i', PHP_EOL, str_replace("\\n", "", $screenlabel))));
$screenlabel = mysqli_real_escape_string($db, $screenlabel);

$screeninfo = runquery_assoc("select * from advscreens where id = '$sid'");
if(!$screeninfo || $screeninfo[0]['id'] != $sid)
{
    die("Error: " . t('editor.screen.error_missing'));
}
$screeninfo = $screeninfo[0];
if ((string) ($screeninfo['user'] ?? '') !== (string) $user) {
    die("Error: " . t('editor.screen.error_not_allowed'));
}

$q = "update advscreens set text = \"$content\", name = \"$screenlabel\" ";
for ($c = 1; $c <= 8; $c++)
{
	if (!isset($form['choice' . $c]) || $form['choice' . $c] === '') {
		continue;
	}
	$choicetext = (string) $form["choice$c"];
	$choicetext = trim(preg_replace('/\<br(\s*)?\/?\>/i', PHP_EOL, str_replace("\\n", "", $choicetext)));
	$choicetext = str_replace('|Q-D-|', '', choosology_html_sanitize($choicetext, 'inline'));
	$cpid = mysqli_real_escape_string($db, preg_replace('/\D/', '', (string) ($form['choice' . $c . 'id'] ?? '')));
	$choice = mysqli_real_escape_string($db, $choicetext . '|Q-D-|' . $cpid);
	$q .= ", choice$c = \"$choice\"";
}
$escUser = mysqli_real_escape_string($db, (string) $user);
$q .= " where id = '$sid' and user = '$escUser'";
if(runquery($q))
{
    $advused = (int) ($screeninfo['advused'] ?? 0);
    if ($advused > 0) {
        choosology_adv_touch_edited($db, $advused, (string) $user);
        choosology_award_achievement($db, (string) $user, 'screenwright');
        choosology_clipboard_set_checklist_flag($db, (string) $user, 'edit_screen', 'completed', 1);
    }
    echo $q;    
}
else echo "Error: " . t('editor.screen.error_db');

//echo $screeninfo['advused'];
/*
$keys = array_keys($_POST);

rsort($keys);

mysqli_autocommit($db, FALSE);
*/
/*

foreach($keys as $k2)
{
  //  echo $k;
//    echoPre($_POST[$k]);
    $boxgroups[$k2] = $_POST[$k2];
}

$res = array();

foreach ($boxgroups as $k => $p)
{
    if(substr($k,0,3) != "box") 
    {
        if(substr($k,0,3) != "new") continue;
        $id = addNew($k, $p['title']);
        $boxgroups["box_".$id] = $p;
        unset($boxgroups[$k]);
        
    }
}
foreach ($boxgroups as $k => $p)
{
    if(substr($k,0,3) != "box") 
    {
        continue;
    }
    else $id = substr($k,4);
    
    $q = "update advscreens set xpos = '{$p['x']}', ypos = '{$p['y']}'";
    if($p['deleted']) $q .= ", deleted = '{$p['deleted']}' ";
    for ($ck = 1; $ck <= 8; $ck++)
        {
           if($p['connections'][$ck]) $q .= ", choice$ck = \"{$p['connections'][$ck]}\"";
           else $q .= ", choice$ck= ''";
        }
    $q .= " where id = '$id'";
    
    echo $q."
    
    ";
    $res[] = mysqli_query($db, $q);
}
mysqli_commit($db);
mysqli_autocommit($db, TRUE);
*/
?>