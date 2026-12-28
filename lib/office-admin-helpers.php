<?php
/**
 * My Office shop items an admin can add and edit (Admin → Office Shop), the
 * requirements that grant items automatically, and the "Degree granted" toast
 * that announces new Degrees and granted items.
 *
 * Rules for an item:
 *   price > 0           anyone can buy it with DataScrip
 *   requirement         it is granted automatically once the member reaches it
 *   both                buying skips the requirement; reaching it grants it free
 *   neither (admin)     a gift: every member receives it
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/office-helpers.php';

/** Item kinds the shop can sell. */
const CHOOSOLOGY_OFFICE_SHOP_KINDS = array('decor', 'trinket');

/** Largest image an admin may upload, in bytes. */
const CHOOSOLOGY_OFFICE_UPLOAD_MAX = 1500000;

/**
 * Requirement types: key => [singular phrase, plural phrase].
 *
 * @return array<string, array{0:string,1:string}>
 */
function choosology_office_requirement_types(): array
{
	return array(
		'experiments' => array('experiment created', 'experiments created'),
		'screens' => array('screen written', 'screens written'),
		'published' => array('published experiment', 'published experiments'),
		'plays' => array('play of your experiments', 'plays of your experiments'),
		'ratings_received' => array('rating on your experiments', 'ratings on your experiments'),
		'ratings_given' => array('rating given', 'ratings given'),
		'login_days' => array('day signed in', 'days signed in'),
		'endings' => array('ending found', 'endings found'),
		'daily_stories' => array('Experiment of the Day', 'Experiments of the Day'),
		'todos_done' => array('to-do finished', 'to-dos finished'),
		'degrees' => array('Degree earned', 'Degrees earned'),
	);
}

/** "5 published experiments", or '' when the item has no requirement. */
function choosology_office_requirement_label(array $item): string
{
	$type = (string) ($item['req_type'] ?? '');
	$count = (int) ($item['req_count'] ?? 0);
	$types = choosology_office_requirement_types();
	if ($type === '' || $count < 1 || !isset($types[$type])) {
		return '';
	}
	switch ($type) {
		case 'experiments': return t('office.req.experiments', array('count' => $count));
		case 'screens': return t('office.req.screens', array('count' => $count));
		case 'todos_done': return t('office.req.todos_done', array('count' => $count));
		case 'published': return t('office.req.published', array('count' => $count));
		case 'plays': return t('office.req.plays', array('count' => $count));
		case 'ratings_received': return t('office.req.ratings_received', array('count' => $count));
		case 'ratings_given': return t('office.req.ratings_given', array('count' => $count));
		case 'login_days': return t('office.req.login_days', array('count' => $count));
		case 'endings': return t('office.req.endings', array('count' => $count));
		case 'daily_stories': return t('office.req.daily_stories', array('count' => $count));
		case 'degrees': return t('office.req.degrees', array('count' => $count));
	}
	return $count . ' ' . $types[$type][$count === 1 ? 0 : 1];
}

/** @return list<string> requirement types used by active items */
function choosology_office_requirement_types_in_use(array $catalog): array
{
	$types = array();
	foreach ($catalog as $item) {
		if (!empty($item['active']) && choosology_office_requirement_label($item) !== '') {
			$types[(string) $item['req_type']] = true;
		}
	}
	return array_keys($types);
}

function choosology_office_item_buyable(array $item): bool
{
	return !empty($item['active'] ?? true)
		&& in_array((string) ($item['kind'] ?? ''), CHOOSOLOGY_OFFICE_SHOP_KINDS, true)
		&& (string) ($item['unlock_rule'] ?? '') !== 'starter'
		&& (int) ($item['price'] ?? 0) > 0;
}

/** Listed in the shop: for sale, or reachable through a requirement. */
function choosology_office_item_in_shop(array $item): bool
{
	return !empty($item['active'] ?? true)
		&& in_array((string) ($item['kind'] ?? ''), CHOOSOLOGY_OFFICE_SHOP_KINDS, true)
		&& (string) ($item['unlock_rule'] ?? '') !== 'starter'
		&& ((int) ($item['price'] ?? 0) > 0 || choosology_office_requirement_label($item) !== '');
}

/** Every member receives an active admin item that has neither a price nor a requirement. */
function choosology_office_item_is_gift(array $item): bool
{
	return !empty($item['active'] ?? true)
		&& (string) ($item['unlock_rule'] ?? '') === 'admin'
		&& (int) ($item['price'] ?? 0) <= 0
		&& choosology_office_requirement_label($item) === '';
}

/**
 * The member's current count for each requested requirement type.
 *
 * @param list<string> $types
 * @return array<string,int>
 */
