<?php
/**
 * Messages AJAX API.
 * POST JSON or form: action = list|get|send|report|unread|mark_seen|recent
 */
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../messagesfunc.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

function choosology_messages_json($payload, int $flags): void
{
	echo json_encode($payload, $flags);
	exit;
}

if (empty($_SESSION['user'])) {
	choosology_messages_json(array('ok' => 0, 'error' => t('common.not_signed_in')), $jsonFlags);
}

$user = (string) $_SESSION['user'];

$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
if (!is_array($data)) {
	$data = $_POST;
}

$action = isset($data['action']) ? trim((string) $data['action']) : '';
if ($action === '' && isset($_GET['action'])) {
	$action = trim((string) $_GET['action']);
}

// Opportunistic digest check for this user (cheap when windows not due)
if ($action === 'unread' || $action === 'recent' || $action === 'list') {
	@choosology_run_adventure_digests($user);
}

if ($action === 'unread') {
	choosology_messages_json(array(
		'ok' => 1,
		'unread' => choosology_unread_message_count($user),
	), $jsonFlags);
}

if ($action === 'recent') {
	$limit = isset($data['limit']) ? (int) $data['limit'] : 12;
	if ($limit < 1) {
		$limit = 12;
	}
	if ($limit > 50) {
		$limit = 50;
	}
	$unreadOnly = !empty($data['unread_only']);
	choosology_messages_json(array(
		'ok' => 1,
		'unread' => choosology_unread_message_count($user),
		'items' => choosology_recent_messages($user, $limit, $unreadOnly),
	), $jsonFlags);
}

if ($action === 'list') {
	$q = isset($data['q']) ? trim((string) $data['q']) : '';
	$folder = isset($data['folder']) ? trim((string) $data['folder']) : 'inbox';
	$page = isset($data['page']) ? max(1, (int) $data['page']) : 1;
	$per = 25;
	$offset = ($page - 1) * $per;

	if ($folder === 'sent') {
		$where = 'from_user = ? AND IFNULL(from_deleted,0) = 0';
	} else {
		$where = 'to_user = ? AND IFNULL(to_deleted,0) = 0';
		$folder = 'inbox';
	}
	$with = array($user);
	if ($q !== '') {
		/* The words as typed: % and _ are not wildcards. Bodies (and older subjects) are stored escaped. */
		$like = '%' . addcslashes($q, '\\%_') . '%';
		$likeEscaped = '%' . addcslashes(htmlspecialchars($q, ENT_QUOTES, 'UTF-8'), '\\%_') . '%';
		$where .= ' AND (title LIKE ? OR title LIKE ? OR body LIKE ? OR from_user LIKE ? OR to_user LIKE ?)';
		array_push($with, $like, $likeEscaped, $likeEscaped, $like, $like);
	}
	$total = (int) choosology_db_value($db, "SELECT COUNT(*) FROM messages WHERE $where", $with);
	$rows = choosology_db_all(
		$db,
		"SELECT id, to_user, from_user, title, body, sent_date, seen, message_type
		 FROM messages WHERE $where
		 ORDER BY sent_date DESC, id DESC
		 LIMIT ? OFFSET ?",
		array_merge($with, array($per, $offset))
	);
	$items = array();
	foreach ($rows as $row) {
		$items[] = array(
			'id' => (int) $row['id'],
			'to' => (string) $row['to_user'],
			'from' => (string) $row['from_user'],
			'title' => choosology_message_subject_plain($row['title']),
			'preview' => choosology_message_preview($row['body'], 140),
			'sent' => (string) $row['sent_date'],
			'seen' => (int) $row['seen'] === 1,
			'type' => (string) $row['message_type'],
		);
	}
	choosology_messages_json(array(
		'ok' => 1,
		'folder' => $folder,
		'page' => $page,
		'total' => $total,
		'unread' => choosology_unread_message_count($user),
		'items' => $items,
	), $jsonFlags);
}

