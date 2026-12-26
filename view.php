<?php
/* view.php needs to generate the innards of the viewwindow for the given adventure id. 
try to be self-sufficient? (migrate to mobile easily)
- take a screen id if given, else start with beginning
- create css
-- background img/color
-- foreground color/border/rounded
-- general font/text style
-- ???
- adventure information
-- probs just title and icon and byline top left
-- "save progress for later"
-- persistent hide?
- Screen data
-- nice scroll
-- deal with pictures/videos well
- path choices
-- Back (remember path)
-- generate choices after fully scrolled, on right? or generate on mouseover something to hide potential spoilers
--- maybe also a simple version...
-- jquery to change screens as well as synchronous method
*/
require_once("connect.php");
require_once("auxfuncs.php");
require_once __DIR__ . '/lib/play-surface.php';
require_once __DIR__ . '/lib/choice-blind.php';

$choosologyShareHtml = '';
$choosologyFollowHtml = '';
$choosologyDailyHtml = '';
$choosologyCommentsHtml = '';
$tryMode = isset($_GET['try']) && (string) $_GET['try'] === '1';
if ($tryMode) {
	require_once __DIR__ . '/lib/try-draft.php';
	if (choosology_try_visitor_is_logged_in()) {
		echo "<p class='home-copy-card'>" . th('reader.view.try_signed_in') . "</p>";
		echo "<script>location.hash='#/home';</script>";
		exit;
	}
	$draft = choosology_try_draft_get(true);
	$adv = $draft['adv'];
	$id = 'try';
	$address = 'try';
	$showExpMap = false;
	$sid = isset($_GET['screen']) ? (string) $_GET['screen'] : (string) ($adv['begin'] ?? '1');
	if (!isset($draft['screens'][$sid])) {
		$sid = (string) ($adv['begin'] ?? '1');
	}
	$screen = $draft['screens'][$sid];
} else {
require_once __DIR__ . '/lib/adventure-review-helpers.php';
require_once __DIR__ . '/lib/label-reports.php';
require_once __DIR__ . '/lib/share-helpers.php';
require_once __DIR__ . '/lib/story-unavailable.php';

/* Malformed, unknown, removed or not-yours links all get the same notice. */
function choosology_classic_story_unavailable(int $id): void
{
	global $db;
	echo choosology_story_unavailable_html(
		'classic',
		choosology_story_unavailable_suggestions($db, $id),
		!empty($_SESSION['user'])
	);
	exit;
}

$idRaw = trim((string) ($_GET['id'] ?? ''));
/* A private story's link has a key where others have a number (lib/private-link.php). */
$address = $idRaw;
$byKey = choosology_private_link_open($db, $idRaw);
if ($byKey > 0) {
	$idRaw = (string) $byKey;
}
if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw < 1) {
	choosology_classic_story_unavailable(0);
}
$id = (string) (int) $idRaw;
$advRows = runquery_assoc("SELECT * FROM advs WHERE id = '" . (int) $id . "' LIMIT 1");
$adv = is_array($advRows) && isset($advRows[0]) ? $advRows[0] : null;
/* Something this reader hides or wants to know about first: a notice in place of the story. */
$headsUp = is_array($adv) ? choosology_labels_heads_up($adv, (string) ($_SESSION['user'] ?? '')) : null;
if ($headsUp !== null && ($headsUp['explicit'] || choosology_adventure_can_view($adv))) {
	echo choosology_labels_heads_up_html($headsUp, (int) $id, choosology_plain_text($adv['title']), 'classic');
	exit;
}
if (!is_array($adv) || !choosology_adventure_can_view($adv, (string) ($_SESSION['user'] ?? ''))) {
	choosology_classic_story_unavailable((int) $id);
}
if ($byKey === 0 || !choosology_private_link_works($adv)) {
	$address = $id;
}
/* A private story's link is for its author to hand out. */
$privateUrl = (string) ($_SESSION['user'] ?? '') === (string) $adv['user'] ? choosology_private_link_url($db, $adv) : '';
if (choosology_story_is_shareable($adv) || $privateUrl !== '') {
	$choosologyShareHtml = choosology_share_button_html((int) $id, choosology_plain_text($adv['title'] ?? ''), 'choice view-sidebar-action view-share', $privateUrl);
}

