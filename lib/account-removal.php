<?php
/**
 * High-friction removal of a profile and the content that should disappear with it.
 * Classic and Lite both call choosology_account_remove().
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';

function choosology_account_password_matches(string $storedHash, string $password): bool
{
	require_once __DIR__ . '/password-helpers.php';
	return choosology_password_verify($password, $storedHash);
}

/**
 * @return array{ok:int,error:string}
 */
function choosology_account_remove(mysqli $db, string $username, string $password): array
{
	$username = trim($username);
	if ($username === '' || $username === '[deleted user]') {
		return array('ok' => 0, 'error' => t('common.not_signed_in'));
	}
	$row = choosology_db_one($db, 'SELECT name, pass FROM users WHERE name = ?', array($username));
	if ($row === null) {
		return array('ok' => 0, 'error' => t('account.error.not_found'));
	}
	if (!choosology_account_password_matches((string) ($row['pass'] ?? ''), $password)) {
		return array('ok' => 0, 'error' => t('account.remove.error_password'));
	}

	require_once __DIR__ . '/adventure-review-helpers.php';
	require_once __DIR__ . '/follow-helpers.php';
	require_once __DIR__ . '/label-reports.php';
	require_once __DIR__ . '/comment-helpers.php';

	try {
		$files = choosology_db_transaction($db, static function () use ($db, $username): array {
			$files = choosology_account_remove_pics($db, $username);
			foreach (choosology_db_all($db, 'SELECT author, text, whichboard, parent FROM comments WHERE author = ?', array($username)) as $comment) {
				choosology_comment_unquote($db, $comment);
			}
			choosology_comment_reports_remove_account($db, $username);
			choosology_db_must($db, "UPDATE comments SET text = '[deleted]', author = '[deleted user]' WHERE author = ?", array($username));
			choosology_db_must($db, 'DELETE FROM ratings WHERE who = ?', array($username));
			choosology_follow_remove_account($db, $username);
			choosology_label_reports_remove_account($db, $username);
			choosology_story_reports_remove_account($db, $username);
			choosology_account_remove_experiments($db, $username);
			choosology_account_erase_clipboard($db, $username);
			/* Not a hash of anything: no password can match it (choosology_password_verify()). */
			choosology_db_must(
				$db,
				"UPDATE users SET pass = ?, email = '', about = '', pic = 0, hint = '', authent = '', suspended_at = NULL, suspended_by = '', suspended_reason = '', office_open = 0 WHERE name = ?",
				array('!removed-' . bin2hex(random_bytes(16)), $username)
			);
			choosology_db_must($db, 'DELETE FROM oven WHERE user = ?', array($username));
			return $files;
		});
	} catch (Throwable $e) {
		error_log('[choosology] removing an account failed, nothing was changed: ' . $e->getMessage());
		return array('ok' => 0, 'error' => t('account.remove.error_failed'));
	}
	/* Only now: a removal that fails must not have lost the pictures. */
	foreach ($files as $file) {
		if (is_file($file)) {
			@unlink($file);
		}
	}

	if (function_exists('eatCookies')) {
		eatCookies($username);
	}
	$_SESSION['user'] = false;
	$_SESSION['usertype'] = false;
	$_SESSION['view_restricted'] = 0;
	unset($_SESSION['label_prefs']);
	return array('ok' => 1, 'error' => '');
}

/** @return list<string> the files to delete once the removal is saved */
function choosology_account_remove_pics(mysqli $db, string $username): array
{
	$files = array();
	foreach (choosology_db_all($db, 'SELECT id, user, filename FROM pics WHERE user = ?', array($username)) as $pic) {
		/* "catalog:" pictures are the site's own files. */
		if (strncmp((string) $pic['filename'], 'catalog:', 8) !== 0 && function_exists('choosology_pic_filesystem_path')) {
			$files[] = (string) choosology_pic_filesystem_path($pic, true);
			$files[] = (string) choosology_pic_filesystem_path($pic, false);
		}
	}
	choosology_db_must($db, 'DELETE FROM pics WHERE user = ?', array($username));
	return array_values(array_unique(array_filter($files)));
}

function choosology_account_remove_experiments(mysqli $db, string $username): void
{
	foreach (choosology_db_all($db, 'SELECT id FROM advs WHERE user = ?', array($username)) as $adv) {
		choosology_account_erase_experiment($db, (int) $adv['id'], $username);
	}
}

/**
 * Erase what the member wrote in one experiment; the empty rows stay, so other people's activity
 * has a target. Returns how many rows changed.
 */
function choosology_account_erase_experiment(mysqli $db, int $advid, string $username): int
{
	$changed = choosology_db_must(
		$db,
		"UPDATE advs SET title = '[deleted]', description = '', tags = '', publish_check = NULL, takedown_note = '', avail = 'removed', pic = '', bgpic = 0, review_hold = 1
		 WHERE id = ? AND user = ?",
		array($advid, $username)
	);
	/* Very old screens name their story as ":12:". */
	return $changed + choosology_db_must(
		$db,
		"UPDATE advscreens SET name = '[deleted]', title = '', text = '', choice1 = '', choice2 = '', choice3 = '', choice4 = '',
			choice5 = '', choice6 = '', choice7 = '', choice8 = ''
		 WHERE advused IN (?, ?) AND user = ?",
		array((string) $advid, ':' . $advid . ':', $username)
	);
}

/** Erase the member's notepad and to-do lists, which only they ever saw. Returns how many rows went. */
function choosology_account_erase_clipboard(mysqli $db, string $username): int
{
	return choosology_db_must($db, 'DELETE FROM clipboard_pad WHERE uname = ?', array($username))
		+ choosology_db_must($db, 'DELETE FROM clipboard_todos WHERE uname = ?', array($username));
}

/**
 * Erase what earlier versions left behind when an account was removed (run by the database upgrade;
 * does nothing the second time). An account counts as removed only by the mark a removal leaves:
 * its password, or an experiment that is both 'removed' and titled "[deleted]".
 */
function choosology_account_erase_leftovers(mysqli $db): int
{
	$changed = 0;
	foreach (choosology_db_all($db, "SELECT id, user FROM advs WHERE avail = 'removed' AND title = '[deleted]'") as $adv) {
		$changed += choosology_account_erase_experiment($db, (int) $adv['id'], (string) $adv['user']);
	}
	$gone = choosology_db_all($db, "SELECT name FROM users WHERE pass LIKE '!removed-%' UNION SELECT user FROM advs WHERE avail = 'removed' AND title = '[deleted]'");
	foreach ($gone as $account) {
		$changed += choosology_account_erase_clipboard($db, (string) $account['name']);
	}
	return $changed;
}
