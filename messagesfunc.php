<?php
/**
 * Messaging helpers: send, notify, report, digests.
 * Send with choosology_send_message() (returns the new id, or 0).
 * Expects connect.php / $db already available.
 */

require_once __DIR__ . '/lib/db-helpers.php';
require_once __DIR__ . '/lib/choosology-core.php';

/** The member's name as they write it themselves, or null when nobody has that name. */
function choosology_resolve_username($userRef): ?string
{
	global $db;
	$ref = trim((string) $userRef);
	$name = $ref === '' ? null : choosology_db_value($db, 'SELECT name FROM users WHERE name = ?', array($ref));
	return $name === null || trim((string) $name) === '' ? null : trim((string) $name);
}

/**
 * Insert a message. Returns new id or 0 on failure.
 */
function choosology_send_message(
	string $toUser,
	string $fromUser,
	string $title,
	string $body,
	string $type = 'normal'
): int {
	global $db;
	$to = choosology_resolve_username($toUser);
	if ($to === null) {
		return 0;
	}
	$from = trim($fromUser);
	if ($from === '') {
		return 0;
	}
	$type = preg_replace('/[^a-z0-9_-]/i', '', $type) ?: 'normal';
	$sent = choosology_db_exec(
		$db,
		'INSERT INTO messages (to_user, from_user, sent_date, body, seen, message_type, title, to_deleted, from_deleted)
		 VALUES (?, ?, NOW(), ?, 0, ?, ?, 0, 0)',
		array($to, $from, $body, $type, choosology_message_subject($title))
	);
	return $sent > 0 ? choosology_db_insert_id() : 0;
}

/**
 * A message subject cut to the 55 characters the messages table keeps. Subjects are plain text,
 * shown escaped. Notices the site sends are written in the site's language at the moment they're
 * sent (members have no language setting yet).
 */
function choosology_message_subject(string $subject): string
{
	return choosology_text_clip($subject, 55);
}

/** A stored subject as plain text: members' older messages hold it with HTML escaping. */
function choosology_message_subject_plain($stored): string
{
	return html_entity_decode((string) $stored, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** The start of a message as plain text, on one line. Bodies are HTML; what a member typed is escaped in it. */
function choosology_message_preview($body, int $chars): string
{
	$spaced = (string) preg_replace('#<br\s*/?>|</(?:p|div|li|ul|ol|blockquote|h[1-6])>#i', ' ', (string) $body);
	$plain = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	return choosology_text_clip(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($plain, 'UTF-8'))), $chars);
}

/** Pure: a notice can be answered when a person sent it (an administrator's decision), not the site itself. */
function choosology_message_can_reply(string $type, string $from): bool
{
	return !in_array($type, array('digest', 'report', 'follow'), true) && ($type !== 'system' || $from !== 'Choosology');
}

/** Subject for a reply: "Re: <subject>", unless the subject already starts that way. */
function choosology_message_reply_subject(string $subject): string
{
	$prefix = trim(t('messages.compose.reply_subject', array('subject' => '')));
	foreach (array_unique(array($prefix, 'Re:')) as $p) {
		if ($p !== '' && stripos($subject, $p) === 0) {
			return choosology_message_subject($subject);
		}
	}
	return choosology_message_subject(t('messages.compose.reply_subject', array('subject' => $subject)));
}

/** An experiment title as plain text for a notice (stored titles may hold entities or old markup). */
function choosology_message_story_title($title): string
{
	$plain = choosology_plain_text($title);
	return $plain !== '' ? $plain : t('messages.system.untitled');
}

function choosology_unread_message_count(?string $user = null): int
{
	global $db;
	$user = $user !== null ? $user : (string) ($_SESSION['user'] ?? '');
	if ($user === '') {
		return 0;
	}
	return (int) choosology_db_value($db, 'SELECT COUNT(*) FROM messages WHERE to_user = ? AND seen = 0 AND IFNULL(to_deleted,0) = 0', array($user));
}

/**
 * Recent inbox messages for the header notification dropdown.
 *
 * @return list<array{id:int,from:string,title:string,preview:string,sent:string,seen:bool,type:string}>
 */
function choosology_recent_messages(string $user, int $limit = 12, bool $unreadOnly = false): array
{
	global $db;
	$user = trim($user);
	if ($user === '') {
		return array();
	}
	$limit = max(1, min(50, $limit));
	$rows = choosology_db_all(
		$db,
		'SELECT id, from_user, title, body, sent_date, seen, message_type
		 FROM messages
		 WHERE to_user = ? AND IFNULL(to_deleted,0) = 0' . ($unreadOnly ? ' AND seen = 0' : '') . '
		 ORDER BY seen ASC, sent_date DESC, id DESC
		 LIMIT ?',
		array($user, $limit)
	);
	$items = array();
	foreach ($rows as $row) {
		$items[] = array(
			'id' => (int) $row['id'],
			'from' => (string) $row['from_user'],
			'title' => choosology_message_subject_plain($row['title']),
			'preview' => choosology_message_preview($row['body'], 120),
			'sent' => (string) $row['sent_date'],
			'seen' => (int) $row['seen'] === 1,
			'type' => (string) $row['message_type'],
		);
	}
	return $items;
}

