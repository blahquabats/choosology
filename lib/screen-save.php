<?php
declare(strict_types=1);

/**
 * Saving one screen's name, text and choice labels: the Classic screen editor
 * (vised/saveadvscreen.php) and Lite (lib/write-helpers.php).
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/choosology-core.php';

/**
 * @param array<int,array{0:string,1:string}> $choices slot => label HTML, target screen id; slots left out stay as they are
 * @return string '' when saved, else what went wrong
 */
function choosology_screen_save(mysqli $db, string $user, int $sid, string $name, string $html, array $choices = array()): string
{
	$screen = $sid > 0 ? choosology_db_one($db, 'SELECT user, advused FROM advscreens WHERE id = ?', array($sid)) : null;
	if ($screen === null) {
		return t('editor.screen.error_missing');
	}
	if ($user === '' || (string) $screen['user'] !== $user) {
		return t('editor.screen.error_not_allowed');
	}

	/** What was typed, with the editor's <br> as line breaks. */
	$plainBreaks = static fn(string $s): string => trim((string) preg_replace('/<br\s*\/?>/i', PHP_EOL, $s));

	/* Only what the editor's formatting can produce is kept (lib/html-sanitizer.php). */
	$set = array(
		'text' => choosology_html_sanitize(choosology_screen_html_trim_tag_newlines($html), 'block'),
		'name' => choosology_text_clip(trim(strip_tags($plainBreaks($name))), 60),
	);
	foreach ($choices as $c => $choice) {
		$label = str_replace('|Q-D-|', '', choosology_html_sanitize($plainBreaks($choice[0]), 'inline'));
		$set['choice' . (int) $c] = $label . '|Q-D-|' . preg_replace('/\D/', '', $choice[1]);
	}

	$saved = choosology_db_exec(
		$db,
		'UPDATE advscreens SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ? AND user = ?',
		array_merge(array_values($set), array($sid, $user))
	);
	if ($saved < 0) {
		return t('editor.screen.error_db');
	}
	$advused = (int) $screen['advused'];
	if ($advused > 0) {
		require_once __DIR__ . '/clipboard-helpers.php';
		choosology_adv_touch_edited($db, $advused, $user);
		choosology_award_achievement($db, $user, 'screenwright');
		choosology_clipboard_set_checklist_flag($db, $user, 'edit_screen', 'completed', 1);
	}
	return '';
}
