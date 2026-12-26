<?php
declare(strict_types=1);

/**
 * Comments on experiments (board "adv<id>") and news posts ("news<id>").
 *
 * ajax/fetchcomments.php reads by GET and changes only by POST. Whoever can't open an
 * experiment can't read or add its comments (choosology_adventure_can_view()).
 *
 * Text is stored HTML-escaped with its backslashes doubled, as this table always has;
 * read it with choosology_comment_plain() and escape that at output. How they look: lib/comment-box.php.
 */

require_once __DIR__ . '/comment-reports.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/adventure-review-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';

const CHOOSOLOGY_COMMENT_MAX = 500;
const CHOOSOLOGY_COMMENTS_PER_PAGE = 20;

/** Pure: a board name as [kind, id], or null for anything that isn't one. @return array{0:string,1:int}|null */
function choosology_comment_board(string $name): ?array
{
	return preg_match('/^(adv|news)([1-9]\d{0,9})$/', $name, $m) ? array($m[1], (int) $m[2]) : null;
}

/** Whether $user ('' = signed out) may read and add comments on a board. */
function choosology_comment_board_open(mysqli $db, array $board, string $user): bool
{
	if ($board[0] === 'news') {
		return choosology_db_value($db, 'SELECT id FROM news WHERE id = ?', array($board[1])) !== null;
	}
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($board[1]));
	return $adv !== null && choosology_adventure_can_view($adv, $user);
}

/**
 * Whether $user may read every comment on a story in one place: its author, an admin, or a
 * reader who has reached an ending (comments sit at the endings because they give them away) or, in
 * a story without one, come full circle (lib/story-loops.php). Whoever has commented may come back.
 */
function choosology_comment_can_read_all(mysqli $db, array $adv, string $user, bool $isAdmin): bool
{
	$id = (int) $adv['id'];
	return choosology_adventure_can_view($adv, $user) && ($isAdmin
		|| ($user !== '' && strcasecmp((string) $adv['user'], $user) === 0)
		|| !empty($_SESSION['ending_finds'][$id]) || !empty($_SESSION['looped'][$id])
		|| ($user !== '' && choosology_db_value($db, 'SELECT id FROM comments WHERE author = ? AND whichboard = ? LIMIT 1', array($user, 'adv' . $id)) !== null)
		|| ($user !== '' && choosology_db_value($db, 'SELECT screen FROM ending_finds WHERE uname = ? AND adv = ? LIMIT 1', array($user, $id)) !== null));
}

/** Why someone who may open the story can't read its comments yet. */
function choosology_comment_wait_text(mysqli $db, int $advid): string
{
	require_once __DIR__ . '/story-loops.php';
	return t(choosology_story_is_looping($db, $advid) ? 'messages.comments.loop_first' : 'messages.comments.finish_first');
}

/** Whether $user may read and add to a board: any news post, or a story by the rule above. */
function choosology_comment_can_read(mysqli $db, array $board, string $user, bool $isAdmin): bool
{
	if ($board[0] === 'news') {
		return choosology_comment_board_open($db, $board, $user);
	}
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($board[1]));
	return $adv !== null && choosology_comment_can_read_all($db, $adv, $user, $isAdmin);
}

/** Pure: what a member typed, as it is stored. */
function choosology_comment_store_text(string $typed): string
{
	$typed = str_replace(array("\r\n", "\r"), "\n", trim($typed));
	return str_replace('\\', '\\\\', htmlspecialchars(mb_substr($typed, 0, CHOOSOLOGY_COMMENT_MAX), ENT_QUOTES, 'UTF-8'));
}

/** Pure: a stored comment as plain text. Older rows also hold <br> tags and SQL escapes. */
function choosology_comment_plain(?string $stored): string
{
	$s = preg_replace('/(<|&lt;)br\s*\/?(>|&gt;)/i', "\n", (string) $stored) ?? '';
	$s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	return trim(strtr($s, array('\\\\' => '\\', "\\'" => "'", '\\"' => '"', '\\r' => '', '\\n' => "\n")));
}

