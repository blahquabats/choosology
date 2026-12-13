<?php
/**
 * "That experiment isn't available": shown for a story link that is
 * malformed, points at a story that does not exist or was removed, or at one
 * this visitor may not open (private, unpublished, held for review). The
 * reasons are not told apart, so the page never confirms that a private
 * story exists. A few public stories are suggested instead.
 */

require_once __DIR__ . '/story-suggestions.php';

/**
 * Up to $limit random public stories that can be played, excluding $excludeId.
 *
 * @return list<array{id:int,title:string,user:string,pic:string}>
 */
function choosology_story_unavailable_suggestions(mysqli $db, int $excludeId = 0, int $limit = 3): array
{
	return choosology_story_suggestions($db, array($excludeId), $limit);
}

/**
 * The notice for Classic ('classic', inside the view window) or Lite ('lite').
 *
 * @param list<array{id:int,title:string,user:string,pic?:string}> $suggestions
 */
function choosology_story_unavailable_html(string $surface, array $suggestions, bool $signedIn): string
{
	$lite = $surface === 'lite';
	$esc = function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$browseUrl = $lite && function_exists('choosology_lite_url') ? choosology_lite_url('browse.php') : '#/browse';

	$html = $lite
		? '<fieldset class="lite-panel story-unavailable" role="status"><legend>Not available</legend>'
		: '<div class="story-unavailable" role="status"><p class="story-unavailable-pill">NOT AVAILABLE</p>';
	$html .= $lite ? '<p><strong>That experiment isn\'t available.</strong></p>' : '<h2 class="story-unavailable-title">That experiment isn\'t available.</h2>';
	$html .= '<p>The link may be mistyped or out of date, or the experiment may have been taken down or made private.</p>';
	if (!$signedIn) {
		if ($lite && function_exists('choosology_lite_url')) {
			$html .= '<p>If it\'s yours, <a href="' . $esc(choosology_lite_url('login.php')) . '">sign in</a> to open it.</p>';
		} else {
			$html .= '<p>If it\'s yours, sign in (top right) to open it.</p>';
		}
	}
	if ($suggestions) {
		$html .= '<p>Try one of these instead:</p>' . choosology_story_picks_html($suggestions, $surface);
	}
	$html .= '<p><a href="' . $esc($browseUrl) . '">Browse all experiments</a></p>';
	$html .= $lite ? '</fieldset>' : '</div>';
	return $html;
}
