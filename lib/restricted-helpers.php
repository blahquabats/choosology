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

/** SQL: comments (as c) somebody has to look at: new ones, and any that members reported. */
const CHOOSOLOGY_COMMENTS_TO_REVIEW = "(c.reviewed = 0 OR c.id IN (SELECT comment_id FROM comment_reports WHERE status = 'open'))";

function choosology_restricted_pending_comment_count(mysqli $db): int
{
	return (int) choosology_db_value($db, 'SELECT COUNT(*) FROM comments c WHERE ' . CHOOSOLOGY_COMMENTS_TO_REVIEW);
}

/**
 * Comment Review: reported comments first, then the oldest. `on` is the story or news post, and
 * `link` where its comments are.
 *
 * @return list<array{id:int,author:string,member:bool,date:string,text:string,on:string,link:string,ending:string,answers:string,removed:bool,reports:list<array{reader:string,note:string,at:string}>}>
 */
function choosology_restricted_pending_comments(mysqli $db, int $limit = 100): array
{
	$rows = choosology_db_all($db, "SELECT c.id, c.author, c.date, c.text, c.whichboard, c.removed, p.author AS answers, u.name AS member, s.name AS ending, a.title, n.headline
		FROM comments c
		LEFT JOIN comments p ON c.parent > 0 AND p.id = c.parent
		LEFT JOIN users u ON u.name = c.author
		LEFT JOIN advscreens s ON c.whichscreen > 0 AND s.id = c.whichscreen
		LEFT JOIN advs a ON c.whichboard LIKE 'adv%' AND a.id = CAST(SUBSTRING(c.whichboard, 4) AS UNSIGNED)
		LEFT JOIN news n ON c.whichboard LIKE 'news%' AND n.id = CAST(SUBSTRING(c.whichboard, 5) AS UNSIGNED)
		WHERE " . CHOOSOLOGY_COMMENTS_TO_REVIEW . "
		ORDER BY c.id IN (SELECT comment_id FROM comment_reports WHERE status = 'open') DESC, c.date, c.id
		LIMIT ?", array(max(1, min(250, $limit))));
	$reports = choosology_comment_reports_waiting($db, array_map('intval', array_column($rows, 'id')));
	return array_map(static function (array $row) use ($reports): array {
		$board = choosology_comment_board((string) $row['whichboard']);
		$there = $row['title'] !== null || $row['headline'] !== null;
		$on = $row['title'] !== null ? choosology_title_text($row['title']) : choosology_plain_text((string) $row['headline']);
		return array(
			'id' => (int) $row['id'],
			'author' => (string) $row['author'],
			'member' => $row['member'] !== null,
			'date' => choosology_format_user_date((string) $row['date'], 'datetime'),
			'text' => choosology_comment_plain((string) $row['text']),
			'on' => $on !== '' ? $on : ($there ? 'Untitled' : (string) $row['whichboard']),
			'link' => $board === null || !$there ? '' : ($board[0] === 'adv' ? '#/view/' . $board[1] . '/comments' : '#/news/' . $board[1]),
			'ending' => choosology_comment_ending($row),
			'answers' => (string) ($row['answers'] ?? ''),
			'removed' => (int) $row['removed'] === 1,
			'reports' => $reports[(int) $row['id']] ?? array(),
		);
	}, $rows);
}

/**
 * @return array{ok:bool,error?:string,affected?:int}
 */
function choosology_restricted_moderate_comment(
	mysqli $db,
	string $action,
	int $commentId = 0,
	array $shown = array(),
	string $admin = ''
): array {
	if ($action === 'approve_all') {
		/* Only the ones on the admin's screen: more may be waiting than it lists, or have just arrived.
		   Reported ones are decided one at a time. */
		$ids = array_values(array_unique(array_filter(array_map('intval', $shown), static fn(int $id): bool => $id > 0)));
		if (!$ids) {
			return array('ok' => false, 'error' => 'No comments to approve.');
		}
		return array('ok' => true, 'affected' => choosology_db_must($db, 'UPDATE comments SET reviewed = 1 WHERE reviewed = 0 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ") AND id NOT IN (SELECT comment_id FROM comment_reports WHERE status = 'open')", $ids));
	}
	if ($commentId < 1 || !in_array($action, array('approve', 'delete'), true)) {
		return array('ok' => false, 'error' => 'Invalid comment action.');
	}
	if ($action === 'delete') {
		$error = choosology_comment_delete($db, $commentId, $admin, true);
		return $error === '' ? array('ok' => true, 'affected' => 1) : array('ok' => false, 'error' => $error);
	}
	if (choosology_db_value($db, 'SELECT id FROM comments WHERE id = ?', array($commentId)) === null) {
		return array('ok' => false, 'error' => 'Comment not found.');
	}
	choosology_db_must($db, 'UPDATE comments SET reviewed = 1 WHERE id = ?', array($commentId));
	choosology_comment_reports_finish($db, $commentId, 'closed', $admin);
	return array('ok' => true, 'affected' => 1);
}
