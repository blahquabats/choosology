<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'paths-config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'font-options.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'choosology-core.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'pic-list-helpers.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'ending-helpers.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'clipboard-helpers.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'hints.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'messagesfunc.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'authent.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'comment-box.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'buildadvflag.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'icondefs.php';
function runquery($query, $database=null)
{
    global $db;
    
    //$query=mysqli_real_escape_string($db, $query);
    //preg_replace( "/\r|\n/", "", $query );
    if($database == null) $database = $db;
    if(!$database) return "<div class='error'>No DB found!</div>";
    return mysqli_query($database, $query);
}

function runquery_assoc($query, $database=null)
{
    global $db;
    
    //$query=mysqli_real_escape_string($db, $query);
    //preg_replace( "/\r|\n/", "", $query );
    if($database == null) $database = $db;
    if(!$database) return "<div class='error'>No DB found!</div>";
    $res = mysqli_query($database, $query);
    if(!$res) return mysqli_error($db);
    $results = [];
    while($result = mysqli_fetch_assoc($res))
    {
        $results[] = $result;
    }

    return $results;
}

function insert($table,$fields)
{
    global $db;
    $q = "insert into `$table` (";
    $vals = "VALUES(";
    $first = 1;
    foreach($fields as $k=>$v)
    {
        if(!$first) 
        {
            $q .= ",";
            $vals .= ",";
        }
        else $first = 0;
        $q .= "`$k`";
        $vals .= "\"$v\"";
        
    }
    $vals .= ")";
    $q .= ") $vals";
    //echo $q;
    if(runquery($q))
    {
        return mysqli_insert_id($db);
    }
    return false;
    
}

function echoPre($var)
{
    echo "<pre>";
    print_r($var);
    echo "</pre>";
}

function getAdv($advid)
{
    global $db;
    if(!is_numeric($advid)) return false;
    $q = "select * from advs where id = '$advid'";
    $advres = runquery_assoc($q);
    if(!$advres) return false;
    require_once __DIR__ . '/lib/graph-save.php';
    $sq = "select * from advscreens where advused = '$advid'";
    $screenres = runquery_assoc($sq);
    $orderedscreens = array();
    if(!$screenres) return array($advres[0], null);
    foreach($screenres as $sr)
    {
        $orderedscreens[$sr['id']] = choosology_graph_screen($sr);
    }
    return array($advres[0], $orderedscreens);
}

function getNewMessages()
{
	if (empty($_SESSION['user'])) {
		return '0';
	}
	require_once __DIR__ . '/messagesfunc.php';
	return (string) choosology_unread_message_count((string) $_SESSION['user']);
}

function playerDir($who = "")
{
    global $name;
    if ($who == "&everyone") {
        return choosology_pics_universal_dir();
    }
    if ($who === "&visitor") {
        /* Held for a visitor trying the editor: lib/visitor-pictures.php */
        return choosology_pics_universal_dir() . DIRECTORY_SEPARATOR . "visitors";
    }
    $who = ($who != "") ? $who : $name;

    $number = ord(strtolower(substr($who, 0, 1)));
    switch ($number)
    {
        case ($number > 96 && $number < 101):
            $bucket = "ad";
            break;
        case ($number > 96 && $number < 106):
            $bucket = "ei";
            break;
        case ($number > 96 && $number < 111):
            $bucket = "jn";
            break;
        case ($number > 96 && $number < 116):
            $bucket = "os";
            break;
        case ($number > 96 && $number < 123):
            $bucket = "tz";
            break;
        default:
            $bucket = "else";

    }

    $dname = substr($who, 0, 1) . substr(md5($who . "cYo"), 0, 15);
    $root = choosology_pics_root();
    $dir = $root . DIRECTORY_SEPARATOR . $bucket . DIRECTORY_SEPARATOR . $dname;
    if (!is_dir($dir))
    {
        if (!mkdir($dir, 0775, true)) {
            die("<div class='error'>Something went wrong making the icon directory $dir. Contact admin.</div>");
        }
    }
    return $dir;
}

function getPic($id)
{
    if(!$id || $id == 0) return 0;
    $squery = "select * from pics where id='$id'";
    $sres = runquery($squery);
    $result = mysqli_fetch_array($sres);
    if (!$result) {
        return 0;
    }
    $img = $result['filename'];
    $dir = playerDir($result['user']);
    $imagepath = "$dir/thumbs/$img";
    return $imagepath;
}

