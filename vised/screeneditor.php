<?php
/*
 * Screen editor, loaded into #editscreenwindow by vised/vised.js editScreen(),
 * which calls ChoosologyScreenEditor.init() once it is in.
 * Behaviour: scripts/screen-editor.js. Looks: style/editor-panels.css, shared
 * with Experiment settings.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once dirname(__DIR__) . '/lib/try-draft.php';

$h = static function ($s): string {
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
$plain = static function ($s): string {
	return trim(html_entity_decode(strip_tags((string) $s), ENT_QUOTES, 'UTF-8'));
};

$tryEditor = choosology_get('try') === '1';
if ($tryEditor) {
	if (choosology_try_visitor_is_logged_in()) {
		echo "<p class='home-copy-card'>Try it yourself is only for visitors who are not signed in.</p>";
		exit;
	}
	$sid = choosology_get('screenid');
	$draft = choosology_try_draft_get(true);
	if (!isset($draft['screens'][$sid])) {
		echo "<div class='error'>Screen could not be found!</div>";
		exit;
	}
	$screen = $draft['screens'][$sid];
	$advid = 'try';
	$adv = is_array($draft['adv'] ?? null) ? $draft['adv'] : array();
	$allscreens = array();
	foreach ($draft['screens'] as $v) {
		if ((string) ($v['deleted'] ?? '0') !== '1') {
			$allscreens[(string) $v['id']] = (string) ($v['name'] ?? '');
		}
	}
} else {
	$sid = (string) choosology_get_int('screenid');
	$screen = choosology_db_one($db, 'SELECT * FROM advscreens WHERE id = ? LIMIT 1', array((int) $sid));
	$adv = $screen ? choosology_db_one($db, 'SELECT * FROM advs WHERE id = ? LIMIT 1', array((int) $screen['advused'])) : null;
	/* Only the experiment's author (or an admin) may open its screens in the editor. */
	$editorIsAdmin = !empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1;
	if (!$screen || !is_array($adv)
		|| (!$editorIsAdmin && (empty($_SESSION['user']) || (string) $adv['user'] !== (string) $_SESSION['user']))) {
		echo "<div class='error'>Screen could not be found!</div>";
		exit;
	}
	$advid = (int) $adv['id'];
	$allscreens = array();
	foreach (choosology_db_all($db, "SELECT id, name FROM advscreens WHERE advused = ? AND IFNULL(deleted,0) NOT IN (1, '1')", array((string) $advid)) as $v) {
		$allscreens[(string) $v['id']] = (string) $v['name'];
	}
}

$isStart = trim((string) ($adv['begin'] ?? '')) === (string) $sid;
$advTitle = $plain($adv['title'] ?? '');
/* The text area shows the reader's panel: its colour, text colour and font. */
$reading = choosology_adv_reading_presentation($adv, $screen);
$panelCss = preg_match('/background-color:\s*([^;]+)/', $reading['panel'], $pm) ? trim($pm[1]) : '#f5f3e5';
$editorContentStyle = 'body { background-color: ' . $panelCss . '; margin: 10px 12px; font-size: 16px; line-height: 1.45; '
	. $reading['text'] . '; }';

$choices = array();
for ($c = 1; $c <= 8; $c++) {
	$raw = (string) ($screen["choice$c"] ?? '');
	if ($raw === '') {
		continue;
	}
	$parts = explode('|Q-D-|', $raw);
	$targetId = isset($parts[1]) ? trim((string) $parts[1]) : '';
	if ($targetId !== '' && isset($allscreens[$targetId])) {
		$dest = $plain($allscreens[$targetId]);
		$dest = $dest !== '' ? $dest : 'Untitled screen';
		$destState = 'ok';
	} else {
		$dest = $targetId !== '' ? 'a screen that was deleted' : 'nowhere yet';
		$destState = 'missing';
	}
	$choices[] = array(
		'n' => $c,
		'label' => choosology_choice_label_html($parts[0] ?? ''),
		'target' => $targetId,
		'dest' => $dest,
		'destState' => $destState,
	);
}

$config = array(
	'screenId' => (string) $sid,
	'advid' => (string) $advid,
	'try' => $tryEditor,
	'contentStyle' => $editorContentStyle,
	'fontFormats' => choosology_font_tinymce_formats(),
	'contentCss' => 'style/editor-fonts.css',
	/* The editor keeps what the server keeps (lib/html-sanitizer.php), source-code view included. */
	'bodyRules' => choosology_html_editor_config('block'),
	'choiceRules' => choosology_html_editor_config('inline'),
);
?>
<div class="ajaxloader" id="screenal"></div>
<div class="labpanel labpanel--screen" id="editorcontents" hidden>
<div class="labpanel-head">
	<div class="labpanel-head-text">
		<p class="labpanel-eyebrow">
			<?php echo $advTitle !== '' ? $h($advTitle) . ' · ' : ''; ?>Screen<?php echo $tryEditor ? '' : ' #' . $h($sid); ?>
			<?php if ($isStart) { ?><span class="labpanel-badge labpanel-badge--start">Starting screen</span><?php } ?>
			<?php if (!$choices) { ?><span class="labpanel-badge labpanel-badge--end">Ending</span><?php } ?>
		</p>
		<div class="screened-label">
			<label class="labpanel-sr" for="screenlabel">Screen label</label>
			<input type="text" id="screenlabel" class="labpanel-title-input" maxlength="60" value="<?php echo $h($plain($screen['name'] ?? '')); ?>" placeholder="Name this screen" aria-describedby="screenlabel_error" autocomplete="off" />
		</div>
		<p class="labpanel-error" id="screenlabel_error" hidden></p>
	</div>
	<button type="button" class="labpanel-close" id="screened_close" aria-label="Close the screen editor">&times;</button>
