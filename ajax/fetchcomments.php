<?php
/**
 * Classic's comments box (XML, read by loadCommentsResponse() in scripts/choosology.js).
 *
 * GET  name=adv12|news3 [&screen=&page=]                     one page of comments; never changes anything
 * POST action=add    name, screen, text                      add one, then page 1
 * POST action=delete name, screen, cid                       delete one, then page 1
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../messagesfunc.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/comment-helpers.php';

$user = (string) ($_SESSION['user'] ?? '');
$isAdmin = choosology_restricted_is_admin();
$posting = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

$name = $posting ? choosology_post('name') : choosology_get('name');
$screen = max(0, $posting ? choosology_post_int('screen') : choosology_get_int('screen'));
$page = $posting ? 1 : max(1, choosology_get_int('page', 1));
$board = choosology_comment_board($name);
if ($board === null) {
	http_response_code(404);
	exit;
}

$insertion = 0;
$deletion = 0;
$error = '';
if ($posting && choosology_post('action') === 'add') {
	$error = choosology_comment_add($db, $board, $screen, $user, choosology_post('text'));
	$insertion = $error === '' ? 1 : -1;
} elseif ($posting && choosology_post('action') === 'delete') {
	$error = choosology_comment_delete($db, choosology_post_int('cid'), $user, $isAdmin);
	$deletion = $error === '' ? 1 : -1;
}

$found = choosology_comment_board_open($db, $board, $user)
	? choosology_comment_page($db, $board, $screen, $page)
	: array('total' => 0, 'rows' => array());
/* The page with every comment (screen 0) says which ending each was left at. */
$showEnding = false;
if ($board[0] === 'adv' && $screen === 0) {
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($board[1]));
	$showEnding = $adv !== null && choosology_comment_can_read_all($db, $adv, $user, $isAdmin);
}
$stars = choosology_comment_author_stars($db, array_column($found['rows'], 'author'));

$xml = static function (string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
header('Content-Type: text/xml; charset=utf-8');
header('Cache-Control: no-store');
echo '<response>';
echo "<insertion>$insertion</insertion><deletion>$deletion</deletion><page>$page</page>";
echo '<id>' . $xml($name) . '</id>';
$number = ($page - 1) * CHOOSOLOGY_COMMENTS_PER_PAGE;
foreach ($found['rows'] as $row) {
	$own = $user !== '' && strcasecmp($user, (string) $row['author']) === 0;
	$html = choosology_comment_html($row, ++$number, $stars[mb_strtolower((string) $row['author'])] ?? 0, $own || $isAdmin, $name, $showEnding);
	echo '<comments>' . $xml($html) . '</comments>';
}
if (!$found['rows']) {
	echo '<comments>' . $xml(th('messages.comments.none')) . '</comments>';
}
echo '<num>' . $found['total'] . '</num><pagesize>' . CHOOSOLOGY_COMMENTS_PER_PAGE . '</pagesize>';
echo '<error>' . ($error === '' ? '0' : $xml($error)) . '</error>';
echo '</response>';
