<?php
/**
 * Shared admin-only actions for the Admin hub.
 *
 * Callers must still enforce the session gate. These helpers validate targets
 * so Classic, Lite, and JSON endpoints use the same rules.
 */

require_once __DIR__ . '/i18n.php';

require_once __DIR__ . '/clipboard-helpers.php';
require_once __DIR__ . '/datascrip-helpers.php';
require_once __DIR__ . '/feed-helpers.php';
require_once __DIR__ . '/comment-helpers.php';

function choosology_restricted_is_admin(): bool
{
	return !empty($_SESSION['user'])
		&& !empty($_SESSION['usertype'])
		&& (int) $_SESSION['usertype'] >= 1;
}

/**
 * @return list<string>
 */
function choosology_restricted_usernames(mysqli $db): array
{
	$names = array();
	$r = mysqli_query($db, 'SELECT name FROM users ORDER BY name ASC');
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$name = trim((string) ($row['name'] ?? ''));
			if ($name !== '') {
				$names[] = $name;
			}
		}
	}
	return $names;
}

/**
 * Resolve a typed username to the stored account name.
 */
function choosology_restricted_find_user(mysqli $db, string $name): ?string
{
	$name = trim($name);
	if ($name === '') {
		return null;
	}
	$esc = mysqli_real_escape_string($db, $name);
	$r = mysqli_query($db, "SELECT name FROM users WHERE name='$esc' LIMIT 1");
	$row = $r ? mysqli_fetch_assoc($r) : null;
	return $row ? (string) $row['name'] : null;
}

/**
 * Holder counts per Degree, in catalog order.
 *
 * @return array<string,int>
 */
function choosology_restricted_degree_counts(mysqli $db): array
{
	$counts = array_fill_keys(array_keys(choosology_achievement_catalog($db)), 0);
	$r = mysqli_query(
		$db,
		'SELECT achievement_key, COUNT(*) AS c FROM user_achievements GROUP BY achievement_key'
	);
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$key = (string) ($row['achievement_key'] ?? '');
			if (isset($counts[$key])) {
				$counts[$key] = (int) ($row['c'] ?? 0);
			}
		}
	}
	return $counts;
}

/**
 * One researcher's Degree record: every catalog Degree with its earned date, if any.
 *
 * @return array{ok:bool,error?:string,user?:string,degrees?:list<array{key:string,label:string,blurb:string,group:string,earned_at:?string,earned_label:string}>}
 */
function choosology_restricted_degree_record(mysqli $db, string $target): array
{
	if (trim($target) === '') {
		return array('ok' => false, 'error' => 'Researcher username required.');
	}
	$name = choosology_restricted_find_user($db, $target);
	if ($name === null) {
		return array('ok' => false, 'error' => 'Unknown researcher.');
	}
	$catalog = choosology_achievement_catalog($db);
	$degrees = choosology_user_achievements($db, $name);
	foreach ($degrees as $i => $degree) {
		$degrees[$i]['earned_label'] = choosology_feed_date_label((string) ($degree['level_at'] ?? ''));
		/* What the Grant / Raise button offers: the next level, if there is one. */
		$next = $degree['level'] + 1;
		$degrees[$i]['next_level'] = $next <= count($catalog[$degree['key']]['levels']) ? $next : 0;
		$degrees[$i]['next_label'] = $next > 1 ? choosology_degree_level_label($next) : '';
	}
	return array('ok' => true, 'user' => $name, 'degrees' => $degrees);
}

/**
 * @return array{ok:bool,error?:string,already?:bool,user?:string,degree?:string,label?:string}
 */
