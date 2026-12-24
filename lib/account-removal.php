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

	try {
		$files = choosology_db_transaction($db, static function () use ($db, $username): array {
			$files = choosology_account_remove_pics($db, $username);
			choosology_db_must($db, "UPDATE comments SET text = '[deleted]', author = '[deleted user]' WHERE author = ?", array($username));
			choosology_db_must($db, 'DELETE FROM ratings WHERE who = ?', array($username));
			choosology_follow_remove_account($db, $username);
			choosology_account_remove_experiments($db, $username);
			/* Not a hash of anything: no password can match it (choosology_password_verify()). */
			choosology_db_must(
				$db,
				"UPDATE users SET pass = ?, email = '', about = '', pic = 0, hint = '', authent = '' WHERE name = ?",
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

/** Erase what the member wrote in their experiments; the empty rows stay, so other people's activity has a target. */
function choosology_account_remove_experiments(mysqli $db, string $username): void
{
	foreach (choosology_db_all($db, 'SELECT id FROM advs WHERE user = ?', array($username)) as $adv) {
		choosology_db_must(
			$db,
			"UPDATE advs SET title = '[deleted]', description = '', tags = '', publish_check = NULL, avail = 'removed', pic = '', bgpic = 0, review_hold = 1
			 WHERE id = ?",
			array((int) $adv['id'])
		);
		/* Very old screens name their story as ":12:". */
		choosology_db_must(
			$db,
			"UPDATE advscreens SET name = '[deleted]', title = '', text = '', choice1 = '', choice2 = '', choice3 = '', choice4 = '',
				choice5 = '', choice6 = '', choice7 = '', choice8 = ''
			 WHERE advused IN (?, ?) AND user = ?",
			array((string) $adv['id'], ':' . $adv['id'] . ':', $username)
		);
	}
}
