<?php
/**
 * "That experiment isn't available": shown for a story link that is
 * malformed, points at a story that does not exist or was removed, or at one
 * this visitor may not open (private, unpublished, held for review). The
 * reasons are not told apart, so the page never confirms that a private
 * story exists. A few public stories are suggested instead.
 */

require_once __DIR__ . '/choosology-core.php';

/**
 * Up to $limit random public stories that can be played, excluding $excludeId.
 *
 * 'pic' is the icon's thumbnail URL, or '' when there is none or its file is missing.
 *
 * @return list<array{id:int,title:string,user:string,pic:string}>
 */
function choosology_story_unavailable_suggestions(mysqli $db, int $excludeId = 0, int $limit = 3): array
{
	if (!function_exists('choosology_adventure_discovery_sql')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	$limit = max(1, min(6, $limit));
	$where = choosology_adventure_discovery_sql('a');
	$res = mysqli_query(
		$db,
		"SELECT a.id, a.title, a.user, a.pic FROM advs a
		 INNER JOIN advscreens s ON s.id = a.`begin` AND IFNULL(s.deleted, 0) NOT IN (1, '1')
		 WHERE $where AND a.id <> " . (int) $excludeId . "
		 ORDER BY RAND() LIMIT $limit"
	);
	$out = array();
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$title = trim(decode((string) ($row['title'] ?? ''), 1));
		$pic = '';
		$picId = trim((string) ($row['pic'] ?? ''));
		if ($picId !== '' && function_exists('getPicUrl') && function_exists('choosology_adv_pic_usable_for_display')
			&& choosology_adv_pic_usable_for_display($picId)) {
			$pic = getPicUrl($picId, true);
		}
		$out[] = array(
			'id' => (int) $row['id'],
			'title' => $title !== '' ? $title : 'Untitled experiment',
			'user' => (string) ($row['user'] ?? ''),
			'pic' => $pic,
		);
	}
	return $out;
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
	$storyUrl = function (int $id) use ($lite): string {
		return $lite && function_exists('choosology_lite_url')
			? choosology_lite_url('view.php?id=' . $id)
			: '#/view/' . $id;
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
		$html .= '<p>Try one of these instead:</p><ul class="story-unavailable-list">';
		/* Classic shows story icons when any suggestion has one (an empty frame
		   for the rest keeps the titles lined up); Lite stays text-only. */
		$withIcons = false;
		if (!$lite) {
			foreach ($suggestions as $s) {
				if ((string) ($s['pic'] ?? '') !== '') {
					$withIcons = true;
					break;
				}
			}
		}
		foreach ($suggestions as $s) {
			$href = $esc($storyUrl((int) $s['id']));
			$pic = (string) ($s['pic'] ?? '');
			$icon = '';
			if ($withIcons) {
				$icon = '<a class="story-unavailable-icon' . ($pic === '' ? ' is-empty' : '') . '" href="' . $href . '" tabindex="-1" aria-hidden="true">'
					. ($pic !== '' ? '<img src="' . $esc($pic) . '" alt="" loading="lazy" onerror="this.parentNode.classList.add(\'is-empty\'); this.remove();">' : '')
					. '</a>';
			}
			$html .= '<li' . ($icon !== '' ? ' class="has-icon"' : '') . '>' . $icon
				. '<span class="story-unavailable-pick"><a href="' . $href . '">' . $esc($s['title']) . '</a>'
				. ($s['user'] !== '' ? ' <span class="story-unavailable-by">by ' . $esc($s['user']) . '</span>' : '')
				. '</span></li>';
		}
		$html .= '</ul>';
	}
	$html .= '<p><a href="' . $esc($browseUrl) . '">Browse all experiments</a></p>';
	$html .= $lite ? '</fieldset>' : '</div>';
	return $html;
}
