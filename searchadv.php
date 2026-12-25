<?php
/**
 * Browse search (Classic browse.php): the type-ahead title list and the
 * column views. Every value from the request is reduced to a known mode, a
 * clamped number or an escaped search term before it reaches SQL.
 */
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once("connect.php");
require_once("auxfuncs.php");
if (!function_exists('choosology_adventure_discovery_sql')) {
    require_once __DIR__ . '/lib/adventure-review-helpers.php';
}

/** Text the visitor typed, trimmed ('' for anything but a string). */
function choosology_browse_raw_param($value): string
{
    return is_string($value) ? trim($value) : '';
}

/** Rows per column: browse asks for 4; never let a request ask for more than 20. */
function choosology_browse_limit($value): int
{
    $n = (int) $value;
    return $n < 1 ? 4 : min($n, 20);
}

/* Suggestions while typing: links to the experiments, then the full search. */
if (isset($_POST['searchval']))
{
    $term = choosology_browse_raw_param($_POST['searchval']);
    $where = choosology_title_search_sql($db, $term);
    $found = choosology_db_all($db, "SELECT a.id, a.title FROM advs a INNER JOIN advscreens s ON s.id = a.`begin`
        WHERE $where AND " . choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a') . " ORDER BY " . choosology_title_search_sql($db, $term, 'a', true) . " DESC, " . choosology_title_plain_sql('a') . ", a.id LIMIT 11");
    foreach (array_slice($found, 0, 10) as $p)
    {
        $plain = choosology_title_text($p['title']);
        if ($plain === '') $plain = t('browse.card.untitled', array('id' => (int) $p['id']));
        echo "<a class='ajaxsearchresult' href='#/view/" . (int) $p['id'] . "'>" . htmlspecialchars($plain, ENT_QUOTES, 'UTF-8') . "</a>";
    }
    if (count($found) > 10) echo "<button type='button' class='ajaxsearchresult' data-browse-all='1'>" . th('browse.browse.see_all') . "</button>";
    if (!$found) echo "<p class='ajaxsearchresult'>" . th('browse.browse.no_matches') . "</p>";
}

if (isset($_POST['which']))
{
    $which = is_string($_POST['which']) ? $_POST['which'] : '';
    $lists = array(
        'rp' => array(
            'title' => t('browse.browse.col_recently_published'),
            'where' => "",
            'orderby' => "COALESCE(a.published, a.created) desc, a.id desc",
        ),
        'tr' => array(
            'title' => t('browse.browse.col_top_rated'),
            'where' => "a.rating != 'NA' and a.rating != '' and " . choosology_top_rated_min_sql('a'),
            'orderby' => "CAST(a.rating AS DECIMAL(4,2)) desc, a.id desc",
        ),
        'fa' => array(
            'title' => t('browse.browse.col_archives'),
            'where' => choosology_archives_sql('a'),
            /* Shuffled once per visit to the page, so columns and pages never repeat a story. */
            'orderby' => "rand(" . (int) ($_POST['seed'] ?? 0) . "), a.id",
        ),
        're' => array(
            'title' => t('browse.browse.col_recently_edited'),
            'where' => "",
            'orderby' => "a.edited desc, a.id desc",
        ),
    );
    $limit = choosology_browse_limit($_POST['limit'] ?? 4);
    $page = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;
    if ($which === 'gs')
    {
        echo buildBrowseSurvey(array_diff_key($lists, array('re' => 1)), $limit);
        exit;
    }
    if ($which === 'as')
    {
        $term = choosology_browse_raw_param($_POST['title'] ?? '');
        $list = array(
            'title' => t('browse.browse.col_search', array('term' => $term)),
            'where' => choosology_title_search_sql($db, $term),
            'orderby' => "a.edited desc, a.id desc",
        );
    }
    else
    {
        if (!isset($lists[$which])) $which = 'rp';
        $list = $lists[$which];
    }
    echo buildBrowseList($which, $list['title'], $list['where'], $list['orderby'], $limit, $page);
}