/**
 * Browser URL for a row in pics (thumbnails and player-facing images). Uses ajax/pic.php.
 * For server-side file access, use {@see getPic()} which returns a filesystem path under pics_root.
 */
function getPicUrl($id, bool $useThumb = true): string
{
	if ($id === null || $id === '' || $id === 0 || $id === '0') {
		return '';
	}
	$pid = (int) $id;
	if ($pid < 1) {
		return '';
	}
	if ($useThumb) {
		return choosology_site_url('ajax/pic.php?id=' . $pid . '&thumb=1');
	}
	return choosology_site_url('ajax/pic.php?id=' . $pid);
}

/**
 * Register the image files in the shared (universal) folder so that every picker can offer them.
 * Only that folder: the others hold members' own pictures, and visitors' (universal/visitors).
 *
 * @return int number of catalog rows inserted
 */
function choosology_sync_on_disk_picture_catalog($db): int
{
	if (!($db instanceof mysqli) || !function_exists('choosology_catalog_resolve_file')) {
		return 0;
	}
	$files = array();
	$rootReal = realpath(choosology_pics_root());
	if ($rootReal && is_dir($rootReal)) {
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($rootReal, FilesystemIterator::SKIP_DOTS)
		);
		foreach ($iter as $file) {
			if (!$file->isFile()) {
				continue;
			}
			$ext = strtolower((string) $file->getExtension());
			if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
				continue;
			}
			$real = $file->getPathname();
			$rel = substr(str_replace('\\', '/', $real), strlen(str_replace('\\', '/', $rootReal)) + 1);
			if (!choosology_pic_path_is_shared($rel)) {
				continue;
			}
			$key = 'pics/' . $rel;
			if (strlen('catalog:' . $key) > 75) {
				continue;
			}
			$files[$key] = $real;
		}
	}
	$story = __DIR__ . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'about' . DIRECTORY_SEPARATOR . 'story-bg.jpg';
	if (is_file($story)) {
		$files['about/story-bg.jpg'] = (string) realpath($story);
	}
	$added = 0;
	foreach ($files as $key => $abs) {
		if (choosology_catalog_resolve_file('catalog:' . $key, choosology_pics_root(), __DIR__ . '/images/about') === null) {
			continue;
		}
		$fn = 'catalog:' . $key;
		if (choosology_db_value($db, "SELECT id FROM pics WHERE filename = ? AND user = '&everyone' LIMIT 1", array($fn)) !== null) {
			continue;
		}
		$name = choosology_text_clip((string) pathinfo($abs, PATHINFO_FILENAME), 75);
		$ext = strtolower((string) pathinfo($abs, PATHINFO_EXTENSION));
		$mime = 'image/jpeg';
		if ($ext === 'png') {
			$mime = 'image/png';
		} elseif ($ext === 'gif') {
			$mime = 'image/gif';
		} elseif ($ext === 'webp') {
			$mime = 'image/webp';
		}
		if (choosology_db_exec(
			$db,
			"INSERT INTO pics (filename, imagename, cat, size, uploaded, user, type) VALUES (?, ?, 'on disk', 'static', NOW(), '&everyone', ?)",
			array($fn, $name, $mime)
		) > 0) {
			$added++;
		}
	}
	return $added;
}

/**
 * Pictures available to a user: their uploads plus universal (&everyone) assets.
 *
 * @return list<array<string, mixed>>
 */
function getUserPics(string $username): array
{
	global $db;
	$username = mysqli_real_escape_string($db, $username);
	$q = "SELECT * FROM pics WHERE user = '$username' OR user = '&everyone' ORDER BY (user = '&everyone') ASC, id DESC";
	$res = runquery_assoc($q);
	if (!is_array($res)) {
		return [];
	}
	/* The list once took in every member's folder; those rows still show where a story uses them. */
	require_once __DIR__ . '/lib/pic-list-helpers.php';
	return array_values(array_filter($res, static fn(array $pic): bool =>
		strncmp((string) $pic['filename'], 'catalog:pics/', 13) !== 0 || choosology_pic_path_is_shared(substr((string) $pic['filename'], 13))));
}

/**
 * Whether PHP GD is available for thumbnail generation.
 */
function choosology_gd_available(): bool
{
	return function_exists('imagecreatetruecolor')
		&& (function_exists('imagecreatefromjpeg') || function_exists('imagecreatefrompng'));
}

/**
 * Write a max-240px thumbnail of $src to $dest.
 * Requires the PHP GD extension for real resizing; without GD it copies the full file
 * (which makes UI thumbs enormous — install php-gd / php8.3-gd).
 *
 * @return bool true when a resized thumb was written; false when it fell back to a full copy / failed
 */
