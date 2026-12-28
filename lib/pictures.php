<?php
/** Picture files: where a member's are kept, their addresses, thumbnails, and what is still there. */

require_once __DIR__ . '/db-helpers.php';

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

    /* Shared out over a few folders by first letter. */
    $letter = strtolower(substr($who, 0, 1));
    $bucket = "else";
    foreach (array("ad" => "a-d", "ei" => "e-i", "jn" => "j-n", "os" => "o-s", "tz" => "t-z") as $folder => $range) {
        if (preg_match("/^[$range]$/", $letter)) $bucket = $folder;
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

/**
 * Browser URL for a row in pics (thumbnails and player-facing images), served by ajax/pic.php.
 * The file itself: choosology_pic_filesystem_path().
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
	$story = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'about' . DIRECTORY_SEPARATOR . 'story-bg.jpg';
	if (is_file($story)) {
		$files['about/story-bg.jpg'] = (string) realpath($story);
	}
	$added = 0;
	foreach ($files as $key => $abs) {
		if (choosology_catalog_resolve_file('catalog:' . $key, choosology_pics_root(), dirname(__DIR__) . '/images/about') === null) {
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
	$res = choosology_db_all($db, "SELECT * FROM pics WHERE user = ? OR user = '&everyone' ORDER BY (user = '&everyone') ASC, id DESC", array($username));
	/* The list once took in every member's folder; those rows still show where a story uses them. */
	require_once __DIR__ . '/pic-list-helpers.php';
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
		require_once __DIR__ . '/resource-helpers.php';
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
		$aboutDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'about';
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
		foreach (choosology_db_all($db, 'SELECT id, user, filename FROM pics WHERE id IN (' . implode(',', $new) . ')') as $row) {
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
