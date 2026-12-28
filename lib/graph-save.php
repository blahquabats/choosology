<?php
declare(strict_types=1);

/**
 * Saving the graph editor's canvas: positions, connections, deleted flags and new screens.
 *
 * vised/saveadv.php receives JSON { "advid": 12, "boxes": { ... } } from adventureBoxPayload()
 * in vised/vised.js, one entry per card:
 *   "box_<screen id>"      a screen that is already saved
 *   "new<n>_box_<parent>"  a screen that has just been added
 * each { connections: { "1": "label|Q-D-|<target>" }, title, x, y, deleted }.
 *
 * JSON, not form fields: PHP drops form fields past max_input_vars (1000), which a graph
 * reaches at around 170 screens. Everything is written in one transaction, so a graph is
 * saved whole or not at all, and only cards that changed are written.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';

const CHOOSOLOGY_GRAPH_CHOICES = 8;
/** Cards can't be dragged further out than this. */
const CHOOSOLOGY_GRAPH_COORD_MAX = 1000000;

/**
 * One experiment for the graph: its row and its screens by id. Values are strings, as the editor's scripts expect.
 *
 * @return array{0:array<string,?string>,1:array<string,array<string,string>>|null}|null
 */
function choosology_graph_load(mysqli $db, int $advid): ?array
{
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($advid));
	if ($adv === null) {
		return null;
	}
	$screens = null;
	foreach (choosology_db_all($db, 'SELECT * FROM advscreens WHERE advused = ?', array((string) $advid)) as $row) {
		$screens[$row['id']] = choosology_graph_screen($row);
	}
	return array(array_map(static fn($v): ?string => $v === null ? null : (string) $v, $adv), $screens);
}

/**
 * Pure: a stored screen as the graph uses it: its name as plain text, its choice labels as clean HTML.
 *
 * @param array<string,mixed> $row
 * @return array<string,string>
 */
function choosology_graph_screen(array $row): array
{
	$row = array_map('strval', array_map(static fn($v) => $v ?? '', $row));
	$row['name'] = choosology_plain_text($row['name']);
	$row['text'] = choosology_stored_html($row['text']);
	for ($i = 1; $i <= CHOOSOLOGY_GRAPH_CHOICES; $i++) {
		$parts = explode('|Q-D-|', $row['choice' . $i] ?? '', 2);
		$row['choice' . $i] = isset($parts[1]) ? choosology_choice_label_html($parts[0]) . '|Q-D-|' . $parts[1] : '';
	}
	return $row;
}

/** Pure: a card position as a whole number, or $fallback when it isn't a number. */
function choosology_graph_coord($value, int $fallback): int
{
	if (!is_numeric($value)) {
		return $fallback;
	}
	return (int) round(max(-CHOOSOLOGY_GRAPH_COORD_MAX, min(CHOOSOLOGY_GRAPH_COORD_MAX, (float) $value)));
}

/** Pure: a new screen's name as it is stored (plain text, up to the column's 60 characters); '' gets its number, once it has one. */
function choosology_graph_screen_name($title): string
{
	return is_scalar($title) ? choosology_plain_store((string) $title, 60) : '';
}

/**
 * Pure: one connection as it is stored, or '' when it leads nowhere.
 *
 * @param array<string,int> $newIds temporary name => new screen id
 * @param array<int,mixed> $known this experiment's screens, by id
 */
function choosology_graph_choice($raw, array $newIds, array $known): string
{
	if (!is_string($raw)) {
		return '';
	}
	$cut = strrpos($raw, '|Q-D-|');
	if ($cut === false) {
		return '';
	}
	$target = trim(substr($raw, $cut + 6));
	if (isset($newIds[$target])) {
		$id = $newIds[$target];
	} elseif (ctype_digit($target) && isset($known[(int) $target])) {
		$id = (int) $target;
	} else {
		return '';
	}
	/* The same cleaning as a label saved from the screen editor. */
	$label = str_replace('|Q-D-|', '', choosology_author_html(substr($raw, 0, $cut), 'inline'));
	return $label . '|Q-D-|' . $id;
}

/** Pure: a card's eight choice columns. @return list<string> */
function choosology_graph_choices($connections, array $newIds, array $known): array
{
	$out = array();
	for ($i = 1; $i <= CHOOSOLOGY_GRAPH_CHOICES; $i++) {
		$out[] = choosology_graph_choice(is_array($connections) ? ($connections[$i] ?? '') : '', $newIds, $known);
	}
	return $out;
}