if ($action === 'get') {
	$id = isset($data['id']) ? (int) $data['id'] : 0;
	if ($id < 1) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.invalid_id')), $jsonFlags);
	}
	$row = choosology_db_one(
		$db,
		'SELECT * FROM messages WHERE id = ?
		 AND ((to_user = ? AND IFNULL(to_deleted,0) = 0) OR (from_user = ? AND IFNULL(from_deleted,0) = 0))',
		array($id, $user, $user)
	);
	if ($row === null) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.not_found')), $jsonFlags);
	}
	if ((string) $row['to_user'] === $user && (int) $row['seen'] === 0) {
		choosology_mark_message_seen($user, $id);
		$row['seen'] = 1;
	}
	choosology_messages_json(array(
		'ok' => 1,
		'unread' => choosology_unread_message_count($user),
		'message' => array(
			'id' => (int) $row['id'],
			'to' => (string) $row['to_user'],
			'from' => (string) $row['from_user'],
			'title' => choosology_message_subject_plain($row['title']),
			'body' => (string) $row['body'],
			'sent' => (string) $row['sent_date'],
			'seen' => (int) $row['seen'] === 1,
			'type' => (string) $row['message_type'],
			'can_reply' => ((string) $row['to_user'] === $user && !in_array((string) $row['message_type'], array('system', 'digest', 'report', 'follow'), true)),
			'can_report' => ((string) $row['to_user'] === $user && (string) $row['from_user'] !== $user),
		),
	), $jsonFlags);
}

if ($action === 'mark_seen') {
	$id = isset($data['id']) ? (int) $data['id'] : 0;
	$marked = choosology_mark_message_seen($user, $id);
	choosology_messages_json(array(
		'ok' => 1,
		'marked' => $marked,
		'unread' => choosology_unread_message_count($user),
	), $jsonFlags);
}

if ($action === 'send') {
	$to = isset($data['to']) ? trim((string) $data['to']) : '';
	$title = isset($data['title']) ? trim((string) $data['title']) : '';
	$body = isset($data['body']) ? trim((string) $data['body']) : '';
	$replyTo = isset($data['reply_to']) ? (int) $data['reply_to'] : 0;
	if ($to === '' || $body === '') {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.recipient_body')), $jsonFlags);
	}
	/* No subject is stored as '' and shown as "(no subject)" in the reader's language. */
	// Strip tags from user-composed body for safety; allow simple newlines
	$bodySafe = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
	if ($replyTo > 0) {
		$orig = choosology_db_one($db, 'SELECT from_user, title FROM messages WHERE id = ? AND to_user = ?', array($replyTo, $user));
		if ($orig !== null) {
			$to = (string) $orig['from_user'];
			$ot = choosology_message_subject_plain($orig['title']);
			if ($title === '' && $ot !== '') {
				$title = choosology_message_reply_subject($ot);
			}
		}
	}
	$id = choosology_send_message($to, $user, $title, $bodySafe, 'normal');
	if ($id < 1) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.unknown_recipient')), $jsonFlags);
	}
	choosology_messages_json(array('ok' => 1, 'id' => $id, 'unread' => choosology_unread_message_count($user)), $jsonFlags);
}

if ($action === 'report') {
	$id = isset($data['id']) ? (int) $data['id'] : 0;
	$note = isset($data['note']) ? trim((string) $data['note']) : '';
	if ($id < 1) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.invalid_id')), $jsonFlags);
	}
	if (choosology_db_value($db, 'SELECT id FROM messages WHERE id = ? AND to_user = ?', array($id, $user)) === null) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.not_found')), $jsonFlags);
	}
	$n = choosology_report_message($id, $user, $note);
	if ($n < 1) {
		choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.no_admins')), $jsonFlags);
	}
	choosology_messages_json(array('ok' => 1, 'reported_to' => $n), $jsonFlags);
}

if ($action === 'award_scrip') {
	if (empty($_SESSION['usertype']) || (int) $_SESSION['usertype'] < 1) {
		choosology_messages_json(array('ok' => 0, 'error' => 'Admin access required.'), $jsonFlags);
	}
	require_once __DIR__ . '/../lib/datascrip-helpers.php';
	$amount = (int) ($data['amount'] ?? 0);
	$memo = isset($data['memo']) ? trim((string) $data['memo']) : '';
	$scope = isset($data['scope']) ? trim((string) $data['scope']) : 'one';
	$to = isset($data['to']) ? trim((string) $data['to']) : '';
	$all = ($scope === 'all');
	$result = choosology_datascrip_admin_grant($db, $user, $to, $amount, $memo, $all);
	if (empty($result['ok'])) {
		choosology_messages_json(array(
			'ok' => 0,
			'error' => $result['error'] ?? 'Award failed.',
			'granted' => (int) ($result['granted'] ?? 0),
		), $jsonFlags);
	}
	choosology_messages_json(array(
		'ok' => 1,
		'granted' => (int) $result['granted'],
		'targets' => (int) $result['targets'],
		'amount' => (int) $result['amount'],
		'formatted' => choosology_datascrip_format((int) $result['amount']),
	), $jsonFlags);
}

choosology_messages_json(array('ok' => 0, 'error' => t('messages.error.unknown_action')), $jsonFlags);
