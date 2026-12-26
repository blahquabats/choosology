<?php
/**
 * Classic's comments box (scripts/choosology.js). Answers JSON {ok, html, said} with the page of
 * comments to show, or {ok: 0, error}.
 *
 * GET  name=adv12|news3 [&screen=&page=]        one page of comments; never changes anything
 * POST action=add    name, screen, text         add one, then page 1
 * POST action=reply  name, screen, page, cid, text   answer that comment
 * POST action=delete name, screen, page, cid    delete one's own (any, for an admin)
 * POST action=remove name, screen, page, cid    a story's author takes someone's comment off it
 * POST action=report name, screen, page, cid, note   tell the admins about it (lib/comment-reports.php)
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../messagesfunc.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/comment-box.php';

$user = (string) ($_SESSION['user'] ?? '');
$isAdmin = choosology_restricted_is_admin();
$posting = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$field = static fn(string $key): string => $posting ? choosology_post($key) : choosology_get($key);
$answer = static function (array $body): never {
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
};

$screen = max(0, (int) $field('screen'));
$page = max(1, (int) $field('page'));
$board = choosology_comment_board($field('name'));
if ($board === null) {
	http_response_code(404);
	$answer(array('ok' => 0, 'error' => t('common.invalid_request')));
}
if ($posting && $user === '') {
	$answer(array('ok' => 0, 'error' => t('messages.comments.signed_out')));
}
if (!choosology_comment_can_read($db, $board, $user, $isAdmin)) {
	$answer(array('ok' => 0, 'error' => $board[0] === 'adv' && choosology_comment_board_open($db, $board, $user) ? choosology_comment_wait_text($db, $board[1]) : t('messages.comments.unavailable')));
}

$said = '';
if ($posting) {
	list($error, $said) = choosology_comment_act($db, $board, $screen, $user, $isAdmin, choosology_post('action'), choosology_post('text'), choosology_post_int('cid'), choosology_post('note'));
	if ($error !== '') {
		$answer(array('ok' => 0, 'error' => $error));
	}
	if (choosology_post('action') === 'add') {
		$page = 1;
	}
}
$answer(array('ok' => 1, 'said' => $said, 'html' => choosology_comments_page_html($db, $board, $screen, $page, $user, $isAdmin, 'classic')));
