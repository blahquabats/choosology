<?php
/**
 * Classic Home. Visitors meet the Adventure of the Day with its first page already open, and more
 * to read beside it. Members get their binders first, one click from the editor, then the same
 * Adventure of the Day and more to read. What is shown: lib/home-helpers.php; behaviour:
 * scripts/home.js; look: "Home" in style/choosology.css and the binders in style/shelf.css.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once("connect.php");
require_once("auxfuncs.php");
require_once("labfeed.php");
require_once __DIR__ . '/lib/home-helpers.php';
require_once __DIR__ . '/lib/hints.php';

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$ready = choosology_daily_ready($db);
$story = choosology_home_story($db, choosology_daily_today($db, $ready));
$isAdmin = (int) ($_SESSION['usertype'] ?? 0) >= 1;
$count = choosology_home_story_count($db);
$browseAll = '<a class="home-btn" href="#/browse">' . th('browse.home.browse_all', array('n' => $count)) . '</a>';
$news = choosology_home_news(choosology_build_recent_feed($db, 1));
$wall = static function (array $rows): string {
	return '<div class="home-wall">' . implode('', array_map('choosology_home_card_html', $rows)) . '</div>';
};
$footNews = $news === null
	? '<a href="#/news">' . th('browse.home.news') . '</a>'
	: th('browse.home.latest_note', array(), array('note' => '<a href="' . $h($news['href'] ?? '#/news') . '">' . $h($news['text']) . '</a>'));
?>
<div class="home">
<?php if ($user === '') { ?>
	<header class="home-hello">
		<img class="home-logo" src="images/logo_horizontal.png" alt="<?php echo ta('browse.home.logo_alt'); ?>">
		<h1><?php echo $story ? th('browse.home.hello_story') : th('browse.home.hello'); ?></h1>
	</header>
	<?php if ($story) { ?>
	<div class="home-open">
		<?php echo choosology_home_story_html($story, true, count($ready) > 1); ?>
		<section class="home-beside" aria-labelledby="home_beside_title">
			<header class="home-bar home-bar--blue"><h2 id="home_beside_title"><?php echo th('browse.home.or_these', array(), array('experiments' => choosology_hint('experiments', th('browse.home.experiments_word')))); ?></h2><?php echo $browseAll; ?></header>
			<?php echo $wall(choosology_home_reading($db, 7, array($story['id']))); ?>
		</section>
	</div>
	<?php } else { ?>
	<section class="home-more" aria-labelledby="home_wall_title">
		<header class="home-bar"><h2 id="home_wall_title"><?php echo th('browse.home.to_try', array(), array('experiments' => choosology_hint('experiments', th('browse.home.experiments_word')))); ?></h2><?php echo $browseAll; ?></header>
		<?php echo $wall(choosology_home_reading($db, 9)); ?>
	</section>
	<?php } ?>
	<footer class="home-foot">
		<a class="home-go" href="#/try"><?php echo th('browse.home.try'); ?></a>
		<span class="home-foot-grow"><?php echo th('browse.home.try_note'); ?></span>
		<a href="#/about"><?php echo th('browse.home.about'); ?></a>
		<span><?php echo $footNews; ?></span>
	</footer>
<?php } else {
	$shelf = choosology_home_shelf($db, $user);
	$binders = $shelf['binders'];
	$yours = $story !== null && strcasecmp($story['user'], $user) === 0;
	?>
	<h1 class="home-visually-hidden"><?php echo th('common.nav.home'); ?></h1>
	<?php if ($binders) {
		$last = $binders[0];
		$todo = $last['todos'][0]['body'] ?? '';
		?>
	<section class="home-shelf" aria-label="<?php echo ta('browse.home.shelf_label'); ?>">
		<div class="home-shelf-row">
			<button type="button" class="binder-new" data-home-new="<?php echo ta('editor.experiments.default_title'); ?>" title="<?php echo ta('editor.experiments.new_hint'); ?>"><span aria-hidden="true">+</span><span class="binder-new-label"><?php echo th('editor.shelf.new_binder'); ?></span></button>
			<?php foreach ($binders as $b) {
				$text = choosology_shelf_lettering($b['width']);
				?>
			<a class="binder" href="#/edit/<?php echo $b['id']; ?>" title="<?php echo ta('browse.home.binder_hint', array('title' => $b['title'])); ?>"
				style="--w: <?php echo $b['width']; ?>px; --h: <?php echo choosology_shelf_height($b['id']); ?>px; --size: <?php echo $text['size']; ?>px; --lines: <?php echo $text['lines']; ?>; --spine: <?php echo $b['spine']; ?>; --band: <?php echo $b['band']; ?>">
				<?php if ($b['fresh']) { ?><span class="binder-note" aria-hidden="true"></span><?php } ?>
				<span class="binder-label"><span class="binder-name<?php echo $text['lines'] === 1 ? ' binder-name--one' : ''; ?>"><?php echo $h($b['title']); ?></span></span>
				<span class="binder-ring" aria-hidden="true"></span>
			</a>
			<?php } ?>
			<div class="home-last">
				<h2 title="<?php echo $h($last['title']); ?>"><?php echo $h($last['title']); ?></h2>
				<p><?php echo th('browse.home.last_facts', array('date' => nicedatetime((string) $last['adv']['edited'], 'date'), 'screens' => $last['screens'], 'empty' => $shelf['empty'])); ?></p>
				<?php if ($todo !== '') { ?><p class="home-last-todo" title="<?php echo $h($todo); ?>"><?php echo th('browse.home.last_todo', array('todo' => $todo)); ?></p><?php } ?>
				<div class="home-last-go">
					<a class="home-go home-go--write" href="#/edit/<?php echo $last['id']; ?>"><?php echo th('browse.home.open_editor'); ?></a>
					<a href="#/view/<?php echo $last['id']; ?>"><?php echo $last['draft'] ? th('editor.shelf.preview') : th('editor.shelf.read'); ?></a>
				</div>
			</div>
		</div>
		<div class="home-plank"><span><?php echo th('browse.home.shelf_plank'); ?></span><a href="#/mystuff/experiments"><?php echo th('browse.home.whole_shelf'); ?></a></div>
	</section>
	<?php } else { ?>
	<section class="home-first" aria-labelledby="home_first_title">
		<h2 id="home_first_title"><?php echo th('browse.home.first_title'); ?></h2>
		<p><?php echo th('browse.home.first_text'); ?></p>
		<form data-home-first>
			<input type="text" name="title" maxlength="255" autocomplete="off" aria-label="<?php echo ta('browse.home.first_name_label'); ?>" placeholder="<?php echo ta('browse.home.first_name'); ?>">
			<button type="submit" class="home-go home-go--write"><?php echo th('browse.home.first_go'); ?></button>
		</form>
	</section>
	<?php } ?>
	<div class="home-read<?php echo $story ? ' home-read--daily' : ''; ?>">
		<?php if ($story) {
			$colors = choosology_shelf_colors_for($story['adv']);
			$length = choosology_story_metrics_html($story['adv'], 'classic');
			?>
		<section class="home-daily" style="--spine: <?php echo $colors['spine']; ?>; --band: <?php echo $colors['band']; ?>" aria-labelledby="home_daily_title">
			<p class="home-daily-label"><?php echo th('browse.home.daily'); ?></p>
			<h2 id="home_daily_title"><?php echo $h($story['title']); ?></h2>
			<p class="home-card-by"><?php echo $yours ? th('browse.home.daily_yours') : th('browse.home.byline', array(), array('author' => choosology_author_byline_html($story['user'], 'classic', 'home-author'))); ?></p>
			<?php if ($story['excerpt'] !== '') { ?><blockquote><?php echo $h($story['excerpt']); ?></blockquote><?php } ?>
			<div class="home-daily-go"><a class="home-go" href="#/view/<?php echo $story['id']; ?>"><?php echo th('browse.home.start_reading'); ?></a><?php if ($length !== '') { ?><span class="home-card-length"><?php echo $length; ?></span><?php } ?></div>
		</section>
		<?php } ?>
		<section aria-labelledby="home_read_title">
			<header class="home-bar"><h2 id="home_read_title"><?php echo $binders ? th('browse.home.to_read') : th('browse.home.read_first'); ?></h2><?php echo $browseAll; ?></header>
			<?php echo $wall(choosology_home_reading($db, $story ? 6 : 9, $story ? array($story['id']) : array(), $user)); ?>
		</section>
	</div>
	<footer class="home-foot">
		<span class="home-foot-grow"><?php
		$fresh = array_values(array_filter($binders, static fn(array $b): bool => $b['fresh']))[0] ?? null;
		if ($fresh) {
			echo th('browse.home.new_comment', array('title' => $fresh['title']), array('link_start' => '<a href="#/view/' . $fresh['id'] . '/comments">', 'link_end' => '</a>'));
		} elseif ($isAdmin && !$story) {
			echo 'No Adventure of the Day is approved. <a href="#/admin/daily">Choose some</a>.';
		} elseif (!$binders) {
			echo '<a href="#/mystuff">' . th('browse.home.see_office') . '</a>';
		}
		?></span>
		<span><?php echo $footNews; ?></span>
	</footer>
<?php } ?>
</div>
<script>window.ChoosologyHome && ChoosologyHome.init();</script>