function choosology_office_requirement_metrics(mysqli $db, string $uname, array $types): array
{
	$out = array();
	$uname = trim($uname);
	if ($uname === '' || $types === array()) {
		return $out;
	}
	$esc = mysqli_real_escape_string($db, $uname);
	$count = static function (string $sql) use ($db): int {
		$r = @mysqli_query($db, $sql);
		$row = $r ? mysqli_fetch_row($r) : null;
		return $row ? (int) $row[0] : 0;
	};
	$discovery = null;
	if (array_intersect($types, array('published', 'plays', 'ratings_received'))) {
		if (!function_exists('choosology_adventure_discovery_sql')) {
			require_once __DIR__ . '/adventure-review-helpers.php';
		}
		/* An author who labels a story honestly earns as much as one who doesn't. */
		$discovery = choosology_adventure_discovery_sql('a', false, true);
	}
	foreach (array_unique($types) as $type) {
		switch ($type) {
			case 'experiments':
				$out[$type] = $count("SELECT COUNT(*) FROM advs WHERE user = '$esc'");
				break;
			case 'screens':
				/* Screens with words on them, in the member's own experiments. CAST keeps the advused index usable. */
				$out[$type] = $count("SELECT COUNT(*) FROM advs a INNER JOIN advscreens s ON s.advused = CAST(a.id AS CHAR)
					WHERE a.user = '$esc' AND s.deleted = 0 AND s.text <> ''");
				break;
			case 'todos_done':
				require_once __DIR__ . '/clipboard-helpers.php';
				$out[$type] = $count("SELECT COUNT(*) FROM clipboard_todos WHERE uname = '$esc' AND done = 1");
				break;
			case 'published':
				$out[$type] = $count("SELECT COUNT(*) FROM advs a WHERE a.user = '$esc' AND $discovery");
				break;
			case 'plays':
				$out[$type] = $count("SELECT COALESCE(SUM(a.play_starts), 0) FROM advs a WHERE a.user = '$esc' AND $discovery");
				break;
			case 'ratings_received':
				$out[$type] = $count("SELECT COUNT(*) FROM ratings r INNER JOIN advs a ON a.id = r.adv
					WHERE a.user = '$esc' AND r.who <> a.user AND $discovery");
				break;
			case 'ratings_given':
				$out[$type] = $count("SELECT COUNT(*) FROM ratings r INNER JOIN advs a ON a.id = r.adv
					WHERE r.who = '$esc' AND a.user <> '$esc'");
				break;
			case 'login_days':
				require_once __DIR__ . '/datascrip-helpers.php';
				$out[$type] = $count("SELECT COUNT(*) FROM datascrip_ledger WHERE uname = '$esc' AND reason_key = 'daily_login'");
				break;
			case 'daily_stories':
				/* Different experiments, however often each has had its turn. */
				$out[$type] = $count("SELECT COUNT(DISTINCT a.id) FROM daily_adventures d INNER JOIN advs a ON a.id = d.adv WHERE a.user = '$esc'");
				break;
			case 'endings':
				require_once __DIR__ . '/ending-helpers.php';
				$out[$type] = $count("SELECT COUNT(*) FROM ending_finds WHERE uname = '$esc'");
				break;
			case 'degrees':
				require_once __DIR__ . '/clipboard-helpers.php';
				$out[$type] = $count("SELECT COUNT(*) FROM user_achievements WHERE uname = '$esc'");
				break;
		}
	}
	return $out;
}

/**
 * Grant every active item whose requirement the member has reached, and every gift.
 *
 * @return list<string> item keys granted now
 */
function choosology_office_sync_requirement_items(mysqli $db, string $uname, ?array $catalog = null, ?array $metrics = null): array
{
	$uname = trim($uname);
	if ($uname === '') {
		return array();
	}
	$catalog = $catalog ?? choosology_office_catalog_map($db);
	$owned = array_fill_keys(choosology_office_owned_keys($db, $uname), true);
	$pending = array();
	foreach ($catalog as $key => $item) {
		if (isset($owned[$key]) || empty($item['active'])) {
			continue;
		}
		if (choosology_office_requirement_label($item) !== '' || choosology_office_item_is_gift($item)) {
			$pending[$key] = $item;
		}
	}
	if ($pending === array()) {
		return array();
	}
	$metrics = $metrics ?? choosology_office_requirement_metrics($db, $uname, choosology_office_requirement_types_in_use($pending));
	$granted = array();
	foreach ($pending as $key => $item) {
		if (choosology_office_item_is_gift($item)) {
			$source = 'gift';
		} elseif ((int) ($metrics[$item['req_type']] ?? 0) >= (int) $item['req_count']) {
			$source = 'requirement';
		} else {
			continue;
		}
		if (choosology_office_grant_item($db, $uname, $key, $source)) {
			$granted[] = $key;
		}
	}
	return $granted;
}

/* ------------------------------------------------------------------ admin editing */

/**
 * Where each décor slot's art goes in the 320x200 room: the built-in samples' extent
 * plus a few pixels (x, y, width, height). Lighting covers the whole office so it can
 * darken or tint everything. Matches SLOT_REGIONS in tools/office-art.py.
 *
 * @return array<string, array{0:int,1:int,2:int,3:int}>
 */
function choosology_office_slot_regions(): array
{
	return array(
		'window' => array(122, 18, 75, 63),
		'frame' => array(114, 14, 91, 75),
		'wallpaper' => array(0, 0, 320, 130),
		'flooring' => array(0, 130, 320, 70),
		'bookshelf' => array(0, 30, 68, 125),
		'corner' => array(221, 108, 69, 61),
		'desk' => array(91, 104, 139, 75),
		'computer' => array(108, 62, 59, 51),
		'mascot' => array(120, 46, 28, 36),
		'lighting' => array(0, 0, 320, 200),
	);
}

/** The window's glass, cleared from uploaded wallpaper (x0, y0, x1, y1 inclusive). */
const CHOOSOLOGY_OFFICE_WINDOW_OPENING = array(126, 22, 192, 76);

/**
 * Slots an admin can add to: the exact upload size (the slot's area), where it is
 * placed in the room, and a note on how it lines up with its neighbours.
 *
 * @return array<string, array{label:string,width:int,height:int,x:int,y:int,kind:string,note:string}>
 */
function choosology_office_admin_slots(): array
{
	$labels = array(
		'window' => 'Window view', 'frame' => 'Window frame', 'wallpaper' => 'Wallpaper', 'flooring' => 'Flooring',
		'bookshelf' => 'Bookshelf', 'corner' => 'Corner', 'desk' => 'Desk',
		'computer' => 'Computer', 'lighting' => 'Lighting', 'mascot' => 'Mascot',
	);
	$notes = array(
		'window' => 'Only the glass shows; the window frame covers a few pixels at each edge.',
		'frame' => 'Frames the glass and holds the sill. Leave the glass (12 px in from the left, 8 down, 67×55) transparent where the view should show; blinds or curtains may cover it.',
		'wallpaper' => 'Covers the back wall. The window opening is cleared for you.',
		'flooring' => 'Covers the floor below the wall.',
		'bookshelf' => 'Stands against the left wall; its foot sits about 4 px above the bottom edge.',
		'corner' => 'Stands on the floor beside the door, below the display shelf.',
		'desk' => 'Keep the desktop on the 5th row from the top (4 px down): the computers, ledger and nameplate sit on it.',
		'computer' => 'Sits on the desk: rest its base on row 46 from the top (the desktop).',
		'mascot' => 'The doll on the computer; owning it lets a member choose who guides them. Name it exactly like its mascot pack. Seat it on row 28 from the top, in the middle; what is below hangs over the screen.',
		'lighting' => 'Covers the whole office. Use transparency for glows, tints and shadows.',
	);
	$regions = choosology_office_slot_regions();
	$out = array();
	foreach (choosology_office_decor_slots() as $slot) {
		$r = $regions[$slot] ?? array(0, 0, 320, 200);
		$out[$slot] = array(
			'label' => $labels[$slot] ?? ucfirst($slot), 'width' => $r[2], 'height' => $r[3],
			'x' => $r[0], 'y' => $r[1], 'kind' => 'decor', 'note' => $notes[$slot] ?? '',
		);
	}
	$out['trinket'] = array(
		'label' => 'Trinket', 'width' => 32, 'height' => 32, 'x' => 0, 'y' => 0, 'kind' => 'trinket',
		'note' => 'Stands on the display shelf; leave the background transparent.',
	);
	return $out;
}

/**
 * Place a slot-sized upload at its spot in a transparent 320x200 room layer (wallpaper
 * gets the window opening cleared). Returns PNG bytes, or '' without GD.
 */
function choosology_office_place_in_room(string $bytes, string $slot): string
{
	if (!function_exists('imagecreatefromstring')) {
		return '';
	}
	$src = @imagecreatefromstring($bytes);
	if (!$src) {
		return '';
	}
	$r = choosology_office_slot_regions()[$slot] ?? array(0, 0, 320, 200);
	$layer = imagecreatetruecolor(320, 200);
	imagealphablending($layer, false);
	imagesavealpha($layer, true);
	imagefill($layer, 0, 0, imagecolorallocatealpha($layer, 0, 0, 0, 127));
	imagecopy($layer, $src, $r[0], $r[1], 0, 0, $r[2], $r[3]);
	imagedestroy($src);
	if ($slot === 'wallpaper') {
		$o = CHOOSOLOGY_OFFICE_WINDOW_OPENING;
		imagefilledrectangle($layer, $o[0], $o[1], $o[2], $o[3], imagecolorallocatealpha($layer, 0, 0, 0, 127));
	}
	ob_start();
	imagepng($layer);
	imagedestroy($layer);
	return (string) ob_get_clean();
}

/**
 * A template for drawing a slot's art: the slot's area cut from an item (or the
 * slot's starter), at exactly the upload size. PNG bytes, or '' without GD.
 */
function choosology_office_template_png(mysqli $db, string $slot, string $itemKey = ''): string
{
	$slots = choosology_office_admin_slots();
	if (!isset($slots[$slot]) || !function_exists('imagecreatefrompng')) {
		return '';
	}
	$catalog = choosology_office_catalog_map($db);
	$item = $catalog[$itemKey] ?? null;
	if ($item === null || choosology_office_item_admin_slot($item) !== $slot) {
		$item = null;
		foreach ($catalog as $c) {
			if (choosology_office_item_admin_slot($c) === $slot && ($slot === 'trinket' || ($c['unlock_rule'] ?? '') === 'starter')) {
				$item = $c;
				break;
			}
		}
	}
	$file = $item ? choosology_office_asset_file((string) $item['asset_path']) : '';
	$im = $file !== '' && is_file($file) ? @imagecreatefrompng($file) : false;
	$w = $slots[$slot]['width'];
	$h = $slots[$slot]['height'];
	$out = imagecreatetruecolor($w, $h);
	imagealphablending($out, false);
	imagesavealpha($out, true);
	imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
	if ($im) {
		imagecopy($out, $im, 0, 0, $slots[$slot]['x'], $slots[$slot]['y'], $w, $h);
		imagedestroy($im);
	}
	ob_start();
	imagepng($out);
	imagedestroy($out);
	return (string) ob_get_clean();
}

/** The admin-facing slot of an item: its décor slot, or "trinket". */
function choosology_office_item_admin_slot(array $item): string
{
	return ($item['kind'] ?? '') === 'trinket' ? 'trinket' : (string) ($item['slot'] ?? '');
}

/**
 * Check an uploaded image: a PNG of exactly the slot's size.
 *
 * @return array{ok:bool,error?:string,width?:int,height?:int}
 */
function choosology_office_image_check(string $bytes, string $slot): array
{
	$slots = choosology_office_admin_slots();
	if (!isset($slots[$slot])) {
		return array('ok' => false, 'error' => 'Choose a slot first.');
	}
	if ($bytes === '' || strlen($bytes) > CHOOSOLOGY_OFFICE_UPLOAD_MAX) {
		return array('ok' => false, 'error' => 'The image must be a PNG under 1.5 MB.');
	}
	$info = @getimagesizefromstring($bytes);
	if (!is_array($info) || (int) ($info[2] ?? 0) !== IMAGETYPE_PNG) {
		return array('ok' => false, 'error' => 'The image must be a PNG file.');
	}
	$w = (int) $info[0];
	$h = (int) $info[1];
	$want = $slots[$slot];
	if ($w !== $want['width'] || $h !== $want['height']) {
		return array(
			'ok' => false,
			'error' => 'The image is ' . $w . '×' . $h . ' px; ' . $want['label'] . ' art needs exactly ' . $want['width'] . '×' . $want['height'] . ' px (its area in the room).',
			'width' => $w,
			'height' => $h,
		);
	}
	return array('ok' => true, 'width' => $w, 'height' => $h);
}

/** Decode a "data:image/png;base64,..." string (or bare base64). '' when it isn't one. */
function choosology_office_decode_image_data(string $data): string
{
	$data = trim($data);
	if ($data === '') {
		return '';
	}
	if (strpos($data, ',') !== false && stripos($data, 'data:') === 0) {
		$data = substr($data, strpos($data, ',') + 1);
	}
	$bytes = base64_decode($data, true);
	return is_string($bytes) ? $bytes : '';
}

/** A free item key: "<slot>__<slug of the name>", numbered if taken. */
function choosology_office_new_item_key(string $slot, string $label, array $catalog): string
{
	$slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $label) ?? '', '_'));
	$slug = substr($slug !== '' ? $slug : 'item', 0, 40);
	$base = $slot . '__' . $slug;
	$key = $base;
	for ($n = 2; isset($catalog[$key]); $n++) {
		$key = $base . '_' . $n;
	}
	return $key;
}

