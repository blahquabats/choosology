<?php
/**
 * "That experiment isn't available": shown for a story link that is
 * malformed, points at a story that does not exist or was removed, or at one
 * this visitor may not open (private, unpublished, held for review). The
 * reasons are not told apart, so the page never confirms that a private
 * story exists. A few public stories are suggested instead.
 */

require_once __DIR__ . '/i18n.php';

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
		? '<fieldset class="lite-panel story-unavailable" role="status"><legend>' . th('reader.unavailable.title') . '</legend>'
		: '<div class="story-unavailable" role="status"><p class="story-unavailable-pill">' . th('reader.unavailable.pill') . '</p>';
	$html .= $lite
		? '<p><strong>' . th('reader.unavailable.heading') . '</strong></p>'
		: '<h2 class="story-unavailable-title">' . th('reader.unavailable.heading') . '</h2>';
	$html .= '<p>' . th('reader.unavailable.reasons') . '</p>';
	if (!$signedIn) {
		if ($lite && function_exists('choosology_lite_url')) {
			$html .= '<p>' . th('reader.unavailable.yours_lite', array(), array(
				'link_start' => '<a href="' . $esc(choosology_lite_url('login.php')) . '">',
				'link_end' => '</a>',
			)) . '</p>';
		} else {
			$html .= '<p>' . th('reader.unavailable.yours_classic') . '</p>';
		}
	}
	if ($suggestions) {
		$html .= '<p>' . th('reader.unavailable.try_instead') . '</p>' . choosology_story_picks_html($suggestions, $surface);
	}
	$html .= '<p><a href="' . $esc($browseUrl) . '">' . th('reader.unavailable.browse_all') . '</a></p>';
	$html .= $lite ? '</fieldset>' : '</div>';
	return $html;
}
