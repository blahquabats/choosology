<?php
/**
 * Public author profile (Classic fragment). Not the My Information editor.
 */
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/lib/play-surface.php';
require_once __DIR__ . '/lib/follow-helpers.php';

$name = choosology_undo_connect_string_mutation((string) ($_GET['user'] ?? ''));
$profile = choosology_author_public_profile($db, $name);
if ($profile === null) {
	echo '<div class="author-page"><article class="home-copy-card"><h2 class="home-copy-heading">' . th('browse.author.profile') . '</h2><p>' . th('browse.author.unknown') . '</p></article></div>';
	return;
}

$picUrl = '';
if ($profile['pic_id'] > 0 && function_exists('getPicUrl')) {
	$picUrl = getPicUrl($profile['pic_id'], true);
}
$safeName = htmlspecialchars($profile['name'], ENT_QUOTES, 'UTF-8');
$followHtml = choosology_follow_button_html($db, (string) ($_SESSION['user'] ?? ''), $profile['name'], 'classic');
?>
<div class="author-page">
	<article class="home-copy-card author-card author-card--badge">
		<?php echo choosology_author_badge_html($profile, $picUrl, 'classic', $followHtml); ?>
		<div class="author-file">
			<section class="author-notes" aria-labelledby="author-notes-heading">
				<h3 id="author-notes-heading" class="author-section-title"><?php echo th('browse.author.notes'); ?></h3>
				<div class="author-bio">
					<?php if ($profile['about_html'] !== '') {
						echo $profile['about_html'];
					} else { ?>
						<p class="author-bio-empty"><?php echo th('browse.author.no_bio'); ?></p>
					<?php } ?>
				</div>
			</section>
			<?php $cards = choosology_author_experiment_cards_html($profile, 'classic'); ?>
			<?php if ($cards !== '') { ?>
			<section class="author-published" aria-labelledby="author-published-heading">
				<h3 id="author-published-heading" class="author-section-title"><?php echo th('browse.author.published'); ?></h3>
				<?php echo $cards; ?>
			</section>
			<?php } ?>
		</div>
	</article>
</div>
