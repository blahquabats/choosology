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
    $text = choosology_screen_body_html($screen['text'] ?? '');
    $response['text'] = $text."<br/><div class='spacebox'>&emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; 
    &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; &emsp; --</div>";
    
    $choices = "";
    for ($i=1; $i <= 8; $i++)
    {
        if($screen['choice'.$i])
        {
            $c = explode("|Q-D-|", $screen['choice'.$i]);
            if(!$c[1] || !$c[0]) continue;
            if($c[1] == $screen['begin']) continue;
            $choicetext = choosology_choice_label_html($c[0] ?? '');
            $choices .= "<button type='button' class='choice' onclick = \"goToScreen('".(int) $c[1]."',$screenid,0,this)\">$choicetext</button>";
        }
    }
    if($choices == "") 
    {
        $choices = choosology_build_ending_panel_html($db, (int) $advused, (int) $screenid);
    } else {
        require_once dirname(__DIR__) . '/lib/story-loops.php';
        $from = choosology_get_int('from');
        if (choosology_loop_arrive($db, (int) $advused, $from, (int) $screenid)) {
            $choices .= choosology_loop_panel_html($db, (int) $advused, (int) $screenid, $from, 'classic');
        }
    }
    $choices .= "<input type='hidden' name='advid' id='advid' value='$advused'>";
    $choices .= "<input type='hidden' name='screenid' id='screenid' value='$screenid'>";
    $response['choices'] = $choices;
    
    // foreground/background should be screen pic->screencolor->advpic->advcolor
    /* Stored colours only reach a style attribute after a check (font-options.php). */
    $advBg = choosology_css_color_or($screen['bg'] ?? '', '#ffffff');
    /* A screen's own colours only when it opts out of the experiment's (use_defaults = 0). */
    $ownColors = choosology_screen_own_colors($screen);
    $scrBg = $ownColors['bg'];
    if ($scrBg !== '') $bg = "background-color: ".$scrBg;
    else if ($screen['bgpic'] && choosology_adv_pic_usable_for_display($screen['bgpic'])) {
        $bgu = getPicUrl($screen['bgpic'], false);
        $bg = $bgu !== '' ? "background-image: url(&quot;" . htmlspecialchars($bgu, ENT_QUOTES, 'UTF-8') . "&quot;)" : "background-color: ".$advBg;
    }
    else $bg = "background-color: ".$advBg;

    $scrBox = $ownColors['box'];
    $advBox = choosology_css_color_or($screen['box'] ?? '', '');
    if($scrBox !== '') $box = "background-color: ".$scrBox;
    else if($advBox !== '') $box = "background-color: ".$advBox;
    else $box = "background-color: #ddd";
    $borderwidth = $ownColors['borderwidth'] ?? (int) ($screen['borderwidth'] ?? 0);
    $bordercolor = choosology_css_color_or($ownColors['border'] ?: ($screen['border'] ?? ''), '#333333');
    $border = "border: ".$borderwidth."px solid ".$bordercolor;
    $hex = $bordercolor;
    list($r, $g, $b) = sscanf($hex, "#%02x%02x%02x");
    $choiceborder= "    border: 2px solid rgb($r, $g, $b);border: 2px solid rgba($r, $g, $b, .5)";
    $offset = "top: -".$borderwidth."px; left: -".$borderwidth."px";

    $response['bg'] = $bg;
    $response['box'] = $box;
    $panelColor = $scrBox !== '' ? $scrBox : ($advBox !== '' ? $advBox : '#dddddd');
    $response['panel_text'] = choosology_panel_text_css($panelColor);
    /* "Automatic" text and choice colours follow this screen's panel. */
    $response['play_type'] = choosology_adv_play_type_rules($adv, $panelColor);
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