<?php
/**
 * Adventure Review: a whole story in one plain document, with its content labels and the decision
 * beside it. Opened from Admin -> Adventure Review; ?id=, or the first in the queue without one.
 * Admins only. See lib/story-review.php.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/messagesfunc.php';
require_once __DIR__ . '/lib/restricted-helpers.php';
require_once __DIR__ . '/lib/story-review.php';
require_once __DIR__ . '/lib/label-reports.php';
require_once __DIR__ . '/lib/story-metrics.php';

if (!choosology_restricted_is_admin()) {
	header('Location: ' . choosology_site_url('index.php'), true, 302);
	exit;
}
header('Cache-Control: no-store');

$h = static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$self = choosology_site_url('storyreview.php');
$queue = choosology_story_review_queue($db);
$id = choosology_get_int('id') ?: ($queue[0] ?? 0);
$error = '';
$chosen = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	if (choosology_post('op') === 'settle') {
		$done = choosology_label_report_settle($db, (string) $_SESSION['user'], $id, choosology_post('label'), choosology_post('applies') === '1');
		header('Location: ' . $self . '?id=' . $id . ($done['ok'] ? '&done=saved' : ''), true, 303);
		exit;
	}
	if (choosology_post('op') === 'report') {
		$done = choosology_story_report_settle($db, (string) $_SESSION['user'], $id, choosology_post('answer'));
		header('Location: ' . $self . '?id=' . $id . ($done['ok'] ? '&done=saved' : ''), true, 303);
		exit;
	}
	$next = choosology_story_review_after($queue, $id);
	$chosen = choosology_labels_list($_POST['content_labels'] ?? array());
	$done = choosology_adventure_review_moderate($db, (string) $_SESSION['user'], choosology_post('mode'), $id, choosology_post('note'), $chosen);
	if ($done['ok']) {
		header('Location: ' . $self . '?done=' . (array('reject' => 'removed', 'unpublish' => 'unpublished')[$done['action']] ?? 'saved') . ($next !== null ? '&id=' . $next : ''), true, 303);
		exit;
	}
	$error = (string) $done['error'];
}

$story = $id > 0 ? choosology_story_review_open($db, $id) : null;
$at = array_search($id, $queue, true);
$admin = choosology_site_url('index.php') . '#/admin/review';
$title = $story !== null ? choosology_title_text($story['adv']['title']) : 'Adventure Review';
$said = array('saved' => 'Saved.', 'removed' => 'Deleted, and its author has been sent your note.', 'unpublished' => 'Unpublished, and its author has been sent your note.')[choosology_get('done')] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo $h($title); ?> — Adventure Review</title>
<?php echo choosology_icon_links(); ?>
<link rel="stylesheet" href="<?php echo choosology_asset('style/story-review.css'); ?>">
</head>
<body>
<header class="bar">
	<a href="<?php echo $h($admin); ?>">&lsaquo; Admin</a>
	<span><?php echo $queue ? ($at === false ? '' : ($at + 1) . ' of ') . count($queue) . ' in the queue' : 'The queue is clear'; ?></span>
	<?php if ($said !== '') { ?><strong role="status"><?php echo $h($said); ?></strong><?php } ?>
	<?php if ($at !== false && ($skip = choosology_story_review_after($queue, $id)) !== null) { ?><a class="skip" href="<?php echo $h($self . '?id=' . $skip); ?>">Skip to the next &rsaquo;</a><?php } ?>
</header>
<?php
if ($story === null) { ?>
<main class="empty"><p><?php echo $id > 0 ? 'That story isn’t published, so it isn’t here to review.' : 'Nothing is waiting for review.'; ?></p></main>
</body></html>
	<?php
	exit;
}

$adv = $story['adv'];
$private = (string) $adv['avail'] === 'private';
$unasked = !$private && (string) $adv['labels_stated'] === '';
$marks = new ChoosologyStoryReviewMarks($story['findings']);
$number = array_flip(array_map('intval', array_column($story['screens'], 'id')));
$names = array();
foreach ($story['screens'] as $s) {
	$names[(int) $s['id']] = choosology_plain_text($s['name']);
}

/* The document first: marking it is what counts the places the panel links to. */
ob_start(); ?>
<main class="doc">
	<h1><?php echo $marks->in($h($title !== '' ? $title : 'Untitled')); ?></h1>
	<p class="by">#<?php echo $id; ?> by <?php echo $h($adv['user']); ?> · <?php echo count($story['screens']) === 1 ? '1 screen' : count($story['screens']) . ' screens'; ?> · <?php echo number_format(choosology_story_words($story['screens'])); ?> words · published <?php echo $h(substr((string) ($adv['published'] ?? $adv['created']), 0, 10)); ?> · <?php echo $h($adv['avail']); ?>
		· <a href="<?php echo $h(choosology_site_url('index.php') . '#/view/' . $id); ?>" target="_blank" rel="noopener">Play it</a></p>
	<?php if (($description = choosology_description_html($adv['description'] ?? '')) !== '') { ?><div class="about"><?php echo $marks->in($description); ?></div><?php } ?>
	<?php if (($tags = choosology_plain_text($adv['tags'])) !== '') { ?><p class="about">Tags: <?php echo $marks->in($h(str_replace(',', ', ', $tags))); ?></p><?php } ?>
	<?php foreach ($story['screens'] as $s) {
		$sid = (int) $s['id'];
		$body = choosology_screen_body_html($s['text']); ?>
	<section id="screen-<?php echo $sid; ?>">
		<h2><?php echo $number[$sid] + 1; ?><?php echo $names[$sid] !== '' ? ' · ' . $marks->in($h($names[$sid])) : ''; ?><?php echo (string) $sid === (string) $adv['begin'] ? ' <em>start</em>' : ''; ?></h2>
		<div class="words"><?php echo choosology_publish_check_screen_empty((string) $s['text']) ? '<p class="none">Nothing on this screen.</p>' : $marks->in($body); ?></div>
		<?php $choices = '';
		for ($i = 1; $i <= 8; $i++) {
			[$label, $to] = array_pad(explode(choosology_choice_delimiter(), (string) ($s['choice' . $i] ?? ''), 2), 2, '');
			$label = choosology_choice_label_html($label);
			if ($label !== '') {
				$choices .= '<li>' . $marks->in($label) . (isset($number[(int) $to]) ? ' <a href="#screen-' . (int) $to . '">' . ($number[(int) $to] + 1) . '</a>' : '') . '</li>';
			}
		}
		echo $choices !== '' ? '<ul class="choices">' . $choices . '</ul>' : ''; ?>
	</section>
	<?php } ?>
