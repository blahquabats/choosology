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
 * reader who has reached an ending (comments sit at the endings because they give them away).
 */
function choosology_comment_can_read_all(mysqli $db, array $adv, string $user, bool $isAdmin): bool
{
	$id = (int) $adv['id'];
	return choosology_adventure_can_view($adv, $user) && ($isAdmin
		|| ($user !== '' && strcasecmp((string) $adv['user'], $user) === 0)
		|| !empty($_SESSION['ending_finds'][$id])
		|| ($user !== '' && choosology_db_value($db, 'SELECT screen FROM ending_finds WHERE uname = ? AND adv = ? LIMIT 1', array($user, $id)) !== null));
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
 * Add a comment and tell the experiment's author.
 *
 * @return string '' when it was added, otherwise the reason to show
 */
function choosology_comment_add(mysqli $db, array $board, int $screen, string $user, string $typed): string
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
	/* Not the same words twice, nor two within a second. ABS: a clock change must not block forever. */
	$added = choosology_db_exec(
		$db,
		'INSERT INTO comments (author, text, date, whichboard, whichscreen)
		 SELECT ?, ?, NOW(), ?, ? FROM DUAL WHERE NOT EXISTS (
			SELECT 1 FROM comments WHERE author = ? AND whichboard = ? AND (text = ? OR ABS(TIMESTAMPDIFF(SECOND, date, NOW())) < 1))',
		array($user, $text, $name, max(0, $screen), $user, $name, $text)
	);
	if ($added < 0) {
		return t('messages.comments.save_failed');
	}
	if ($added === 0) {
		return t('messages.comments.too_quick');
	}
	checkSendMessage($user, $name, max(0, $screen));
	return '';
}

/** What a form asked for: 'add', 'delete' or 'remove'. @return array{0:string,1:string} the reason it failed (or ''), and what to say when it worked */
function choosology_comment_act(mysqli $db, array $board, int $screen, string $user, bool $isAdmin, string $action, string $typed, int $id): array
{
	switch ($action) {
		case 'add':
			return array(choosology_comment_add($db, $board, $screen, $user, $typed), t('messages.comments.posted'));
		case 'delete':
			return array(choosology_comment_delete($db, $id, $user, $isAdmin), t('messages.comments.deleted'));
		case 'remove':
			return array(choosology_comment_remove($db, $id, $user), t('messages.comments.removed'));
	}
	return array(t('common.invalid_request'), '');
}

/** Delete one's own comment (any comment, for an admin). @return string '' or the reason to show */
function choosology_comment_delete(mysqli $db, int $id, string $user, bool $isAdmin): string
{
	if ($user === '') {
		return t('messages.comments.signed_out');
	}
	$gone = $isAdmin
		? choosology_db_exec($db, 'DELETE FROM comments WHERE id = ?', array($id))
		: choosology_db_exec($db, 'DELETE FROM comments WHERE id = ? AND author = ?', array($id, $user));
	if ($gone < 0) {
		return t('messages.comments.delete_failed');
	}
	return $gone === 0 ? t('messages.comments.not_found') : '';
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
	if ($user === '') {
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
 * One page of a board, newest first (the last page, when asked for one past it).
 * With a screen, its own comments and those on no screen.
 *
 * @return array{total:int, page:int, rows:list<array<string,mixed>>}
 */
function choosology_comment_page(mysqli $db, array $board, int $screen, int $page): array
{
	$where = 'c.whichboard = ?';
	$params = array($board[0] . $board[1]);
	if ($board[0] === 'adv' && $screen > 0) {
		$where .= ' AND c.whichscreen IN (0, ?)';
		$params[] = $screen;
	}
	$total = (int) choosology_db_value($db, "SELECT COUNT(*) FROM comments c WHERE $where", $params);
	$page = max(1, min($page, (int) ceil($total / CHOOSOLOGY_COMMENTS_PER_PAGE)));
	$rows = $total === 0 ? array() : choosology_db_all(
		$db,
		"SELECT c.id, c.author, c.text, c.date, c.removed, u.name AS member, u.pic, s.name AS ending
		 FROM comments c LEFT JOIN users u ON u.name = c.author LEFT JOIN advscreens s ON c.whichscreen > 0 AND s.id = c.whichscreen
		 WHERE $where ORDER BY c.date DESC, c.id DESC LIMIT ? OFFSET ?",
		array_merge($params, array(CHOOSOLOGY_COMMENTS_PER_PAGE, ($page - 1) * CHOOSOLOGY_COMMENTS_PER_PAGE))
	);
	return array('total' => $total, 'page' => $page, 'rows' => $rows);
}

/** Pure: the ending a comment was left at, by name; '' when it has none. */
function choosology_comment_ending(array $row): string
{
	return choosology_title_text($row['ending'] ?? '');
}
