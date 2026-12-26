<?php
/**
 * Stories with no ending: every path circles back ("Looping", lib/story-metrics.php). Ratings and
 * comments live at the endings, so these offer them once the reader has come full circle: a choice
 * brought them to a screen they had already been through, and they have seen at least half of the
 * screens a reader can get to, or everything there is to reach from where they are. Kept for the visit, in the session. Going back and starting over are
 * not coming full circle, but what was seen before still counts.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/ending-helpers.php';

const CHOOSOLOGY_LOOP_PATH_MAX = 300;

/**
 * Pure: the reader's way so far, after arriving at $to by a choice on $from (0 = opened, started
 * over or refreshed), and whether that closed a circle.
 *
 * @param list<int> $path screens in the order they were reached
 * @return array{path:list<int>,closed:bool}
 */
function choosology_loop_step(array $path, int $from, int $to): array
{
	if ($from <= 0 || $from === $to) {
		/* The same screen again (a refresh), or a fresh start. */
		$path = $path && end($path) === $to ? array_slice($path, 0, -1) : array();
	} else {
		/* Up to the screen the choice was on: whatever came after it was gone back over. */
		$at = array_keys($path, $from, true);
		$path = $at ? array_slice($path, 0, end($at) + 1) : array($from);
	}
	$closed = in_array($to, $path, true);
	$path[] = $to;
	return array('path' => array_slice($path, -CHOOSOLOGY_LOOP_PATH_MAX), 'closed' => $closed);
}

/** Whether a reader can never reach an ending of this story. $map: choosology_adventure_map(). */
function choosology_story_is_looping(mysqli $db, int $advid, ?array $map = null): bool
{
	return !in_array(true, choosology_adventure_endings($db, $advid, $map), true);
}

/**
 * Pure: whether at least half of the screens in reach have been seen, or nothing new is left to
 * reach from $here (a small loop with no way out).
 *
 * @param array<int,mixed> $seen by screen id
 * @param array{begin:string,screens:array<int,array<string,mixed>>,reach:array<int,true>} $map choosology_adventure_map()
 */
function choosology_loop_seen_enough(array $seen, array $map, int $here): bool
{
	return 2 * count(array_intersect_key($map['reach'], $seen)) >= count($map['reach'])
		|| !array_diff_key(choosology_screens_within_reach($map['screens'], $here, (int) $map['begin']), $seen);
}

/** A reader arrives at a screen that has choices. True when this is where to offer rating and comments. */
function choosology_loop_arrive(mysqli $db, int $advid, int $from, int $to): bool
{
	$step = choosology_loop_step((array) ($_SESSION['story_path'][$advid] ?? array()), $from, $to);
	$seen = array_filter(array($from => 1, $to => 1), 'boolval', ARRAY_FILTER_USE_KEY) + (array) ($_SESSION['story_seen'][$advid] ?? array());
	/* One story at a time is enough. */
	$_SESSION['story_path'] = array($advid => $step['path']);
	$_SESSION['story_seen'] = array($advid => $seen);
	if (!$step['closed']) {
		return false;
	}
	$map = choosology_adventure_map($db, $advid);
	if (!choosology_story_is_looping($db, $advid, $map) || (!choosology_loop_closed($advid) && !choosology_loop_seen_enough($seen, $map, $to))) {
		return false;
	}
	$_SESSION['looped'][$advid] = 1;
	return true;
}

/** Whether this visit has come full circle in a story without an ending. */
function choosology_loop_closed(int $advid): bool
{
	return !empty($_SESSION['looped'][$advid]);
}

/** Rating and comments, under the choices of the screen where the circle closed. */
function choosology_loop_panel_html(mysqli $db, int $advid, int $screen, int $from, string $surface): string
{
	$note = th('reader.loop.note');
	$label = ta('reader.loop.label');
	if ($surface === 'lite') {
		require_once __DIR__ . '/rating-helpers.php';
		require_once __DIR__ . '/comment-box.php';
		return '<div class="lite-ending" role="group" aria-label="' . $label . '"><p>' . $note . '</p>'
			. choosology_lite_rating_form_html($db, $advid, $screen, $from)
			. choosology_comments_at_ending_html($db, $advid, 0)
			. '<p><a href="' . htmlspecialchars(choosology_lite_url('comments.php?id=' . $advid), ENT_QUOTES, 'UTF-8') . '">' . th('reader.ending.comments_lite') . '</a></p></div>';
	}
	require_once __DIR__ . '/restricted-helpers.php';
	$user = (string) ($_SESSION['user'] ?? '');
	$own = $user !== '' && choosology_ending_viewer_is_author($db, $advid, $user);
	return '<div class="loop-panel" role="group" aria-label="' . $label . '"><p class="ending-panel-lede">' . $note . '</p>'
		. '<div class="ending-panel-rate"><p class="ending-panel-rate-label">' . th($own ? 'reader.ending.rate_prompt_author' : 'reader.ending.rate_prompt') . '</p>' . assembleRating($advid, false) . '</div>'
		. choosology_comments_box_html($db, array('adv', $advid), 0, $user, choosology_restricted_is_admin(), t('messages.comments.heading')) . '</div>';
}
