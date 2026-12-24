<?php
/**
 * Lite: the comments on one story, to read and add to. Linked from its end screens (with
 * ?screen=, only that ending's) and from the author's own list on Home (all of them).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/messagesfunc.php';
require_once dirname(__DIR__) . '/lib/restricted-helpers.php';
require_once dirname(__DIR__) . '/lib/comment-helpers.php';
require_once dirname(__DIR__) . '/lib/story-unavailable.php';
require_once dirname(__DIR__) . '/lib/follow-helpers.php';

global $db;

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$user = (string) ($_SESSION['user'] ?? '');
$posting = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$id = $posting ? choosology_post_int('id') : choosology_get_int('id');
$screen = max(0, $posting ? choosology_post_int('screen') : choosology_get_int('screen'));
$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
if ($adv === null || !choosology_adventure_can_view($adv, $user)) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('reader.unavailable.title'), 'active' => 'browse'));
	echo choosology_story_unavailable_html('lite', choosology_story_unavailable_suggestions($db, $id), $user !== '');
	choosology_lite_footer();
	exit;
}
$allowed = choosology_comment_can_read_all($db, $adv, $user, choosology_restricted_is_admin());
$board = array('adv', $id);
$here = 'comments.php?id=' . $id . ($screen > 0 ? '&screen=' . $screen : '');
$error = '';
$typed = '';
if ($posting) {
	$typed = choosology_post('text');
	if (!hash_equals(choosology_follow_token(), choosology_post('token'))) {
		$error = t('messages.comments.signed_out');
	} else {
		$error = $allowed ? choosology_comment_add($db, $board, $screen, $user, $typed) : t('messages.comments.unavailable');
	}
	if ($error === '') {
		header('Location: ' . choosology_lite_url($here), true, 303);
		exit;
	}
}
$title = choosology_title_text($adv['title']);
if ($title === '') {
	$title = t('reader.view.untitled', array('id' => $id));
}
$page = max(1, choosology_get_int('page', 1));
$found = $allowed ? choosology_comment_page($db, $board, $screen, $page) : array('total' => 0, 'rows' => array());

choosology_lite_header(array('title' => t('messages.comments.on_story', array('title' => $title)), 'active' => 'browse'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('messages.comments.on_story', array('title' => $title)); ?></legend>
	<?php if (!$allowed) { ?>
	<p><?php echo th('messages.comments.finish_first'); ?></p>
	<?php } elseif (!$found['rows']) { ?>
	<p><?php echo th('messages.comments.none'); ?></p>
	<?php } else { ?>
	<ul class="lite-list">
		<?php foreach ($found['rows'] as $row) {
			$ending = $screen === 0 ? choosology_comment_ending($row) : '';
			?>
		<li>
			<strong><?php echo $h((string) $row['author']); ?></strong>
			<span class="lite-muted"><?php echo $h((string) $row['day']); ?><?php echo $ending !== '' ? ' · ' . th('messages.comments.at_ending', array('ending' => $ending)) : ''; ?></span>
			<div><?php echo nl2br($h(choosology_comment_plain((string) $row['text'])), false); ?></div>
		</li>
		<?php } ?>
	</ul>
	<p class="lite-btn-row">
		<?php if ($page > 1) { ?><a class="lite-btn" href="<?php echo $url($here . '&page=' . ($page - 1)); ?>"><?php echo th('messages.comments.newer'); ?></a><?php } ?>
		<?php if ($page * CHOOSOLOGY_COMMENTS_PER_PAGE < $found['total']) { ?><a class="lite-btn" href="<?php echo $url($here . '&page=' . ($page + 1)); ?>"><?php echo th('messages.comments.older'); ?></a><?php } ?>
	</p>
	<?php } ?>
	<?php if ($allowed && $user !== '') { ?>
	<form class="lite-form" method="post" action="<?php echo $url('comments.php'); ?>">
		<input type="hidden" name="token" value="<?php echo $h(choosology_follow_token()); ?>">
		<input type="hidden" name="id" value="<?php echo $id; ?>">
		<input type="hidden" name="screen" value="<?php echo $screen; ?>">
		<?php if ($error !== '') { ?><p class="lite-error" role="alert"><?php echo $h($error); ?></p><?php } ?>
		<label for="comment_text"><?php echo th('messages.comments.add_label'); ?></label>
		<textarea id="comment_text" name="text" rows="4" maxlength="<?php echo CHOOSOLOGY_COMMENT_MAX; ?>"><?php echo $h($typed); ?></textarea>
		<p class="lite-muted"><?php echo th('messages.comments.max'); ?></p>
		<button type="submit" class="lite-btn"><?php echo th('messages.comments.submit'); ?></button>
	</form>
	<?php } elseif ($allowed) { ?>
	<p><a href="<?php echo $url('login.php?next=' . rawurlencode($here)); ?>"><?php echo th('messages.comments.sign_in_to_add'); ?></a></p>
	<?php } ?>
	<p class="lite-btn-row"><a class="lite-btn" href="<?php echo $url('view.php?id=' . $id); ?>"><?php echo th('messages.comments.open_story'); ?></a></p>
</fieldset>
<?php
choosology_lite_footer();