function choosology_make_image_thumb(string $src, string $dest, string $mime = '', int $max = 240): bool
{
	if ($mime === '') {
		$info0 = @getimagesize($src);
		$mime = is_array($info0) && !empty($info0['mime']) ? (string) $info0['mime'] : '';
	}
	if (!choosology_gd_available()) {
		@copy($src, $dest);
		return false;
	}
	$info = @getimagesize($src);
	if (!$info || empty($info[0]) || empty($info[1])) {
		@copy($src, $dest);
		return false;
	}
	$w = (int) $info[0];
	$h = (int) $info[1];
	$max = max(16, $max);
	$scale = min(1, $max / max($w, $h));
	$tw = max(1, (int) round($w * $scale));
	$th = max(1, (int) round($h * $scale));

	if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
		$im = @imagecreatefromjpeg($src);
	} elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
		$im = @imagecreatefrompng($src);
	} elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
		$im = @imagecreatefromgif($src);
	} elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
		$im = @imagecreatefromwebp($src);
	} else {
		$im = false;
	}
	if (!$im) {
		@copy($src, $dest);
		return false;
	}

	$thumb = imagecreatetruecolor($tw, $th);
	if ($mime === 'image/png' || $mime === 'image/gif' || $mime === 'image/webp') {
		imagealphablending($thumb, false);
		imagesavealpha($thumb, true);
		$transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
		imagefilledrectangle($thumb, 0, 0, $tw, $th, $transparent);
	}
	imagecopyresampled($thumb, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
	if ($mime === 'image/jpeg') {
		/* A phone says which way up in the file; what is written here doesn't carry that along. */
		require_once __DIR__ . '/lib/resource-helpers.php';
		$thumb = choosology_picture_upright($thumb, choosology_jpeg_orientation((string) file_get_contents($src, false, null, 0, 262144)));
	}
	$ok = false;
	if ($mime === 'image/png' && function_exists('imagepng')) {
		$ok = imagepng($thumb, $dest);
	} elseif ($mime === 'image/gif' && function_exists('imagegif')) {
		$ok = imagegif($thumb, $dest);
	} elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
		$ok = imagewebp($thumb, $dest, 82);
	} elseif (function_exists('imagejpeg')) {
		$ok = imagejpeg($thumb, $dest, 84);
	}
	imagedestroy($im);
	imagedestroy($thumb);
	if (!$ok) {
		@copy($src, $dest);
		return false;
	}
	return true;
}

/**
 * Filesystem path for a pics row (full image or thumb); prefers requested variant, falls back if missing.
 */
function choosology_pic_filesystem_path(array $row, bool $wantThumb): ?string
{
	$fn = (string) ($row['filename'] ?? '');
	if ($fn === '') {
		return null;
	}
	if (strncmp($fn, 'catalog:', 8) === 0 && function_exists('choosology_catalog_resolve_file')) {
		$aboutDir = __DIR__ . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'about';
		$resolved = choosology_catalog_resolve_file($fn, choosology_pics_root(), $aboutDir);
		return ($resolved !== null && is_file($resolved)) ? $resolved : null;
	}
	$user = (string) ($row['user'] ?? '');
	$base = playerDir($user !== '' ? $user : '&everyone');
	$thumbPath = $base . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR . $fn;
	$fullPath = $base . DIRECTORY_SEPARATOR . $fn;
	if ($wantThumb) {
		if (is_file($thumbPath)) {
			return $thumbPath;
		}
		if (is_file($fullPath)) {
			return $fullPath;
		}
		return null;
	}
	if (is_file($fullPath)) {
		return $fullPath;
	}
	if (is_file($thumbPath)) {
		return $thumbPath;
	}
	return null;
}

/**
 * True if advs.pic points to a pics row whose image (thumb preferred) exists on disk.
 * Used so miniflags / flags do not show a broken icon when the row or file is missing.
 */
function choosology_adv_pic_usable_for_display($picId): bool
{
	return choosology_pics_usable(array($picId))[(int) $picId] ?? false;
}

/**
 * The same for a list of pictures, in one query. Answers are kept for the rest of the request,
 * so asking for a list first makes the single checks after it free.
 *
 * @param array<int|string|null> $picIds
 * @return array<int,bool> by picture id
 */
