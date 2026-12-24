<?php
/**
 * My Experiments: a bookshelf with one binder per experiment, and the open binder on the desk
 * below it. Data and rules: lib/shelf-helpers.php; behaviour: scripts/shelf.js; look: style/shelf.css.
 * No ids: the page is put inside other pages (My Office), whose ids it must not repeat.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once("../lib/shelf-helpers.php");
require_once("../lib/comment-helpers.php");

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('editor.experiments.sign_in') . "</p></div>";
	return;
}
$user = (string) $_SESSION['user'];
$shelf = choosology_shelf_for($db, $user);
$esc = static function ($text): string {
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
};
$openId = 0;
$rows = array('draft' => array(), 'filed' => array());
foreach ($shelf['binders'] as $b) {
	$rows[$b['draft'] ? 'draft' : 'filed'][] = $b;
	if ($b['ranks']['edited'] === 0) {
		$openId = $b['id'];
	}
}
$labels = array('draft' => th('editor.shelf.row_drafts'), 'filed' => th('editor.shelf.row_filed'));
$sorts = array(
	'hand' => th('editor.shelf.sort_hand'),
	'color' => th('editor.shelf.sort_color'),
	'title' => th('editor.shelf.sort_title'),
	'edited' => th('editor.shelf.sort_edited'),
);
$hidden = static function (bool $hide): string {
	return $hide ? ' hidden' : '';
};
?>
<div class="shelf-page" data-sort="<?php echo $esc($shelf['sort']); ?>"<?php echo $shelf['by_hand'] ? ' data-by-hand' : ''; ?>>
	<div class="shelf-top">
		<h2 class="shelf-title"><?php echo th('editor.experiments.title'); ?></h2>
		<div class="shelf-sorts" role="group" aria-label="<?php echo ta('editor.shelf.sorts_label'); ?>" hidden>
			<span class="shelf-hint"><?php echo th('editor.shelf.organize_hint'); ?></span>
			<?php foreach ($sorts as $key => $label) { ?>
			<button type="button" class="shelf-btn" data-sort-by="<?php echo $key; ?>" aria-pressed="<?php echo $shelf['sort'] === $key ? 'true' : 'false'; ?>"><?php echo $label; ?></button>
			<?php } ?>
		</div>
		<button type="button" class="shelf-btn shelf-organize"<?php echo $hidden(count($shelf['binders']) < 2); ?>><?php echo th('editor.shelf.organize'); ?></button>
	</div>

	<div class="shelf-case">
		<?php foreach ($rows as $row => $binders) { ?>
		<section class="shelf-row" data-row="<?php echo $row; ?>">
			<h3 class="shelf-plate"><?php echo $labels[$row]; ?></h3>
			<?php foreach ($binders as $b) {
				$text = choosology_shelf_lettering($b['width']);
				$ranks = '';
				foreach (array('color' => round($b['color'], 3)) + $b['ranks'] as $key => $rank) {
					$ranks .= ' data-rank-' . $key . '="' . $rank . '"';
				}
				?>
			<button type="button" class="binder<?php echo $b['id'] === $openId ? ' is-open' : ''; ?>" data-id="<?php echo $b['id']; ?>" data-title="<?php echo $esc($b['title']); ?>" data-color="<?php echo $esc($b['picked']); ?>"<?php echo $ranks; ?>
				aria-pressed="<?php echo $b['id'] === $openId ? 'true' : 'false'; ?>" aria-label="<?php echo $esc($b['fresh'] ? t('editor.shelf.binder_new_comment', array('title' => $b['title'])) : $b['title']); ?>"
				style="--w: <?php echo $b['width']; ?>px; --h: <?php echo choosology_shelf_height($b['id']); ?>px; --size: <?php echo $text['size']; ?>px; --lines: <?php echo $text['lines']; ?>; --spine: <?php echo $b['spine']; ?>; --band: <?php echo $b['band']; ?>">
				<?php if ($b['fresh']) { ?><span class="binder-note" aria-hidden="true"></span><?php } ?>
				<span class="binder-label"><span class="binder-name<?php echo $text['lines'] === 1 ? ' binder-name--one' : ''; ?>"><?php echo $esc($b['title']); ?></span></span>
				<span class="binder-ring" aria-hidden="true"></span>
			</button>
			<?php } ?>
			<?php if ($row === 'draft') { ?>
			<button type="button" class="binder-new" title="<?php echo ta('editor.experiments.new_hint'); ?>"><span aria-hidden="true">+</span><span class="binder-new-label"><?php echo th('editor.shelf.new_binder'); ?></span></button>
			<?php } ?>
		</section>
		<?php } ?>
	</div>
	<p class="shelf-tip" hidden></p>
	<p class="shelf-said" role="status"></p>

	<div class="shelf-desk">
		<p class="shelf-empty"<?php echo $hidden($openId !== 0); ?>><?php echo th('editor.shelf.empty'); ?></p>
		<?php foreach ($shelf['binders'] as $b) {
			$id = $b['id'];
			$adv = $b['adv'];
			list($state, $stateText) = choosology_shelf_state($adv);
			$pic = getPicUrl($adv['pic'], true);
			if ($pic !== '' && !choosology_adv_pic_usable_for_display($adv['pic'])) {
				$pic = '';
			}
			$notes = choosology_description_html($adv['description'] ?? '');
			$rating = (string) $adv['rating'];
			$length = $b['draft'] ? '' : choosology_story_metrics_html($adv, 'classic');
			$comment = $b['comment'];
			?>
		<article class="folio" data-folio="<?php echo $id; ?>" style="--spine: <?php echo $b['spine']; ?>"<?php echo $hidden($id !== $openId); ?>>
			<div class="folio-page folio-page--left">
				<div class="folio-head">
					<span class="folio-stamp folio-stamp--<?php echo $state; ?>"><?php echo $esc($stateText); ?></span>
					<span class="folio-small"><?php echo th('editor.shelf.edited', array('date' => nicedatetime((string) $adv['edited'], 'date'))); ?></span>
					<button type="button" class="folio-color" data-color-open aria-expanded="false" aria-haspopup="true"><span class="folio-chip" aria-hidden="true"></span><?php echo th('editor.shelf.color'); ?></button>
				</div>
				<h3 class="folio-title" title="<?php echo $esc($b['title']); ?>"><?php echo $esc($b['title']); ?></h3>
				<div class="folio-about">
					<?php if ($pic !== '') { ?><img class="folio-pic" src="<?php echo $esc($pic); ?>" alt=""><?php } ?>
					<div>
						<?php if (trim(strip_tags($notes)) !== '') { ?><div class="folio-notes"><?php echo $notes; ?></div><?php } ?>
						<p class="folio-facts"><?php echo th('editor.shelf.facts', array('screens' => $b['screens'], 'words' => $b['words']));
						$more = array_filter(array($length, !$b['draft'] && is_numeric($rating) && (float) $rating > 0 ? th('editor.shelf.rating', array('rating' => $rating)) : ''));
						echo $more ? '<br>' . implode(' · ', $more) : ''; ?></p>
					</div>
				</div>
				<div class="folio-actions">
					<a class="folio-btn folio-btn--go" href="#/edit/<?php echo $id; ?>"><?php echo th('editor.shelf.open_editor'); ?></a>
					<a class="folio-btn" href="#/view/<?php echo $id; ?>"><?php echo $b['draft'] ? th('editor.shelf.preview') : th('editor.shelf.read'); ?></a>
					<button type="button" class="folio-delete" data-delete><?php echo th('editor.shelf.delete'); ?></button>
				</div>
				<div class="folio-actions folio-confirm" hidden>
					<span><?php echo th('editor.shelf.delete_confirm'); ?></span>
					<button type="button" class="folio-btn folio-btn--danger" data-delete-yes><?php echo th('editor.shelf.delete_yes'); ?></button>
					<button type="button" class="folio-btn" data-delete-no><?php echo th('editor.shelf.delete_no'); ?></button>
				</div>
			</div>
			<div class="folio-page folio-page--right">
				<h4 class="folio-heading"><?php echo th('editor.shelf.todos'); ?></h4>
				<?php if (!$b['todos']) { ?><p class="folio-line"><?php echo th('editor.shelf.todos_none'); ?></p><?php } ?>
				<?php foreach (array_slice($b['todos'], 0, 3) as $todo) { ?>
				<label class="folio-line" title="<?php echo $esc($todo['body']); ?>"><input type="checkbox" data-todo="<?php echo (int) $todo['id']; ?>"> <span><?php echo $esc($todo['body']); ?></span></label>
				<?php } ?>
				<?php if (count($b['todos']) > 3) { ?><p class="folio-line folio-more"><?php echo th('editor.shelf.todos_more', array('n' => count($b['todos']) - 3)); ?></p><?php } ?>
				<div class="folio-sticky<?php echo $b['fresh'] ? ' is-fresh' : ''; ?>">
					<?php if ($comment) { ?>
					<p class="folio-small"><?php echo th('editor.shelf.comment_by', array(
						'author' => trim((string) $comment['author']) !== '' ? (string) $comment['author'] : t('editor.experiments.comment_someone'),
						'date' => nicedatetime((string) $comment['date'], 'date'),
					)); ?></p>
					<p class="folio-quote"><?php echo nl2br($esc(choosology_comment_plain((string) $comment['text'])), false); ?></p>
					<a href="#/view/<?php echo $id; ?>/comments"><?php echo th('editor.shelf.comments_all', array('n' => (int) $comment['n'])); ?></a>
					<?php } else { ?>
					<p class="folio-quote"><?php echo $b['draft'] ? th('editor.shelf.comments_draft') : th('editor.shelf.comments_none'); ?></p>
					<?php } ?>
				</div>
			</div>
			<div class="folio-rings" aria-hidden="true"><span></span><span></span><span></span></div>
		</article>
		<?php } ?>
		<div class="shelf-colors" role="group" aria-label="<?php echo ta('editor.shelf.color'); ?>" hidden>
			<div class="shelf-swatches">
				<?php foreach (CHOOSOLOGY_SHELF_PALETTE as $key => $hex) {
					$name = $esc(choosology_shelf_palette_label($key)); ?>
				<button type="button" class="shelf-swatch" data-color-set="<?php echo $hex; ?>" style="background: <?php echo $hex; ?>" title="<?php echo $name; ?>" aria-label="<?php echo $name; ?>" aria-pressed="false"></button>
				<?php } ?>
			</div>
			<div class="shelf-colors-more">
				<button type="button" class="shelf-btn" data-color-set="" aria-pressed="false" title="<?php echo ta('editor.shelf.color_match_hint'); ?>"><?php echo th('editor.shelf.color_match'); ?></button>
				<label class="shelf-btn shelf-other"><?php echo th('editor.shelf.color_other'); ?> <input type="color" data-color-other></label>
			</div>
		</div>
	</div>
</div>
<script>window.ChoosologyShelf && ChoosologyShelf.init();</script>