/**
 * Add a comment and tell the experiment's author. With $parent, a reply to that comment, which
 * also tells whoever wrote it. Replies go one level deep.
 *
 * @return string '' when it was added, otherwise the reason to show
 */
function choosology_comment_add(mysqli $db, array $board, int $screen, string $user, string $typed, int $parent = 0): string
{
	if ($user === '') {
		return t('messages.comments.signed_out');
	}
	if (!choosology_comment_board_open($db, $board, $user)) {
		return t('messages.comments.unavailable');
	}
	$text = choosology_comment_store_text($typed);
	if ($text === '') {
		return t('messages.comments.nothing');
	}
	$name = $board[0] . $board[1];
	$answered = null;
	if ($parent > 0) {
		$answered = choosology_db_one($db, 'SELECT id, author, removed, parent, whichscreen FROM comments WHERE id = ? AND whichboard = ?', array($parent, $name));
		if ($answered === null || !choosology_comment_can_reply($answered, $user)) {
			return t('messages.comments.not_found');
		}
		$screen = (int) $answered['whichscreen'];
	}
	/* Not the same words twice in one place, nor two within a second. ABS: a clock change must not block forever. */
	$added = choosology_db_exec(
		$db,
		'INSERT INTO comments (author, text, date, whichboard, whichscreen, parent)
		 SELECT ?, ?, NOW(), ?, ?, ? FROM DUAL WHERE NOT EXISTS (
			SELECT 1 FROM comments WHERE author = ? AND whichboard = ? AND ((text = ? AND parent = ?) OR ABS(TIMESTAMPDIFF(SECOND, date, NOW())) < 1))',
		array($user, $text, $name, max(0, $screen), $parent, $user, $name, $text, $parent)
	);
	if ($added < 0) {
		return t('messages.comments.save_failed');
	}
	if ($added === 0) {
		return t('messages.comments.too_quick');
	}
	$told = $answered === null ? '' : choosology_comment_tell_answered($db, $board, $screen, (string) $answered['author'], $user, $text);
	checkSendMessage($user, $name, max(0, $screen), $text, $told);
	return '';
}

/** Pure: whether $user can reply here: to a comment that is still there, and not to a reply. */
function choosology_comment_can_reply(array $row, string $user): bool
{
	return $user !== '' && (int) ($row['parent'] ?? 0) === 0 && (int) ($row['removed'] ?? 0) === 0 && $row['author'] !== '[deleted user]';
}

/** The CLIC notice of a reply, to whoever wrote the comment. @return string who was told, '' for nobody */
function choosology_comment_tell_answered(mysqli $db, array $board, int $screen, string $writer, string $from, string $stored): string
{
	if (strcasecmp($writer, $from) === 0 || !choosology_comment_board_open($db, $board, $writer)) {
		return '';
	}
	$story = $board[0] === 'adv';
	$title = choosology_message_story_title($story
		? choosology_db_value($db, 'SELECT title FROM advs WHERE id = ?', array($board[1]))
		: choosology_db_value($db, 'SELECT headline FROM news WHERE id = ?', array($board[1])));
	$body = '<p>' . th('messages.system.reply_body', array('name' => $from, 'title' => $title)) . '</p>' . choosology_comment_quote_html($stored)
		. '<p><a href="' . ($story ? '#/view/' . $board[1] . '/comments' : '#/news/' . $board[1]) . '">' . th('messages.system.read_comments') . '</a>'
		. ($story && $screen > 0 ? ' · <a href="#/view/' . $board[1] . '/' . $screen . '">' . th('messages.system.open_screen') . '</a>' : '') . '</p>';
	return choosology_send_message($writer, 'Choosology', t('messages.system.reply_subject', array('name' => $from)), $body, 'system') > 0 ? $writer : '';
}

