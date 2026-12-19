<?php
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once("../connect.php");
require_once("../auxfuncs.php");

$response = array();
$response["success"] = 0;
if (choosology_get('try') === '1') {
    require_once dirname(__DIR__) . '/lib/try-draft.php';
    if (choosology_try_visitor_is_logged_in()) {
        echo json_encode(array('success' => 0));
        exit;
    }
    $draft = choosology_try_draft_get(true);
    $payload = choosology_try_screen_payload($draft, choosology_get('screen'));
    /* Same as a saved screen: a raw JSON string. A JSON content type makes
       jQuery parse it before view.js calls JSON.parse, and the choice click then does nothing. */
    echo json_encode($payload);
    exit;
}
if (isset($_GET['screen']))
{
    $screenid = choosology_get_int('screen');
    $screen = choosology_db_one($db, 'SELECT * FROM advscreens, advs WHERE advscreens.id = ? AND advscreens.advused = advs.id', array($screenid));
    if(!$screen) die(json_encode($response)); // just fail
    /* Same rule as view.php: private, unpublished and held stories stay with their author (and admins). */
    if (!function_exists('choosology_adventure_can_view')) {
        require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
    }
    $adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ? LIMIT 1', array((int) $screen['advused']));
    if ($adv === null || !choosology_adventure_can_view($adv, (string) ($_SESSION['user'] ?? ''))) {
        die(json_encode($response));
    }
    $advused = $screen['advused'];
    $text = choosology_omit_unreachable_pic_images(
        htmlspecialchars_decode(htmlspecialchars_decode((string) ($screen['text'] ?? '')))
    );
    $response['text'] = nl2br($text)."<br/><div class='spacebox'>&emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; 
    &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; --</div>";
    
    $choices = "";
    for ($i=1; $i <= 8; $i++)
    {
        if($screen['choice'.$i])
        {
            $c = explode("|Q-D-|", $screen['choice'.$i]);
            if(!$c[1] || !$c[0]) continue;
            if($c[1] == $screen['begin']) continue;
            $choicetext = htmlspecialchars_decode(htmlspecialchars_decode((string) ($c[0] ?? '')));
            $choices .= "<div class='choice' onclick = \"goToScreen('".$c[1]."',$screenid,0,this)\">$choicetext</div>";
        }
    }
    if($choices == "") 
    {
        $choices = choosology_build_ending_panel_html($db, (int) $advused, (int) $screenid);
    }
    $choices .= "<input type='hidden' name='advid' id='advid' value='$advused'>";
    $choices .= "<input type='hidden' name='screenid' id='screenid' value='$screenid'>";
    $response['choices'] = $choices;
    
    // foreground/background should be screen pic->screencolor->advpic->advcolor
    if ($screen['screenbgcolor']) $bg = "background-color: ".$screen['screenbgcolor'];
    else if ($screen['bgpic'] && choosology_adv_pic_usable_for_display($screen['bgpic'])) {
        $bgu = getPicUrl($screen['bgpic'], false);
        $bg = $bgu !== '' ? "background-image: url(\"" . htmlspecialchars($bgu, ENT_QUOTES, 'UTF-8') . "\")" : "background-color: ".$screen['bg'];
    }
    else $bg = "background-color: ".$screen['bg'];
    
    if($screen['screenboxcolor']) $box = "background-color: ".$screen['screenboxcolor'];
    else if($screen['box']) $box = "background-color: ".$screen['box'];
    else $box = "background-color: #ddd";
    $borderwidth = ($screen['screenborderwidth']) ?: $screen['borderwidth']; 
    $bordercolor = ($screen['screenbordercolor']) ?: $screen['border']; 
    $border = "border: ".$borderwidth."px solid ".$bordercolor;
    $hex = $bordercolor;
    list($r, $g, $b) = sscanf($hex, "#%02x%02x%02x");
    $choiceborder= "    border: 2px solid rgb($r, $g, $b);border: 2px solid rgba($r, $g, $b, .5)";
    $offset = "top: -".$borderwidth."px; left: -".$borderwidth."px";

    $response['bg'] = $bg;
    $response['box'] = $box;
    $response['border'] = $border;
    $response['choiceborder'] = $choiceborder;
    $response['offset'] = $offset;
    
    $response['success'] = 1;
    echo json_encode($response);
}
else 
{
    $response['success'] = -1;
    echo json_encode($response);
}
?>