/**
 * Save the canvas of one of $user's experiments.
 *
 * @param array<string,mixed> $boxes
 * @return array{ok:int, status:int, error?:string, saved?:int, added?:int}
 */
function choosology_graph_save(mysqli $db, int $advid, string $user, array $boxes): array
{
	$own = choosology_db_value($db, 'SELECT id FROM advs WHERE id = ? AND user = ?', array($advid, $user));
	if ($advid < 1 || $user === '' || !$own) {
		return array('ok' => 0, 'status' => 403, 'error' => t('editor.error.invalid_experiment'));
	}

	$columns = 'xpos, ypos, deleted, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8';
	$known = array();
	foreach (choosology_db_all($db, "SELECT id, $columns FROM advscreens WHERE advused = ? AND user = ?", array((string) $advid, $user)) as $row) {
		$known[(int) $row['id']] = $row;
	}

	$saved = 0;
	$newIds = array();
	try {
		mysqli_begin_transaction($db);

		/* New screens first: other cards' connections need their ids. */
		$added = array();
		foreach ($boxes as $key => $box) {
			$key = (string) $key;
			if (!is_array($box) || strncmp($key, 'new', 3) !== 0) {
				continue;
			}
			/* The colours are given so this also works where the columns have no default. */
			$ok = choosology_db_exec(
				$db,
				"INSERT INTO advscreens (user, advused, name, screenbgcolor, screenboxcolor, screenbordercolor, wordcount, created)
				 VALUES (?, ?, ?, '#ffffff', '#ccddff', '#9999cc', 0, NOW())",
				array($user, (string) $advid, choosology_graph_screen_name($box['title'] ?? ''))
			);
			$id = choosology_db_insert_id();
			if ($ok < 1 || $id < 1) {
				throw new RuntimeException('could not add a screen');
			}
			if (choosology_graph_screen_name($box['title'] ?? '') === '') {
				choosology_db_must($db, 'UPDATE advscreens SET name = ? WHERE id = ?', array(t('editor.graph.new_screen_default', array('id' => $id)), $id));
			}
			$newIds[substr($key, 4)] = $id;
			$added[$id] = $box;
			$known[$id] = array();
		}

		$changes = $added;
		foreach ($boxes as $key => $box) {
			if (is_array($box) && preg_match('/^box_(\d+)$/', (string) $key, $m) && isset($known[(int) $m[1]])) {
				$changes[(int) $m[1]] = $box;
			}
		}

		$stmt = mysqli_prepare(
			$db,
			'UPDATE advscreens SET xpos = ?, ypos = ?, deleted = ?, choice1 = ?, choice2 = ?, choice3 = ?, choice4 = ?,
				choice5 = ?, choice6 = ?, choice7 = ?, choice8 = ?
			 WHERE id = ? AND user = ? AND advused = ?'
		);
		$owner = (string) $advid;
		foreach ($changes as $id => $box) {
			$had = $known[$id];
			$now = array_merge(
				array(
					choosology_graph_coord($box['x'] ?? null, (int) ($had['xpos'] ?? 0)),
					choosology_graph_coord($box['y'] ?? null, (int) ($had['ypos'] ?? 0)),
					/* A card without the flag is live: this is how Undo brings a deleted screen back. */
					empty($box['deleted']) ? 0 : 1,
				),
				choosology_graph_choices($box['connections'] ?? null, $newIds, $known)
			);
			unset($had['id']);
			if ($had && array_map('strval', $now) === array_map('strval', array_values($had))) {
				continue;
			}
			$params = array_merge($now, array((int) $id, $user, $owner));
			mysqli_stmt_bind_param($stmt, 'iiissssssssiss', ...$params);
			if (!mysqli_stmt_execute($stmt)) {
				throw new RuntimeException(mysqli_stmt_error($stmt));
			}
			$saved++;
		}
		mysqli_stmt_close($stmt);
		mysqli_commit($db);
	} catch (Throwable $e) {
		mysqli_rollback($db);
		error_log('[choosology] graph save failed for experiment ' . $advid . ': ' . $e->getMessage());
		return array('ok' => 0, 'status' => 500, 'error' => t('editor.graph.save_failed'));
	}

	if ($saved > 0) {
		choosology_adv_touch_edited($db, $advid, $user);
	}
	return array('ok' => 1, 'status' => 200, 'saved' => $saved, 'added' => count($newIds));
}