/** Longest item description: what fits a Furnishings tile's four lines under a one-line name. */
const CHOOSOLOGY_OFFICE_BLURB_MAX = 60;

/**
 * Validate an item posted by the editor. A missing image is fine when editing.
 *
 * @return array{ok:bool,error?:string,item?:array}
 */
function choosology_office_admin_validate(array $in, ?array $existing): array
{
	$slots = choosology_office_admin_slots();
	$slot = $existing !== null ? choosology_office_item_admin_slot($existing) : trim((string) ($in['slot'] ?? ''));
	if (!isset($slots[$slot])) {
		return array('ok' => false, 'error' => 'Choose a slot.');
	}
	$label = trim(preg_replace('/\s+/', ' ', (string) ($in['label'] ?? '')) ?? '');
	if ($label === '' || mb_strlen($label) > 60) {
		return array('ok' => false, 'error' => 'Give the item a name (up to 60 characters).');
	}
	$blurb = trim(preg_replace('/\s+/', ' ', (string) ($in['blurb'] ?? '')) ?? '');
	/* An older, longer description can stay as it is, so its item can still be edited or retired. */
	if (mb_strlen($blurb) > CHOOSOLOGY_OFFICE_BLURB_MAX && ($existing === null || $blurb !== trim((string) ($existing['blurb'] ?? '')))) {
		return array('ok' => false, 'error' => 'Keep the description to ' . CHOOSOLOGY_OFFICE_BLURB_MAX . ' characters, so it fits the card.');
	}
	$price = (int) ($in['price'] ?? 0);
	if ($price < 0 || $price > 100000) {
		return array('ok' => false, 'error' => 'Cost must be between 0 and 100000 DataScrip.');
	}
	$reqType = trim((string) ($in['req_type'] ?? ''));
	$reqCount = (int) ($in['req_count'] ?? 0);
	if ($reqType === '') {
		$reqCount = 0;
	} elseif (!isset(choosology_office_requirement_types()[$reqType])) {
		return array('ok' => false, 'error' => 'Unknown requirement.');
	} elseif ($reqCount < 1 || $reqCount > 100000) {
		return array('ok' => false, 'error' => 'A requirement needs a count of at least 1.');
	}
	return array('ok' => true, 'item' => array(
		'slot' => $slot,
		'kind' => $slots[$slot]['kind'],
		'label' => $label,
		'blurb' => $blurb,
		'price' => $price,
		'req_type' => $reqType,
		'req_count' => $reqCount,
		'active' => !empty($in['active']),
	));
}