function choosology_pics_usable(array $picIds): array
{
	static $known = array();
	global $db;
	$ids = array_unique(array_filter(array_map('intval', $picIds), static fn(int $id): bool => $id > 0));
	$new = array_diff($ids, array_keys($known));
	if ($new) {
		$known += array_fill_keys($new, false);
		$res = mysqli_query($db, 'SELECT id, user, filename FROM pics WHERE id IN (' . implode(',', $new) . ')');
		while ($res && ($row = mysqli_fetch_assoc($res))) {
			$path = choosology_pic_filesystem_path($row, true);
			$known[(int) $row['id']] = $path !== null && is_readable($path);
		}
	}
	return array_intersect_key($known, array_flip($ids));
}


/**
 * Remove &lt;img&gt; tags that point at ajax/pic.php ids whose files are missing on disk,
 * and give the others their full address.
 * Used when rendering play/view HTML so missing library files leave no broken-image chrome or alt text.
 * Non-library images are left alone (the play UI hides those on load error).
 */
function choosology_omit_unreachable_pic_images(string $html): string
{
	if ($html === '' || stripos($html, '<img') === false) {
		return $html;
	}
	return (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $m): string {
		$tag = $m[0];
		if (preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $sm)) {
			$src = html_entity_decode($sm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		} elseif (preg_match("/\bsrc\s*=\s*'([^']*)'/i", $tag, $sm)) {
			$src = html_entity_decode($sm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		} else {
			return '';
		}
		$src = trim($src);
		$parts = parse_url($src);
		$path = isset($parts['path']) ? str_replace('\\', '/', (string) $parts['path']) : '';
		$query = isset($parts['query']) ? (string) $parts['query'] : '';
		if (preg_match('#(?:.*/)?ajax/pic\.php$#i', $path)) {
			parse_str($query, $qp);
			$id = isset($qp['id']) ? (int) $qp['id'] : 0;
			if ($id < 1 || !choosology_adv_pic_usable_for_display($id)) {
				return '';
			}
			/* Saved as "ajax/pic.php?id=5", which from a page in lite/ would be another address. */
			if (!isset($parts['host'])) {
				$tag = str_replace($sm[0], 'src="' . choosology_site_url('ajax/pic.php?id=' . $id . (empty($qp['thumb']) ? '' : '&amp;thumb=1')) . '"', $tag);
			}
		}
		return $tag;
	}, $html);
}

/* Author text (saving, reading, cleaning): lib/html-sanitizer.php */