function choosology_restricted_grant_degree(
	mysqli $db,
	string $admin,
	string $target,
	string $degreeKey,
	int $level = 1
): array {
	$admin = trim($admin);
	$target = trim($target);
	$degreeKey = trim($degreeKey);
	$catalog = choosology_achievement_catalog($db);
	if ($admin === '' || $target === '') {
		return array('ok' => false, 'error' => 'Admin and recipient are required.');
	}
	if (!isset($catalog[$degreeKey])) {
		return array('ok' => false, 'error' => 'Unknown Degree.');
	}
	if ($level < 1 || $level > count($catalog[$degreeKey]['levels'])) {
		return array('ok' => false, 'error' => 'This Degree has no such level.');
	}
	$found = choosology_restricted_find_user($db, $target);
	if ($found === null) {
		return array('ok' => false, 'error' => 'Unknown recipient.');
	}
	$target = $found;
	if ((choosology_degree_held($db, $target)[$degreeKey] ?? 0) >= $level) {
		return array(
			'ok' => false,
			'already' => true,
			'error' => $target . ' already has this Degree' . ($level > 1 ? ' at that level.' : '.'),
		);
	}
	if (!choosology_award_achievement($db, $target, $degreeKey, $level)) {
		return array('ok' => false, 'error' => 'The Degree could not be granted.');
	}

	if (!function_exists('choosology_send_message')) {
		$messages = dirname(__DIR__) . '/messagesfunc.php';
		if (is_readable($messages)) {
			require_once $messages;
		}
	}
	$label = choosology_degree_title($catalog[$degreeKey], $level);
	if (function_exists('choosology_send_message')) {
		$body = th('messages.system.degree_body', array('degree' => $label, 'admin' => $admin));
		choosology_send_message($target, 'Choosology', t('messages.system.degree_subject'), $body, 'system');
	}

	return array(
		'ok' => true,
		'user' => $target,
		'degree' => $degreeKey,
		'label' => $label,
	);
}

/**
 * @return list<array{id:int,author:string,date:string,text:string,board:string,screen:int}>
 */
function choosology_restricted_pending_comments(mysqli $db, int $limit = 100): array
{
	$limit = max(1, min(250, $limit));
	$out = array();
	$r = mysqli_query(
		$db,
		"SELECT id, author, date, text, whichboard, whichscreen
		 FROM comments
		 WHERE reviewed=0
		 ORDER BY date ASC, id ASC
		 LIMIT $limit"
	);
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$out[] = array(
			'id' => (int) ($row['id'] ?? 0),
			'author' => (string) ($row['author'] ?? ''),
			'date' => (string) ($row['date'] ?? ''),
			'text' => choosology_comment_plain((string) ($row['text'] ?? '')),
			'board' => (string) ($row['whichboard'] ?? ''),
			'screen' => (int) ($row['whichscreen'] ?? 0),
		);
	}
	return $out;
}

/**
 * @return array{ok:bool,error?:string,affected?:int}
 */
function choosology_restricted_moderate_comment(
	mysqli $db,
	string $action,
	int $commentId = 0,
	array $shown = array()
): array {
	if ($action === 'approve_all') {
		/* Only the ones on the admin's screen: more may be waiting than it lists, or have just arrived. */
		$ids = array_values(array_unique(array_filter(array_map('intval', $shown), static fn(int $id): bool => $id > 0)));
		if (!$ids) {
			return array('ok' => false, 'error' => 'No comments to approve.');
		}
		return array('ok' => true, 'affected' => choosology_db_must($db, 'UPDATE comments SET reviewed = 1 WHERE reviewed = 0 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids));
	}
	if ($commentId < 1 || !in_array($action, array('approve', 'delete'), true)) {
		return array('ok' => false, 'error' => 'Invalid comment action.');
	}
	$verb = $action === 'approve'
		? 'UPDATE comments SET reviewed=1'
		: 'DELETE FROM comments';
	$ok = mysqli_query($db, "$verb WHERE id=$commentId LIMIT 1");
	if (!$ok || mysqli_affected_rows($db) < 1) {
		return array('ok' => false, 'error' => 'Comment not found.');
	}
	return array('ok' => true, 'affected' => 1);
}
