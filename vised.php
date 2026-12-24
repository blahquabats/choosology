<?php
require_once("connect.php");
require_once("auxfuncs.php");
require_once __DIR__ . "/lib/try-draft.php";
require_once __DIR__ . "/lib/structure-templates.php";

$tryMode = isset($_GET['try']) && (string) $_GET['try'] === '1';
if ($tryMode) {
	if (choosology_try_visitor_is_logged_in()) {
		echo "<p class='home-copy-card'>" . th('editor.try.signed_in') . "</p>";
		echo "<script>location.hash='#/home';</script>";
		exit;
	}
	$id = 'try';
} elseif (isset($_GET['id']) && $_GET['id'] !== '' && is_numeric($_GET['id'])) {
	$id = $_GET['id'];
} else {
	die(th('editor.error.experiment_missing'));
}
//echoPre($alluserinfo);
//<canvas class='boxcanvas' width= "1000" height="900" id='canvas'></canvas>

?>
<?php /* Members have the editor's words from index.php; a visitor trying it gets them here. */
if (empty($_SESSION['user'])) {
	echo choosology_i18n_script_html(array('editor', 'resources'));
} ?>
<div class='ajaxloader' id = 'visedloader'></div>
<div class='vised-toolbar'>
<?php if ($tryMode) { ?>
	<span class='fakebutton vised-settings-button' id='vised_try_save'><?php echo th('editor.toolbar.try_save'); ?></span>
	<a class='fakebutton vised-settings-button' id='vised_try_preview' data-guide-target='try_preview' href='#/try/play'><?php echo th('editor.toolbar.try_preview'); ?></a>
	<span class='fakebutton vised-settings-button vised-undo-button is-disabled' id='vised_undo' role='button' tabindex='0' aria-disabled='true'><?php echo th('editor.toolbar.undo'); ?></span>
	<label class='vised-snap' title='<?php echo ta('editor.toolbar.snap_title'); ?>'><input type='checkbox' id='vised_snap'> <?php echo th('editor.toolbar.snap'); ?></label>
	<p class='try-draft-note'><?php echo th('editor.toolbar.try_note'); ?></p>
<?php } else { ?>
	<span class='fakebutton vised-settings-button' id='vised_opensettings' data-guide-target='settings'><?php echo th('editor.toolbar.settings'); ?></span>
	<span class='fakebutton vised-settings-button vised-undo-button is-disabled' id='vised_undo' role='button' tabindex='0' aria-disabled='true'><?php echo th('editor.toolbar.undo'); ?></span>
	<?php /* Shown by vised.js once it knows there is only the starting screen. */ ?>
	<span class='vised-structure' id='vised_structure' title='<?php echo ta('editor.toolbar.structure_hint'); ?>' hidden>
		<select id='vised_structure_select' class='vised-structure-select' aria-label='<?php echo ta('editor.toolbar.structure_label'); ?>'>
			<option value=''><?php echo th('editor.toolbar.structure_choose'); ?></option>
<?php foreach (choosology_structure_options() as $skey => $slabel) { ?>
			<option value='<?php echo htmlspecialchars($skey, ENT_QUOTES, 'UTF-8'); ?>'><?php echo htmlspecialchars($slabel, ENT_QUOTES, 'UTF-8'); ?></option>
<?php } ?>
		</select>
		<span class='fakebutton vised-settings-button vised-structure-add is-disabled' id='vised_structure_add' role='button' tabindex='0' aria-disabled='true'><?php echo th('editor.toolbar.structure_add'); ?></span>
	</span>
	<label class='vised-snap' title='<?php echo ta('editor.toolbar.snap_title'); ?>'><input type='checkbox' id='vised_snap'> <?php echo th('editor.toolbar.snap'); ?></label>
	<span class='fakebutton vised-settings-button vised-todo-button' id='vised_todos' role='button' tabindex='0' aria-pressed='false' aria-controls='vised_todo_panel' title='<?php echo ta('editor.todos.toggle_show'); ?>'><?php echo th('editor.toolbar.todos'); ?><span class='vised-todo-button-count' aria-hidden='true'></span></span>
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

    <script src='<?php echo choosology_asset('vised/config.js'); ?>'></script>
    <script src='<?php echo choosology_asset('vised/setup.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/screen-autosave.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/editor-panels.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/publish-check.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/adv-settings.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/screen-editor.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/editor-todos.js'); ?>'></script>
    <script src='<?php echo choosology_asset('vised/vised.js'); ?>'></script>

