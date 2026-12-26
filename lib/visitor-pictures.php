<?php
/**
 * Pictures a visitor pastes while trying the editor. They are kept in a corner of the shared
 * (universal) pictures folder under an owner of their own, so nobody's picture list offers them;
 * ajax/pic.php shows one only to the visit it came from. Signing up with the draft moves the ones
 * it uses into the new account's Resources, under the same id, so the text needs no change.
 * The rest go once the visit is over.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/resource-helpers.php';
require_once __DIR__ . '/session-helpers.php';

const CHOOSOLOGY_VISITOR_PICTURES_PER_DRAFT = 20;
/** For everyone trying the editor at the same time: nobody can fill the disk without an account. */
const CHOOSOLOGY_VISITOR_PICTURES_TOTAL = 500;

/** @return list<int> the pictures of this visit */
function choosology_visitor_pictures(): array
{
	$ids = $_SESSION['choosology_try_draft']['pics'] ?? array();
	return is_array($ids) ? array_values(array_map('intval', $ids)) : array();
}

/** Pure: the ids of our own pictures in a piece of author HTML. @return list<int> */
function choosology_picture_ids_in(string $html): array
{
	preg_match_all('/ajax\/pic\.php\?(?:[^"\'\s>]*?&(?:amp;)?)?id=(\d+)/i', $html, $m);
	return array_values(array_unique(array_map('intval', $m[1])));
}

/** @return array{ok:bool,error?:string,id?:int} */
function choosology_visitor_picture_store(mysqli $db, array $file, string $name, string $cat): array
{
	if (!isset($_SESSION['choosology_try_draft']['screens'])) {
		return array('ok' => false, 'error' => t('common.not_signed_in'));
	}
	choosology_visitor_pictures_tidy($db);
	$held = (int) choosology_db_value($db, 'SELECT COUNT(*) FROM pics WHERE user = ?', array(CHOOSOLOGY_VISITOR_PICTURE_OWNER));
	if (count(choosology_visitor_pictures()) >= CHOOSOLOGY_VISITOR_PICTURES_PER_DRAFT || $held >= CHOOSOLOGY_VISITOR_PICTURES_TOTAL) {
		return array('ok' => false, 'error' => t('editor.try.picture_cap'));
	}
	$stored = choosology_picture_store($db, CHOOSOLOGY_VISITOR_PICTURE_OWNER, $file, true, $name, $cat);
	if ($stored['ok']) {
		$_SESSION['choosology_try_draft']['pics'][] = (int) $stored['id'];
	}
	return $stored;
}

/** A visit still going keeps its pictures; those of visits that are over go. */
function choosology_visitor_pictures_tidy(mysqli $db): void
{
	foreach (choosology_visitor_pictures() as $id) {
		choosology_db_exec($db, 'UPDATE pics SET uploaded = NOW() WHERE id = ? AND user = ?', array($id, CHOOSOLOGY_VISITOR_PICTURE_OWNER));
	}
	/* A session lasts CHOOSOLOGY_SESSION_IDLE_HOURS after its last page; a day more to be safe. */
	choosology_visitor_pictures_delete($db, choosology_db_all(
		$db,
		'SELECT id, user, filename FROM pics WHERE user = ? AND uploaded < NOW() - INTERVAL ' . (CHOOSOLOGY_SESSION_IDLE_HOURS + 24) . ' HOUR LIMIT 100',
		array(CHOOSOLOGY_VISITOR_PICTURE_OWNER)
	));
}

/** @param list<array<string,mixed>> $rows held pictures */
function choosology_visitor_pictures_delete(mysqli $db, array $rows): void
{
	foreach ($rows as $row) {
		if (choosology_db_exec($db, 'DELETE FROM pics WHERE id = ? AND user = ?', array((int) $row['id'], CHOOSOLOGY_VISITOR_PICTURE_OWNER)) > 0) {
			foreach (array('', 'thumbs/') as $sub) {
				@unlink(playerDir(CHOOSOLOGY_VISITOR_PICTURE_OWNER) . '/' . $sub . $row['filename']);
			}
		}
	}
}

/**
 * After signing up: the pictures the kept draft uses become the new member's, the others go.
 * $texts is every screen's text, or nothing when the draft wasn't kept.
 */
function choosology_visitor_pictures_claim(mysqli $db, string $user, array $draft, array $texts): void
{
	$used = choosology_picture_ids_in(implode("\n", $texts));
	$left = array();
	foreach (array_map('intval', (array) ($draft['pics'] ?? array())) as $id) {
		$row = choosology_db_one($db, 'SELECT id, user, filename FROM pics WHERE id = ? AND user = ?', array($id, CHOOSOLOGY_VISITOR_PICTURE_OWNER));
		if ($row === null) {
			continue;
		}
		if (!in_array($id, $used, true)) {
			$left[] = $row;
			continue;
		}
		$from = playerDir(CHOOSOLOGY_VISITOR_PICTURE_OWNER);
		$to = playerDir($user);
		$file = (string) $row['filename'];
		if ((!is_dir($to . '/thumbs') && !@mkdir($to . '/thumbs', 0775, true)) || !@copy("$from/$file", "$to/$file")) {
			error_log('[choosology] could not move picture ' . $id . ' to ' . $user);
			continue;
		}
		@copy("$from/thumbs/$file", "$to/thumbs/$file");
		choosology_db_exec($db, 'UPDATE pics SET user = ?, uploaded = NOW() WHERE id = ?', array($user, $id));
		@unlink("$from/$file");
		@unlink("$from/thumbs/$file");
	}
	choosology_visitor_pictures_delete($db, $left);
}