/**
 * Mark one inbox message ($id > 0) or all unread inbox messages ($id <= 0) as seen for $user.
 */
function choosology_mark_message_seen(string $user, int $id = 0): int
{
	global $db;
	$user = trim($user);
	if ($user === '') {
		return 0;
	}
	return max(0, choosology_db_exec(
		$db,
		'UPDATE messages SET seen = 1 WHERE to_user = ? AND seen = 0 AND IFNULL(to_deleted,0) = 0' . ($id > 0 ? ' AND id = ?' : ''),
		$id > 0 ? array($user, $id) : array($user)
	));
}

/** Admin usernames (usertype >= 1). */
function choosology_admin_usernames(): array
{
	global $db;
	$names = array_column(choosology_db_all($db, 'SELECT name FROM users WHERE usertype >= 1 ORDER BY id ASC'), 'name');
	return array_values(array_filter(array_map('trim', $names), static fn(string $n): bool => $n !== ''));
}

/**
 * Report a message to all admins. Returns number of admin messages created.
 */
function choosology_report_message(int $messageId, string $reporter, string $note = ''): int
{
	global $db;
	if ($messageId < 1 || $reporter === '') {
		return 0;
	}
	$msg = choosology_db_one($db, 'SELECT * FROM messages WHERE id = ?', array($messageId));
	if ($msg === null) {
		return 0;
	}
	$admins = choosology_admin_usernames();
	if ($admins === array()) {
		return 0;
	}
	$title = choosology_message_subject(t('messages.system.report_subject', array('id' => $messageId)));
	$origBody = htmlspecialchars((string) ($msg['body'] ?? ''), ENT_QUOTES, 'UTF-8');
	$body = '<p>' . th('messages.system.report_lead', array('name' => $reporter)) . '</p>';
	if (trim($note) !== '') {
		$body .= '<p>' . th('messages.system.report_note', array('note' => trim($note))) . '</p>';
	}
	$body .= '<p>' . th('messages.system.report_meta', array(
		'from' => (string) ($msg['from_user'] ?? ''),
		'to' => (string) ($msg['to_user'] ?? ''),
		'sent' => (string) ($msg['sent_date'] ?? ''),
		'title' => choosology_message_subject_plain($msg['title'] ?? ''),
	)) . '</p>';
	$body .= '<blockquote style="border-left:3px solid #999;padding-left:8px;margin:8px 0;color:#333">' . nl2br($origBody) . '</blockquote>';
	$body .= '<p><a href="#/mystuff/messages?id=' . $messageId . '">' . th('messages.system.report_open') . '</a></p>';

	$sent = 0;
	foreach ($admins as $admin) {
		if (strcasecmp($admin, $reporter) === 0) {
			continue;
		}
		if (choosology_send_message($admin, $reporter, $title, $body, 'report') > 0) {
			$sent++;
		}
	}
	return $sent;
}

/**
 * Notify adventure/profile owner of a new comment (immediate system message).
 * Adventure comments only fire for published (public) experiments.
 */
function checkSendMessage($user, $board, $screen = 0, string $stored = '', string $told = '')
{
	global $db;
	$user = (string) $user;
	$board = (string) $board;
	if (substr($board, 0, 3) === 'adv') {
		$advid = (int) substr($board, 3);
		if ($advid < 1) {
			return false;
		}
		$adv = choosology_db_one($db, 'SELECT id, user, title, avail FROM advs WHERE id = ?', array($advid));
		if ($adv === null) {
			return false;
		}
		$owner = (string) ($adv['user'] ?? '');
		/* $told: already has the notice of a reply to them. */
		if ($owner === '' || $owner === $user || strcasecmp($owner, $told) === 0) {
			return false;
		}
		if (!in_array((string) ($adv['avail'] ?? ''), array('public', 'restricted'), true)) {
			return false;
		}
		$advTitle = choosology_message_story_title($adv['title'] ?? '');
		$title = choosology_message_subject(t('messages.system.adv_comment_subject', array('name' => $user)));
		$body = '<p>' . th('messages.system.adv_comment_body', array('name' => $user, 'title' => $advTitle)) . '</p>';
		if ($stored !== '') {
			$body .= choosology_comment_quote_html($stored);
		}
		$body .= '<p><a href="#/view/' . $advid . '/comments">' . th('messages.system.read_comments') . '</a>';
		if ((int) $screen > 0) {
			$body .= ' · <a href="#/view/' . $advid . '/' . (int) $screen . '">' . th('messages.system.open_screen') . '</a>';
		}
		$body .= '</p>';
		choosology_send_message($owner, 'Choosology', $title, $body, 'system');
		return true;
	}
	return false;
}

