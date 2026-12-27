<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/play-surface.php';

global $db;

$tryMode = isset($_GET['try']) && (string) $_GET['try'] === '1';
if ($tryMode) {
	require_once dirname(__DIR__) . '/lib/try-draft.php';
	if (choosology_try_visitor_is_logged_in()) {
		header('Location: ' . choosology_lite_url('index.php'));
		exit;
	}
	$draft = choosology_try_draft_get(true);
	$adv = $draft['adv'];
	$id = 0;
	$at = '';
	$begin = (string) ($adv['begin'] ?? '1');
	$sid = isset($_GET['screen']) ? (string) $_GET['screen'] : $begin;
	if (!isset($draft['screens'][$sid])) {
		$sid = $begin;
	}
	$screen = $draft['screens'][$sid];
	$from = isset($_GET['from']) ? (string) $_GET['from'] : '';
	$sessionUser = '';
} else {
require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
require_once dirname(__DIR__) . '/lib/label-reports.php';
require_once dirname(__DIR__) . '/lib/story-unavailable.php';
$sessionUser = (string) ($_SESSION['user'] ?? '');

/* Malformed, unknown, removed or not-yours links all get the same notice (and a 404). */
$liteUnavailable = function (int $id) use ($db, $sessionUser): void {
	http_response_code(404);
	choosology_lite_header(array('title' => t('reader.unavailable.title'), 'active' => 'browse'));
	echo choosology_story_unavailable_html('lite', choosology_story_unavailable_suggestions($db, $id), $sessionUser !== '');
	choosology_lite_footer();
	exit;
};

$idRaw = trim((string) ($_GET['id'] ?? ''));
/* A private story's link has a key in place of the number (lib/private-link.php). */
$key = choosology_get('key');
$byKey = choosology_private_link_open($db, $key);
if ($byKey > 0) {
	$idRaw = (string) $byKey;
}
if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw < 1) {
	$liteUnavailable(0);
}
$id = (int) $idRaw;

$advRows = runquery_assoc("SELECT * FROM advs WHERE id = '$id' LIMIT 1");
$adv = is_array($advRows) && $advRows ? $advRows[0] : null;
/* Something this reader hides or wants to know about first: a notice in place of the story. */
$headsUp = $adv ? choosology_labels_heads_up($adv, $sessionUser) : null;
if ($headsUp !== null && ($headsUp['explicit'] || choosology_adventure_can_view($adv, $sessionUser))) {
	$title = choosology_plain_text($adv['title']);
	choosology_lite_header(array('title' => $title, 'active' => 'browse'));
	echo choosology_labels_heads_up_html($headsUp, $id, $title, 'lite');
	choosology_lite_footer();
	exit;
}
if (!$adv || !choosology_adventure_can_view($adv, $sessionUser)) {
	$liteUnavailable($id);
}
/* How this story's own links name it: by the key it was opened with, while that is what opens it. */
$at = $byKey > 0 && choosology_private_link_works($adv) ? 'key=' . $key : 'id=' . $id;

$begin = (int) ($adv['begin'] ?? 0);
$from = isset($_GET['from']) ? (int) $_GET['from'] : 0;

/* A screen that is not part of this story (or was deleted) falls back to the start. */
$screen = null;
$sid = isset($_GET['screen']) && ctype_digit((string) $_GET['screen']) ? (int) $_GET['screen'] : 0;
if ($sid > 0) {
	$screenRows = runquery_assoc("SELECT * FROM advscreens WHERE id = '$sid' AND advused = '$id' AND IFNULL(deleted,0) NOT IN (1, '1') LIMIT 1");
	$screen = is_array($screenRows) && $screenRows ? $screenRows[0] : null;
}
if (!$screen) {
	$sid = $begin;
	$screenRows = $begin > 0 ? runquery_assoc("SELECT * FROM advscreens WHERE id = '$begin' AND advused = '$id' LIMIT 1") : false;
	$screen = is_array($screenRows) && $screenRows ? $screenRows[0] : null;
	if (!$screen) {
		$liteUnavailable($id);
	}
	$from = 0;
	unset($_GET['screen']);
}

