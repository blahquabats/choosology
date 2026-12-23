<?php
/**
 * Save a screen's text, label and choices from the screen editor (scripts/screen-editor.js).
 * Answers "ok", or "Error: …" for the editor to show.
 */
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
include ('../connect.php');
include ('../auxfuncs.php');
if (empty($_SESSION['user'])) {
	/* The editor takes anything else for a save. */
	die('Error: ' . t('editor.screen.error_signed_out'));
}
$user = (string) $_SESSION['user'];

$sid = choosology_post_int('sid');
$screen = $sid > 0 ? choosology_db_one($db, 'SELECT user, advused FROM advscreens WHERE id = ?', array($sid)) : null;
if ($screen === null) {
	die('Error: ' . t('editor.screen.error_missing'));
}
if ((string) $screen['user'] !== $user) {
	die('Error: ' . t('editor.screen.error_not_allowed'));
}

/** What was typed, with the editor's <br> as line breaks. */
$plainBreaks = static fn(string $s): string => trim((string) preg_replace('/<br\s*\/?>/i', PHP_EOL, $s));

/* Only what the editor's formatting can produce is kept (lib/html-sanitizer.php). */
$set = array(
	'text' => choosology_html_sanitize(choosology_screen_html_trim_tag_newlines(choosology_post('content')), 'block'),
	'name' => choosology_text_clip(trim(strip_tags($plainBreaks(choosology_post('screenlabel')))), 60),
);
for ($c = 1; $c <= 8; $c++) {
	/* An empty choice is left as it is: removing one is done in the graph. */
	if (choosology_post('choice' . $c) !== '') {
		$label = str_replace('|Q-D-|', '', choosology_html_sanitize($plainBreaks(choosology_post('choice' . $c)), 'inline'));
		$set['choice' . $c] = $label . '|Q-D-|' . preg_replace('/\D/', '', choosology_post('choice' . $c . 'id'));
	}
}

$saved = choosology_db_exec(
	$db,
	'UPDATE advscreens SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ? AND user = ?',
	array_merge(array_values($set), array($sid, $user))
);
if ($saved < 0) {
	die('Error: ' . t('editor.screen.error_db'));
}
$advused = (int) $screen['advused'];
if ($advused > 0) {
	choosology_adv_touch_edited($db, $advused, $user);
	choosology_award_achievement($db, $user, 'screenwright');
	choosology_clipboard_set_checklist_flag($db, $user, 'edit_screen', 'completed', 1);
}
echo 'ok';
