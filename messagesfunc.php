<?php
/**
 * Messaging helpers: send, notify, report, digests.
 * Send with choosology_send_message() (returns the new id, or 0).
 * Expects connect.php / $db already available.
 */

require_once __DIR__ . '/lib/choosology-core.php';

/**
 * Resolve a username from id or name. Returns null if not found / ambiguous.
 */
function choosology_resolve_username($userRef): ?string
{
	global $db;
	$ref = trim((string) $userRef);
	if ($ref === '') {
		return null;
	}
	$esc = mysqli_real_escape_string($db, $ref);
	if (ctype_digit($ref)) {
		$res = mysqli_query($db, "SELECT name FROM users WHERE id = '$esc' LIMIT 1");
	} else {
		$res = mysqli_query($db, "SELECT name FROM users WHERE name = '$esc' LIMIT 1");
	}
	if (!$res || mysqli_num_rows($res) !== 1) {
		return null;
	}
	$row = mysqli_fetch_assoc($res);
	$name = trim((string) ($row['name'] ?? ''));
	return $name !== '' ? $name : null;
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
	$title = choosology_message_subject($title);
	$tEsc = mysqli_real_escape_string($db, $title);
	$bEsc = mysqli_real_escape_string($db, $body);
	$toEsc = mysqli_real_escape_string($db, $to);
	$fromEsc = mysqli_real_escape_string($db, $from);
	$typeEsc = mysqli_real_escape_string($db, $type);
	$ok = mysqli_query(
		$db,
		"INSERT INTO messages (to_user, from_user, sent_date, body, seen, message_type, title, to_deleted, from_deleted)
		 VALUES ('$toEsc', '$fromEsc', NOW(), '$bEsc', 0, '$typeEsc', '$tEsc', 0, 0)"
	);
	if (!$ok) {
		return 0;
	}
	return (int) mysqli_insert_id($db);
}

/**
 * A message subject cut to the 55 characters the messages table keeps, without splitting a
 * multi-byte character. Notices the site sends are written in the site's language at the
 * moment they're sent (members have no language setting yet).
 */
