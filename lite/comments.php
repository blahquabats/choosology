<?php
/**
 * Lite: the comments on one story or news post, to read, add to and take away. Linked from a
 * story's end screens (with ?screen=, only that ending's), from the author's own list on Home
 * (all of them), and from a news post's older comments (?news=). The news page shows the newest
 * itself and posts here.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/messagesfunc.php';
require_once dirname(__DIR__) . '/lib/restricted-helpers.php';
require_once dirname(__DIR__) . '/lib/comment-box.php';
require_once dirname(__DIR__) . '/lib/story-unavailable.php';
require_once dirname(__DIR__) . '/lib/follow-helpers.php';

global $db;

$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$user = (string) ($_SESSION['user'] ?? '');
$isAdmin = choosology_restricted_is_admin();
$posting = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$number = static fn(string $key): int => max(0, $posting ? choosology_post_int($key) : choosology_get_int($key));
$news = $number('news');
$id = $number('id');
$screen = $news > 0 ? 0 : $number('screen');
$page = max(1, $number('page'));
$board = $news > 0 ? array('news', $news) : array('adv', $id);

if ($news > 0) {
	$post = choosology_db_one($db, 'SELECT headline FROM news WHERE id = ?', array($news));
	if ($post === null) {
		header('Location: ' . choosology_lite_url('news.php'), true, 303);
		exit;
	}
	$title = choosology_plain_text((string) $post['headline']);
} else {
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
	if ($adv === null || !choosology_adventure_can_view($adv, $user)) {
		http_response_code(404);
		choosology_lite_header(array('title' => t('reader.unavailable.title'), 'active' => 'browse'));
		echo choosology_story_unavailable_html('lite', choosology_story_unavailable_suggestions($db, $id), $user !== '');
		choosology_lite_footer();
		exit;
	}
	$title = choosology_title_text($adv['title']);
	if ($title === '') {
		$title = t('reader.view.untitled', array('id' => $id));
	}
}
$allowed = choosology_comment_can_read($db, $board, $user, $isAdmin);

$error = '';
$typed = '';
$adding = choosology_post('action') === 'add';
if ($posting) {
	$typed = choosology_post('text');
	if (!hash_equals(choosology_follow_token(), choosology_post('token'))) {
		$error = t('messages.comments.signed_out');
	} elseif (!$allowed) {
		$error = t('messages.comments.unavailable');
	} else {
		$error = choosology_comment_act($db, $board, $screen, $user, $isAdmin, choosology_post('action'), $typed, choosology_post_int('cid'), choosology_post('note'))[0];
	}
	if ($error === '') {
		header('Location: ' . choosology_lite_url($news > 0 && $page === 1 ? 'news.php?id=' . $news . '#comments' : choosology_comments_lite_path($board, $screen, $page)), true, 303);
		exit;
	}
}

$heading = t('messages.comments.on_story', array('title' => $title));
choosology_lite_header(array('title' => $heading, 'active' => $news > 0 ? 'news' : 'browse'));
?>
<fieldset class="lite-panel comments">
	<legend><?php echo htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'); ?></legend>
	<?php if ($allowed) {
		if ($error !== '' && !$adding) {
			echo '<p class="lite-error" role="alert">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</p>';
		}
		echo choosology_comments_page_html($db, $board, $screen, $page, $user, $isAdmin, 'lite', $error !== '' && choosology_post('action') === 'reply' ? array(choosology_post_int('cid'), $typed) : array());
		echo choosology_comments_form_html($board, $screen, $user, 'lite', $adding ? $typed : '', $adding ? $error : '');
	} else { ?>
	<p><?php echo htmlspecialchars(choosology_comment_wait_text($db, $id), ENT_QUOTES, 'UTF-8'); ?></p>
	<?php } ?>
	<p class="lite-btn-row"><?php if ($news > 0) { ?><a class="lite-btn" href="<?php echo $url('news.php?id=' . $news); ?>"><?php echo th('messages.comments.open_post'); ?></a><?php } else { ?><a class="lite-btn" href="<?php echo $url('view.php?id=' . $id); ?>"><?php echo th('messages.comments.open_story'); ?></a><?php } ?></p>
</fieldset>
<?php
choosology_lite_footer();