/* The author previewing their own experiment sees a "Preview" stamp with its state and a way back to the editor. */
require_once __DIR__ . '/lib/story-preview.php';
$choosologyPreviewHtml = choosology_story_preview_html($adv, (string) ($_SESSION['user'] ?? ''), '#/edit/' . (int) $id, 'classic');
/* Previews skip every stat (plays, ending finds, ratings, DataScrip) and the choice blind. */
/* Signed-in readers can follow the author (nothing for the author, or signed out). */
require_once __DIR__ . '/lib/follow-helpers.php';
$choosologyFollowHtml = choosology_follow_button_html($db, (string) ($_SESSION['user'] ?? ''), (string) ($adv['user'] ?? ''), 'classic', 'choice view-sidebar-action');
/* Admins, having read it: approve it for Home (Admin → Experiment of the Day). */
if ((int) ($_SESSION['usertype'] ?? 0) >= 1 && (string) $adv['avail'] === 'public') {
	$choosologyDailyHtml = "<button type='button' class='choice view-sidebar-action' onclick=\"location.hash='#/admin/daily/" . (int) $id . "'\">Experiment of the Day&hellip;</button>";
}
$isAuthorPreview = empty($tryMode) && choosology_story_is_author_preview($adv, (string) ($_SESSION['user'] ?? ''));
/* Readers meet comments at the endings; the author reads them all in one place. */
if ($isAuthorPreview) {
	$commentCount = (int) choosology_db_value($db, 'SELECT COUNT(*) FROM comments WHERE whichboard = ? AND removed < 2', array('adv' . (int) $id));
	$choosologyCommentsHtml = "<button type='button' class='choice view-sidebar-action' onclick=\"location.hash='#/view/" . (int) $id . "/comments'\">"
		. th('reader.view.comments_link', array('n' => $commentCount)) . '</button>';
}

/* A screen that is not part of this story (or was deleted) falls back to the start. */
$screen = null;
$sid = '';
$screenParam = trim((string) ($_GET['screen'] ?? ''));
if ($screenParam !== '' && ctype_digit($screenParam)) {
	$rows = runquery_assoc("SELECT * FROM advscreens WHERE id = '" . (int) $screenParam . "' AND advused = '" . (int) $id . "' AND IFNULL(deleted,0) NOT IN (1, '1') LIMIT 1");
	if (is_array($rows) && isset($rows[0])) {
		$screen = $rows[0];
		$sid = (string) (int) $screenParam;
	}
}
if ($screen === null) {
	$sid = (string) (int) ($adv['begin'] ?? 0);
	$rows = (int) $sid > 0
		? runquery_assoc("SELECT * FROM advscreens WHERE id = '" . (int) $sid . "' AND advused = '" . (int) $id . "' LIMIT 1")
		: false;
	if (!is_array($rows) || !isset($rows[0])) {
		choosology_classic_story_unavailable((int) $id);
	}
	$screen = $rows[0];
	unset($_GET['screen']);
}
}

/* Count a play start once per adventure per PHP session (initial load / begin screen). */
/* A choice taken on Home opens the story at its second screen: that is a start too. */
$openedFrom = empty($tryMode) && (string) $sid !== (string) ($adv['begin'] ?? '') ? (int) $adv['begin'] : 0;
/* Back to a story, or a refresh part-way: the screen it was reached from (scripts/view.js). */
$cameFrom = trim((string) ($_GET['from'] ?? ''));
if ($openedFrom > 0 && ctype_digit($cameFrom)
	&& choosology_db_value($db, 'SELECT id FROM advscreens WHERE id = ? AND advused = ?', array((int) $cameFrom, (string) $id)) !== null) {
	$openedFrom = (int) $cameFrom;
}
$isBeginLoad = empty($_GET['screen']) || (string) ($_GET['screen'] ?? '') === (string) ($adv['begin'] ?? '') || $openedFrom > 0;
if ($isBeginLoad && empty($isAuthorPreview)) {
	if (session_status() === PHP_SESSION_NONE) {
		@session_start();
	}
	if (!isset($_SESSION['play_counted']) || !is_array($_SESSION['play_counted'])) {
		$_SESSION['play_counted'] = array();
	}
	$advidKey = (int) $id;
	if ($advidKey > 0 && empty($_SESSION['play_counted'][$advidKey])) {
		$_SESSION['play_counted'][$advidKey] = 1;
		if (function_exists('choosology_adv_record_play_start')) {
			choosology_adv_record_play_start($db, $advidKey);
		}
	}
}

//16345 for lots of choices
if ($adv['pic'] && choosology_adv_pic_usable_for_display($adv['pic'])) {
	$pu = getPicUrl($adv['pic'], true);
	$image = $pu !== '' ? "<img class='advpic' alt='' src=\"" . htmlspecialchars($pu, ENT_QUOTES, 'UTF-8') . "\" />" : "";
} else {
	$image = "";
}