</div>

<div class="labpanel-body">
	<section class="labpanel-section labpanel-section--teal screened-text">
		<h3 class="labpanel-section-title"><span class="labpanel-step">01</span> Screen text</h3>
		<textarea id="bodytext" aria-label="Screen text"><?php
			/* Escaped for the textarea; TinyMCE reads it back as HTML. */
			echo $h(choosology_screen_body_html($screen['text'] ?? ''));
		?></textarea>
	</section>

	<section class="labpanel-section labpanel-section--blue screened-choices">
		<h3 class="labpanel-section-title"><span class="labpanel-step">02</span> Choices</h3>
		<?php if ($choices) { ?>
		<div class="screened-choice-grid">
			<?php foreach ($choices as $ch) { ?>
			<div class="screened-choice<?php echo $ch['destState'] === 'missing' ? ' is-orphan' : ''; ?>" data-choice="choice<?php echo $ch['n']; ?>">
				<div class="screened-choice-head">
					<span class="labpanel-step"><?php echo $ch['n']; ?></span>
					<span class="screened-choice-dest">&rarr; <?php echo $h($ch['dest']); ?></span>
				</div>
				<div class="choicetext screened-choice-label" id="choice<?php echo $ch['n']; ?>" role="textbox" aria-label="Choice <?php echo $ch['n']; ?>, leads to <?php echo $h($ch['dest']); ?>"><?php echo $ch['label']; ?></div>
				<p class="labpanel-error" id="choice<?php echo $ch['n']; ?>_error" hidden></p>
				<input type="hidden" id="choice<?php echo $ch['n']; ?>id" value="<?php echo $h($ch['target']); ?>">
			</div>
			<?php } ?>
		</div>
		<?php } else { ?>
		<p class="labpanel-note screened-noconnections">No choices: readers reach an ending here. To continue the story, add a choice below or draw a path on the graph.</p>
		<?php } ?>
		<div class="screened-addchoice">
			<?php if (count($choices) < 8) { ?>
			<button type="button" class="labpanel-btn labpanel-btn--small" id="addchoice_open" aria-expanded="false" aria-controls="addchoice_form">+ Choice to a new screen</button>
			<div class="screened-addchoice-form" id="addchoice_form" hidden>
				<div class="labpanel-field">
					<label class="labpanel-label" for="addchoice_label">Choice</label>
					<input type="text" id="addchoice_label" class="labpanel-input" maxlength="200" placeholder="e.g. Open the door" autocomplete="off" aria-describedby="addchoice_error" />
				</div>
				<div class="labpanel-field">
					<label class="labpanel-label" for="addchoice_name">New screen&rsquo;s label <span class="labpanel-req">optional</span></label>
					<input type="text" id="addchoice_name" class="labpanel-input" maxlength="60" placeholder="Same as the choice" autocomplete="off" />
				</div>
				<div class="screened-addchoice-actions">
					<button type="button" class="labpanel-btn labpanel-btn--small labpanel-btn--primary" id="addchoice_add">Add</button>
					<button type="button" class="labpanel-btn labpanel-btn--small labpanel-btn--quiet" id="addchoice_cancel">Cancel</button>
				</div>
				<p class="labpanel-error screened-addchoice-error" id="addchoice_error" hidden></p>
			</div>
			<?php } else { ?>
			<p class="labpanel-hint">This screen has all eight choices a screen can hold.</p>
			<?php } ?>
		</div>
	</section>
</div>

<div class="labpanel-foot">
	<span class="labpanel-status">
		<span id="savestatus" class="screened-savestatus" role="status" aria-live="polite"></span>
		<span id="savetime" class="screened-savetime"><?php echo $h(choosology_last_saved_label($screen['edited'] ?? '')); ?></span>
	</span>
	<div class="labpanel-actions">
		<button type="button" class="labpanel-btn" id="screened_done">Close</button>
		<button type="button" class="labpanel-btn labpanel-btn--primary" id="savescreen"><?php echo $tryEditor ? 'Update draft' : 'Save'; ?></button>
	</div>
</div>
<input type="hidden" id="screenid" value="<?php echo $h($sid); ?>" />
<input type="hidden" id="advid" value="<?php echo $h($advid); ?>" />
<script type="application/json" id="screeneditor_config"><?php echo json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
</div>