</main>
<?php $document = ob_get_clean();

/** The places a label's words were found, as links into the document. */
$places = static function (string $label) use ($marks): string {
	$n = $marks->count[$label] ?? 0;
	$out = '';
	for ($i = 1; $i <= min($n, 12); $i++) {
		$out .= ' <a href="#found-' . $label . '-' . $i . '">' . $i . '</a>';
	}
	return $out === '' ? '' : '<span class="found">Found:' . $out . ($n > 12 ? ' and ' . ($n - 12) . ' more' : '') . '</span>';
};
$categories = array_column($story['findings'], 'category');
$reports = array_filter(choosology_label_reports($db, $id), static fn(array $r): bool => in_array($r['state'], array('open', 'disputed'), true));
/** What readers have said about a label, with the screens they named. */
$readers = static function (string $label) use ($reports, $number): string {
	if (!isset($reports[$label])) {
		return '';
	}
	$on = '';
	foreach ($reports[$label]['screens'] as $sid) {
		$on .= isset($number[$sid]) ? ' <a href="#screen-' . $sid . '">' . ($number[$sid] + 1) . '</a>' : '';
	}
	return '<span class="found">Suggested by ' . ($reports[$label]['readers'] === 1 ? '1 reader' : $reports[$label]['readers'] . ' readers') . ($on !== '' ? ', on screen' . $on : '') . '</span>';
};
$keep = (string) $adv['avail'] === 'restricted';
?>
<div class="page">
<aside class="panel">
	<?php if ($error !== '') { ?><p class="error" role="alert"><?php echo $h($error); ?></p><?php } ?>
	<?php $told = choosology_story_reports_waiting($db, $id);
	if ($told) {
		$hidden = in_array(true, array_column($told, 'held'), true); ?>
	<form class="reported" method="post" action="<?php echo $h($self . '?id=' . $id); ?>">
		<h2>Reported for breaking the Terms</h2>
		<?php foreach ($told as $r) { ?>
		<p><b><?php echo $h($r['reader']); ?></b>, <?php echo $h($r['at']); ?><?php if (isset($number[$r['screen']])) { ?>, reading screen <a href="#screen-<?php echo $r['screen']; ?>"><?php echo $number[$r['screen']] + 1; ?></a><?php } ?><?php echo $r['note'] !== '' ? '<br>“' . nl2br($h($r['note'])) . '”' : ''; ?></p>
		<?php } ?>
		<input type="hidden" name="op" value="report">
		<?php if ($hidden) { ?>
		<p class="hint">Hidden from readers. Accept the story to bring it back and close this, or unpublish or delete it.</p>
		<?php } else { ?>
		<button type="submit" name="answer" value="hold">Hide it while I decide</button>
		<button type="submit" name="answer" value="close">Nothing wrong: close this</button>
		<?php } ?>
	</form>
	<?php } ?>
	<?php if ($private) { ?><p class="warn">Private: only people with its link can read it. It’s here because it was reported, or unpublished before.</p><?php } ?>
	<?php if ((int) $adv['review_hold'] === 1) { ?><p class="warn">Held: readers can’t find this until you decide.</p><?php } ?>
	<?php if ($adv['takedown_at'] !== null) { ?><p class="warn">Unpublished on <?php echo $h(substr((string) $adv['takedown_at'], 0, 10)); ?><?php echo $private ? ', and its author has made it Private' : ', and its author has published it again'; ?>. The note was: “<?php echo nl2br($h($adv['takedown_note'])); ?>”</p><?php } ?>
	<?php if ($adv['rereview_at'] !== null) { ?><p class="warn">Restricted. Its author asked for another look on <?php echo $h(substr((string) $adv['rereview_at'], 0, 10)); ?>.</p><?php } ?>
	<?php if (in_array('minor', $categories, true)) { ?><p class="warn">Explicit words, and someone who may be under 18.<?php echo $places('minor'); ?></p><?php } ?>
	<form method="post" action="<?php echo $h($self . '?id=' . $id); ?>">
	<?php if ($unasked) { ?>
		<h2>Themes and content</h2>
		<p class="hint">Nobody has labeled this. Check what applies; leaving them all empty says none of it does. The words marked in the story are only a guide.</p>
		<?php foreach (CHOOSOLOGY_CONTENT_LABELS as $label) {
			[$name, $about] = choosology_label_text($label); ?>
		<div class="label"><label title="<?php echo $h($about); ?>"><input type="checkbox" name="content_labels[]" value="<?php echo $label; ?>"<?php echo in_array($label, $chosen ?? choosology_labels_list($adv['content_labels']), true) ? ' checked' : ''; ?>> <?php echo $h($name); ?></label><?php echo $places($label) . $readers($label); ?></div>
		<?php } ?>
	<?php } else {
		$labels = choosology_labels_list($adv['content_labels']); ?>
		<h2>Its labels</h2>
		<?php if ($labels) { ?><ul class="own"><?php foreach ($labels as $label) { ?><li><?php echo $h(choosology_label_text($label)[0]) . $places($label); ?></li><?php } ?></ul><?php } ?>
		<p class="hint"><?php echo (string) $adv['labels_stated'] === 'unsaid' ? 'Its author would rather not say what else is in it.' : ($labels ? 'That’s everything, according to its author.' : 'None apply, according to its author.'); ?></p>
		<?php foreach (choosology_publish_check_to_warn($story['findings'], $labels) as $f) {
			if (isset($f['label'])) { ?><p class="label">Not labeled: <?php echo $h(choosology_label_text($f['label'])[0]) . $places($f['label']); ?></p><?php }
		} ?>
	<?php } ?>
	<?php $waiting = $unasked || (string) $adv['review_status'] === 'pending';
	if ($waiting) {
		$save = $unasked ? 'Save labels' : ($private ? 'Accept (stays Private)' : 'Accept'); ?>
		<div class="decide">
			<button type="submit" class="main" name="mode" value="<?php echo $keep ? 'accept_restricted' : 'accept'; ?>"><?php echo $save . ($keep ? ' (stays Restricted)' : ''); ?></button>
			<?php if (!$private) { ?><button type="submit" name="mode" value="<?php echo $keep ? 'accept' : 'accept_restricted'; ?>"><?php echo $save . ($keep ? ' and make it Public' : ', but make it Restricted'); ?></button><?php } ?>
		</div>
	<?php } elseif (!$reports && !$told) { ?><p class="hint">This one isn’t waiting for anything.</p><?php } ?>
		<details<?php echo $error !== '' && choosology_post('note') === '' ? ' open' : ''; ?>>
			<summary><?php echo $waiting ? 'Unpublish or delete…' : 'Unpublish…'; ?></summary>
			<label>Note to the author <textarea name="note" rows="3" maxlength="500"></textarea></label>
			<p class="hint"><b>Unpublish</b> gives it back to its author with nothing lost. If they publish it again, it waits here, out of sight, until you accept it.<?php echo $waiting ? ' <b>Delete</b> is for good.' : ''; ?></p>
			<div class="decide">
				<button type="submit" name="mode" value="unpublish">Unpublish and send the note</button>
				<?php if ($waiting) { ?><button type="submit" class="danger" name="mode" value="reject" onclick="return confirm('Delete this story for good and send its author your note?')">Delete and send the note</button><?php } ?>
			</div>
		</details>
	</form>
	<?php if (!$unasked) {
		foreach ($reports as $label => $r) { ?>
	<form class="settle" method="post" action="<?php echo $h($self . '?id=' . $id); ?>">
		<input type="hidden" name="op" value="settle"><input type="hidden" name="label" value="<?php echo $label; ?>">
		<p><b><?php echo $h(choosology_label_text($label)[0]); ?></b><?php echo $readers($label) . $places($label); ?></p>
		<p class="hint"><?php echo $r['state'] === 'disputed' ? 'Its author has said this doesn’t apply.' : ($label === 'explicit' ? 'Yours to decide.' : 'Its author hasn’t answered yet, so this can wait.'); ?></p>
		<button type="submit" name="applies" value="1">Add the label</button>
		<button type="submit" name="applies" value="0">It doesn’t apply</button>
	</form>
		<?php }
	} ?>
</aside>
<?php echo $document; ?>
</div>
</body>
</html>