// foreground/background should be screen pic->screencolor->advpic->advcolor
/* Stored colours and styles only reach a style attribute after a check (font-options.php). */
$advBg = choosology_css_color_or($adv['bg'] ?? '', '#ffffff');
/* A screen's own colours only when it opts out of the experiment's (use_defaults = 0). */
$ownColors = choosology_screen_own_colors($screen);
$scrBg = $ownColors['bg'];
if ($scrBg !== '') $bg = "background-color: ".$scrBg;
else if ($adv['bgpic'] && choosology_adv_pic_usable_for_display($adv['bgpic'])) {
	$bgu = getPicUrl($adv['bgpic'], false);
	$bg = $bgu !== '' ? "background-image: url(&quot;" . htmlspecialchars($bgu, ENT_QUOTES, 'UTF-8') . "&quot;)" : "background-color: ".$advBg;
} else $bg = "background-color: ".$advBg;

$scrBox = $ownColors['box'];
$advBox = choosology_css_color_or($adv['box'] ?? '', '');
if($scrBox !== '') $box = "background-color: ".$scrBox;
else if($advBox !== '') $box = "background-color: ".$advBox;
else $box = "background-color: #ddd";
$panelColor = $scrBox !== '' ? $scrBox : ($advBox !== '' ? $advBox : '#dddddd');
$panelText = choosology_panel_text_css($panelColor);
$border = "border: ".(int) ($adv['borderwidth'] ?? 0)."px solid ".choosology_css_color_or($adv['border'] ?? '', '#333333');
$hex = choosology_css_color_or($adv['border'] ?? '', '#333333');
$textstyling = choosology_css_decl_safe(htmlspecialchars_decode((string) $adv['textstyle']));
$choicestyling = choosology_css_decl_safe(htmlspecialchars_decode((string) $adv['linkstyle']));
$titlestyling = choosology_title_style_css($adv);
$playTypeRules = choosology_adv_play_type_rules($adv, $panelColor);
list($r, $g, $b) = sscanf($hex, "#%02x%02x%02x");
$choiceborder= "border: 2px solid rgb($r, $g, $b);border: 2px solid rgba($r, $g, $b, .5)";
$choices = "";
if (!empty($tryMode)) {
	$choices = choosology_try_choice_markup($screen, (string) $sid, (string) ($adv['begin'] ?? ''));
} else {
for ($i=1; $i <= 8; $i++)
{
    if($screen['choice'.$i])
    {
        $c = explode("|Q-D-|", $screen['choice'.$i]);
        if(!$c[1] || !$c[0]) continue;
        if ($c[1] == $adv['begin']) continue;
        $choicetext = choosology_choice_label_html($c[0]);
        $choices .= "<button type='button' class='choice' onclick = \"goToScreen('".(int) $c[1]."', '".(int) $sid."', 0, this)\">$choicetext</button>";
    }
}
if ($choices !== '') {
	require_once __DIR__ . '/lib/story-loops.php';
	if (choosology_loop_arrive($db, (int) $id, 0, (int) $sid)) {
		$choices .= choosology_loop_panel_html($db, (int) $id, (int) $sid, 0, 'classic');
	}
}
if ($choices === '') {
	$choices = choosology_build_ending_panel_html($db, (int) $id, (int) $sid);
	$choices .= "<input type='hidden' name='advid' id='advid' value='" . (int) $id . "'>";
	$choices .= "<input type='hidden' name='screenid' id='screenid' value='" . (int) $sid . "'>";
}
}

$offset = "top: -".$adv['borderwidth']."px; left: -".$adv['borderwidth']."px";
/* The author can turn the choice blind off (Experiment Settings); choices then show at once. */
$blindOn = empty($tryMode) ? (choosology_choice_blind_on($adv) && empty($isAuthorPreview)) : true;
if (!function_exists('choosology_story_metrics_text')) {
	require_once __DIR__ . '/lib/story-metrics.php';
}
$choosologyReadTime = empty($tryMode) ? choosology_story_metrics_html($adv, 'classic') : '';
if ($choosologyReadTime !== '') {
	$choosologyReadTime .= choosology_hint_html(choosology_story_metrics_hint_text($adv));
}
$choicesState = $blindOn ? 'is-collapsed' : 'is-revealed';
$choicesBlindAttr = $blindOn ? '1' : '0';
$coverExpanded = $blindOn ? 'false' : 'true';
//$choices = "hey look choices";
$text = choosology_screen_body_html($screen['text'] ?? '');
/*$text = "Lorem Ipsum is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry's standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived not only five centuries, but also the leap into electronic typesetting, remaining essentially unchanged. It was popularised in the 1960s with the release of Letraset sheets containing Lorem Ipsum passages, and more recently with desktop publishing software like Aldus PageMaker including versions of Lorem Ipsum.
There are many variations of passages of Lorem Ipsum available, but the majority have suffered alteration in some form, by injected humour, or randomised words which don't look even slightly believable. If you are going to use a passage of Lorem Ipsum, you need to be sure there isn't anything embarrassing hidden in the middle of text. All the Lorem Ipsum generators on the Internet tend to repeat predefined chunks as necessary, making this the first true generator on the Internet. It uses a dictionary of over 200 Latin words, combined with a handful of model sentence structures, to generate Lorem Ipsum which looks reasonable. The generated Lorem Ipsum is therefore always free from repetition, injected humour, or non-characteristic words etc.";
*/
//
$out = "

    <meta charset='utf-8' />

        <link rel='stylesheet' href='".choosology_asset('style/view.css')."' />
      <style>
        .choice
        {
            $choiceborder;
        }
        </style>
      <style id='adv_play_type'>
