<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/labfeed.php';
require_once dirname(__DIR__) . '/lib/news-helpers.php';

require_once dirname(__DIR__) . '/lib/home-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$classic = static fn(string $path): string => htmlspecialchars(choosology_classic_url($path), ENT_QUOTES, 'UTF-8');

/* The same choices as Classic Home (lib/home-helpers.php): the open story is one an admin approved. */
$ready = choosology_daily_ready($db);
$today = choosology_daily_today($db, $ready);
$asked = (int) ($_GET['story'] ?? 0);
$story = choosology_home_story($db, $user === '' && in_array($asked, $ready, true) ? $asked : $today);
$another = $user === '' && $story !== null ? choosology_daily_after($db, $story['id']) : null;
$binders = $user === '' ? array() : choosology_shelf_for($db, $user, 5)['binders'];
$reading = choosology_home_reading($db, $story ? 6 : 9, $story ? array($story['id']) : array(), $user);
$news = choosology_home_news(choosology_build_recent_feed($db, 1));

/* Lite has no CLIC inbox, so new experiments from followed members show here until marked read. */
$followNews = array();
if ($user !== '') {
	require_once dirname(__DIR__) . '/lib/follow-helpers.php';
	$followNews = choosology_follow_unread($db, $user);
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
<?php if ($user === '') { ?>
<p class="lite-home-hello"><?php echo $story ? th('browse.home.hello_story') : th('browse.home.hello'); ?></p>
<?php } elseif ($binders) { ?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.lite_home.yours'); ?></legend>
	<ul class="lite-list">
		<?php foreach ($binders as $b) { ?>
		<li>
			<a href="<?php echo $classic('edit/' . $b['id']); ?>"><?php echo $h($b['title']); ?></a>
			<span class="lite-muted"> <?php echo th('browse.lite_home.yours_edited', array('date' => nicedatetime((string) $b['adv']['edited'], 'date'))); ?></span>
			<a href="<?php echo $url('view.php?id=' . $b['id']); ?>"><?php echo $b['draft'] ? th('editor.shelf.preview') : th('editor.shelf.read'); ?></a>
			<?php if ($b['comment']) { ?>· <a href="<?php echo $url('comments.php?id=' . $b['id']); ?>"><?php echo th('reader.view.comments_link', array('n' => (int) $b['comment']['n'])); ?></a><?php } ?>
		</li>
		<?php } ?>
	</ul>
	<p class="lite-meta"><?php echo th('browse.lite_home.yours_note'); ?></p>
	<p class="lite-btn-row">
		<a class="lite-btn" href="<?php echo $classic('edit/' . $binders[0]['id']); ?>"><?php echo th('browse.lite_home.carry_on', array('title' => $binders[0]['title'])); ?></a>
		<a class="lite-btn" href="<?php echo $classic('mystuff/experiments'); ?>"><?php echo th('browse.home.whole_shelf'); ?></a>
	</p>
</fieldset>
<?php } else { ?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.home.first_title'); ?></legend>
	<p><?php echo th('browse.home.first_text'); ?></p>
	<p class="lite-btn-row"><a class="lite-btn" href="<?php echo $classic('mystuff/experiments'); ?>"><?php echo th('browse.lite_home.first_go'); ?></a></p>
</fieldset>
<?php } ?>

<?php if ($story) {
	$read = $story['read'];
	$style = static fn(string $css): string => $css === '' ? '' : ' style="' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '"';
	$length = choosology_story_metrics_html($story['adv'], 'lite');
	?>
<fieldset class="lite-panel">
	<legend><?php echo $story['id'] === $today ? th('browse.home.daily') : th('browse.home.also_picked'); ?></legend>
	<h2 class="lite-home-title"><a href="<?php echo $url('view.php?id=' . $story['id']); ?>"><?php echo $h($story['title']); ?></a></h2>
	<p class="lite-muted"><?php echo $user !== '' && strcasecmp($story['user'], $user) === 0 ? th('browse.home.daily_yours') : th('browse.home.byline', array(), array('author' => choosology_author_byline_html($story['user'], 'lite'))); ?><?php echo $length !== '' ? ' · ' . $length : ''; ?></p>
	<?php if ($user === '') { ?>
	<div class="lite-read lite-home-read"<?php echo $style($read['background']); ?>>
		<div class="lite-read-sheet"<?php echo $style($read['panel']); ?>>
			<div class="lite-read-text adv-play-text<?php echo $story['long'] ? ' lite-home-long' : ''; ?>"<?php echo $style($read['text']); ?>><?php echo choosology_lite_constrain_html_images($story['text']); ?></div>
			<?php if ($story['long']) { ?><p><a href="<?php echo $url('view.php?id=' . $story['id']); ?>"><?php echo th('browse.home.keep_reading'); ?></a></p><?php } ?>
			<div class="lite-read-choice-list" role="navigation" aria-label="<?php echo ta('reader.choices.label'); ?>">
				<?php foreach ($story['choices'] as $i => $c) { ?>
				<a class="lite-read-choice" href="<?php echo $url('view.php?id=' . $story['id'] . '&screen=' . $c['target'] . '&from=' . $story['begin']); ?>"<?php echo $style($read['choice']); ?>><?php echo ($i + 1) . '. ' . $c['label']; ?></a>
				<?php } ?>
				<?php if (!$story['choices']) { ?><a class="lite-read-choice" href="<?php echo $url('view.php?id=' . $story['id']); ?>"<?php echo $style($read['choice']); ?>><?php echo th('browse.home.start_reading'); ?></a><?php } ?>
			</div>
		</div>
	</div>
	<?php } else { ?>
	<?php if ($story['excerpt'] !== '') { ?><blockquote class="lite-home-excerpt"><?php echo $h($story['excerpt']); ?></blockquote><?php } ?>
	<p class="lite-btn-row"><a class="lite-btn" href="<?php echo $url('view.php?id=' . $story['id']); ?>"><?php echo th('browse.home.start_reading'); ?></a></p>
	<?php } ?>
	<?php if ($another !== null) { ?><p class="lite-btn-row"><a class="lite-btn" href="<?php echo $url('index.php?story=' . $another); ?>"><?php echo th('browse.home.another'); ?></a></p><?php } ?>
</fieldset>
<?php } ?>

<fieldset class="lite-panel">
	<legend><?php echo $user !== '' ? th('browse.home.to_read') : ($story ? th('browse.home.or_these', array('experiments' => t('browse.home.experiments_word'))) : th('browse.home.to_try', array('experiments' => t('browse.home.experiments_word')))); ?></legend>
	<ul class="lite-list">
		<?php foreach ($reading as $row) {
			$title = choosology_title_text($row['advtitle']);
			$note = choosology_home_card_note($row);
			$length = choosology_story_metrics_html($row, 'lite');
			?>
		<li>
			<a href="<?php echo $url('view.php?id=' . (int) $row['aid']); ?>"><?php echo $h($title !== '' ? $title : t('browse.card.untitled', array('id' => (int) $row['aid']))); ?></a>
			<span class="lite-muted"> <?php echo th('browse.by', array('author' => (string) $row['advuser'])); ?><?php echo $length !== '' ? ' · ' . $length : ''; ?></span>
			<?php if ($note !== '') { ?><div class="lite-muted"><?php echo $h($note); ?></div><?php } ?>
		</li>
		<?php } ?>
	</ul>
	<p class="lite-btn-row"><a class="lite-btn" href="<?php echo $url('browse.php'); ?>"><?php echo th('browse.home.browse_all', array('n' => choosology_home_story_count($db))); ?></a></p>
</fieldset>

<?php if ($user === '') { ?>
<fieldset class="lite-panel">
	<legend><?php echo th('browse.home.try'); ?></legend>
	<p><?php echo th('browse.home.try_note'); ?></p>
	<p class="lite-btn-row">
		<a class="lite-btn" href="<?php echo $url('try.php'); ?>"><?php echo th('browse.home.try'); ?></a>
		<a class="lite-btn" href="<?php echo $url('login.php'); ?>"><?php echo th('browse.lite_home.sign_in'); ?></a>
		<a class="lite-btn" href="<?php echo $url('about.php'); ?>"><?php echo th('browse.home.about'); ?></a>
	</p>
</fieldset>
<?php } ?>
<p class="lite-meta"><?php
if ($news === null) {
	echo '<a href="' . $url('news.php') . '">' . th('browse.home.news') . '</a>';
} else {
	$to = $news['type'] === 'news' ? 'news.php?id=' . (int) $news['id'] : 'news.php';
	echo th('browse.home.latest_note', array(), array('note' => '<a href="' . $url($to) . '">' . $h($news['text']) . '</a>'));
}
?></p>
<?php
choosology_lite_footer();