/** The stars for a story. $card: its row from choosology_story_cards_details(), when it is one of a list. */
function assembleRating($which, $readonly=true, $smallrat = 0, ?array $card = null)
{
    global $db, $name;
    $rat = 0;
    $myrating = null;
    $avg = null;
    $count = 0;
    if(!$which) return false;
    $advRow = $card !== null
        ? array('user' => $card['advuser'], 'rating' => $card['rating'])
        : choosology_db_one($db, 'SELECT user, rating FROM advs WHERE id = ?', array((int) $which));
    if (!$advRow) {
        return false;
    }
    if (!function_exists('choosology_rating_summary')) {
        require_once __DIR__ . '/lib/rating-helpers.php';
    }
    /* Signed-out readers may rate once they've reached an ending this visit (weighted down);
       the author never rates their own story. */
    $anonRater = !$name;
    if ($anonRater && !choosology_rating_anon_eligible((int) $which)) {
        $readonly = true;
    }
    $isAuthor = $name && ($advRow['user'] ?? '') === $name;
    if ($isAuthor) {
        $readonly = true;
    }
    /* Readers' composite: signed-in ratings count fully, anonymous ones for less; the author's own never count. */
    $sumRow = $card['rating_summary'] ?? choosology_rating_summary($db, (int) $which);
    $count = (int) $sumRow['count'];
    $storedRating = (string) ($advRow['rating'] ?? '');
    $nextStored = choosology_rating_stored_value($sumRow);
    if ($storedRating !== $nextStored && !($nextStored === 'NA' && $storedRating === '')) {
        choosology_db_exec($db, 'UPDATE advs SET rating = ? WHERE id = ?', array($nextStored, (int) $which));
    }
    if ($count > 0) {
        $rat = $sumRow['average'];
        $avg = th('reader.rating.average_stars', array('average' => $rat));
    } else {
        $avg = th('reader.rating.not_enough');
        $rat = 0;
    }
    if(!$rat) $rat=0;
    $countLabel = choosology_rating_count_label((int) $count);
    if($smallrat) {
        return makeStars($rat, 1) . ($countLabel !== '' ? "<span class='rating-count'>" . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8') . "</span>" : '');
    }
    /* An author's old self-rating no longer counts, so it isn't shown to them as "Your rating" either. */
    $mine = $isAuthor ? 0 : ($card['rating_mine'] ?? ($anonRater
        ? choosology_rating_mine_anon($db, choosology_rating_anon_key(false), (int) $which)
        : choosology_rating_mine($db, (string) $name, (int) $which)));
    if ($mine > 0) {
        $myrating = $mine;
    }
    if ($count > 0 && $countLabel !== '') {
        $avg .= ' · ' . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8');
    }
    $ratdesc = '';
    if(!$myrating)
    {
        $myrating=0;
        if(!$readonly) $ratdesc = th('reader.rating.not_rated_yet');
    }
    else {
        $ratdesc = th('reader.rating.yours_stars', array('rating' => $myrating));
    }
    //return $noratingsoutput;
    if(!$avg) $avg = th('reader.rating.not_enough');
    $id=$which;
    $output= "<div class='rateresponse$id' role='status' data-count-label='" . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8') . "' style='margin-left:auto;margin-right:auto;width:auto;text-align:center;white-space:nowrap;font-size:8pt;'>$avg</div>";
    $output.= "<div class='starsholder' id='starsholder$id'>
	<input type='hidden' value='$rat' class='starsrating$id'>
		<div class='loading starsloading$id' aria-hidden='true'>&nbsp;</div>
		";
    if(!$readonly) $output = str_replace("<div class='starsholder'", "<div class='starsholder' role='group' aria-label='" . ta('reader.ending.rate_prompt') . "'", $output);
    $rateScreen = (int) ($_GET['screen'] ?? 0);
    for($x=1; $x<=5; $x++)
    {
        /* Filled here, not by a script: Lite has none. showAvgStars() refills them after a rating. */
        $filled = (int) round(100 * max(0, min(1, (float) $rat - ($x - 1))));
        $output.="<div class='star'><div class='avgstar avgstar$x' id=\"stavg{$x}-$id\" style='width:{$filled}%'><img src=\"images/icons/ratings/greenstar-o.png\" id=\"stavgs$x\" alt=\"\"";
        if(!$readonly) $output.=" onmouseover=\"highlightStars($x, $id)\"";
        $output.="></div>\n      ";
        /* The words beside the stars give the average; the stars are pictures of it, or buttons. */
        $star = "<img src=\"images/icons/ratings/star-n.png\" id=\"st{$x}-$id\" alt=\"\"" . ($readonly ? '' : " class=\"ratingstar$x\"") . ">";
        $output .= $readonly ? $star : "<button type='button' class='rate-star' onclick=\"sendRating($x,{$id},{$rateScreen});\" onmouseover=\"highlightStars($x, $id)\" onfocus=\"highlightStars($x, $id)\" onmouseout=\"showAvgStars($id)\" onblur=\"showAvgStars($id)\""
            . " title=\"" . ta('reader.rating.click_to_rate') . "\" aria-label=\"" . ta('reader.rating.star', array('n' => $x)) . "\">$star</button>";
        $output.= "</div>";
    }
    $output.= "</div>";
    if ($anonRater && !$readonly) {
        $ratdesc .= "<br/><span class='rate-anon-note'>" . htmlspecialchars(choosology_rating_anon_note(), ENT_QUOTES, 'UTF-8') . "</span>";
    }
    $output.= "<div class='rateyours$id' style='margin-left:auto;margin-right:auto;width:auto;text-align:center;white-space:nowrap;font-size:8pt;'>$ratdesc</div>";
    return $output;
}

/* makeStars(): lib/choosology-core.php */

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

function makeFakeButton($id, $onclick, $href, $icon, $text, $color="gray", $style=false, $check=false, $rollover=false)
{
  $button="";
  if($href) $button.="<a href='$href' class='fakebuttona' alt='$text'>";
  $button.= "<div "; 
  
  if($rollover) 
  {
    $button.=" onmouseover=\"{$id}roll=setTimeout('document.getElementById(\'{$id}roll\').style.visibility=\'visible\'', 500)\" onmouseout=\"clearTimeout({$id}roll); document.getElementById('{$id}roll').style.visibility='hidden'\"";
    $onclick="clearTimeout({$id}roll); $onclick";
  }
  if($onclick) $button.=" onclick=\"$onclick\" id='$id'";
  $button.=" class='f$color"; 
  if($check && ($_SERVER['PHP_SELF']==$check)) $button.=" fdisable";
  else if ($href && ($href==$_SERVER['REQUEST_URI'] || "/choosology".$href==$_SERVER['REQUEST_URI'])) $button .=" fdisable";
  $button.= " fakebutton' ";
   if($style) $button.=" style='$style'"; 
  
   $button.=">";
  if($icon) $button.=icon($icon, "small");
        $button.=" $text ";     
    if($rollover) $button.=" <div class='triangle-border top awaiting' id='{$id}roll'>
    $rollover
    </div>";    
        $button.="</div>";
  if($href) $button.="</a>";
          
   return $button;
}

/* nicedatetime(), checkEmail(): lib/choosology-core.php */

/**
 * Attempt a plain-text welcome / confirmation email. Returns true if mail() accepted it.
 */
function choosology_send_welcome_email(string $name, string $email): bool
{
	if (!function_exists('mail')) {
		return false;
	}
	$name = trim($name);
	$email = trim($email);
	if ($name === '' || $email === '' || !checkEmail($email)) {
		return false;
	}
	$subject = t('auth.email.welcome_subject');
	$body = t('auth.email.welcome_body', array('name' => $name));
	$from = 'Choosology Lab <noreply@choosology.com>';
	$headers = 'MIME-Version: 1.0' . "\r\n"
		. 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
		. 'From: ' . $from . "\r\n"
		. 'Reply-To: ' . $from . "\r\n"
		. 'X-Mailer: Choosology';
	return choosology_send_mail($email, $subject, $body, $headers);
}

/* choosology_choice_delimiter(), choosology_screen_is_ending(): lib/choosology-core.php */


/* ending finds helpers: lib/ending-helpers.php */

/**
 * Lab-styled end-of-experiment panel: outcome notice, ending progress, rating, comments.
 */
function choosology_build_ending_panel_html(mysqli $db, int $advid, int $screenid): string
{
	global $name;

	$progress = choosology_record_ending_find($db, $advid, $screenid);
	$found = (int) $progress['found'];
	$more = !empty($progress['more']);
	$total = (int) $progress['total'];

	$foundLabel = th('reader.ending.found', array('count' => $found));

	$outcomeNote = choosology_ending_outcome_note($found, $total);
	$moreHtml = $outcomeNote === ''
		? ''
		: '<p class="ending-panel-progress-more">' . htmlspecialchars($outcomeNote, ENT_QUOTES, 'UTF-8') . '</p>';

	$viewer = (string) ($_SESSION['user'] ?? '');
	$isAuthor = $viewer !== '' && choosology_ending_viewer_is_author($db, $advid, $viewer);
	$ratePrompt = t($isAuthor ? 'reader.ending.rate_prompt_author' : 'reader.ending.rate_prompt');

	$html = '<div class="ending-panel focus-quiet" role="group" tabindex="-1" aria-label="' . ta('reader.ending.label') . '">';
	$html .= '<fieldset class="ending-panel-notice">';
	$html .= '<legend class="ending-panel-legend"><span class="ending-panel-pill">' . th('reader.ending.pill') . '</span>' . choosology_hint('end_node') . '</legend>';
	$html .= '<p class="ending-panel-lede">' . th('reader.ending.lede') . '</p>';
	$html .= '<p class="ending-panel-progress-count">' . $foundLabel . '</p>';
	$html .= choosology_ending_tabs_html($db, $advid, $screenid, 'classic');
	$html .= '</fieldset>';
	if ($moreHtml !== '') {
		$html .= '<div class="ending-panel-progress">';
		$html .= $moreHtml;
		$html .= '</div>';
	}
	$html .= '<div class="ending-panel-rate">';
	$html .= '<p class="ending-panel-rate-label">' . htmlspecialchars($ratePrompt, ENT_QUOTES, 'UTF-8') . '</p>';
	$html .= assembleRating($advid, false);
	$html .= '</div>';
	if (!function_exists('choosology_story_end_suggestions_html')) {
		require_once __DIR__ . '/lib/story-suggestions.php';
	}
	$html .= choosology_story_end_suggestions_html($db, $advid, choosology_story_author($db, $advid), 'classic');
	$html .= '<hr class="ending-panel-rule" />';
	require_once __DIR__ . '/lib/restricted-helpers.php';
	$html .= choosology_comments_box_html($db, array('adv', $advid), $screenid, $viewer, choosology_restricted_is_admin(), t('messages.comments.heading'));
	$html .= '</div>';

	return $html;
}
?>