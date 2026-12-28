<?php
declare(strict_types=1);

/**
 * Suspending an account (Admin -> Adventure Review). A suspended member can't sign in and is told
 * why when they try; connect.php signs them out of wherever they are at their next request. It
 * touches nothing they made: stories and comments are decided one by one. Lifting it puts
 * everything back.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/member-row.php';

/** Pure. @param array<string,mixed> $row a users row */
function choosology_is_suspended(array $row): bool
{
	return !empty($row['suspended_at']);
}

/** A session that belongs to a suspended member becomes a visitor's (connect.php, every request). */
function choosology_suspension_check_session(mysqli $db): void
{
	if (choosology_is_suspended(choosology_member_load($db, (string) $_SESSION['user']) ?? array())) {
		$_SESSION['user'] = false;
		$_SESSION['usertype'] = false;
		$_SESSION['view_restricted'] = 0;
		unset($_SESSION['label_prefs']);
	}
}

/** @return array{ok:bool,error?:string,user?:string} */
function choosology_suspend(mysqli $db, string $admin, string $target, string $reason): array
{
	require_once __DIR__ . '/restricted-helpers.php';
	$name = choosology_restricted_find_user($db, $target);
	if ($name === null) {
		return array('ok' => false, 'error' => 'Unknown researcher.');
	}
	$reason = choosology_text_clip(trim($reason), 500);
	if ($reason === '') {
		return array('ok' => false, 'error' => 'Give a reason: they see it when they try to sign in.');
	}
	if ((int) choosology_db_value($db, 'SELECT usertype FROM users WHERE name = ?', array($name)) >= 1) {
		return array('ok' => false, 'error' => 'An admin can’t be suspended.');
	}
	choosology_db_must($db, 'UPDATE users SET suspended_at = COALESCE(suspended_at, NOW()), suspended_by = ?, suspended_reason = ? WHERE name = ?', array($admin, $reason, $name));
	/* Remember me, on every device. */
	choosology_db_must($db, 'DELETE FROM oven WHERE user = ?', array($name));
	return array('ok' => true, 'user' => $name);
}

/** @return array{ok:bool,error?:string,user?:string} */
function choosology_unsuspend(mysqli $db, string $target): array
{
	if (choosology_db_must($db, "UPDATE users SET suspended_at = NULL, suspended_by = '', suspended_reason = '' WHERE name = ? AND suspended_at IS NOT NULL", array($target)) < 1) {
		return array('ok' => false, 'error' => 'That account isn’t suspended.');
	}
	return array('ok' => true, 'user' => $target);
}

/** @return list<array{name:string,since:string,by:string,reason:string}> for Admin, newest first */
function choosology_suspended_accounts(mysqli $db): array
{
	return array_map(static fn(array $r): array => array(
		'name' => (string) $r['name'], 'since' => substr((string) $r['suspended_at'], 0, 10), 'by' => (string) $r['suspended_by'], 'reason' => (string) $r['suspended_reason'],
	), choosology_db_all($db, 'SELECT name, suspended_at, suspended_by, suspended_reason FROM users WHERE suspended_at IS NOT NULL ORDER BY suspended_at DESC, name'));
}
