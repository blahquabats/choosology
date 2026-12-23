<?php

function buildAdvFlag($id, $user, $mini = 0, $applyBrowseAdvTone = false, string $openHref = '', bool $canDelete = false)
{
    /* Explicit columns only: SELECT * from a join makes duplicate names (e.g. description) overwrite in mysqli_fetch_assoc */
    $query = "SELECT
        a.id AS aid,
        a.pic AS advpic,
        a.title AS advtitle,
        a.user AS advuser,
        a.avail AS avail,
        a.review_hold AS review_hold,
        a.rating AS rating,
        a.description,
        a.created,
        a.published,
        a.bg,
        a.bgpic,
        a.tags,
        a.textstyle,
        a.titlestyle,
        a.box,
        a.borderwidth,
        a.border,
        a.read_words_total,
        a.read_words_play,
        a.read_endings
    FROM advs a
    INNER JOIN advscreens s ON s.id = a.`begin`
    WHERE a.id = '$id'
    AND (a.avail IN ('public', 'restricted') OR a.user = '$user')";
    global $db;
    if (!function_exists('choosology_story_metrics_text')) {
        require_once __DIR__ . '/lib/story-metrics.php';
    }
    if ($db instanceof mysqli) {
        choosology_story_metrics_ensure_schema($db);
    }
    $r = runquery_assoc($query);
    if (!is_array($r) || !isset($r[0])) {
        return '';
    }
    $readTimeHtml = choosology_story_metrics_html($r[0], 'classic');
    $r = $r[0];
    if (!function_exists('choosology_adventure_can_view')) {
        require_once __DIR__ . '/lib/adventure-review-helpers.php';
    }
    /* The query aliases the owner as advuser; the check reads 'user'. Without this,
       authors who are not admins could not see their own unpublished experiments. */
    if (!choosology_adventure_can_view(array_merge($r, array('user' => (string) ($r['advuser'] ?? ''))), (string) $user)) {
        return '';
    }
    $pic = getPicUrl($r['advpic'], true);
    if ($pic !== '' && !choosology_adv_pic_usable_for_display($r['advpic'] ?? null)) {
        $pic = '';
    }
    $bg = choosology_css_color_or($r['bg'] ?? '', '#ffffff');
    $bgpicUrl = getPicUrl($r['bgpic'], false);
    if ($bgpicUrl !== '')
    {
        $bgpic = "background-image: url('" . htmlspecialchars($bgpicUrl, ENT_QUOTES, 'UTF-8') . "');";
    }
    else $bgpic = "";
    $avail = (string) $r['avail'];
    $desc = choosology_description_html($r['description'] ?? '');
    $savedrating = $r['rating'];
    $pubRaw = $r['published'] ?? null;
    $pubTs = ($pubRaw !== null && $pubRaw !== '' && $pubRaw !== '0000-00-00 00:00:00') ? strtotime((string) $pubRaw) : false;
    $creTs = strtotime((string) ($r['created'] ?? ''));
    if ($avail === 'public' && $pubTs > 0) {
        $dateline = t('browse.card.published', array('date' => date('M d, Y', $pubTs)));
    } elseif ($creTs > 0) {
        $dateline = t('browse.card.created', array('date' => date('M d, Y', $creTs)));
    } else {
        $dateline = '';
    }
    $mine = false;
    if ($user == $r['advuser']) $mine = true;
    $tags = "";
    if($mini)
    {
        $rating = assembleRating($r['aid'], 1, 1);
        
        $titleText = choosology_title_text($r['advtitle']);
        $title = htmlspecialchars($titleText !== '' ? $titleText : t('browse.card.untitled', array('id' => (int) $id)), ENT_QUOTES, 'UTF-8');
        $descText = trim(decode($r['description'] ?? '', 1));
        $descHtml = $descText !== '' ? htmlspecialchars($descText, ENT_QUOTES, 'UTF-8') : '';
        if($avail !=='public')
        {
            if ($avail == "private") $title .= ' ' . th('browse.card.private');
            if ($avail == "none") $title .= ' ' . th('browse.card.unpublished');
            if ($avail == "restricted") $title .= ' ' . th('browse.card.restricted');
            if ($avail == "public") $title .= ' ' . th('browse.card.public');
        }
        if (!empty($r['review_hold'])) {
            $title .= ' ' . th('browse.card.held');
        }
            
        if($r['tags'])
        {
            $taglist = explode(",", $r['tags']);
            foreach ($taglist as $tag)
            {
                $tag = trim($tag);
                if ($tag === '') {
                    continue;
                }
                $tags .= "<div class='smalltag' title='" . choosology_plain_text_html($r['tags']) . "'>" . choosology_plain_text_html($tag) . "</div>";
            }
        }
    }
    else
    {
        $rating = assembleRating($r['aid'], 1);
        $title = choosology_title_html($r['advtitle']);
        if($r['tags'])
        {
            $taglist = explode(",", $r['tags']);
            foreach ($taglist as $tag)
            {
                $tag = trim($tag);
                $tags .= "<div class='onetag' title='" . choosology_plain_text_html($r['tags']) . "'>" . choosology_plain_text_html($tag) . "</div>";
            }
        }
    }

    $textstyle = choosology_css_decl_safe(htmlspecialchars_decode((string) ($r['textstyle'] ?? '')));
    $titlestyle = choosology_css_decl_safe(htmlspecialchars_decode((string) ($r['titlestyle'] ?? '')));
    $flagBox = choosology_css_color_or($r['box'] ?? '', '');
    if($flagBox !== '') $pagestyle = "background-color: ".$flagBox."; border: ".(int) ($r['borderwidth'] ?? 0)."px solid ".choosology_css_color_or($r['border'] ?? '', '#333333').";";
    else $pagestyle = "";
    if($mini)
    {
        if($rating === 0) $rating = th('browse.card.no_ratings');
        if ($avail == "none" && $savedrating == "NA") $rating = ""; // if there's a rating, always show it; if not, only show the "not rated" for published exps
        $advStyleAttr = "";
        $advStyleClass = "";
        if ($applyBrowseAdvTone)
        {
            $advStyleClass = " miniflag--advcol";
            $escColor = static function ($c, $fallbackHex) {
                $c = trim((string) $c);
                if ($c === '') {
                    $c = $fallbackHex;
                }
                return htmlspecialchars($c, ENT_QUOTES, 'UTF-8');
            };
            $bw = (int) ($r['borderwidth'] ?? 2);
            if ($bw < 0) {
                $bw = 0;
            }
            if ($bw > 8) {
                $bw = 8;
            }
            $pageBg = $escColor($bg, '#e8ecf1');
            $panelBg = $escColor($r['box'] ?? '', '#dce4ee');
            $ruleCol = $escColor($r['border'] ?? '', '#2874a6');
            $advStyleAttr = " style=\"--adv-page-bg: {$pageBg}; --adv-panel: {$panelBg}; --adv-rule: {$ruleCol}; --adv-rule-w: {$bw}px;\"";
        }
        $out = "<div class='miniflag{$advStyleClass}' data-viewid = \"$id\"{$advStyleAttr}>\n";
        $out .= "<div class='miniflag-media" . ($pic ? "" : " miniflag-media--empty") . "'>";
        if ($pic) {
            $out .= "<img src=\"" . htmlspecialchars($pic, ENT_QUOTES, 'UTF-8') . "\" alt=\"\" />";
        }
        $out .= "</div>\n<div class='miniflag-main'>\n";
        $out .= "<div class='miniflag-titlebar'>";
        $out .= "<div class='miniflag-title'>$title</div>";
        if($mine)
        {
            $delete = $canDelete ? "<div class='deleteadvbutton' data-advid='$id' id='delete-$id'>X</div>\n            " : '';
            $out .= "<div class='miniflag-actions'>$delete<div class='editadvbutton' data-advid='$id' id='edit-$id'>" . th('browse.card.edit') . "</div></div>\n";
        }
        $out .= "</div>\n";
        $out .= "<hr class='miniflag-rule' />\n";
        $out .= "<div class='tinyrating'>$rating</div>\n";
        if ($readTimeHtml !== '') {
            $out .= "<div class='miniflag-readtime'>$readTimeHtml</div>\n";
        }
        if ($descHtml !== '') {
            $out .= "<div class='miniflag-description'>$descHtml</div>\n";
        }
        if ($tags !== '') {
            $out .= "<div class='miniflag-tagsrow'><span class='miniflag-tags-label'>" . th('browse.card.tagged') . "</span>: $tags</div>\n";
        }
        $out .= "</div>\n</div>\n";
        return $out;
    }
    $slideInfoClass = $pic ? 'slideinfo' : 'slideinfo slideinfo--no-icon';
    $openHref = trim($openHref);
    if ($openHref !== '') {
        /* The card stays a div, like the home slideshow. A cover link sits over it
           so a click opens the experiment without splitting the slide when the
           notes themselves contain a link. */
        $hrefAttr = htmlspecialchars($openHref, ENT_QUOTES, 'UTF-8');
        $out = "
    <div class='slidefolder author-exp-card' style=\"background-color: $bg; $bgpic\">
    <a class='author-exp-hit' href=\"$hrefAttr\" target=\"_blank\" rel=\"noopener noreferrer\" aria-label=\"" . ta('browse.card.open') . "\"></a>";
        $titleHtml = "<span class='link'>$title</span>";
        $byHtml = "<span class='link'>" . htmlspecialchars((string) $r['advuser'], ENT_QUOTES, 'UTF-8') . "</span>";
        $cardClose = "</div>";
    } else {
        $out = "
    <div class='slidefolder' style = \"background-color: $bg; $bgpic\">";
        $titleHtml = "<a class='link' onclick=\"location.href='#/view/$id'\">$title</a>";
        $byHtml = "<a class='link' onclick=\"location.href='#/mystuff/" . (int) $id . "'\">" . htmlspecialchars((string) $r['advuser'], ENT_QUOTES, 'UTF-8') . "</a>";
        $cardClose = "</div>";
    }
    $out .= "

    <div class='$slideInfoClass' style='$pagestyle; $titlestyle'>";
    if($pic) $out .= "<img class='advflagicon' src=\"" . htmlspecialchars($pic, ENT_QUOTES, 'UTF-8') . "\" alt=\"\" />";
    $out .= "<div class='slideinfo-inner'>
    <div class='slideinfo-toprow'>
    <div class='slideinfo-titlewrap'>$titleHtml</div>
    <div class='advflagrating'>$rating</div>
    </div>
    <div class='slideinfo-meta'>
    <div class='slideinfo-byline-row'>
    <small class='slideinfo-byline'>" . th('browse.by', array(), array('author' => $byHtml)) . "</small>";
    if ($dateline !== '') {
        $out .= "<small class='slideinfo-date'>" . htmlspecialchars($dateline, ENT_QUOTES, 'UTF-8') . "</small>";
    }
    if ($readTimeHtml !== '') {
        $out .= "<small class='slideinfo-readtime'>$readTimeHtml</small>";
    }
    $out .= "
    </div>";
    if ($tags !== '') {
        $out .= "<div class='slideinfo-tags'>$tags</div>";
    }
    $out .= "
    </div>
    </div>
    </div>
    <div class='oneslide oneslide-teaser' style = '$pagestyle'>
    <div class='slidetitle' style='$textstyle'>
    <div class='expnotes-header'><span class='expnotes'>" . th('browse.card.notes') . "</span></div>
    <div class='expnotes-body'>" . (trim(strip_tags((string) $desc)) !== '' ? $desc : "<em class='expnotes-none'>" . th('browse.card.notes_none') . "</em>") . "</div>
    </div>
    </div>

    ";
    $out .= $cardClose;

    return $out;
}

/** A small card. The owner's gets Edit; $canDelete adds Delete, for My Experiments only. */
function buildMiniFlag($id, $user, $applyBrowseAdvTone = false, bool $canDelete = false)
{
    return buildAdvFlag($id, $user, 1, $applyBrowseAdvTone, '', $canDelete);
}
?>