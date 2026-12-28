<?php
/** Classic's Browse lists (searchadv.php): rows of small cards, their toolbar and the General Survey. */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';

/** One General Survey column: its heading with "see more...", then the first few experiments. */
function buildColumn($which, $title, array $cards)
{
    return "<div class='columntitle'>" . htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8')
        . browseSeeMoreButton($which, 1, th('browse.browse.see_more_col')) . "</div>"
        . buildCardColumn($cards);
}

/** A button that loads a Browse list (scripts/browse.js). Never a link to "#": that is the Home page. */
function browseSeeMoreButton($which, $page, $labelHtml)
{
    return "<button type='button' class='seemore' data-which='" . htmlspecialchars((string) $which, ENT_QUOTES, 'UTF-8') . "' data-page='" . (int) $page . "'>" . $labelHtml . "</button>";
}

/** Small cards, one under the other (rows from choosology_story_cards_details()). */
function buildCardColumn(array $cards)
{
    global $name;
    $out = "";
    foreach ($cards as $card) {
        $out .= buildMiniFlag($card, $name, true);
    }
    return $out;
}

/** What a Browse list may show: findable stories, narrowed by the list's own condition. */
function browseWhere($where)
{
    return choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a') . ($where ? " AND " . $where : "");
}

/** Part of a Browse list, ready for choosology_story_cards_details(). */
function browseRows($where, $orderby, $begin, $count)
{
    global $db;
    return choosology_story_card_rows($db, browseWhere($where), "ORDER BY $orderby LIMIT " . (int) $begin . "," . (int) $count);
}

/**
 * The toolbar over a Browse list: its title, "1–12 of 175", previous and next.
 */
function buildBrowseToolbarHtml($which, $title, $where, $begin, $count, $page)
{
    global $db;
    $total = (int) choosology_db_value($db, "SELECT COUNT(*) FROM advs a INNER JOIN advscreens s ON s.id = a.`begin` WHERE " . browseWhere($where));
    $end = min($total, $begin + $count);
    $start = min($begin + 1, $end);

    if ($total === 0) {
        $rangeHtml = '<span class="columntitle-range">' . th('browse.browse.no_results') . '</span>';
    } else {
        $rangeHtml = '<span class="columntitle-range">' . th('browse.browse.range_short', array('start' => $start, 'end' => $end, 'total' => $total)) . '</span>';
    }

    $prevLink = $page > 1 ? browseSeeMoreButton($which, $page - 1, th('browse.browse.previous')) : "";
    $nextLink = $end < $total ? browseSeeMoreButton($which, $page + 1, th('browse.browse.next')) : "";

    return "<div class=\"columntitle columntitle--unified\" role=\"toolbar\" aria-label=\"" . ta('browse.browse.nav_label') . "\"><span class=\"columntitle-cluster\"><span class=\"columntitle-label\">"
        . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</span>" . $rangeHtml . "</span><span class=\"columntitle-navcluster\">" . $prevLink . $nextLink . "</span></div>";
}

/** One page of a Browse list: the toolbar and three columns of $limit cards, split by "!@!@!". */
function buildBrowseList($which, $title, $where, $orderby, $limit, $page)
{
    global $db;
    $count = $limit * 3;
    $begin = $count * ($page - 1);
    $cards = choosology_story_cards_details($db, browseRows($where, $orderby, $begin, $count));
    $parts = array(buildBrowseToolbarHtml($which, $title, $where, $begin, $count, $page));
    for ($column = 0; $column < 3; $column++) {
        $parts[] = buildCardColumn(array_slice($cards, $column * $limit, $limit));
    }
    return implode("!@!@!", $parts);
}

/** The General Survey: the start of three lists, looked up together. $lists: which => title, where, orderby. */
function buildBrowseSurvey(array $lists, $limit)
{
    global $db;
    $rows = array();
    $sizes = array();
    foreach ($lists as $which => $list) {
        $found = browseRows($list['where'], $list['orderby'], 0, $limit);
        $sizes[$which] = count($found);
        $rows = array_merge($rows, $found);
    }
    $cards = choosology_story_cards_details($db, $rows);
    $parts = array();
    foreach ($lists as $which => $list) {
        $parts[] = buildColumn($which, $list['title'], array_splice($cards, 0, $sizes[$which]));
    }
    return implode("!@!@!", $parts);
}
