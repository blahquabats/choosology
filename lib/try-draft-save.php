<?php
/**
 * Turn the anonymous "Try it yourself" session draft into a real, private
 * experiment for a newly created account. Kept apart from lib/try-draft.php,
 * which never writes to the database.
 */

require_once __DIR__ . '/db-helpers.php';

require_once __DIR__ . '/i18n.php';

require_once __DIR__ . '/try-draft.php';
require_once __DIR__ . '/visitor-pictures.php';

/**
 * True when the visitor changed the draft: more than the starting screen, or
 * the starting screen was saved in the screen editor.
 */
function choosology_try_draft_has_work(array $draft): bool
{
	$screens = $draft['screens'] ?? array();
	if (!is_array($screens)) {
		return false;
	}
	if (choosology_try_active_count($draft) > 1) {
		return true;
	}
	foreach ($screens as $screen) {
		if (is_array($screen) && choosology_try_screen_is_active($screen)
			&& (string) ($screen['edited'] ?? '') !== '') {
			return true;
		}
	}
	return false;
}

/**
 * The draft in this session, if it holds work worth keeping.
 */
function choosology_try_session_draft_with_work(): ?array
{
	$draft = $_SESSION['choosology_try_draft'] ?? null;
	if (!is_array($draft) || !choosology_try_draft_has_work($draft)) {
		return null;
	}
	return $draft;
}

/**
 * Rewrite one stored choice ("label|Q-D-|target") for the saved experiment.
 * Returns '' when the target is not a kept screen or the label is empty.
 * The label is stored the way vised/saveadvscreen.php stores it.
 *
 * @param array<string,int> $idMap draft screen id => new advscreens id
 */
function choosology_try_draft_remap_choice(string $raw, array $idMap): string
{
	if ($raw === '') {
		return '';
	}
	$parts = explode('|Q-D-|', $raw, 2);
	$label = trim((string) ($parts[0] ?? ''));
	$target = (string) ($parts[1] ?? '');
	if ($label === '' || $target === '' || !isset($idMap[$target])) {
		return '';
	}
	return $label . '|Q-D-|' . (int) $idMap[$target];
}

function choosology_try_draft_word_count(string $html): int
{
	$text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
	if ($text === '') {
		return 0;
	}
	return count(preg_split('/[\s\x{00A0}]+/u', $text) ?: array());
}

/**
 * Insert the draft as a private experiment (avail 'none') owned by $user.
 * Returns the new adventure id, or 0 if nothing was saved.
 */
function choosology_try_draft_save_as_experiment(mysqli $db, string $user, array $draft): int
{
	if ($user === '' || !choosology_try_draft_has_work($draft)) {
		return 0;
	}
	$screens = array();
	foreach ($draft['screens'] as $id => $screen) {
		if (is_array($screen) && choosology_try_screen_is_active($screen)) {
			$screens[(string) $id] = $screen;
		}
	}
	if (!$screens) {
		return 0;
	}

	$title = trim((string) ($draft['adv']['title'] ?? ''));
	if ($title === '') {
		$title = t('editor.try.default_title');
	}
	$now = date('Y-m-d H:i:s');

	mysqli_begin_transaction($db);
	try {
		choosology_db_must(
			$db,
			"INSERT INTO advs (`user`, `created`, `edited`, `title`, `totalwordcount`, `avail`) VALUES (?, ?, ?, ?, 0, 'none')",
			array($user, $now, $now, $title)
		);
		$advId = choosology_db_insert_id();

		$idMap = array();
		$words = array();
		foreach ($screens as $oldId => $screen) {
			$name = trim((string) ($screen['name'] ?? ''));
			if ($name === '') {
				$name = t('editor.graph.new_screen_default', array('id' => $oldId));
			}
			$text = choosology_author_html((string) ($screen['text'] ?? ''), 'block');
			$words[$oldId] = choosology_try_draft_word_count($text);
			choosology_db_must(
				$db,
				"INSERT INTO advscreens (
					`user`, `title`, `name`, `text`,
					`screenbgcolor`, `screenboxcolor`, `screenbordercolor`, `screenborderwidth`,
					`use_defaults`, `created`, `advused`, `xpos`, `ypos`, `deleted`, `wordcount`
				) VALUES (?, '', ?, ?, '#ffffff', '#ccddff', '#9999cc', 2, 1, ?, ?, ?, ?, 0, ?)",
				array($user, $name, $text, $now, (string) $advId, (int) ($screen['xpos'] ?? 100), (int) ($screen['ypos'] ?? 100), $words[$oldId])
			);
			$idMap[$oldId] = choosology_db_insert_id();
		}

		foreach ($screens as $oldId => $screen) {
			$choices = array();
			for ($i = 1; $i <= 8; $i++) {
				$choices["`choice$i` = ?"] = choosology_try_draft_remap_choice((string) ($screen['choice' . $i] ?? ''), $idMap);
			}
			choosology_db_must(
				$db,
				'UPDATE advscreens SET ' . implode(', ', array_keys($choices)) . ' WHERE id = ?',
				array(...array_values($choices), (int) $idMap[$oldId])
			);
		}

		$beginOld = (string) ($draft['adv']['begin'] ?? '1');
		$begin = $idMap[$beginOld] ?? reset($idMap);
		$total = array_sum($words);
		choosology_db_must(
			$db,
			'UPDATE advs SET `begin` = ?, `totalwordcount` = ? WHERE id = ? AND user = ?',
			array((string) (int) $begin, $total, $advId, $user)
		);
		mysqli_commit($db);
	} catch (Throwable $e) {
		mysqli_rollback($db);
		return 0;
	}

	choosology_visitor_pictures_claim($db, $user, $draft, array_column($screens, 'text'));

	require_once __DIR__ . '/story-metrics.php';
	choosology_story_words_update($db, $advId);

	if (!function_exists('choosology_award_achievement')) {
		require_once __DIR__ . '/clipboard-helpers.php';
	}
	if (function_exists('choosology_award_achievement')) {
		choosology_award_achievement($db, $user, 'lab_initiate');
	}
	if (function_exists('choosology_clipboard_set_checklist_flag')) {
		choosology_clipboard_set_checklist_flag($db, $user, 'create_experiment', 'completed', 1);
	}
	return $advId;
}

/**
 * Called right after signup. Saves the session draft when the new account
 * asked to keep it, then clears it from the session either way.
 */
function choosology_try_draft_keep_after_signup(mysqli $db, string $user, bool $keep): int
{
	$draft = choosology_try_session_draft_with_work();
	$advId = 0;
	if ($keep && $draft !== null) {
		$advId = choosology_try_draft_save_as_experiment($db, $user, $draft);
	}
	if (!$keep) {
		choosology_visitor_pictures_claim($db, $user, (array) ($_SESSION['choosology_try_draft'] ?? array()), array());
	}
	if (!$keep || $advId > 0) {
		unset($_SESSION['choosology_try_draft']);
	}
	return $advId;
}