$playTypeRules
        </style>
<div class='advcanvas' style='display:block;
$bg;'>
<div class='viewcol1 view-sidebar' style='$box;$border;$panelText;' >
".(empty($tryMode) ? $choosologyPreviewHtml : '')."
<div class='view-sidebar-meta'>
<p class='view-sidebar-exp-id'>".th('reader.view.exp_id_classic', array('id' => (string) $id))."</p>
".($image !== '' ? "<div class='view-sidebar-icon'>".$image."</div>" : "")."
<h2 class='view-sidebar-title'".($titlestyling !== '' ? " style='".$titlestyling."'" : "").">".
choosology_title_html($adv['title'] ?? '').
"</h2>
<p class='view-sidebar-byline'>".th('reader.view.byline', array(), array('author' => choosology_author_byline_html((string) ($adv['user'] ?? ''), 'classic')))."</p>
".($choosologyReadTime !== '' ? "<p class='view-sidebar-readtime'>" . $choosologyReadTime . "</p>" : "")."
".(empty($tryMode) ? choosology_story_labels_html($adv) . choosology_label_suggest_html($db, $adv, (string) ($_SESSION['user'] ?? ''), 'classic', (int) $sid) : '')."
</div>
<div class='view-sidebar-nav' role='navigation' aria-label='".ta('reader.nav.label')."'>
<button type='button' class='choice view-sidebar-action".(choosology_play_show_start_over($sid, $adv['begin'] ?? '') ? '' : ' is-opening-screen')."' id='firstscreen' data-begin='".htmlspecialchars((string) ($adv['begin'] ?? ''), ENT_QUOTES, 'UTF-8')."' onclick=\"goToScreen('".$adv['begin']."', 0,1,this)\">
    ".th('reader.nav.start_over')."
</button>
<button type='button' class='choice view-sidebar-action' id='lastscreen'".($openedFrom > 0 ? " style='display:block' onclick=\"previousScreen($openedFrom, ".(int) $sid.", this)\"" : "").">
    ".th('reader.nav.previous')."
</button>
<button type='button' class='choice view-sidebar-action' id='theater_toggle' aria-pressed='false' title='".ta('reader.theater.enter_title')."'>
    ".th('reader.theater.enter')."
</button>
".$choosologyShareHtml."
".$choosologyFollowHtml."
".$choosologyDailyHtml."
".$choosologyCommentsHtml."
</div>
</div>
<div class='viewcol2' id='story_here' data-story='$address' data-screen='$sid' data-from='$openedFrom'>
<br/>
<div class='text'><span id='innards'> 
<div class='realinnards adv-play-text' style='$box;$border;'>".
$text.
"<br/>&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;&emsp;</div></span>

    <div class='choicecontainer'>
        <div class='choices adv-play-choices $choicesState' data-blind='$choicesBlindAttr' style='$box;$border;$panelText;'>
            <button type='button' class='choicecover' aria-expanded='$coverExpanded' aria-controls='choicemeat'>
                <span class='choicecover-label'>".th('reader.choices.reveal')."</span>
                <span class='choicecover-cue' aria-hidden='true'>&#9662;</span>
            </button>
        <div id='choicemeat' class='choicemeat' role='group' aria-label='".ta('reader.choices.label')."' aria-hidden='" . ($blindOn ? 'true' : 'false') . "'>
        $choices
        </div>
        </div>

</div>

</div>



</div>

<button type='button' class='theater-exit' id='theater_exit' hidden title='".ta('reader.theater.exit_title')."'>".th('reader.theater.exit')."</button>

    <script src='".choosology_asset('scripts/view.js')."'></script>
";
//<div style='$choicestyling;$box;$border' class='commentsholder'>See comments...</div>
echo $out;
?>