/**
 * Build and send activity digests for adventures whose window has elapsed.
 * Returns number of digests sent.
 */
function choosology_run_adventure_digests(?string $onlyOwner = null): int
{
	global $db;
	$oneOwner = $onlyOwner !== null && $onlyOwner !== '';
	$due = choosology_db_all($db, "SELECT id, user, title, digest_notify, digest_last_sent, published
		FROM advs
		WHERE digest_notify IN ('daily','weekly')
		  AND avail IN ('public', 'restricted')
		  AND IFNULL(review_hold,0)=0" . ($oneOwner ? ' AND user = ?' : ''), $oneOwner ? array($onlyOwner) : array());
	$sent = 0;
	$now = time();
	foreach ($due as $adv) {
		$mode = (string) ($adv['digest_notify'] ?? 'off');
		$hours = ($mode === 'weekly') ? (24 * 7) : 24;
		$last = $adv['digest_last_sent'] ?? null;
		$lastTs = ($last && $last !== '0000-00-00 00:00:00') ? strtotime((string) $last) : 0;
		if ($lastTs && ($now - $lastTs) < ($hours * 3600 - 60)) {
			continue;
		}
		$since = date('Y-m-d H:i:s', $lastTs ?: $now - $hours * 3600);
		$advid = (int) $adv['id'];

		$commentCount = (int) choosology_db_value($db, 'SELECT COUNT(*) FROM comments WHERE whichboard = ? AND `date` > ? AND author <> ? AND removed < 2', array('adv' . $advid, $since, (string) $adv['user']));

		/* Every rating so far, not only new ones: older ratings carry no date. */
		$rRow = choosology_db_one(
			$db,
			"SELECT COUNT(*) AS c, ROUND(SUM(r.rating * " . choosology_rating_weight_sql('r') . ") / SUM(" . choosology_rating_weight_sql('r') . "),2) AS avg_r FROM ratings r
			 WHERE r.adv = ? AND " . choosology_not_author_sql('r', 'who'),
			array($advid)
		);
		$ratingCount = (int) ($rRow['c'] ?? 0);
		$ratingAvg = $rRow['avg_r'] ?? null;

		// New ending finds in window (proxy for playthrough activity)
		$endingCount = (int) choosology_db_value(
			$db,
			'SELECT COUNT(*) FROM ending_finds ef WHERE ef.adv = ? AND ef.found_at > ? AND ' . choosology_not_author_sql('ef', 'uname'),
			array($advid, $since)
		);

		/* Nothing new: no digest, and the next one covers the time from now. */
		if ($commentCount < 1 && $endingCount < 1) {
			choosology_db_exec($db, 'UPDATE advs SET digest_last_sent = NOW() WHERE id = ?', array($advid));
			continue;
		}

		$periodLabel = ($mode === 'weekly') ? 'weekly' : 'daily';
		$advTitle = choosology_message_story_title($adv['title'] ?? '');
		$shortTitle = choosology_text_clip($advTitle, 40);
		$title = choosology_message_subject(t('messages.digest.subject', array('period' => $periodLabel, 'title' => $shortTitle)));
		$body = '<p>' . th('messages.digest.lead', array('title' => $advTitle, 'period' => $periodLabel)) . '</p><ul>';
		$body .= '<li>' . th('messages.digest.comments', array('count' => $commentCount)) . '</li>';
		if ($endingCount > 0) {
			$body .= '<li>' . th('messages.digest.endings', array('count' => $endingCount)) . '</li>';
		}
		if ($ratingCount > 0) {
			$body .= '<li>' . ($ratingAvg !== null
				? th('messages.digest.ratings_avg', array('count' => $ratingCount, 'average' => (string) $ratingAvg))
				: th('messages.digest.ratings', array('count' => $ratingCount))) . '</li>';
		}
		$body .= '</ul><p><a href="#/view/' . $advid . '">' . th('messages.system.open_experiment') . '</a> · <a href="#/mystuff/messages">' . th('messages.digest.inbox') . '</a></p>';

		$owner = (string) ($adv['user'] ?? '');
		if ($owner !== '' && choosology_send_message($owner, 'Choosology', $title, $body, 'digest') > 0) {
			$sent++;
			choosology_db_exec($db, 'UPDATE advs SET digest_last_sent = NOW() WHERE id = ?', array($advid));
		}
	}
	return $sent;
}
