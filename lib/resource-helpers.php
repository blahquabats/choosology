<?php
/**
 * Uploaded pictures. The small helpers are pure; choosology_picture_store() saves one, for
 * Classic's Resources and for the profile image (Classic My Information, 3.1 My Account).
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';

/** Who holds the pictures of visitors trying the editor (lib/visitor-pictures.php). No account can have this name. */
const CHOOSOLOGY_VISITOR_PICTURE_OWNER = '&visitor';

/** Resources keeps a picture as it was sent, so it has to be small already. */
const CHOOSOLOGY_PICTURE_MAX_BYTES = 1024 * 1024;
/** A profile image or a pasted one is redrawn at this size (longest side), so it may start out as a photo off a phone. */
const CHOOSOLOGY_PROFILE_PICTURE_SIZE = 1000;
const CHOOSOLOGY_PROFILE_PICTURE_MAX_BYTES = 12 * 1024 * 1024;

/** Pure: "8M" and the like, as php.ini writes them, in bytes. */
function choosology_ini_bytes(string $value): int
{
	$unit = array('k' => 1024, 'm' => 1048576, 'g' => 1073741824)[strtolower(substr(trim($value), -1))] ?? 1;
	return (int) ((float) $value * $unit);
}

/** The largest profile image taken here: ours, or the server's own limit if that is lower. */
function choosology_profile_picture_max_bytes(): int
{
	$limits = array(CHOOSOLOGY_PROFILE_PICTURE_MAX_BYTES);
	foreach (array('upload_max_filesize', 'post_max_size') as $setting) {
		$bytes = choosology_ini_bytes((string) ini_get($setting));
		if ($bytes > 0) {
			$limits[] = $bytes;
		}
	}
	return min($limits);
}

/** The same in whole MB, for messages. */
function choosology_profile_picture_max_mb(): int
{
	return max(1, intdiv(choosology_profile_picture_max_bytes(), 1048576));
}

/** Pure: whether decoding a picture of this size fits in the memory PHP may still use (about 5 bytes a pixel). */
function choosology_picture_fits_memory(int $width, int $height, string $limit, int $used): bool
{
	$bytes = choosology_ini_bytes($limit);
	return $bytes <= 0 || $width * $height * 5 + 16 * 1048576 < $bytes - $used;
}

/**
 * Pure: how a camera was held (EXIF orientation, 1-8), from a JPEG's first bytes. 1 = upright or not said.
 * Read by hand because PHP's exif extension isn't on every server.
 */
function choosology_jpeg_orientation(string $head): int
{
	$at = 2;
	while (substr($head, 0, 2) === "\xFF\xD8" && strlen($head) >= $at + 4 && $head[$at] === "\xFF") {
		$marker = ord($head[$at + 1]);
		$length = unpack('n', $head, $at + 2)[1];
		if ($marker === 0xDA || $length < 2) {
			break;
		}
		if ($marker === 0xE1 && substr($head, $at + 4, 6) === "Exif\0\0") {
			$tiff = substr($head, $at + 10, $length - 8);
			if (strlen($tiff) < 14) {
				break;
			}
			list($short, $long) = substr($tiff, 0, 2) === 'II' ? array('v', 'V') : array('n', 'N');
			$ifd = unpack($long, $tiff, 4)[1];
			if ($ifd + 2 > strlen($tiff)) {
				break;
			}
			$entries = unpack($short, $tiff, $ifd)[1];
			for ($i = 0; $i < $entries && $ifd + 14 + $i * 12 <= strlen($tiff); $i++) {
				if (unpack($short, $tiff, $ifd + 2 + $i * 12)[1] === 0x0112) {
					$way = unpack($short, $tiff, $ifd + 10 + $i * 12)[1];
					return $way >= 1 && $way <= 8 ? $way : 1;
				}
			}
			break;
		}
		$at += 2 + $length;
	}
	return 1;
}

/** Turns a decoded picture upright. */
function choosology_picture_upright(GdImage $im, int $orientation): GdImage
{
	$turn = array(3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90)[$orientation] ?? 0;
	if ($turn !== 0) {
		$im = imagerotate($im, $turn, 0);
	}
	if (in_array($orientation, array(2, 4, 5, 7), true)) {
		imageflip($im, IMG_FLIP_HORIZONTAL);
	}
	return $im;
}

/** Writes a large PNG with nothing see-through as a JPEG, in place, when that at least halves it. */
function choosology_picture_png_to_jpeg(string $path): bool
{
	$size = (int) filesize($path);
	$im = $size > 200 * 1024 ? @imagecreatefrompng($path) : false;
	if (!$im) {
		return false;
	}
	for ($y = imagesy($im) - 1; $y >= 0; $y--) {
		for ($x = imagesx($im) - 1; $x >= 0; $x--) {
			if ((imagecolorat($im, $x, $y) >> 24) & 0x7F) {
				return false;
			}
		}
	}
	ob_start();
	imagejpeg($im, null, 86);
	$jpeg = (string) ob_get_clean();
	return $jpeg !== '' && strlen($jpeg) * 2 <= $size && file_put_contents($path, $jpeg) !== false;
}