/** What a form asked for: 'add', 'reply', 'delete', 'remove' or 'report'. @return array{0:string,1:string} the reason it failed (or ''), and what to say when it worked */
function choosology_comment_act(mysqli $db, array $board, int $screen, string $user, bool $isAdmin, string $action, string $typed, int $id, string $note = ''): array
{
	switch ($action) {
		case 'add':
			return array(choosology_comment_add($db, $board, $screen, $user, $typed), t('messages.comments.posted'));
		case 'reply':
			return array($id > 0 ? choosology_comment_add($db, $board, $screen, $user, $typed, $id) : t('messages.comments.not_found'), t('messages.comments.reply_posted'));
		case 'delete':
			return array(choosology_comment_delete($db, $id, $user, $isAdmin), t('messages.comments.deleted'));
		case 'remove':
			return array(choosology_comment_remove($db, $id, $user), t('messages.comments.removed'));
		case 'report':
			return array(choosology_comment_report_send($db, $board, $id, $user, $isAdmin, $note), t('messages.comments.report_thanks'));
	}
	return array(t('common.invalid_request'), '');
}

/**
 * Delete one's own comment (any comment, for an admin). One with replies leaves its place, with no
 * words and no name shown (removed = 2), until the last reply goes. @return string '' or the reason to show
 */
function choosology_comment_delete(mysqli $db, int $id, string $user, bool $isAdmin): string
{
	if ($user === '') {
		return t('messages.comments.signed_out');
	}
	$row = choosology_db_one($db, 'SELECT id, author, text, whichboard, removed, parent FROM comments WHERE id = ?', array($id));
	if ($row === null || choosology_comment_power($row, '', $user, $isAdmin) !== 'delete') {
		return t('messages.comments.not_found');
	}
	choosology_comment_unquote($db, $row);
	$answered = "SELECT id FROM comments WHERE parent = ? LIMIT 1";
	$gone = choosology_db_value($db, $answered, array($id)) !== null
		? choosology_db_exec($db, "UPDATE comments SET removed = 2, text = '', reviewed = 1 WHERE id = ?", array($id))
		: choosology_db_exec($db, 'DELETE FROM comments WHERE id = ?', array($id));
	if ($gone < 0) {
		return t('messages.comments.delete_failed');
	}
	if ((int) $row['parent'] > 0 && choosology_db_value($db, $answered, array((int) $row['parent'])) === null) {
		choosology_db_must($db, 'DELETE FROM comments WHERE id = ? AND removed = 2', array((int) $row['parent']));
	}
	choosology_comment_reports_finish($db, $id, strcasecmp((string) $row['author'], $user) === 0 ? 'gone' : 'removed', $user);
	return '';
}

/** A comment's words as its CLIC notice quotes them. */
function choosology_comment_quote_html(string $stored): string
{
	return '<blockquote style="border-left:3px solid #999;padding-left:8px;margin:8px 0;color:#333">' . nl2br(htmlspecialchars(choosology_comment_plain($stored), ENT_QUOTES, 'UTF-8'), false) . '</blockquote>';
}

/** Words that are taken back leave the notices they went out in, too: to the story's author, and to whoever was answered. */
function choosology_comment_unquote(mysqli $db, array $row): void
{
	$board = choosology_comment_board((string) $row['whichboard']);
	$told = array(
		$board !== null && $board[0] === 'adv' ? (string) choosology_db_value($db, 'SELECT user FROM advs WHERE id = ?', array($board[1])) : '',
		(int) $row['parent'] > 0 ? (string) choosology_db_value($db, 'SELECT author FROM comments WHERE id = ?', array((int) $row['parent'])) : '',
	);
	$quote = choosology_comment_quote_html((string) $row['text']);
	foreach (array_unique(array_filter($told, static fn(string $n): bool => $n !== '')) as $name) {
		choosology_db_must($db, "UPDATE messages SET body = REPLACE(body, ?, '') WHERE to_user = ? AND message_type = 'system' AND INSTR(body, ?) > 0 AND INSTR(body, ?) > 0",
			array($quote, $name, $quote, '<strong>' . htmlspecialchars((string) $row['author'], ENT_QUOTES, 'UTF-8') . '</strong>'));
	}
}

