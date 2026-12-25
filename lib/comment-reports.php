<?php
declare(strict_types=1);

/**
 * Members reporting a comment that breaks the Terms: stories are lib/story-reports.php. A report
 * goes to the admins and never to the commenter, and changes nothing by itself. Admins see reported
 * comments first in Comment Review, with who reported them and why; Approve closes the reports and
 * Delete takes the comment away.
 *
 * comment_reports.status: open; closed (nothing wrong); removed (an admin deleted it); gone (the
 * commenter or the story went first). The rows keep the comment's words, as a record of what was
 * reported, until the commenter removes their account.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/date-format-helpers.php';

/** Reports of comments one member can send in a day. */
const CHOOSOLOGY_COMMENT_REPORT_DAILY = 10;

/** Pure: whether there is something here for $user to report (whether they have already: choosology_comment_reports_mine()). */
function choosology_comment_can_report(array $row, string $user, bool $isAdmin): bool
{
	return $user !== '' && !$isAdmin && strcasecmp((string) $row['author'], $user) !== 0
		&& (int) ($row['removed'] ?? 0) === 0 && $row['author'] !== '[deleted user]';
}

/**
 * Which of these comments $user has a report waiting on.
 *
 * @param list<int> $ids
 * @return array<int,true>
 */
function choosology_comment_reports_mine(mysqli $db, array $ids, string $user): array
{
	if ($user === '' || !$ids) {
		return array();
	}
	$rows = choosology_db_all($db, "SELECT comment_id FROM comment_reports WHERE reader = ? AND status = 'open' AND comment_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge(array($user), $ids));
	return array_fill_keys(array_map('intval', array_column($rows, 'comment_id')), true);
}

/** Report a comment on this board, which the caller has checked $user can read. @return string '' or the reason to show */
function choosology_comment_report_send(mysqli $db, array $board, int $id, string $user, bool $isAdmin, string $note): string
{
	$row = choosology_db_one($db, 'SELECT id, author, text, removed FROM comments WHERE id = ? AND whichboard = ?', array($id, $board[0] . $board[1]));
	if ($row === null || !choosology_comment_can_report($row, $user, $isAdmin)) {
		return t('messages.comments.not_found');
	}
	if (choosology_comment_reports_mine($db, array($id), $user)) {
		return '';
	}
	if ((int) choosology_db_value($db, 'SELECT COUNT(*) FROM comment_reports WHERE reader = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)', array($user)) >= CHOOSOLOGY_COMMENT_REPORT_DAILY) {
		return t('labels.report.error_limit');
	}
	$first = choosology_db_value($db, "SELECT id FROM comment_reports WHERE comment_id = ? AND status = 'open'", array($id)) === null;
	$note = choosology_text_clip(trim($note), 500);
	choosology_db_must($db, "INSERT INTO comment_reports (comment_id, board, author, words, reader, note, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'open', NOW())",
		array($id, $board[0] . $board[1], (string) $row['author'], choosology_comment_plain((string) $row['text']), $user, $note));
	if ($first) {
		choosology_comment_report_tell_admins($db, $board, (string) $row['author'], $user, $note);
	}
	return '';
}

/** One CLIC message for a comment's first report; the rest are read beside the comment. */
function choosology_comment_report_tell_admins(mysqli $db, array $board, string $author, string $reader, string $note): void
{
	require_once dirname(__DIR__) . '/messagesfunc.php';
	$title = choosology_message_story_title($board[0] === 'adv'
		? choosology_db_value($db, 'SELECT title FROM advs WHERE id = ?', array($board[1]))
		: choosology_db_value($db, 'SELECT headline FROM news WHERE id = ?', array($board[1])));
	$body = '<p>' . th('messages.system.comment_report_body', array('name' => $reader, 'author' => $author, 'title' => $title)) . '</p>'
		. ($note !== '' ? '<p>' . th('messages.system.report_note', array('note' => $note)) . '</p>' : '')
		. '<p><a href="#/admin/comments">' . th('messages.system.comment_report_open') . '</a></p>';
	foreach (choosology_admin_usernames() as $admin) {
		choosology_send_message($admin, $reader, t('messages.system.comment_report_subject', array('title' => $title)), $body, 'report');
	}
}

/**
 * The reports waiting on these comments, oldest first.
 *
 * @param list<int> $ids
 * @return array<int,list<array{reader:string,note:string,at:string}>>
 */
function choosology_comment_reports_waiting(mysqli $db, array $ids): array
{
	$out = array();
	if ($ids) {
		foreach (choosology_db_all($db, "SELECT comment_id, reader, note, created_at FROM comment_reports WHERE status = 'open' AND comment_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id', $ids) as $r) {
			$out[(int) $r['comment_id']][] = array('reader' => (string) $r['reader'], 'note' => (string) $r['note'], 'at' => choosology_format_user_date((string) $r['created_at'], 'date'));
		}
	}
	return $out;
}

/** Every waiting report on a comment gets the same ending: 'closed', 'removed' or 'gone'. */
function choosology_comment_reports_finish(mysqli $db, int $id, string $status, string $by): void
{
	choosology_db_must($db, "UPDATE comment_reports SET status = ?, decided_at = NOW(), decided_by = ? WHERE comment_id = ? AND status = 'open'", array($status, $by, $id));
}

/** A member has left: what they reported stays without their name, and what was said of theirs without their words. */
function choosology_comment_reports_remove_account(mysqli $db, string $name): void
{
	choosology_db_must($db, "UPDATE comment_reports SET reader = '[deleted user]', note = '' WHERE reader = ?", array($name));
	choosology_db_must($db, "UPDATE comment_reports SET status = 'gone', decided_at = NOW() WHERE author = ? AND status = 'open'", array($name));
	choosology_db_must($db, "UPDATE comment_reports SET author = '[deleted user]', words = '' WHERE author = ?", array($name));
}