/**
 * Saves one uploaded picture among a member's pictures (table pics), with its thumbnail.
 *
 * $redraw (a profile image, or one pasted into a screen): upright, at most CHOOSOLOGY_PROFILE_PICTURE_SIZE,
 * and without what a phone writes into the file, such as where it was taken. A GIF within the usual
 * limit stays as it is, so that it can move. A photo that arrives as a PNG, as a browser's "Copy image"
 * makes it, becomes a JPEG.
 *
 * @param array<string,mixed> $file one entry of $_FILES
 * @return array{ok:bool,error?:string,id?:int}
 */
function choosology_picture_store(mysqli $db, string $user, array $file, bool $redraw, string $name = '', string $cat = ''): array
{
	$fail = static fn(string $error): array => array('ok' => false, 'error' => $error);
	$tooLarge = $redraw ? t('account.picture.too_large', array('mb' => choosology_profile_picture_max_mb())) : t('resources.error.too_large');
	if (!choosology_gd_available()) {
		return $fail('Image uploads require the PHP GD extension (install php-gd / php8.3-gd). Without it, thumbnails become full-size and break the UI.');
	}
	$code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
	if ($code === UPLOAD_ERR_NO_FILE) {
		return $fail(t($redraw ? 'account.picture.none' : 'resources.error.no_image'));
	}
	if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
		return $fail($tooLarge);
	}
	if ($code !== UPLOAD_ERR_OK) {
		return $fail(t('resources.error.upload_failed'));
	}
	$size = (int) ($file['size'] ?? 0);
	if ($size < 1) {
		return $fail(t('resources.error.empty_file'));
	}
	if ($size > ($redraw ? choosology_profile_picture_max_bytes() : CHOOSOLOGY_PICTURE_MAX_BYTES)) {
		return $fail($tooLarge);
	}
	$tmp = (string) ($file['tmp_name'] ?? '');
	if ($tmp === '' || !is_uploaded_file($tmp)) {
		return $fail(t('resources.error.not_accepted'));
	}
	$mime = '';
	if (function_exists('finfo_open')) {
		$mime = (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $tmp);
	} elseif (function_exists('mime_content_type')) {
		$mime = (string) @mime_content_type($tmp);
	}
	$ext = choosology_resource_ext_for_mime($mime);
	if ($ext === '') {
		return $fail(t('resources.error.type'));
	}
	$info = @getimagesize($tmp);
	if (!$info) {
		return $fail(t('resources.error.not_image'));
	}
	if (!choosology_picture_fits_memory((int) $info[0], (int) $info[1], (string) ini_get('memory_limit'), memory_get_usage())) {
		return $fail(t('account.picture.too_many_pixels'));
	}

	$dir = playerDir($user);
	$thumbDir = $dir . DIRECTORY_SEPARATOR . 'thumbs';
	if (!is_dir($thumbDir) && !mkdir($thumbDir, 0775, true)) {
		return $fail(t('resources.error.no_thumb_dir'));
	}
	$filename = substr('pic_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $ext, 0, 75);
	$dest = $dir . DIRECTORY_SEPARATOR . $filename;
	$thumbDest = $thumbDir . DIRECTORY_SEPARATOR . $filename;
	$undo = static function (string $error) use (&$dest, &$thumbDest, $fail): array {
		@unlink($dest);
		@unlink($thumbDest);
		return $fail($error);
	};
	$redraw = $redraw && !($mime === 'image/gif' && $size <= CHOOSOLOGY_PICTURE_MAX_BYTES);
	if ($redraw ? !choosology_make_image_thumb($tmp, $dest, $mime, CHOOSOLOGY_PROFILE_PICTURE_SIZE) : !move_uploaded_file($tmp, $dest)) {
		return $undo(t($redraw ? 'resources.error.not_image' : 'resources.error.save_file'));
	}
	if ($redraw && $mime === 'image/png' && choosology_picture_png_to_jpeg($dest)) {
		$mime = 'image/jpeg';
		$filename = substr($filename, 0, -3) . 'jpg';
		rename($dest, $dir . DIRECTORY_SEPARATOR . $filename);
		$dest = $dir . DIRECTORY_SEPARATOR . $filename;
		$thumbDest = $thumbDir . DIRECTORY_SEPARATOR . $filename;
	}
	if (!choosology_make_image_thumb($dest, $thumbDest, $mime)) {
		return $undo('Could not create image thumbnail. Ensure PHP GD supports this image type.');
	}
	$name = trim($name) !== '' ? trim($name) : pathinfo((string) ($file['name'] ?? $filename), PATHINFO_FILENAME);
	if (choosology_db_exec(
		$db,
		'INSERT INTO pics (filename, imagename, cat, size, uploaded, user, type) VALUES (?, ?, ?, ?, NOW(), ?, ?)',
		array($filename, choosology_text_clip($name, 75), choosology_text_clip(trim($cat), 75), choosology_resource_format_size((int) filesize($dest)), $user, $mime)
	) < 1) {
		return $undo(t('resources.error.save_record'));
	}
	return array('ok' => true, 'id' => choosology_db_insert_id());
}

function choosology_resource_format_size(int $bytes): string
{
	if ($bytes >= 1048576) {
		return round($bytes / 1048576, 1) . ' MB';
	}
	if ($bytes >= 1024) {
		return round($bytes / 1024, 1) . ' KB';
	}
	return $bytes . ' B';
}

function choosology_resource_ext_for_mime(string $mime): string
{
	$map = array(
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/gif' => 'gif',
		'image/webp' => 'webp',
	);
	return $map[$mime] ?? '';
}
