<?php
declare(strict_types=1);

/**
 * How comments look, in Classic and Lite: the list, the form, and the few shown at a Lite ending.
 * Who may read, add and take away is decided in lib/comment-helpers.php.
 *
 * Classic: scripts/choosology.js sends the forms to ajax/fetchcomments.php and swaps
 * .comments-page for the answer. Lite: the same forms post to lite/comments.php.
 */

require_once __DIR__ . '/i18n.php';
require_once dirname(__DIR__) . '/paths-config.php';
require_once __DIR__ . '/comment-helpers.php';
require_once __DIR__ . '/play-surface.php';
require_once __DIR__ . '/date-format-helpers.php';
require_once __DIR__ . '/lite-helpers.php';
require_once __DIR__ . '/follow-helpers.php';

/** Comments shown on a Lite ending, above the link to all of them. */
const CHOOSOLOGY_COMMENTS_AT_ENDING = 3;

function choosology_comment_esc(string $s): string
{
	return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** The small badge image beside a name, or its first letter. */
function choosology_comment_badge_html(array $row): string
{
	if ((int) ($row['pic'] ?? 0) > 0) {
		return '<img class="comment-badge" src="' . choosology_comment_esc(choosology_site_url('ajax/pic.php?id=' . (int) $row['pic'] . '&thumb=1')) . '" alt="" width="24" height="24" loading="lazy">';
	}
	$first = ($row['member'] ?? null) === null ? '?' : mb_strtoupper(mb_substr((string) $row['author'], 0, 1));
	return '<span class="comment-badge" aria-hidden="true">' . choosology_comment_esc($first) . '</span>';
}

/** One comment. $options and $replies are HTML: choosology_comment_options_html(), and more of these. */
function choosology_comment_html(array $row, string $surface, string $storyAuthor = '', int $number = 0, string $options = '', bool $where = false, string $replies = ''): string
{
	$removed = (int) ($row['removed'] ?? 0);
	$html = '<li class="comment"><div class="comment-by">' . ($number > 0 ? '<span class="comment-number">' . $number . '.</span> ' : '');
	if ($removed === 2) {
		$html .= '<span class="comment-text--gone">' . th('messages.comments.gone') . '</span></div>';
	} else {
		$name = (string) $row['author'];
		/* A removed account keeps its comments, without a profile to link to; visitors get no links to anyone's. */
		$who = ($row['member'] ?? null) === null || !choosology_profiles_open() ? choosology_comment_esc($name)
			: '<a href="' . choosology_comment_esc(choosology_author_profile_href($name, $surface)) . '">' . choosology_comment_esc($name) . '</a>';
		$when = choosology_comment_esc(choosology_format_user_date((string) $row['date'], 'date'));
		if ($where && choosology_comment_ending($row) !== '') {
			$when .= ' · ' . th('messages.comments.at_ending', array('ending' => choosology_comment_ending($row)));
		}
		$html .= choosology_comment_badge_html($row) . ' <strong class="comment-name">' . $who . '</strong> '
			. ($storyAuthor !== '' && strcasecmp($name, $storyAuthor) === 0 ? '<span class="comment-tag">' . th('messages.comments.author_tag') . '</span> ' : '')
			. '<span class="comment-when">' . $when . '</span></div>'
			. ($removed === 1
				? '<div class="comment-text comment-text--gone">' . th('messages.comments.removed_by_author') . '</div>'
				: '<div class="comment-text">' . nl2br(choosology_comment_esc(choosology_comment_plain((string) $row['text'])), false) . '</div>')
			. ($options !== '' ? '<div class="comment-options">' . $options . '</div>' : '');
	}
	return $html . ($replies !== '' ? '<ul class="comment-list comment-replies">' . $replies . '</ul>' : '') . '</li>';
}

/**
 * What the reader may do to a comment, as small links. $post holds the hidden fields each sends;
 * $draft is a reply to this comment that wasn't saved (Lite).
 */
function choosology_comment_options_html(array $row, string $surface, string $storyAuthor, string $user, bool $isAdmin, bool $reported, array $post, ?string $draft = null): string
{
	$can = array(choosology_comment_can_reply($row, $user) ? 'reply' : '', choosology_comment_power($row, $storyAuthor, $user, $isAdmin));
	if (choosology_comment_can_report($row, $user, $isAdmin) && !$reported) {
		$can[] = 'report';
	}
	$html = '';
	foreach (array_filter($can) as $action) {
		$html .= choosology_comment_option_html($action, $surface, array('action' => $action, 'cid' => (int) $row['id']) + $post, $action === 'reply' ? $draft : null);
	}
	return $html . ($reported ? ' <span class="comment-reported">' . th('messages.comments.reported') . '</span>' : '');
}

/** A small link that opens to its question, or its box, and a button. No script needed. */
function choosology_comment_option_html(string $action, string $surface, array $post, ?string $draft = null): string
{
	list($open, $sure, $go) = array(
		'reply' => array('messages.comments.reply', '', 'messages.comments.submit'),
		'delete' => array('messages.comments.delete', 'messages.comments.delete_confirm', 'messages.comments.delete_yes'),
		'remove' => array('messages.comments.remove', 'messages.comments.remove_confirm', 'messages.comments.remove_yes'),
		'report' => array('messages.comments.report', 'messages.comments.report_confirm', 'messages.report.send'),
	)[$action];
	$box = array(
		'reply' => array('messages.comments.reply_label', 'text', 3, CHOOSOLOGY_COMMENT_MAX),
		'report' => array('labels.report.note', 'note', 2, 500),
	)[$action] ?? null;
	$lite = $surface === 'lite';
	/* Open, the reply link says that it closes the box again (the styles show one or the other). */
	$link = $action === 'reply'
		? '<span class="comment-when-shut">' . th($open) . '</span><span class="comment-when-open">' . th('messages.comments.reply_cancel') . '</span>'
		: th($open);
	return ' <details class="comment-undo"' . ($draft !== null ? ' open' : '') . '><summary>' . $link . '</summary>'
		. '<form method="post" action="' . ($lite ? choosology_comment_esc(choosology_lite_url('comments.php')) : '') . '" data-comment-undo>'
		. choosology_comment_hidden_html($post)
		. ($sure !== '' ? '<span>' . th($sure) . '</span> ' : '')
		. ($box !== null ? '<label class="comment-box">' . th($box[0]) . ' <textarea name="' . $box[1] . '" rows="' . $box[2] . '" maxlength="' . $box[3] . '">' . choosology_comment_esc((string) $draft) . '</textarea></label>' : '')
		. '<button type="submit" class="' . ($lite ? 'lite-btn' : 'choosology-btn') . '">' . th($go) . '</button></form></details>';
}

/** @param array<string,int|string> $fields */
function choosology_comment_hidden_html(array $fields): string
{
	$html = '';
	foreach ($fields as $key => $value) {
		$html .= '<input type="hidden" name="' . $key . '" value="' . choosology_comment_esc((string) $value) . '">';
	}
	return $html;
}

/**
 * One page of a board with its count and pager: what Classic swaps in after every change.
 *
 * @param array{0?:int,1?:string} $draft Lite: a reply that wasn't saved, as the comment and the words
 */
function choosology_comments_page_html(mysqli $db, array $board, int $screen, int $page, string $user, bool $isAdmin, string $surface, array $draft = array()): string
{
	$found = choosology_comment_page($db, $board, $screen, $page);
	$page = $found['page'];
	if (!$found['rows']) {
		return '<div class="comments-page"><p class="comments-none">' . th('messages.comments.none') . '</p></div>';
	}
	$lite = $surface === 'lite';
	$storyAuthor = $board[0] === 'adv' ? (string) choosology_db_value($db, 'SELECT user FROM advs WHERE id = ?', array($board[1])) : '';
	$post = $lite
		? array('token' => choosology_follow_token(), $board[0] === 'news' ? 'news' : 'id' => $board[1], 'screen' => $screen, 'page' => $page)
		: array('name' => $board[0] . $board[1], 'screen' => $screen, 'page' => $page);
	$start = ($page - 1) * CHOOSOLOGY_COMMENTS_PER_PAGE;
	$end = $start + count($found['rows']);

	$html = '<div class="comments-page">';
	if ($found['total'] > CHOOSOLOGY_COMMENTS_PER_PAGE) {
		$html .= '<p class="comments-range">' . th('messages.comments.range_of', array('start' => $start + 1, 'end' => $end, 'total' => $found['total'])) . '</p>';
	}
	$html .= '<ul class="comment-list">';
	$number = $start;
	$ids = array();
	foreach ($found['rows'] as $row) {
		array_push($ids, (int) $row['id'], ...array_map('intval', array_column($row['replies'], 'id')));
	}
	$mine = choosology_comment_reports_mine($db, $ids, $user);
	$options = static fn(array $row): string => choosology_comment_options_html($row, $surface, $storyAuthor, $user, $isAdmin, isset($mine[(int) $row['id']]), $post,
		($draft[0] ?? 0) === (int) $row['id'] ? (string) $draft[1] : null);
	foreach ($found['rows'] as $row) {
		$replies = '';
		foreach ($row['replies'] as $reply) {
			$replies .= choosology_comment_html($reply, $surface, $storyAuthor, 0, $options($reply));
		}
		$html .= choosology_comment_html($row, $surface, $storyAuthor, ++$number, $options($row), $board[0] === 'adv' && $screen === 0, $replies);
	}
	$html .= '</ul>';

	$pager = '';
	foreach (array(array($page > 1, $page - 1, 'messages.comments.newer'), array($end < $found['total'], $page + 1, 'messages.comments.older')) as [$there, $to, $label]) {
		if (!$there) {
			continue;
		}
		$pager .= $lite
			? '<a class="lite-btn" href="' . choosology_comment_esc(choosology_lite_url(choosology_comments_lite_path($board, $screen, $to))) . '">' . th($label) . '</a>'
			: '<button type="button" class="choosology-btn" data-comments-to="' . $to . '">' . th($label) . '</button>';
	}
	return $html . ($pager !== '' ? '<p class="comments-pager lite-btn-row">' . $pager . '</p>' : '') . '</div>';
}

/** Lite's page for a board: comments.php?id=12&screen=3&page=2, or ?news=5. */
function choosology_comments_lite_path(array $board, int $screen = 0, int $page = 1): string
{
	return 'comments.php?' . ($board[0] === 'news' ? 'news=' : 'id=') . $board[1] . ($screen > 0 ? '&screen=' . $screen : '') . ($page > 1 ? '&page=' . $page : '');
}

/** The box to write in, or the way in for a visitor. $typed and $error come back after a Lite save that failed. */
function choosology_comments_form_html(array $board, int $screen, string $user, string $surface, string $typed = '', string $error = ''): string
{
	$lite = $surface === 'lite';
	if ($user === '') {
		$href = $lite ? choosology_lite_url('login.php?next=' . rawurlencode(choosology_comments_lite_path($board, $screen))) : '#/signin';
		return '<p class="comments-signin"><a href="' . choosology_comment_esc($href) . '">' . th('messages.comments.sign_in_to_add') . '</a></p>';
	}
	$id = 'comment_text_' . $board[0] . $board[1];
	$area = '<textarea id="' . $id . '" name="text" rows="' . ($lite ? 4 : 3) . '" maxlength="' . CHOOSOLOGY_COMMENT_MAX . '"' . ($lite ? '' : ' placeholder="' . ta('messages.comments.placeholder') . '" aria-label="' . ta('messages.comments.add_label') . '"') . '>' . choosology_comment_esc($typed) . '</textarea>';
	if ($lite) {
		return '<form class="lite-form" method="post" action="' . choosology_comment_esc(choosology_lite_url('comments.php')) . '">'
			. choosology_comment_hidden_html(array('token' => choosology_follow_token(), 'action' => 'add', $board[0] === 'news' ? 'news' : 'id' => $board[1], 'screen' => $screen))
			. ($error !== '' ? '<p class="lite-error" role="alert">' . choosology_comment_esc($error) . '</p>' : '')
			. '<label for="' . $id . '">' . th('messages.comments.add_label') . '</label>' . $area
			. '<p class="lite-muted">' . th('messages.comments.max') . '</p>'
			. '<button type="submit" class="lite-btn">' . th('messages.comments.submit') . '</button></form>';
	}
	return '<form class="comments-form" data-comments-form>'
		. choosology_comment_hidden_html(array('action' => 'add', 'name' => $board[0] . $board[1], 'screen' => $screen)) . $area
		. '<div class="comments-form-row"><span class="comments-left" data-comments-left>' . th('messages.comments.max') . '</span>'
		. '<button type="submit" class="choosology-btn choosology-btn--primary">' . th('messages.comments.submit') . '</button></div></form>';
}

/** Classic's whole box: a heading ('' where the page has one), the form, the newest page. */
function choosology_comments_box_html(mysqli $db, array $board, int $screen, string $user, bool $isAdmin, string $heading = '', string $tag = 'h3'): string
{
	return '<section class="comments" data-comments="' . $board[0] . $board[1] . '" data-screen="' . $screen . '" aria-label="' . ta('messages.comments.heading') . '">'
		. ($heading !== '' ? "<$tag class=\"comments-title\">" . choosology_comment_esc($heading) . "</$tag>" : '')
		. choosology_comments_form_html($board, $screen, $user, 'classic')
		. choosology_comments_page_html($db, $board, $screen, 1, $user, $isAdmin, 'classic') . '</section>';
}

/** The latest few comments left at an ending, to read only (Lite); '' when there are none. */
function choosology_comments_at_ending_html(mysqli $db, int $advid, int $screen): string
{
	$rows = array_filter(
		choosology_comment_page($db, array('adv', $advid), $screen, 1)['rows'],
		static fn(array $r): bool => (int) $r['removed'] === 0 && $r['member'] !== null
	);
	if (!$rows) {
		return '';
	}
	$storyAuthor = (string) choosology_db_value($db, 'SELECT user FROM advs WHERE id = ?', array($advid));
	$html = '';
	foreach (array_slice($rows, 0, CHOOSOLOGY_COMMENTS_AT_ENDING) as $row) {
		$html .= choosology_comment_html($row, 'lite', $storyAuthor);
	}
	return '<p class="comments-title"><strong>' . th('messages.comments.latest') . '</strong></p><ul class="comment-list">' . $html . '</ul>';
}
