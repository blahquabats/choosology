<?php
/**
 * Every comment on one story (#/view/<id>/comments): where an author's "3 new comments" leads.
 * Lite's version is lite/comments.php; who may read it: choosology_comment_can_read_all().
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/lib/restricted-helpers.php';
require_once __DIR__ . '/lib/comment-helpers.php';
require_once __DIR__ . '/lib/story-unavailable.php';

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$user = (string) ($_SESSION['user'] ?? '');
$id = choosology_get_int('id');
$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
if ($adv === null || !choosology_adventure_can_view($adv, $user)) {
	echo choosology_story_unavailable_html('classic', choosology_story_unavailable_suggestions($db, $id), $user !== '');
	exit;
}
$title = choosology_title_text($adv['title']);
if ($title === '') {
	$title = t('reader.view.untitled', array('id' => $id));
}
$own = $user !== '' && strcasecmp((string) $adv['user'], $user) === 0;
?>
<div class="story-comments">
	<h2><?php echo th('messages.comments.on_story', array('title' => $title)); ?></h2>
	<p class="story-comments-links">
		<a class="home-btn" href="#/view/<?php echo $id; ?>"><?php echo th('messages.comments.open_story'); ?></a>
		<?php if ($own) { ?>
		<a class="home-btn" href="#/edit/<?php echo $id; ?>"><?php echo th('browse.home.open_editor'); ?></a>
		<?php } ?>
	</p>
	<?php if (choosology_comment_can_read_all($db, $adv, $user, choosology_restricted_is_admin())) {
		echo choosology_comments_box_html($db, array('adv', $id), 0, $user, choosology_restricted_is_admin());
	} else { ?>
	<p><?php echo htmlspecialchars(choosology_comment_wait_text($db, $id), ENT_QUOTES, 'UTF-8'); ?></p>
	<?php } ?>
</div>
