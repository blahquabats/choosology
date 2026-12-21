<?php

declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

/*
 * "Add a choice to a new screen" from the screen editor: one new screen, and a
 * choice on the current screen that leads to it. Signed-in authors go through
 * ajax/addchoicescreen.php, Try-it visitors through ajax/trydraft.php (op
 * "addchoice"). The graph editor reloads afterwards to show the new card.
 */

require_once __DIR__ . '/html-sanitizer.php';

/** A choice label and new screen label as they will be stored, or an error. */
function choosology_add_choice_clean(string $label, string $name): array
{
	$label = trim(str_replace('|Q-D-|', '', choosology_html_sanitize(trim($label), 'inline')));
	/* Non-breaking spaces count as blank (trim() alone keeps them). */
	$labelText = trim(str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($label), ENT_QUOTES, 'UTF-8')));
	if ($labelText === '') {
		return array('ok' => false, 'error' => t('editor.screen.error_choice'), 'field' => 'label');
	}
	if (mb_strlen($labelText) > 200) {
		return array('ok' => false, 'error' => t('editor.screen.error_choice_long'), 'field' => 'label');
	}
	$name = trim(str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8')));
	if ($name === '') {
		$name = $labelText;
	}
	if (mb_strlen($name) > 60) {
		$name = rtrim(mb_substr($name, 0, 59)) . '…';
	}
	return array('ok' => true, 'label' => $label, 'name' => $name);
}

/** The first empty choice slot (1-8) of a screen row, or 0 when all eight are used. */
function choosology_first_free_choice_slot(array $screen): int
{
	for ($c = 1; $c <= 8; $c++) {
		if (trim((string) ($screen['choice' . $c] ?? '')) === '') {
			return $c;
		}
	}
	return 0;
}

/**
 * Where the new card goes on the graph: the editor's suggestion when it sent
 * one (it knows where the free space is), else to the right of the screen,
 * one row down per choice it already has.
 *
 * @return array{0:int,1:int}
 */
function choosology_add_choice_position(array $screen, int $slot, $x = null, $y = null): array
{
	if (is_numeric($x) && is_numeric($y)) {
		return array(max(0, min(20000, (int) $x)), max(0, min(20000, (int) $y)));
	}
	$grid = 57;
	return array((int) ($screen['xpos'] ?? 0) + 4 * $grid, max(10, (int) ($screen['ypos'] ?? 0) + ($slot - 1) * 2 * $grid));
}

/**
 * Add the choice and its new screen for a signed-in author.
 *
 * @return array{ok:bool,error?:string,field?:string,screen_id?:int,slot?:int}
 */
function choosology_add_choice_screen(mysqli $db, string $user, int $screenId, string $label, string $name, $x = null, $y = null): array
{
	$clean = choosology_add_choice_clean($label, $name);
	if (!$clean['ok']) {
		return $clean;
	}
	$screen = choosology_db_one($db, "SELECT * FROM advscreens WHERE id = ? AND IFNULL(deleted,0) NOT IN (1, '1') LIMIT 1", array($screenId));
	$adv = $screen ? choosology_db_one($db, 'SELECT id, user FROM advs WHERE id = ? LIMIT 1', array((int) $screen['advused'])) : null;
	if (!$screen || !$adv || (string) $adv['user'] !== $user) {
		return array('ok' => false, 'error' => t('editor.screen.error_screen_missing'));
	}
	$slot = choosology_first_free_choice_slot($screen);
	if ($slot === 0) {
		return array('ok' => false, 'error' => t('editor.screen.error_max_choices'));
	}
	list($px, $py) = choosology_add_choice_position($screen, $slot, $x, $y);
	choosology_screen_defaults_ensure_schema($db);
	mysqli_begin_transaction($db);
	try {
		$inserted = choosology_db_exec(
			$db,
			"INSERT INTO advscreens (`user`, `title`, `name`, `text`, `screenbgcolor`, `screenboxcolor`, `screenbordercolor`,
				`use_defaults`, `created`, `advused`, `xpos`, `ypos`, `deleted`, `wordcount`)
			 VALUES (?, '', ?, '', '#ffffff', '#ccddff', '#9999cc', 1, NOW(), ?, ?, ?, 0, 0)",
			array($user, $clean['name'], (string) $adv['id'], $px, $py)
		);
		$newId = choosology_db_insert_id();
		if ($inserted !== 1 || $newId < 1) {
			throw new RuntimeException('insert failed');
		}
		/* Only an empty slot is filled, so a save racing this one can't lose a choice. */
		$filled = choosology_db_exec(
			$db,
			"UPDATE advscreens SET `choice$slot` = ? WHERE id = ? AND user = ? AND IFNULL(`choice$slot`, '') = ''",
			array($clean['label'] . '|Q-D-|' . $newId, $screenId, $user)
		);
		if ($filled !== 1) {
			throw new RuntimeException('slot taken');
		}
		mysqli_commit($db);
	} catch (Throwable $e) {
		mysqli_rollback($db);
		return array('ok' => false, 'error' => t('editor.screen.error_add_failed'));
	}
	if (function_exists('choosology_adv_touch_edited')) {
		choosology_adv_touch_edited($db, (int) $adv['id'], $user);
	}
	return array('ok' => true, 'screen_id' => $newId, 'slot' => $slot);
}

/**
 * The same for a Try-it draft (session only).
 *
 * @return array{ok:bool,error?:string,field?:string,draft?:array,screen_id?:string,slot?:int}
 */
function choosology_try_add_choice_screen(array $draft, string $screenId, string $label, string $name, $x = null, $y = null): array
{
	$clean = choosology_add_choice_clean($label, $name);
	if (!$clean['ok']) {
		return $clean;
	}
	$screen = $draft['screens'][$screenId] ?? null;
	if (!is_array($screen) || !choosology_try_screen_is_active($screen)) {
		return array('ok' => false, 'error' => t('editor.screen.error_screen_missing'));
	}
	if (choosology_try_active_count($draft) >= choosology_try_screen_cap()) {
		return array('ok' => false, 'error' => choosology_try_cap_message(), 'account' => 1);
	}
	$slot = choosology_first_free_choice_slot($screen);
	if ($slot === 0) {
		return array('ok' => false, 'error' => t('editor.screen.error_max_choices'));
	}
	list($px, $py) = choosology_add_choice_position($screen, $slot, $x, $y);
	$newId = (string) (int) ($draft['next_id'] ?? 2);
	$draft['next_id'] = (int) $newId + 1;
	$draft['screens'][$newId] = choosology_try_blank_screen($newId, $clean['name'], $px, $py, '');
	$draft['screens'][$screenId]['choice' . $slot] = $clean['label'] . '|Q-D-|' . $newId;
	return array('ok' => true, 'draft' => $draft, 'screen_id' => $newId, 'slot' => $slot);
}