/** Where admin uploads live: outside the code, so deploys never touch them. */
function choosology_office_upload_dir(): string
{
	if (!function_exists('choosology_pics_root')) {
		require_once dirname(__DIR__) . '/paths-config.php';
	}
	return choosology_pics_root() . DIRECTORY_SEPARATOR . 'office';
}

/** The upload folder, made if needed; '' when it can't be. */
function choosology_office_upload_dir_ready(): string
{
	$dir = choosology_office_upload_dir();
	return is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir) ? $dir : '';
}

/** Path stored in office_catalog for an uploaded file (served by ajax/officeart.php). */
function choosology_office_upload_asset_path(string $file, string $version): string
{
	return 'ajax/officeart.php?f=' . rawurlencode($file) . '&v=' . rawurlencode($version);
}

/** Local file behind an asset path, for building thumbnails. */
function choosology_office_asset_file(string $assetPath): string
{
	if (preg_match('/^ajax\/officeart\.php\?f=([a-z0-9_]+(?:\.thumb)?\.png)/', $assetPath, $m)) {
		return choosology_office_upload_dir() . DIRECTORY_SEPARATOR . rawurldecode($m[1]);
	}
	return dirname(__DIR__) . '/' . ltrim($assetPath, '/');
}

/** Shop crop for each décor slot (x, y, w, h), matching tools/office-art.py. */
function choosology_office_thumb_crop(string $slot): ?array
{
	$crops = array(
		'window' => array(112, 12, 96, 72), 'frame' => array(108, 10, 104, 78), 'wallpaper' => array(0, 0, 160, 120),
		'flooring' => array(100, 110, 120, 90), 'bookshelf' => array(0, 30, 90, 120),
		'corner' => array(210, 100, 80, 60), 'desk' => array(90, 70, 140, 105),
		'computer' => array(104, 62, 68, 51), 'mascot' => array(106, 46, 56, 42), 'lighting' => array(60, 0, 200, 150),
	);
	return $crops[$slot] ?? null;
}