/**
 * The author of a story takes someone else's comment off it. The words stay in the table for the
 * admins; readers see that it was removed. @return string '' or the reason to show
 */
function choosology_comment_remove(mysqli $db, int $id, string $user): string
{
	if ($user === '') {
		return t('messages.comments.signed_out');
	}
	$row = choosology_db_one($db, 'SELECT author, whichboard, removed FROM comments WHERE id = ?', array($id));
	$board = $row === null ? null : choosology_comment_board((string) $row['whichboard']);
	$storyAuthor = $board !== null && $board[0] === 'adv' ? (string) choosology_db_value($db, 'SELECT user FROM advs WHERE id = ?', array($board[1])) : '';
	if ($row === null || choosology_comment_power($row, $storyAuthor, $user, false) !== 'remove') {
		return t('messages.comments.not_found');
	}
	choosology_db_must($db, 'UPDATE comments SET removed = 1 WHERE id = ?', array($id));
	return '';
}

/** Pure: what $user may do to a comment: 'delete' (their own, or any for an admin), 'remove' (on their own story), or ''. */
function choosology_comment_power(array $row, string $storyAuthor, string $user, bool $isAdmin): string
{
	if ($user === '' || (int) ($row['removed'] ?? 0) === 2) {
		return '';
	}
	if ($isAdmin || strcasecmp((string) $row['author'], $user) === 0) {
		return 'delete';
	}
	/* Nothing is left to take off once the commenter's account has gone (lib/account-removal.php). */
	$there = (int) ($row['removed'] ?? 0) === 0 && $row['author'] !== '[deleted user]';
	return $there && $storyAuthor !== '' && strcasecmp($storyAuthor, $user) === 0 ? 'remove' : '';
}

/**
 * One page of a board, newest first (the last page, when asked for one past it), each comment
 * with its `replies`, oldest first. With a screen, its own comments and those on no screen.
 * `total` counts comments, not replies.
 *
 * @return array{total:int, page:int, rows:list<array<string,mixed>>}
 */
function choosology_comment_page(mysqli $db, array $board, int $screen, int $page): array
{
	$where = 'c.whichboard = ? AND c.parent = 0';
	$params = array($board[0] . $board[1]);
	if ($board[0] === 'adv' && $screen > 0) {
		$where .= ' AND c.whichscreen IN (0, ?)';
		$params[] = $screen;
	}
	$total = (int) choosology_db_value($db, "SELECT COUNT(*) FROM comments c WHERE $where", $params);
	$page = max(1, min($page, (int) ceil($total / CHOOSOLOGY_COMMENTS_PER_PAGE)));
	if ($total === 0) {
		return array('total' => 0, 'page' => $page, 'rows' => array());
	}
	$select = 'SELECT c.id, c.author, c.text, c.date, c.removed, c.parent, u.name AS member, u.pic, s.name AS ending
		 FROM comments c LEFT JOIN users u ON u.name = c.author LEFT JOIN advscreens s ON c.whichscreen > 0 AND s.id = c.whichscreen';
	$rows = choosology_db_all($db, "$select WHERE $where ORDER BY c.date DESC, c.id DESC LIMIT ? OFFSET ?", array_merge($params, array(CHOOSOLOGY_COMMENTS_PER_PAGE, ($page - 1) * CHOOSOLOGY_COMMENTS_PER_PAGE)));
	$replies = array();
	$ids = array_map('intval', array_column($rows, 'id'));
	foreach ($ids ? choosology_db_all($db, "$select WHERE c.parent IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY c.date, c.id', $ids) : array() as $reply) {
		$replies[(int) $reply['parent']][] = $reply;
	}
	foreach ($rows as $i => $row) {
		$rows[$i]['replies'] = $replies[(int) $row['id']] ?? array();
	}
	return array('total' => $total, 'page' => $page, 'rows' => $rows);
}

/** Pure: the ending a comment was left at, by name; '' when it has none. */
function choosology_comment_ending(array $row): string
{
	return choosology_title_text($row['ending'] ?? '');
}
