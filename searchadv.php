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

/** "a.title LIKE '%term%'" with the term escaped for SQL and for LIKE. */
function choosology_browse_title_where(string $term): string
{
    global $db;
    $term = substr($term, 0, 100);
    $like = addcslashes($term, '\\%_');
    return "a.title LIKE '%" . mysqli_real_escape_string($db, $like) . "%'";
}

/** Rows per column: browse asks for 4; never let a request ask for more than 20. */
function choosology_browse_limit($value): int
{
    $n = (int) $value;
    return $n < 1 ? 4 : min($n, 20);
}

if (isset($_POST['searchval']))
{
    $val = choosology_browse_raw_param($_POST['searchval']);
    $limit = choosology_browse_limit($_POST['limit'] ?? 4);
    $searchq = "select * from advs a where " . choosology_browse_title_where($val) . " and " . choosology_adventure_discovery_sql('a') . " limit 11";
    $pres = runquery_assoc($searchq);
    $c = 0;
    if ($pres)
    {
        foreach ($pres as $p)
        {
            if ($c >= 10)
            {
                $js = htmlspecialchars(json_encode('a.title;;' . $val), ENT_QUOTES, 'UTF-8');
                echo "<div class='ajaxsearchresult' style='font-style:italic' onclick='triggerSearch($js, $limit, 1, 1)'>" . th('browse.browse.see_more') . "</div>";
            }
            else
            {
                $plain = trim(decode((string) $p['title'], 1));
                $js = htmlspecialchars(json_encode('a.title;;' . $plain), ENT_QUOTES, 'UTF-8');
                echo "<div class='ajaxsearchresult' onclick='triggerSearch($js, $limit, 1, 1)'>" . htmlspecialchars($plain, ENT_QUOTES, 'UTF-8') . "</div>";
            }
            $c++;
        }
    }
    if ($c == 0) echo "<div class='ajaxsearchresult'>" . th('browse.browse.no_matches') . "</div>";
}

if (isset($_POST['which']))
{
    $which = is_string($_POST['which']) ? $_POST['which'] : '';
    $topRated = "a.rating != 'NA' and a.rating != '' and " . choosology_top_rated_min_sql('a');
    switch ($which)
    {
        case "tr":
            $title = t('browse.browse.col_top_rated');
            $where = $topRated;
            $orderby = "CAST(a.rating AS DECIMAL(4,2)) desc, a.id desc";
            break;
        case "fa":
            $title = t('browse.browse.col_archives');
            $where = choosology_archives_sql('a');
            $orderby = "rand()";
            break;
        case "re":
            $title = t('browse.browse.col_recently_edited');
            $where = "";
            $orderby = "a.edited desc";
            break;
        case "as":
            $title = t('browse.browse.col_advanced');
            $params = $_POST['params'] ?? array();
            $where = choosology_browse_title_where(choosology_browse_raw_param(is_array($params) ? ($params['title'] ?? '') : ''));
            $orderby = "a.edited desc";
            break;
        case "gs":
            $title = "";
            $where = "";
            $orderby = "";
            break;
        case "rp":
        default:
            if (strpos($which, "a.title;;") === 0)
            {
                /* "a.title;;<term>": the one column the type-ahead searches. */
                $title = t('browse.browse.col_title_search');
                $term = choosology_browse_raw_param(substr($which, strlen("a.title;;")));
                $where = choosology_browse_title_where($term);
                $which = "a.title;;" . $term;
                $orderby = "a.edited desc";
            }
            else
            {
                $which = "rp";
                $title = t('browse.browse.col_recently_published');
                $where = "";
                $orderby = "COALESCE(a.published, a.created) desc";
            }
            break;
    }
    $limit = choosology_browse_limit($_POST['limit'] ?? 4);
    $allthree = !empty($_POST['allthree']);
    $page = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;
    if ($which == "gs") // special case for general survey
    {
        $out = buildColumn("rp", t('browse.browse.col_recently_published'), "", "COALESCE(a.published, a.created) desc", $limit, "more")."!@!@!";
        $out .= buildColumn("tr", t('browse.browse.col_top_rated'), $topRated, "CAST(a.rating AS DECIMAL(4,2)) desc, a.id desc", $limit, "more")."!@!@!";
        $out .= buildColumn("fa", t('browse.browse.col_archives'), choosology_archives_sql('a'), "rand()", $limit, "more");
        echo $out;
        exit;
    }
    $begin = $limit * 3 * ($page - 1);
    $first = $begin . "," . $limit;
    $second = ($begin + $limit) . "," . $limit;
    $third = ($begin + $limit * 2) . "," . $limit;
    if ($allthree)
    {
        echo buildBrowseUnifiedFourPack($which, $title, $where, $orderby, $first, $second, $third, $page);
        exit;
    }
    echo buildColumn($which, $title, $where, $orderby, $first, "count", $page) . "!@!@!";
}