/**
 * Shop thumbnail for a décor item: the starter room with the new piece in place,
 * cropped to its slot (GD). False when GD is missing or a layer can't be read.
 */
function choosology_office_render_thumb(mysqli $db, string $slot, string $itemFile, string $dest): bool
{
	$crop = choosology_office_thumb_crop($slot);
	if ($crop === null || !function_exists('imagecreatefrompng')) {
		return false;
	}
	$starter = array();
	foreach (choosology_office_catalog_map($db) as $item) {
		if (($item['unlock_rule'] ?? '') === 'starter' && !empty($item['slot'])) {
			$starter[(string) $item['slot']] = choosology_office_asset_file((string) $item['asset_path']);
		}
	}
	$root = dirname(__DIR__) . '/images/office/';
	$order = $slot === 'flooring'
		? array('window', 'wallpaper', 'flooring')
		: array('window', 'wallpaper', 'flooring', 'frame', '@' . $root . 'room__fixtures.png', 'bookshelf', 'corner', 'desk', 'computer', 'mascot', '@' . $root . 'room__desk_props.png', 'lighting');
	/* The item in color; the rest of the room as grey placeholders (no lighting effect). */
	$canvas = imagecreatetruecolor(320, 200);
	imagefill($canvas, 0, 0, imagecolorallocate($canvas, 176, 176, 176));
	imagealphablending($canvas, true);
	foreach ($order as $layer) {
		if (in_array($layer, array('lighting', 'mascot'), true) && $layer !== $slot) {
			continue;
		}
		$file = $layer[0] === '@' ? substr($layer, 1) : ($layer === $slot ? $itemFile : ($starter[$layer] ?? ''));
		if ($file === '' || !is_file($file)) {
			continue;
		}
		$im = @imagecreatefrompng($file);
		if ($im) {
			if ($layer !== $slot) {
				imagefilter($im, IMG_FILTER_GRAYSCALE);
				imagefilter($im, IMG_FILTER_CONTRAST, 55);
				imagefilter($im, IMG_FILTER_BRIGHTNESS, 70);
			}
			imagecopy($canvas, $im, 0, 0, 0, 0, 320, 200);
			imagedestroy($im);
		}
	}
	$thumb = imagecrop($canvas, array('x' => $crop[0], 'y' => $crop[1], 'width' => $crop[2], 'height' => $crop[3]));
	imagedestroy($canvas);
	if (!$thumb) {
		return false;
	}
	$ok = imagepng($thumb, $dest);
	imagedestroy($thumb);
	return $ok;
}