/* Play start once per adv per session when on begin; an author's own preview never counts. */
require_once dirname(__DIR__) . '/lib/story-preview.php';
$isAuthorPreview = choosology_story_is_author_preview($adv, $sessionUser);
$isBeginLoad = !isset($_GET['screen']) || (string) ($_GET['screen'] ?? '') === (string) $begin
	|| $from === $begin; /* a choice taken on Home: its first page was read there */
if ($isBeginLoad && !$isAuthorPreview) {
	if (!isset($_SESSION['play_counted']) || !is_array($_SESSION['play_counted'])) {
		$_SESSION['play_counted'] = array();
	}
	if (empty($_SESSION['play_counted'][$id])) {
		$_SESSION['play_counted'][$id] = 1;
		require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';
		if (function_exists('choosology_adv_record_play_start')) {
			choosology_adv_record_play_start($db, $id);
		}
	}
}
}

$title = choosology_plain_text($adv['title'] ?? '');
if ($title === '') {
	$title = t('reader.view.untitled', array('id' => $id));
}
$owner = (string) ($adv['user'] ?? '');
$read = choosology_adv_reading_presentation($adv, $screen);
if (trim(strip_tags($read['title_html'])) === '') {
	$read['title_html'] = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
}

$text = choosology_screen_body_html($screen['text'] ?? '');
$text = choosology_lite_constrain_html_images($text);

$delim = choosology_choice_delimiter();
$choices = array();
for ($i = 1; $i <= 8; $i++) {
	$raw = (string) ($screen['choice' . $i] ?? '');
	if ($raw === '') {
		continue;
	}
	$parts = explode($delim, $raw);
	if (empty($parts[0]) || empty($parts[1])) {
		continue;
	}
	if ((string) $parts[1] === (string) $begin) {
		continue;
	}
	$choices[] = array(
		'label' => choosology_choice_label_html($parts[0]),
		'target' => (int) $parts[1],
	);
}

$isEnding = $choices === array() || choosology_screen_is_ending($screen, $begin);

$iconHtml = '';
if (!empty($adv['pic']) && function_exists('choosology_adv_pic_usable_for_display') && choosology_adv_pic_usable_for_display($adv['pic'])) {
	$pu = getPicUrl($adv['pic'], true);
	if ($pu !== '') {
		$iconHtml = '<img src="' . htmlspecialchars($pu, ENT_QUOTES, 'UTF-8') . '" alt="" width="64" height="64" loading="lazy" style="max-width:64px;height:auto;vertical-align:middle;margin-right:0.5rem;">';
	}
}

if (!empty($tryMode)) {
	$writeUrl = choosology_lite_url('screen.php?try=1&screen=' . (int) $sid);
	$startUrl = choosology_lite_url('view.php?try=1');
	$returnUrl = ($from !== '' && $from !== '0')
		? choosology_lite_url('view.php?try=1&screen=' . rawurlencode((string) $from))
		: '';
} else {
$writeUrl = choosology_lite_url('screen.php?id=' . $id . '&screen=' . (int) $sid);
$startUrl = choosology_lite_url('view.php?' . $at);
$returnUrl = $from > 0
	? choosology_lite_url('view.php?' . $at . '&screen=' . $from)
	: '';
}

$guideNext = 'view.php?' . $at;
if (isset($_GET['screen'])) {
	$guideNext .= '&screen=' . $sid;
}
if ($from > 0) {
	$guideNext .= '&from=' . $from;
}