function choosology_message_subject(string $subject): string
{
	if (function_exists('mb_strcut')) {
		return mb_strcut($subject, 0, 55, 'UTF-8');
	}
	return substr($subject, 0, 55);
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
	$plain = trim(strip_tags(html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	return $plain !== '' ? $plain : t('messages.system.untitled');
}

function choosology_unread_message_count(?string $user = null): int
{
	global $db;
	$user = $user !== null ? $user : (string) ($_SESSION['user'] ?? '');
	if ($user === '') {
		return 0;
	}
	$esc = mysqli_real_escape_string($db, $user);
	$res = mysqli_query(
		$db,
		"SELECT COUNT(*) AS c FROM messages
		 WHERE to_user = '$esc' AND seen = 0 AND IFNULL(to_deleted,0) = 0"
	);
	if (!$res) {
		return 0;
	}
	$row = mysqli_fetch_assoc($res);
	return (int) ($row['c'] ?? 0);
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
	$userEsc = mysqli_real_escape_string($db, $user);
	$seenClause = $unreadOnly ? ' AND seen = 0' : '';
	$res = mysqli_query(
		$db,
		"SELECT id, from_user, title, body, sent_date, seen, message_type
		 FROM messages
		 WHERE to_user = '$userEsc' AND IFNULL(to_deleted,0) = 0$seenClause
		 ORDER BY seen ASC, sent_date DESC, id DESC
		 LIMIT $limit"
	);
	$items = array();
	if (!$res) {
		return $items;
	}
	while ($row = mysqli_fetch_assoc($res)) {
		$spaced = preg_replace('#<br\s*/?>|</(?:p|div|li|ul|ol|blockquote|h[1-6])>#i', ' ', (string) $row['body']);
		$decoded = html_entity_decode(is_string($spaced) ? $spaced : (string) $row['body'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$plain = preg_replace('/\s+/u', ' ', strip_tags($decoded));
		$plain = trim(is_string($plain) ? $plain : strip_tags($decoded));
		$preview = function_exists('mb_substr')
			? mb_substr($plain, 0, 120, 'UTF-8')
			: substr($plain, 0, 120);
		$items[] = array(
			'id' => (int) $row['id'],
			'from' => (string) $row['from_user'],
			'title' => (string) $row['title'],
			'preview' => $preview,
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
	$userEsc = mysqli_real_escape_string($db, $user);
	if ($id > 0) {
		mysqli_query(
			$db,
			"UPDATE messages SET seen = 1
			 WHERE id = $id AND to_user = '$userEsc' AND seen = 0 AND IFNULL(to_deleted,0) = 0
			 LIMIT 1"
		);
	} else {
		mysqli_query(
			$db,
			"UPDATE messages SET seen = 1
			 WHERE to_user = '$userEsc' AND seen = 0 AND IFNULL(to_deleted,0) = 0"
		);
	}
	return max(0, (int) mysqli_affected_rows($db));
}

/** Admin usernames (usertype >= 1). */
function choosology_admin_usernames(): array
{
	global $db;
	$out = array();
	$res = mysqli_query($db, 'SELECT name FROM users WHERE usertype >= 1 ORDER BY id ASC');
	if (!$res) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($res)) {
		$n = trim((string) ($row['name'] ?? ''));
		if ($n !== '') {
			$out[] = $n;
		}
	}
	return $out;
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
	$res = mysqli_query($db, 'SELECT * FROM messages WHERE id = ' . $messageId . ' LIMIT 1');
	if (!$res || mysqli_num_rows($res) < 1) {
		return 0;
	}
	$msg = mysqli_fetch_assoc($res);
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
		'title' => (string) ($msg['title'] ?? ''),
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
function checkSendMessage($user, $board, $screen = 0)
{
	global $db;
	$user = (string) $user;
	$board = (string) $board;
	if (substr($board, 0, 4) === 'user') {
		$userid = substr($board, 4);
		$q = "SELECT name FROM users WHERE id='" . mysqli_real_escape_string($db, $userid) . "' LIMIT 1";
		$result = mysqli_query($db, $q);
		if (!$result || mysqli_num_rows($result) !== 1) {
			return false;
		}
		$res = mysqli_fetch_array($result);
		if ((string) $res[0] === $user) {
			return false;
		}
		$title = choosology_message_subject(t('messages.system.profile_comment_subject', array('name' => $user)));
		$body = th('messages.system.profile_comment_body', array(), array('link_start' => '<a href="#/mystuff">', 'link_end' => '</a>'));
		choosology_send_message((string) $res[0], 'Choosology', $title, $body, 'system');
		return true;
	}
	if (substr($board, 0, 3) === 'adv') {
		$advid = (int) substr($board, 3);
		if ($advid < 1) {
			return false;
		}
		$q = "SELECT id, user, title, avail FROM advs WHERE id = '$advid' LIMIT 1";
		$result = mysqli_query($db, $q);
		if (!$result || mysqli_num_rows($result) !== 1) {
			return false;
		}
		$adv = mysqli_fetch_assoc($result);
		$owner = (string) ($adv['user'] ?? '');
		if ($owner === '' || $owner === $user) {
			return false;
		}
		if ((string) ($adv['avail'] ?? '') !== 'public') {
			return false;
		}
		$screenQ = ((int) $screen > 0) ? ('&screen=' . (int) $screen) : '';
		$advTitle = choosology_message_story_title($adv['title'] ?? '');
		$title = choosology_message_subject(t('messages.system.adv_comment_subject', array('name' => $user)));
		$body = '<p>' . th('messages.system.adv_comment_body', array('name' => $user, 'title' => $advTitle)) . '</p>';
		$body .= '<p><a href="#/view/' . $advid . '">' . th('messages.system.open_experiment') . '</a>';
		if ($screenQ !== '') {
			$body .= ' · <a href="view.php?id=' . $advid . $screenQ . '">' . th('messages.system.open_screen') . '</a>';
		}
		$body .= '</p>';
		choosology_send_message($owner, 'Choosology', $title, $body, 'system');
		return true;
	}
	return false;
}

function convertBoardName($name)
{
	global $db;
	switch (substr($name, 0, 3)) {
		case 'use':
			$user = substr($name, 4);
			$q = "select name from users where id = '$user'";
			$after = "'s profile";
			$href = "profile.php?user=$user";
			break;
		case 'new':
			$newsitem = substr($name, 4);
			$q = "select headline from news where id = '$newsitem'";
			$after = ' (News)';
			$href = "index.php?newsitem=$newsitem";
			break;
		case 'adv':
			$adv = substr($name, 3);
			$q = "select title from advs where id = '$adv'";
			$after = '';
			$href = "#/view/$adv";
			break;
		default:
			return false;
	}
	$result = mysqli_query($db, $q);
	if (!$result) {
		return false;
	}
	$res = mysqli_fetch_array($result);
	$text = $res[0] ?? '';
	if (!$text) {
		return false;
	}
	$text = strip_tags(html_entity_decode($text));
	if ($href) {
		$text = '&lt;a class="link" onclick="location.href=\'' . $href . '\'" &gt;' . $text . '&lt;/a&gt;';
	}
	if ($after) {
		$text = $text . $after;
	}
	return $text;
}

/**
 * Ensure digest columns exist (idempotent for local/dev VMs).
 */
function choosology_ensure_digest_columns(): void
{
	global $db;
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$cols = array();
	$res = mysqli_query($db, 'SHOW COLUMNS FROM advs');
	if ($res) {
		while ($row = mysqli_fetch_assoc($res)) {
			$cols[strtolower((string) $row['Field'])] = true;
		}
	}
	if (!isset($cols['digest_notify'])) {
		@mysqli_query($db, "ALTER TABLE advs ADD COLUMN digest_notify VARCHAR(16) NOT NULL DEFAULT 'off' AFTER tags");
	}
	if (!isset($cols['digest_last_sent'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN digest_last_sent DATETIME NULL DEFAULT NULL AFTER digest_notify');
	}
}

/**
 * Build and send activity digests for adventures whose window has elapsed.
 * Returns number of digests sent.
 */
function choosology_run_adventure_digests(?string $onlyOwner = null): int
{
	global $db;
	choosology_ensure_digest_columns();
	$ownerClause = '';
	if ($onlyOwner !== null && $onlyOwner !== '') {
		$ownerClause = " AND user = '" . mysqli_real_escape_string($db, $onlyOwner) . "'";
	}
	$q = "SELECT id, user, title, digest_notify, digest_last_sent, published
		FROM advs
		WHERE digest_notify IN ('daily','weekly')
		  AND avail = 'public'
		  AND IFNULL(review_hold,0)=0
		  $ownerClause";
	$res = mysqli_query($db, $q);
	if (!$res) {
		return 0;
	}
	$sent = 0;
	$now = time();
	while ($adv = mysqli_fetch_assoc($res)) {
		$mode = (string) ($adv['digest_notify'] ?? 'off');
		$hours = ($mode === 'weekly') ? (24 * 7) : 24;
		$last = $adv['digest_last_sent'] ?? null;
		$lastTs = ($last && $last !== '0000-00-00 00:00:00') ? strtotime((string) $last) : 0;
		if ($lastTs && ($now - $lastTs) < ($hours * 3600 - 60)) {
			continue;
		}
		$sinceSql = $lastTs
			? ("'" . mysqli_real_escape_string($db, date('Y-m-d H:i:s', $lastTs)) . "'")
			: ("DATE_SUB(NOW(), INTERVAL $hours HOUR)");
		$advid = (int) $adv['id'];
		$board = 'adv' . $advid;

		$cRes = mysqli_query(
			$db,
			"SELECT COUNT(*) AS c FROM comments
			 WHERE whichboard = '" . mysqli_real_escape_string($db, $board) . "'
			   AND `date` > $sinceSql"
		);
		$cRow = $cRes ? mysqli_fetch_assoc($cRes) : null;
		$commentCount = (int) ($cRow['c'] ?? 0);

		$rRes = mysqli_query(
			$db,
			"SELECT COUNT(*) AS c, ROUND(SUM(r.rating * " . choosology_rating_weight_sql('r') . ") / SUM(" . choosology_rating_weight_sql('r') . "),2) AS avg_r FROM ratings r
			 WHERE r.adv = $advid AND " . choosology_not_author_sql('r', 'who')
		);
		// Ratings table has no timestamp — include current aggregate + count of ratings by who
		// Use ending_finds / paths if available for "activity"; keep ratings summary always
		$rRow = $rRes ? mysqli_fetch_assoc($rRes) : null;
		$ratingCount = (int) ($rRow['c'] ?? 0);
		$ratingAvg = $rRow['avg_r'] ?? null;

		// New ending finds in window (proxy for playthrough activity)
		$eRes = mysqli_query(
			$db,
			"SELECT COUNT(*) AS c FROM ending_finds ef
			 WHERE ef.adv = $advid AND ef.found_at > $sinceSql AND " . choosology_not_author_sql('ef', 'uname')
		);
		$endingCount = 0;
		if ($eRes) {
			$eRow = mysqli_fetch_assoc($eRes);
			$endingCount = (int) ($eRow['c'] ?? 0);
		}

		if ($commentCount < 1 && $endingCount < 1 && $ratingCount < 1) {
			// Still advance the window so we do not spam empty checks forever without progress
			mysqli_query($db, "UPDATE advs SET digest_last_sent = NOW() WHERE id = $advid LIMIT 1");
			continue;
		}
		// Skip empty digests when nothing meaningful happened
		if ($commentCount < 1 && $endingCount < 1) {
			mysqli_query($db, "UPDATE advs SET digest_last_sent = NOW() WHERE id = $advid LIMIT 1");
			continue;
		}

		$periodLabel = ($mode === 'weekly') ? 'weekly' : 'daily';
		$advTitle = choosology_message_story_title($adv['title'] ?? '');
		$shortTitle = function_exists('mb_substr') ? mb_substr($advTitle, 0, 40, 'UTF-8') : substr($advTitle, 0, 40);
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
			mysqli_query($db, "UPDATE advs SET digest_last_sent = NOW() WHERE id = $advid LIMIT 1");
		}
	}
	return $sent;
}