/**
 * Create or update a shop item. $imageBytes is required for a new item. $degreeKey makes a
 * new trinket that Degree's own: "trinket__<Degree>", received with it.
 *
 * @return array{ok:bool,error?:string,item_key?:string}
 */
function choosology_office_admin_save(mysqli $db, array $in, string $imageBytes, string $degreeKey = ''): array
{
	$catalog = choosology_office_catalog_map($db);
	$key = trim((string) ($in['item_key'] ?? ''));
	$existing = $key !== '' ? ($catalog[$key] ?? null) : null;
	if ($key !== '' && $existing === null) {
		return array('ok' => false, 'error' => 'That item no longer exists.');
	}
	$check = choosology_office_admin_validate($in, $existing);
	if (!$check['ok']) {
		return $check;
	}
	$item = $check['item'];
	if ($existing === null && $imageBytes === '') {
		return array('ok' => false, 'error' => 'A new item needs an image.');
	}
	if ($existing === null) {
		$key = $degreeKey !== '' ? 'trinket__' . $degreeKey : choosology_office_new_item_key($item['slot'], $item['label'], $catalog);
	}
	if ($existing === null && $item['slot'] === 'mascot') {
		/* It stands for a mascot pack, so it takes that pack's key. */
		require_once __DIR__ . '/guide-helpers.php';
		$packs = array();
		foreach (choosology_guide_load_mascots($db) as $m) {
			if (!isset($catalog['mascot__' . $m['key']])) {
				$packs[mb_strtolower($m['display_name'])] = $m;
			}
		}
		$pack = $packs[mb_strtolower($item['label'])] ?? null;
		if ($pack === null) {
			return array('ok' => false, 'error' => $packs
				? 'Name it like a mascot pack that has no doll yet: ' . implode(', ', array_column($packs, 'display_name')) . '.'
				: 'Every mascot pack has its doll. Add a pack first, under Mascot Packs.');
		}
		$key = 'mascot__' . $pack['key'];
	}

	$assetPath = $existing['asset_path'] ?? '';
	$thumbPath = $existing['thumb_path'] ?? '';
	$perch = $existing['perch'] ?? null;
	if ($imageBytes !== '') {
		$img = choosology_office_image_check($imageBytes, $item['slot']);
		if (!$img['ok']) {
			return $img;
		}
		$dir = choosology_office_upload_dir_ready();
		if ($dir === '') {
			return array('ok' => false, 'error' => 'Could not create the upload folder.');
		}
		$stored = $imageBytes;
		if ($item['kind'] === 'decor') {
			/* Slot-sized art goes to its spot in a full room layer, like the built-ins. */
			$stored = choosology_office_place_in_room($imageBytes, $item['slot']);
			if ($stored === '') {
				return array('ok' => false, 'error' => 'PHP GD is needed to place décor art.');
			}
		}
		$file = $key . '.png';
		if (@file_put_contents($dir . DIRECTORY_SEPARATOR . $file, $stored) === false) {
			return array('ok' => false, 'error' => 'Could not save the image.');
		}
		$version = substr(md5($imageBytes), 0, 10);
		$assetPath = choosology_office_upload_asset_path($file, $version);
		$thumbPath = '';
		if ($item['kind'] === 'decor') {
			$thumbFile = $key . '.thumb.png';
			$thumbPath = choosology_office_render_thumb($db, $item['slot'], $dir . DIRECTORY_SEPARATOR . $file, $dir . DIRECTORY_SEPARATOR . $thumbFile)
				? choosology_office_upload_asset_path($thumbFile, $version)
				: $assetPath;
		}
		$perch = $item['slot'] === 'computer' ? choosology_office_perch_of(array('asset_path' => $assetPath)) : null;
	}

	$rule = $existing['unlock_rule'] ?? ($degreeKey !== '' ? 'degree:' . $degreeKey : 'admin');
	if ($rule === 'shop') {
		$rule = 'admin';
	}
	$sort = $existing['sort'] ?? 0;
	if ($existing === null) {
		$r = mysqli_query($db, 'SELECT COALESCE(MAX(sort), 0) + 1 FROM office_catalog');
		$sort = $r ? (int) mysqli_fetch_row($r)[0] : 1000;
	}
	$e = static function ($v) use ($db): string {
		return "'" . mysqli_real_escape_string($db, (string) $v) . "'";
	};
	$slotSql = $item['kind'] === 'trinket' ? 'NULL' : $e($item['slot']);
	$ok = mysqli_query(
		$db,
		'INSERT INTO office_catalog (item_key, kind, slot, label, blurb, price, asset_path, sort, unlock_rule, req_type, req_count, thumb_path, perch_x, perch_y, active, admin_edited)
		 VALUES (' . implode(', ', array(
			$e($key), $e($item['kind']), $slotSql, $e($item['label']), $e($item['blurb']), (int) $item['price'],
			$e($assetPath), (int) $sort, $e($rule), $e($item['req_type']), (int) $item['req_count'], $e($thumbPath),
			$perch === null ? 'NULL' : (int) $perch[0], $perch === null ? 'NULL' : (int) $perch[1],
			$item['active'] ? 1 : 0, 1,
		)) . ')
		 ON DUPLICATE KEY UPDATE label = VALUES(label), blurb = VALUES(blurb), price = VALUES(price),
			asset_path = VALUES(asset_path), unlock_rule = VALUES(unlock_rule), req_type = VALUES(req_type),
			req_count = VALUES(req_count), thumb_path = VALUES(thumb_path), perch_x = VALUES(perch_x), perch_y = VALUES(perch_y), active = VALUES(active), admin_edited = 1'
	);
	if (!$ok) {
		return array('ok' => false, 'error' => 'Could not save the item.');
	}
	return array('ok' => true, 'item_key' => $key);
}