require_once dirname(__DIR__) . '/lib/share-helpers.php';
$headHtml = '';
$shareHtml = '';
$followHtml = '';
if (empty($tryMode)) {
	require_once dirname(__DIR__) . '/lib/follow-helpers.php';
	$followHtml = choosology_follow_button_html($db, $sessionUser, $owner, 'lite', '', $guideNext);
	$headHtml = choosology_preview_meta_html(choosology_story_preview_meta($adv, (int) $id));
	/* Shared links are Lite's, for link previews. On a computer the reader goes on to Classic. */
	if (!isset($_GET['screen'])) {
		$headHtml .= choosology_lite_shared_link_html($db, strncmp($at, 'key=', 4) === 0 ? $key : (string) $id);
	}
	if ((string) $adv['avail'] === 'private') {
		$headHtml .= '<meta name="robots" content="noindex">' . "\n";
	}
	/* A private story's link is for its author to hand out. */
	$privateUrl = $isAuthorPreview ? choosology_private_link_url($db, $adv) : '';
	if (choosology_story_is_shareable($adv) || $privateUrl !== '') {
		$shareHtml = choosology_share_button_html((int) $id, $title, 'lite-share', $privateUrl);
	}
}
/* Reading your own story isn't browsing. */
choosology_lite_header(array('title' => $title, 'active' => $isAuthorPreview || !empty($tryMode) ? '' : 'browse', 'head_html' => $headHtml, 'own_h1' => true, 'help' => 'view', 'guide_next' => $guideNext));
choosology_lite_guide_panel('view', $guideNext);
?>
<div class="lite-read" style="<?php echo htmlspecialchars($read['background'], ENT_QUOTES, 'UTF-8'); ?>">
	<article class="lite-read-sheet" style="<?php echo htmlspecialchars($read['panel'], ENT_QUOTES, 'UTF-8'); ?>">
		<?php
		if (empty($tryMode)) {
			require_once dirname(__DIR__) . '/lib/story-preview.php';
			echo choosology_story_preview_html($adv, $sessionUser, $writeUrl, 'lite');
		} else {
			echo '<p class="lite-preview"><a class="lite-preview-edit" href="' . htmlspecialchars($writeUrl, ENT_QUOTES, 'UTF-8') . '">' . th('reader.preview.write_screen') . '</a></p>';
		}
		?>
		<header class="lite-read-head">
			<?php echo $iconHtml; ?>
			<h1 class="lite-read-title"<?php echo $read['title'] !== '' ? ' style="' . htmlspecialchars($read['title'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>><?php echo $read['title_html']; ?></h1>
			<p class="lite-read-meta">
				<?php if (!empty($tryMode)) { ?>
				<?php echo th('reader.view.meta_try_lite', array(), array('author' => choosology_author_byline_html($owner, 'lite'))); ?>
				<?php } else { ?>
				<?php echo th('reader.view.meta_lite', array('id' => (int) $id), array('author' => choosology_author_byline_html($owner, 'lite'))); ?>
				<?php
				if (!function_exists('choosology_story_metrics_text')) {
					require_once dirname(__DIR__) . '/lib/story-metrics.php';
				}
				$liteReadTime = choosology_story_metrics_html($adv, 'lite');
				if ($liteReadTime !== '') {
					$liteReadTime .= choosology_hint_html(choosology_story_metrics_hint_text($adv));
				}
				if ($liteReadTime !== '') { ?>· <?php echo $liteReadTime; ?><?php } ?>
				<?php if ($shareHtml !== '') { ?>· <?php echo $shareHtml; ?><?php } ?>
				<?php if (!empty($isAuthorPreview)) {
					/* Author only: the text map, and the to-do list on the same page. */
					if (!function_exists('choosology_clipboard_open_todo_counts')) {
						require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';
					}
					$liteTodoOpen = choosology_clipboard_open_todo_counts($db, $sessionUser)[(int) $id] ?? 0;
					?>· <a href="<?php echo htmlspecialchars(choosology_lite_url('write.php?id=' . $id), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('write.screen.side'); ?></a>
				· <a href="<?php echo htmlspecialchars(choosology_lite_url('comments.php?id=' . (int) $id), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('reader.view.comments_link', array('n' => (int) choosology_db_value($db, 'SELECT COUNT(*) FROM comments WHERE whichboard = ? AND removed < 2', array('adv' . (int) $id)))); ?></a>
				· <a href="<?php echo htmlspecialchars(choosology_lite_url('story-todos.php?id=' . $id), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('reader.view.todos_link', array('count' => $liteTodoOpen)); ?></a>
				<?php } ?>
				<?php } ?>
			</p>
			<?php echo empty($tryMode) ? choosology_story_labels_html($adv) . choosology_label_suggest_html($db, $adv, $sessionUser, 'lite', (int) $sid) : ''; ?>
			<?php echo $followHtml; ?>
		</header>
		<div class="lite-read-text adv-play-text"<?php echo $read['text'] !== '' ? ' style="' . htmlspecialchars($read['text'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
			<?php echo $text; ?>
		</div>

		<?php
		$isTerminal = ($isEnding && $choices === array());
		if (!function_exists('choosology_choice_blind_on')) {
			require_once dirname(__DIR__) . '/lib/choice-blind.php';
		}
		/* The author can turn the choice blind off; the panel then starts open. */
		$blindOn = empty($tryMode) ? (choosology_choice_blind_on($adv) && empty($isAuthorPreview)) : true;
		/* Coming back from the rating form: keep the end screen open. */
		if (isset($_GET['rated'])) {
			$blindOn = false;
		}
		?>
		<details class="lite-choices-reveal lite-read-choices<?php echo $isTerminal ? ' lite-choices-reveal--ending' : ''; ?><?php echo $blindOn ? '' : ' lite-choices-reveal--open'; ?>"<?php echo $blindOn ? '' : ' open'; ?>>
			<summary class="lite-choices-summary lite-read-summary">
				<span class="lite-choices-summary-label"><?php echo th('reader.choices.reveal'); ?></span>
				<span class="lite-choices-summary-cue" aria-hidden="true">&#9662;</span>
			</summary>
			<div class="lite-choices-body">
				<?php if ($isTerminal) {
					if (!empty($tryMode)) {
						echo choosology_try_ending_html('lite');
					} else {
						echo choosology_lite_ending_panel_html($db, $id, $sid);
					}
				} else { ?>
					<div class="lite-read-choice-list" role="navigation" aria-label="<?php echo ta('reader.choices.label'); ?>">
						<?php foreach ($choices as $idx => $c) {
							if (!empty($tryMode)) {
								$href = choosology_lite_url('view.php?try=1&screen=' . (int) $c['target'] . '&from=' . rawurlencode((string) $sid));
							} else {
								$href = choosology_lite_url('view.php?' . $at . '&screen=' . (int) $c['target'] . '&from=' . $sid);
							}
							?>
							<a class="lite-read-choice" href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $read['choice'] !== '' ? ' style="' . htmlspecialchars($read['choice'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
								<?php echo ($idx + 1) . '. ' . $c['label']; ?>
							</a>
						<?php } ?>
					</div>
					<?php require_once dirname(__DIR__) . '/lib/story-loops.php';
					if (empty($tryMode) && choosology_loop_arrive($db, (int) $id, (int) $from, (int) $sid)) {
						echo choosology_loop_panel_html($db, (int) $id, (int) $sid, (int) $from, 'lite');
					}
				} ?>
			</div>
		</details>

		<p class="lite-btn-row lite-read-nav">
			<?php if (choosology_play_show_start_over($sid, $begin)) { ?>
			<a class="lite-btn lite-start-over" href="<?php echo htmlspecialchars($startUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('reader.nav.start_over'); ?></a>
			<?php } ?>
			<?php if ($returnUrl !== '') { ?>
				<a class="lite-btn" href="<?php echo htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('reader.nav.previous'); ?></a>
			<?php } ?>
			<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('browse.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('reader.nav.back_to_browse'); ?></a>
		</p>
	</article>
</div>
<?php echo choosology_i18n_script_html(array('reader')); ?>
<script src="<?php echo htmlspecialchars(choosology_site_url(choosology_asset('scripts/i18n.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars(choosology_site_url(choosology_asset('lite/play.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<?php
if ($shareHtml !== '') {
	echo '<script src="' . htmlspecialchars(choosology_site_url(choosology_asset('scripts/share-story.js')), ENT_QUOTES, 'UTF-8') . '"></script>';
}
choosology_lite_footer();
