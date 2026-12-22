<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/labfeed.php';
require_once dirname(__DIR__) . '/lib/news-helpers.php';

global $db;

$recentFeed = choosology_build_recent_feed($db, CHOOSOLOGY_HOME_FEED_LIMIT);

require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
$featured = choosology_newly_featured_adventures($db, 10);

/* Lite has no CLIC inbox, so new experiments from followed members show here until marked read. */
$followNews = array();
if (!empty($_SESSION['user'])) {
	require_once dirname(__DIR__) . '/lib/follow-helpers.php';
	$followNews = choosology_follow_unread($db, (string) $_SESSION['user']);
}

choosology_lite_header(array('title' => t('browse.lite_home.title'), 'active' => 'home', 'guide_feature' => 'first_login'));
?>
<?php if ($followNews) { ?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_home.follow'); ?></legend>
	<ul class="lite-list">
		<?php foreach ($followNews as $item) { ?>
		<li>
			<a href="<?php echo htmlspecialchars(choosology_lite_url('view.php?id=' . $item['id']), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($item['title'] !== '' ? $item['title'] : t('browse.card.untitled', array('id' => $item['id'])), ENT_QUOTES, 'UTF-8'); ?></a>
			<span class="lite-muted"> <?php echo th('browse.by', array('author' => $item['author'])); ?></span>
		</li>
		<?php } ?>
	</ul>
	<form method="post" action="<?php echo htmlspecialchars(choosology_lite_url('follow.php'), ENT_QUOTES, 'UTF-8'); ?>">
		<input type="hidden" name="token" value="<?php echo htmlspecialchars(choosology_follow_token(), ENT_QUOTES, 'UTF-8'); ?>">
		<input type="hidden" name="op" value="read">
		<button type="submit" class="lite-btn lite-btn--small"><?php echo th('browse.lite_home.follow_read'); ?></button>
	</form>
</fieldset>

<?php } ?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_home.welcome'); ?></legend>
	<p><?php echo th('browse.lite_home.intro', array(), array(
		'choosologists' => choosology_hint('choosologists', th('browse.home.choosologists')),
		'experiments' => choosology_hint('experiments', th('browse.home.experiments_word')),
	)); ?></p>
	<p>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('browse.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.home.browse'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('news.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.lite_home.news'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('about.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.home.about'); ?></a>
		<?php if (empty($_SESSION['user'])) { ?>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('try.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.home.try'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.lite_home.sign_in'); ?></a>
		<?php } ?>
	</p>
</fieldset>

<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_home.recent'); ?></legend>
	<?php if (count($recentFeed) === 0) { ?>
		<p class="lite-muted"><?php echo th('browse.lite_home.recent_none'); ?></p>
	<?php } else { ?>
		<?php foreach ($recentFeed as $item) {
			$type = ($item['type'] ?? '') === 'news' ? th('browse.feed.news') : th('browse.feed.update');
			$text = htmlspecialchars((string) ($item['text'] ?? ''), ENT_QUOTES, 'UTF-8');
			$stamp = htmlspecialchars(choosology_feed_date_label((string) ($item['whenposted'] ?? '')), ENT_QUOTES, 'UTF-8');
			$nid = (int) ($item['id'] ?? 0);
			$isNews = ($item['type'] ?? '') === 'news' && $nid > 0;
			$href = $isNews ? htmlspecialchars(choosology_lite_url('news.php?id=' . $nid), ENT_QUOTES, 'UTF-8') : '';
			?>
			<div class="lite-feed-item">
				<span class="lite-feed-badge"><?php echo $type; ?></span>
				<?php if ($stamp !== '') { ?><span class="lite-muted"><?php echo $stamp; ?> — </span><?php } ?>
				<?php if ($href !== '') { ?>
					<a href="<?php echo $href; ?>"><?php echo $text; ?></a>
				<?php } else { ?>
					<span><?php echo $text; ?></span>
				<?php } ?>
			</div>
		<?php } ?>
		<p class="lite-meta"><a href="<?php echo htmlspecialchars(choosology_lite_url('news.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('browse.lite_home.all_notes'); ?></a></p>
	<?php } ?>
</fieldset>

<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_home.featured'); ?></legend>
	<?php if (!$featured) { ?>
		<p class="lite-muted"><?php echo th('browse.lite_home.featured_none'); ?></p>
	<?php } else { ?>
		<ul class="lite-list">
			<?php foreach ($featured as $row) {
				$id = (int) ($row['aid'] ?? 0);
				$title = trim(decode((string) ($row['adv_title'] ?? ''), 1));
				if ($title === '') {
					$title = t('browse.card.untitled', array('id' => $id));
				}
				$desc = trim(decode((string) ($row['adv_description'] ?? ''), 1));
				if (mb_strlen($desc, 'UTF-8') > 140) {
					$desc = mb_substr($desc, 0, 139, 'UTF-8') . '…';
				}
				$href = htmlspecialchars(choosology_lite_url('view.php?id=' . $id), ENT_QUOTES, 'UTF-8');
				?>
				<li>
					<a href="<?php echo $href; ?>"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></a>
					<span class="lite-muted"> <?php echo th('browse.by', array('author' => (string) ($row['adv_user'] ?? ''))); ?></span>
					<?php if ($desc !== '') { ?><div class="lite-muted"><?php echo htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
