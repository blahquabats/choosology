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
require_once dirname(__DIR__) . '/lib/ways-in.php';

$h = static function ($s): string {
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
$plain = static function ($s): string {
	return choosology_plain_text($s);
};

$tryEditor = choosology_get('try') === '1';
if ($tryEditor) {
	if (choosology_try_visitor_is_logged_in()) {
		/* Signed in since, in another tab: scripts/sign-in-again.js takes them to My Experiments. */
		exit;
	}
	$sid = choosology_get('screenid');
	$draft = choosology_try_draft_get(true);
	if (!isset($draft['screens'][$sid])) {
		echo "<div class='error'>" . th('editor.screen.not_found') . "</div>";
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
		echo "<div class='error'>" . th('editor.screen.not_found') . "</div>";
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
		$dest = $dest !== '' ? $dest : t('editor.screen.untitled_target');
		$destState = 'ok';
	} else {
		$dest = t($targetId !== '' ? 'editor.screen.target_deleted' : 'editor.screen.target_none');
		$destState = 'missing';
	}
	$choices[] = array(
		'n' => $c,
		'label' => choosology_choice_label_html($parts[0] ?? ''),
		'target' => $targetId,
		'dest' => $dest,
		'destState' => $destState,
		'hidden' => $targetId !== '' && $targetId === trim((string) ($adv['begin'] ?? '')),
	);
}

$waysStory = $tryEditor
	? array('begin' => (int) ($adv['begin'] ?? 0), 'screens' => array_filter($draft['screens'], static fn($s): bool => is_array($s) && choosology_try_screen_is_active($s)))
	: choosology_ways_in_story($db, $adv, $screen);
$waysIn = choosology_ways_in_html($waysStory, (int) $sid, static fn(int $id, string $name): string =>
	'<button type="button" class="ways-open" data-open-screen="' . $id . '">' . th('write.saved.open', array('screen' => $name)) . '</button>');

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
			<?php
			$screenTag = $tryEditor ? t('editor.screen.eyebrow') : t('editor.screen.eyebrow_numbered', array('id' => $sid));
			echo $advTitle !== '' ? th('editor.screen.eyebrow_in', array('title' => $advTitle, 'screen' => $screenTag)) : $h($screenTag);
			?>
			<?php if ($isStart) { ?><span class="labpanel-badge labpanel-badge--start"><?php echo th('editor.screen.badge_start'); ?></span><?php } ?>
			<?php if (!array_filter($choices, static fn(array $c): bool => !$c['hidden'])) { ?><span class="labpanel-badge labpanel-badge--end"><?php echo th('editor.screen.badge_end'); ?></span><?php } ?>
		</p>
		<div class="screened-label">
			<label class="labpanel-sr" for="screenlabel"><?php echo th('editor.screen.label'); ?></label>
			<input type="text" id="screenlabel" class="labpanel-title-input" maxlength="60" value="<?php echo $h($plain($screen['name'] ?? '')); ?>" placeholder="<?php echo ta('editor.screen.label_placeholder'); ?>" aria-describedby="screenlabel_error" autocomplete="off" />
		</div>
		<p class="labpanel-error" id="screenlabel_error" hidden></p>
	</div>
	<button type="button" class="labpanel-close" id="screened_close" aria-label="<?php echo ta('editor.screen.close_label'); ?>">&times;</button>
</div>

<div class="labpanel-body">
	<div class="screened-ways"><?php echo $waysIn; ?></div>
	<section class="labpanel-section labpanel-section--teal screened-text">
		<h3 class="labpanel-section-title"><span class="labpanel-step">01</span> <?php echo th('editor.screen.text'); ?></h3>
		<textarea id="bodytext" aria-label="<?php echo ta('editor.screen.text'); ?>"><?php
			/* Escaped for the textarea; TinyMCE reads it back as HTML. */
			echo $h(choosology_screen_body_html($screen['text'] ?? ''));
		?></textarea>
	</section>

	<div class="screened-lower">
	<section class="labpanel-section labpanel-section--blue screened-choices">
		<h3 class="labpanel-section-title"><span class="labpanel-step">02</span> <?php echo th('editor.screen.choices'); ?></h3>
		<?php if ($choices) { ?>
		<div class="screened-choice-grid">
			<?php foreach ($choices as $ch) { ?>
			<div class="screened-choice<?php echo $ch['destState'] === 'missing' ? ' is-orphan' : ''; ?>" data-choice="choice<?php echo $ch['n']; ?>">
				<div class="screened-choice-head">
					<span class="labpanel-step"><?php echo $ch['n']; ?></span>
					<?php if ($ch['destState'] === 'ok' && $ch['target'] !== $sid) { $go = ta('write.saved.open', array('screen' => $ch['dest'])); ?>
					<button type="button" class="screened-choice-dest" data-open-screen="<?php echo $h($ch['target']); ?>" title="<?php echo $go; ?>" aria-label="<?php echo $go; ?>">&rarr; <?php echo $h($ch['dest']); ?></button>
					<?php } else { ?>
					<span class="screened-choice-dest">&rarr; <?php echo $h($ch['dest']); ?></span>
					<?php } ?>
				</div>
				<div class="choicetext screened-choice-label" id="choice<?php echo $ch['n']; ?>" role="textbox" aria-label="<?php echo ta('editor.screen.choice_label', array('n' => $ch['n'], 'dest' => $ch['dest'])); ?>"><?php echo $ch['label']; ?></div>
				<p class="labpanel-error" id="choice<?php echo $ch['n']; ?>_error" hidden></p>
				<?php if ($ch['hidden']) { ?><p class="labpanel-hint screened-choice-hidden"><?php echo th('editor.screen.back_to_start'); ?></p><?php } ?>
				<input type="hidden" id="choice<?php echo $ch['n']; ?>id" value="<?php echo $h($ch['target']); ?>">
			</div>
			<?php } ?>
		</div>
		<?php } else { ?>
		<p class="labpanel-note screened-noconnections"><?php echo th('editor.screen.no_choices'); ?></p>
		<?php } ?>
		<div class="screened-addchoice">
			<?php if (count($choices) < 8) { ?>
			<button type="button" class="labpanel-btn labpanel-btn--small" id="addchoice_open" aria-expanded="false" aria-controls="addchoice_form"><?php echo th('editor.screen.add_open'); ?></button>
			<div class="screened-addchoice-form" id="addchoice_form" hidden>
				<div class="labpanel-field">
					<label class="labpanel-label" for="addchoice_label"><?php echo th('editor.screen.add_choice'); ?></label>
					<input type="text" id="addchoice_label" class="labpanel-input" maxlength="200" placeholder="<?php echo ta('editor.screen.add_choice_placeholder'); ?>" autocomplete="off" aria-describedby="addchoice_error" />
				</div>
				<div class="labpanel-field">
					<label class="labpanel-label" for="addchoice_name"><?php echo th('editor.screen.add_name'); ?> <span class="labpanel-req"><?php echo th('editor.screen.optional'); ?></span></label>
					<input type="text" id="addchoice_name" class="labpanel-input" maxlength="60" placeholder="<?php echo ta('editor.screen.add_name_placeholder'); ?>" autocomplete="off" />
				</div>
				<div class="screened-addchoice-actions">
					<button type="button" class="labpanel-btn labpanel-btn--small labpanel-btn--primary" id="addchoice_add"><?php echo th('editor.screen.add'); ?></button>
					<button type="button" class="labpanel-btn labpanel-btn--small labpanel-btn--quiet" id="addchoice_cancel"><?php echo th('common.cancel'); ?></button>
				</div>
				<p class="labpanel-error screened-addchoice-error" id="addchoice_error" hidden></p>
			</div>
			<?php } else { ?>
			<p class="labpanel-hint"><?php echo th('editor.screen.full'); ?></p>
			<?php } ?>
		</div>
	</section>
	<?php if (!$tryEditor) { /* scripts/editor-todos.js puts the to-do panel here while this screen is open. */ ?><div class="screened-todos" id="screened_todos"></div><?php } ?>
	</div>
</div>

<div class="labpanel-foot">
	<span class="labpanel-status">
		<span id="savestatus" class="screened-savestatus" role="status" aria-live="polite"></span>
		<span id="savetime" class="screened-savetime"><?php echo $h(choosology_last_saved_label($screen['edited'] ?? '')); ?></span>
	</span>
	<div class="labpanel-actions">
		<button type="button" class="labpanel-btn" id="screened_done"><?php echo th('editor.screen.close'); ?></button>
		<button type="button" class="labpanel-btn labpanel-btn--primary" id="savescreen"><?php echo th($tryEditor ? 'editor.screen.save_draft' : 'editor.screen.save'); ?></button>
	</div>
</div>
<input type="hidden" id="screenid" value="<?php echo $h($sid); ?>" />
<input type="hidden" id="advid" value="<?php echo $h($advid); ?>" />
<script type="application/json" id="screeneditor_config"><?php echo json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
</div>