/**
 * Every catalog item for the editor, with how many members own it.
 *
 * @return list<array<string,mixed>>
 */
function choosology_office_admin_list(mysqli $db): array
{
	$owners = array();
	$r = mysqli_query($db, 'SELECT item_key, COUNT(*) AS n FROM office_inventory GROUP BY item_key');
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$owners[(string) $row['item_key']] = (int) $row['n'];
		}
	}
	$builtIn = array_fill_keys(array_column(choosology_office_catalog_defs(), 'item_key'), true);
	$out = array();
	foreach (choosology_office_catalog_map($db) as $key => $item) {
		$out[] = array(
			'item_key' => $key,
			'slot' => choosology_office_item_admin_slot($item),
			'label' => $item['label'],
			'blurb' => $item['blurb'],
			'price' => (int) $item['price'],
			'req_type' => (string) ($item['req_type'] ?? ''),
			'req_count' => (int) ($item['req_count'] ?? 0),
			'active' => !empty($item['active']),
			'unlock_rule' => $item['unlock_rule'],
			'built_in' => isset($builtIn[$key]),
			'admin_edited' => !empty($item['admin_edited']),
			'asset_url' => choosology_office_asset_url((string) $item['asset_path']),
			'thumb_url' => choosology_office_asset_url(choosology_office_thumb_path($item)),
			'owners' => $owners[$key] ?? 0,
		);
	}
	return $out;
}

/* ------------------------------------------------------------------ "Degree granted" toast */

/** Why an announced item arrived, from its inventory source. */
function choosology_awards_item_reason(array $item, string $source): string
{
	if ($source === 'requirement') {
		$label = choosology_office_requirement_label($item);
		return $label !== '' ? t('office.awards.reason_reached', array('requirement' => $label)) : t('office.awards.reason_requirement');
	}
	if ($source === 'gift') {
		return t('office.awards.reason_gift');
	}
	if (strpos($source, 'degree:') === 0) {
		return t('office.awards.reason_degree');
	}
	return '';
}

/** How long a member's Degrees go unchecked when nothing they did could have earned one (others play their stories). */
const CHOOSOLOGY_AWARDS_EVERY_SECONDS = 300;

/**
 * choosology_awards_collect() for the signed-in member, as every page asks it: counting for all the
 * Degrees takes a dozen queries, so it is done after something that can earn one
 * (choosology_awards_expect()) and otherwise every few minutes.
 */
function choosology_awards_new(mysqli $db, string $uname): array
{
	if (time() < (int) ($_SESSION['awards_next'] ?? 0)) {
		return array();
	}
	$awards = choosology_awards_collect($db, $uname);
	$_SESSION['awards_next'] = time() + CHOOSOLOGY_AWARDS_EVERY_SECONDS;
	return $awards;
}

/**
 * New Degrees and granted office items since the member last saw the toast; marks
 * them seen. The first call for a member only starts the clock (no backlog).
 *
 * A Degree raised to a higher level comes with raised = true, its new level and what its trinket now stands on.
 *
 * @return list<array{kind:string,label:string,blurb:string,reason:string,thumb_url:string,scrip:int,level:int,raised:bool}>
 */
