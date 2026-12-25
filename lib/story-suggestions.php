<?php
/**
 * Story suggestions: a short list of other public stories, shown on the
 * "That experiment isn't available" notice and at end screens.
 */

require_once __DIR__ . '/choosology-core.php';

/**
 * Random public, playable stories.
 * 'pic' is the icon's thumbnail URL, or '' when there is none or its file is missing.
 *
 * @param list<int> $excludeIds
 * @return list<array{id:int,title:string,user:string,pic:string}>
 */
function choosology_story_suggestions(mysqli $db, array $excludeIds = array(), int $limit = 3, string $author = ''): array
{
	if (!function_exists('choosology_adventure_discovery_sql')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	$limit = max(1, min(6, $limit));
	$where = choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a');
	$ids = array_values(array_filter(array_map('intval', $excludeIds), function ($v) {
		return $v > 0;
	}));
	if ($ids) {
		$where .= ' AND a.id NOT IN (' . implode(',', $ids) . ')';
	}
	if ($author !== '') {
		$where .= " AND a.user = '" . mysqli_real_escape_string($db, $author) . "'";
	}
	$res = mysqli_query(
		$db,
		"SELECT a.id, a.title, a.user, a.pic FROM advs a
		 INNER JOIN advscreens s ON s.id = a.`begin` AND IFNULL(s.deleted, 0) NOT IN (1, '1')
		 WHERE $where
		 ORDER BY RAND() LIMIT $limit"
	);
	$out = array();
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$title = choosology_plain_text($row['title'] ?? '');
		$pic = '';
		$picId = trim((string) ($row['pic'] ?? ''));
		if ($picId !== '' && function_exists('getPicUrl') && function_exists('choosology_adv_pic_usable_for_display')
			&& choosology_adv_pic_usable_for_display($picId)) {
			$pic = getPicUrl($picId, true);
		}
		$out[] = array(
			'id' => (int) $row['id'],
			'title' => $title !== '' ? $title : t('reader.suggest.untitled'),
			'user' => (string) ($row['user'] ?? ''),
			'pic' => $pic,
		);
	}
	return $out;
}

/**
 * For an end screen: up to $limit other stories by the same author, topped up
 * with random public stories when the author has fewer.
 *
 * @return array{author:list<array>,other:list<array>}
 */
function choosology_story_end_suggestions(mysqli $db, int $advid, string $author, int $limit = 3): array
{
	$byAuthor = $author !== '' ? choosology_story_suggestions($db, array($advid), $limit, $author) : array();
	$other = array();
	if (count($byAuthor) < $limit) {
		$skip = array($advid);
		foreach ($byAuthor as $s) {
			$skip[] = (int) $s['id'];
		}
		$other = choosology_story_suggestions($db, $skip, $limit - count($byAuthor));
	}
	return array('author' => $byAuthor, 'other' => $other);
}

/**
 * The list itself. Classic ('classic') shows story icons when any pick has
 * one, with an empty frame for the rest so titles line up; Lite stays text-only.
 *
 * @param list<array{id:int,title:string,user:string,pic?:string}> $picks
 */
function choosology_story_picks_html(array $picks, string $surface, bool $showAuthor = true): string
{
	if (!$picks) {
		return '';
	}
	$lite = $surface === 'lite';
	$esc = function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$withIcons = false;
	if (!$lite) {
		foreach ($picks as $s) {
			if ((string) ($s['pic'] ?? '') !== '') {
				$withIcons = true;
				break;
			}
		}
	}
	$html = '<ul class="story-picks' . ($withIcons ? ' story-picks--icons' : '') . '">';
	foreach ($picks as $s) {
		$href = $esc($lite && function_exists('choosology_lite_url')
			? choosology_lite_url('view.php?id=' . (int) $s['id'])
			: '#/view/' . (int) $s['id']);
		$pic = (string) ($s['pic'] ?? '');
		$icon = '';
		if ($withIcons) {
			$icon = '<a class="story-picks-icon' . ($pic === '' ? ' is-empty' : '') . '" href="' . $href . '" tabindex="-1" aria-hidden="true">'
				. ($pic !== '' ? '<img src="' . $esc($pic) . '" alt="" loading="lazy" onerror="this.parentNode.classList.add(\'is-empty\'); this.remove();">' : '')
				. '</a>';
		}
		$html .= '<li>' . $icon
			. '<span class="story-picks-text"><a href="' . $href . '">' . $esc((string) $s['title']) . '</a>'
			. ($showAuthor && (string) $s['user'] !== '' ? ' <span class="story-picks-by">' . th('reader.suggest.by', array('author' => (string) $s['user'])) . '</span>' : '')
			. '</span></li>';
	}
	return $html . '</ul>';
}

/**
 * The "more to read" block for an end screen, in Classic or Lite.
 */
function choosology_story_end_suggestions_html(mysqli $db, int $advid, string $author, string $surface): string
{
	$sets = choosology_story_end_suggestions($db, $advid, $author);
	if (!$sets['author'] && !$sets['other']) {
		return '';
	}
	$lite = $surface === 'lite';
	$esc = function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$label = function (string $text) use ($lite, $esc): string {
		return $lite ? '<p><strong>' . $esc($text) . '</strong></p>' : '<p class="ending-panel-rate-label">' . $esc($text) . '</p>';
	};
	$html = '<div class="ending-panel-more">';
	if ($sets['author']) {
		$html .= $label(t('reader.suggest.more_by', array('author' => $author)));
		$html .= choosology_story_picks_html($sets['author'], $surface, false);
	}
	if ($sets['other']) {
		$html .= $label(t($sets['author'] ? 'reader.suggest.or_try' : 'reader.suggest.try'));
		$html .= choosology_story_picks_html($sets['other'], $surface, true);
	}
	return $html . '</div>';
}

/**
 * Owner of a story, for the end-screen suggestions.
 */
function choosology_story_author(mysqli $db, int $advid): string
{
	$res = mysqli_query($db, 'SELECT user FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$row = $res ? mysqli_fetch_assoc($res) : null;
	return is_array($row) ? (string) ($row['user'] ?? '') : '';
}
