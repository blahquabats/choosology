<?php
require_once("connect.php");
require_once("auxfuncs.php");
require_once __DIR__ . "/lib/try-draft.php";
require_once __DIR__ . "/lib/structure-templates.php";

$tryMode = isset($_GET['try']) && (string) $_GET['try'] === '1';
if ($tryMode) {
	if (choosology_try_visitor_is_logged_in()) {
		echo "<p class='home-copy-card'>Try it yourself is only for visitors who are not signed in.</p>";
		echo "<script>location.hash='#/home';</script>";
		exit;
	}
	$id = 'try';
} elseif (isset($_GET['id']) && $_GET['id'] !== '' && is_numeric($_GET['id'])) {
	$id = $_GET['id'];
} else {
	die("No id found.");
}
//echoPre($alluserinfo);
//<canvas class='boxcanvas' width= "1000" height="900" id='canvas'></canvas>

?>
<div class='ajaxloader' id = 'visedloader'></div>
<div class='vised-toolbar'>
<?php if ($tryMode) { ?>
	<span class='fakebutton vised-settings-button' id='vised_try_save'>Save experiment</span>
	<a class='fakebutton vised-settings-button' id='vised_try_preview' href='#/try/play'>Preview</a>
	<span class='fakebutton vised-settings-button vised-undo-button is-disabled' id='vised_undo' role='button' tabindex='0' aria-disabled='true'>Undo</span>
	<label class='vised-snap' title='Dragged and new screens line up with the grid'><input type='checkbox' id='vised_snap'> Snap to grid</label>
	<p class='try-draft-note'>Session draft only. Eight screens maximum. Nothing is written to an account.</p>
<?php } else { ?>
	<span class='fakebutton vised-settings-button' id='vised_opensettings'>Experiment settings…</span>
	<span class='fakebutton vised-settings-button vised-undo-button is-disabled' id='vised_undo' role='button' tabindex='0' aria-disabled='true'>Undo</span>
	<span class='vised-structure' id='vised_structure' title='Adds blank screens and choices after the starting screen. Its text stays as it is. Only while the experiment has one screen.'>
		<select id='vised_structure_select' class='vised-structure-select' aria-label='Starting structure'>
			<option value=''>Starting structure…</option>
<?php foreach (choosology_structure_options() as $skey => $slabel) { ?>
			<option value='<?php echo htmlspecialchars($skey, ENT_QUOTES, 'UTF-8'); ?>'><?php echo htmlspecialchars($slabel, ENT_QUOTES, 'UTF-8'); ?></option>
<?php } ?>
		</select>
		<span class='fakebutton vised-settings-button vised-structure-add is-disabled' id='vised_structure_add' role='button' tabindex='0' aria-disabled='true'>Add</span>
	</span>
	<label class='vised-snap' title='Dragged and new screens line up with the grid'><input type='checkbox' id='vised_snap'> Snap to grid</label>
<?php } ?>
</div>
<div id='visedcontainer' class='intabs'>
    
    
</div>

<div id="advsettingswindow" class="advsettings-hidden" aria-hidden="true">
	<div id="advsettingscontents"></div>
</div>

<div id="dummyholder" style="display:none"></div>
<script>
window.CHOOSOLOGY_START_SCREEN = { x: <?php echo (int) CHOOSOLOGY_START_SCREEN_X; ?>, y: <?php echo (int) CHOOSOLOGY_START_SCREEN_Y; ?> };
var advid = "<?php echo htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8'); ?>";
window.choosologyTryDraft = <?php echo $tryMode ? 'true' : 'false'; ?>;
</script>

    <script src='vised/config.js?v=choicelabel1'></script>
    <script src='vised/setup.js?v=grid2'></script>
    <script src='scripts/screen-autosave.js?v=1'></script>
    <script src='scripts/editor-panels.js?v=1'></script>
    <script src='scripts/adv-settings.js?v=1'></script>
    <script src='scripts/screen-editor.js?v=1'></script>
    <script src='vised/vised.js?v=jq3'></script>