function choosology_awards_collect(mysqli $db, string $uname): array
{
	$uname = trim($uname);
	if ($uname === '') {
		return array();
	}
	if (!function_exists('choosology_achievement_catalog')) {
		require_once __DIR__ . '/clipboard-helpers.php';
	}
	choosology_degree_sync($db, $uname);
	choosology_office_sync_requirement_items($db, $uname);

	$esc = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query($db, "SELECT awards_seen_at, NOW() AS now_at FROM users WHERE name = '$esc' LIMIT 1");
	$row = $r ? mysqli_fetch_assoc($r) : null;
	if (!$row) {
		return array();
	}
	$now = mysqli_real_escape_string($db, (string) $row['now_at']);
	$seen = $row['awards_seen_at'];
	mysqli_query($db, "UPDATE users SET awards_seen_at = '$now' WHERE name = '$esc' LIMIT 1");
	if ($seen === null || $seen === '') {
		return array();
	}
	$seenEsc = mysqli_real_escape_string($db, (string) $seen);

	$out = array();
	$degrees = choosology_achievement_catalog($db);
	$new = choosology_db_all($db, 'SELECT achievement_key, level, earned_at > ? AS is_new FROM user_achievements
		WHERE uname = ? AND COALESCE(level_at, earned_at) > ? AND COALESCE(level_at, earned_at) <= ? ORDER BY COALESCE(level_at, earned_at)',
		array($seen, $uname, $seen, $row['now_at']));
	$trinkets = $new === array() ? array() : choosology_office_catalog_map($db);
	$counts = $new === array() ? array() : choosology_degree_counts($db, $uname, array_intersect_key($degrees, array_flip(array_column($new, 'achievement_key'))));
	$ownedKeys = $new === array() ? array() : choosology_office_owned_keys($db, $uname);
	foreach ($new as $d) {
		$k = (string) $d['achievement_key'];
		if (!isset($degrees[$k])) {
			continue;
		}
		$level = max(1, (int) $d['level']);
		$raised = (int) $d['is_new'] === 0;
		$trinket = in_array('trinket__' . $k, $ownedKeys, true) ? ($trinkets['trinket__' . $k] ?? null) : null;
		$out[] = array(
			'kind' => 'degree',
			'label' => choosology_degree_title($degrees[$k], $level),
			'blurb' => $level > 1 ? choosology_degree_raised_text($degrees[$k], $level, (int) ($counts[$degrees[$k]['metric']] ?? 0)) : (string) $degrees[$k]['blurb'],
			'reason' => $trinket !== null ? choosology_awards_pedestal_text((string) $trinket['label'], $level) : '',
			'thumb_url' => '',
			/* Several levels at once pay several times, so the ledger knows best. */
			'scrip' => (int) choosology_db_value($db, 'SELECT COALESCE(SUM(amount), 0) FROM datascrip_ledger
				WHERE uname = ? AND reason_key = ? AND created_at > ? AND created_at <= ?', array($uname, 'achievement:' . $k, $seen, $row['now_at'])),
			'level' => $level,
			'raised' => $raised,
		);
	}

	$catalog = choosology_office_catalog_map($db);
	$levels = array_map('intval', array_column($new, 'level', 'achievement_key'));
	$r = mysqli_query($db, "SELECT item_key, source FROM office_inventory
		WHERE uname = '$esc' AND acquired_at > '$seenEsc' AND acquired_at <= '$now'
		AND (source IN ('requirement', 'gift') OR source LIKE 'degree:%') ORDER BY acquired_at ASC");
	while ($r && ($g = mysqli_fetch_assoc($r))) {
		$item = $catalog[(string) $g['item_key']] ?? null;
		if ($item === null) {
			continue;
		}
		$held = choosology_office_item_degree($item, $degrees, $levels);
		if ($held !== null) {
			$item['asset_path'] = choosology_degree_trinket_path($held['degree'], $held['level'], (string) $item['asset_path']);
		}
		$out[] = array(
			'kind' => 'item',
			'label' => (string) $item['label'],
			'blurb' => (string) $item['blurb'],
			'reason' => choosology_awards_item_reason($item, (string) $g['source']),
			'thumb_url' => choosology_office_asset_url(choosology_office_thumb_path($item)),
			'scrip' => 0,
			'level' => 0,
			'raised' => false,
		);
	}
	return $out;
}

/** What a trinket stands on from level 2; '' below that. */
function choosology_awards_pedestal_text(string $item, int $level): string
{
	switch ($level) {
		case 2: return t('office.awards.pedestal_copper', array('item' => $item));
		case 3: return t('office.awards.pedestal_silver', array('item' => $item));
		case 4: return t('office.awards.pedestal_gold', array('item' => $item));
	}
	return '';
}

/** Plain-HTML version of the toast for Lite pages. */
function choosology_awards_lite_html(array $awards): string
{
	if ($awards === array()) {
		return '';
	}
	$h = static function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$degrees = array_filter($awards, static function (array $a): bool { return $a['kind'] === 'degree'; });
	$title = th('office.awards.item_title');
	if ($degrees !== array()) {
		$firsts = array_filter($degrees, static function (array $a): bool { return empty($a['raised']); });
		$title = $firsts !== array() ? th('office.awards.degree_title') : th('office.awards.raised_title');
	}
	$html = '<fieldset class="lite-panel lite-awards" role="status"><legend>' . $title . '</legend><ul>';
	foreach ($awards as $a) {
		$html .= '<li>';
		if ($a['kind'] === 'degree') {
			$html .= '<strong>' . $h($a['label']) . '</strong>';
			$html .= $a['blurb'] !== '' ? ' — ' . $h($a['blurb']) : '';
			$html .= $a['reason'] !== '' ? ' ' . $h($a['reason']) : '';
			$html .= $a['scrip'] > 0 ? ' <span class="lite-muted">(' . th('office.awards.scrip', array('amount' => (int) $a['scrip'])) . ')</span>' : '';
		} else {
			$html .= th('office.awards.new_item', array(), array('label' => '<strong>' . $h($a['label']) . '</strong>'));
			$html .= $a['blurb'] !== '' ? ' — ' . $h($a['blurb']) : '';
			$html .= $a['reason'] !== '' ? ' <span class="lite-muted">' . $h($a['reason']) . '</span>' : '';
		}
		$html .= '</li>';
	}
	return $html . '</ul></fieldset>';
}
