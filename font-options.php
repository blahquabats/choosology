<?php
/**
 * Shared adventure / editor font catalog.
 * Merges Choosology site GUI faces with TinyMCE's default font list so nothing
 * disappears when font_family_formats is set explicitly.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/html-sanitizer.php';

/**
 * Choosology site / lab UI faces (webfonts + shell stacks from choosology.css).
 *
 * @return array<string, array{label: string, stack: string, group: string}>
 */
function choosology_font_site_catalog(): array
{
	return array(
		'trebuchet' => array(
			'label' => 'Trebuchet MS',
			'stack' => '"Trebuchet MS", Verdana, Arial, sans-serif',
			'group' => 'site',
		),
		'consolas' => array(
			'label' => 'Consolas',
			'stack' => 'Consolas, "Courier New", Courier, monospace',
			'group' => 'site',
		),
		'segoe_print' => array(
			'label' => 'Segoe Print',
			'stack' => '"Segoe Print", "Comic Sans MS", cursive, sans-serif',
			'group' => 'site',
		),
		'eraser' => array(
			'label' => 'Eraser',
			'stack' => '"Eraser", "Trebuchet MS", sans-serif',
			'group' => 'site',
		),
		'zx_spectrum' => array(
			'label' => 'ZX Spectrum',
			'stack' => '"ZX Spectrum", monospace',
			'group' => 'site',
		),
		'bradley_hand' => array(
			'label' => 'Bradley Hand ITC',
			'stack' => '"Bradley Hand ITC", "Segoe Print", cursive, sans-serif',
			'group' => 'site',
		),
	);
}

/**
 * TinyMCE 7 default font_family_formats entries (standard + symbol faces).
 *
 * @return array<string, array{label: string, stack: string, group: string}>
 */
function choosology_font_tinymce_builtin_catalog(): array
{
	return array(
		'andale_mono' => array(
			'label' => 'Andale Mono',
			'stack' => '"Andale Mono", Times, monospace',
			'group' => 'standard',
		),
		'arial' => array(
			'label' => 'Arial',
			'stack' => 'Arial, Helvetica, sans-serif',
			'group' => 'standard',
		),
		'arial_black' => array(
			'label' => 'Arial Black',
			'stack' => '"Arial Black", "Avant Garde", sans-serif',
			'group' => 'standard',
		),
		'book_antiqua' => array(
			'label' => 'Book Antiqua',
			'stack' => '"Book Antiqua", Palatino, serif',
			'group' => 'standard',
		),
		'comic' => array(
			'label' => 'Comic Sans MS',
			'stack' => '"Comic Sans MS", sans-serif',
			'group' => 'standard',
		),
		'courier' => array(
			'label' => 'Courier New',
			'stack' => '"Courier New", Courier, monospace',
			'group' => 'standard',
		),
		'georgia' => array(
			'label' => 'Georgia',
			'stack' => 'Georgia, Palatino, serif',
			'group' => 'standard',
		),
		'helvetica' => array(
			'label' => 'Helvetica',
			'stack' => 'Helvetica, Arial, sans-serif',
			'group' => 'standard',
		),
		'impact' => array(
			'label' => 'Impact',
			'stack' => 'Impact, Chicago, sans-serif',
			'group' => 'standard',
		),
		'tahoma' => array(
			'label' => 'Tahoma',
			'stack' => 'Tahoma, Arial, Helvetica, sans-serif',
			'group' => 'standard',
		),
		'terminal' => array(
			'label' => 'Terminal',
			'stack' => 'Terminal, Monaco, monospace',
			'group' => 'standard',
		),
		'times' => array(
			'label' => 'Times New Roman',
			'stack' => '"Times New Roman", Times, serif',
			'group' => 'standard',
		),
		'verdana' => array(
			'label' => 'Verdana',
			'stack' => 'Verdana, Geneva, sans-serif',
			'group' => 'standard',
		),
		'symbol' => array(
			'label' => 'Symbol',
			'stack' => 'Symbol',
			'group' => 'symbol',
		),
		'webdings' => array(
			'label' => 'Webdings',
			'stack' => 'Webdings',
			'group' => 'symbol',
		),
		'wingdings' => array(
			'label' => 'Wingdings',
			'stack' => 'Wingdings, "Zapf Dingbats"',
			'group' => 'symbol',
		),
	);
}

/**
 * Full merged catalog: site faces first, then TinyMCE defaults not already listed.
 *
 * @return array<string, array{label: string, stack: string, group: string}>
 */
function choosology_font_catalog(): array
{
	static $merged = null;
	if (is_array($merged)) {
		return $merged;
	}
	$merged = choosology_font_site_catalog();
	$seenLabels = array();
	foreach ($merged as $meta) {
		$seenLabels[strtolower($meta['label'])] = true;
	}
	foreach (choosology_font_tinymce_builtin_catalog() as $key => $meta) {
		$labelKey = strtolower($meta['label']);
		if (isset($seenLabels[$labelKey])) {
			continue;
		}
		$merged[$key] = $meta;
		$seenLabels[$labelKey] = true;
	}
	return $merged;
}

/**
 * Catalog grouped for HTML &lt;optgroup&gt; selects.
 *
 * @return array<string, array<string, array{label: string, stack: string, group: string}>>
 */
function choosology_font_catalog_grouped(): array
{
	$groups = array(
		'site' => array(),
		'standard' => array(),
		'symbol' => array(),
	);
	$labels = array(
		'site' => 'Choosology & site UI',
		'standard' => 'Standard web fonts',
		'symbol' => 'Symbol & decorative',
	);
	$out = array();
	foreach ($labels as $gid => $title) {
		$out[$title] = array();
	}
	foreach (choosology_font_catalog() as $key => $meta) {
		$gid = $meta['group'] ?? 'standard';
		$title = $labels[$gid] ?? $labels['standard'];
		$out[$title][$key] = $meta;
	}
	return $out;
}

/**
 * Resolve a catalog key from a stored label, stack fragment, or legacy value.
 */
function choosology_font_normalize_key(?string $raw): string
{
	$raw = trim((string) $raw);
	if ($raw === '') {
		return 'trebuchet';
	}
	$catalog = choosology_font_catalog();
	if (isset($catalog[$raw])) {
		return $raw;
	}
	$lower = strtolower($raw);
	foreach ($catalog as $key => $meta) {
		if (strtolower($meta['label']) === $lower) {
			return $key;
		}
	}
	$needles = array(
		'andale' => 'andale_mono',
		'arial black' => 'arial_black',
		'book antiqua' => 'book_antiqua',
		'bradley' => 'bradley_hand',
		'comic sans' => 'comic',
		'consolas' => 'consolas',
		'courier' => 'courier',
		'eraser' => 'eraser',
		'georgia' => 'georgia',
		'helvetica' => 'helvetica',
		'impact' => 'impact',
		'segoe print' => 'segoe_print',
		'symbol' => 'symbol',
		'tahoma' => 'tahoma',
		'terminal' => 'terminal',
		'times' => 'times',
		'trebuchet' => 'trebuchet',
		'verdana' => 'verdana',
		'webdings' => 'webdings',
		'wingdings' => 'wingdings',
		'zx spectrum' => 'zx_spectrum',
		'arial' => 'arial',
	);
	foreach ($needles as $frag => $key) {
		if (stripos($lower, $frag) !== false && isset($catalog[$key])) {
			return $key;
		}
	}
	return 'trebuchet';
}

function choosology_font_stack_for_key(string $key): string
{
	$catalog = choosology_font_catalog();
	$key = choosology_font_normalize_key($key);
	return $catalog[$key]['stack'];
}

function choosology_font_label_for_key(string $key): string
{
	$catalog = choosology_font_catalog();
	$key = choosology_font_normalize_key($key);
	return $catalog[$key]['label'];
}

/**
 * TinyMCE font_family_formats string (Label=stack pairs).
 */
function choosology_font_tinymce_formats(): string
{
	$parts = array();
	foreach (choosology_font_catalog() as $meta) {
		$parts[] = $meta['label'] . '=' . $meta['stack'];
	}
	return implode('; ', $parts);
}

/**
 * Extract the first font-family value from a legacy inline style string.
 */
function choosology_style_extract_font_family(string $style): string
{
	if ($style === '') {
		return '';
	}
	if (preg_match('/font-family\s*:\s*([^;]+)/i', $style, $m)) {
		return trim($m[1], " \t\n\r\0\x0B\"'");
	}
	return '';
}

/**
 * Replace or append font-family in a legacy inline style string.
 */
function choosology_style_set_font_family(string $style, string $fontKey): string
{
	$stack = choosology_font_stack_for_key($fontKey);
	$decl = 'font-family:' . $stack;
	if ($style === '') {
		return $decl;
	}
	if (preg_match('/font-family\s*:/i', $style)) {
		return (string) preg_replace('/font-family\s*:\s*[^;]*/i', $decl, $style);
	}
	return rtrim($style, ';') . ';' . $decl;
}

/**
 * Effective default body font key for an advs row.
 */
function choosology_adv_default_font_key(array $adv): string
{
	$fontCol = trim((string) ($adv['font'] ?? ''));
	if ($fontCol !== '') {
		return choosology_font_normalize_key($fontCol);
	}
	$fromStyle = choosology_style_extract_font_family(htmlspecialchars_decode((string) ($adv['textstyle'] ?? '')));
	if ($fromStyle !== '') {
		return choosology_font_normalize_key($fromStyle);
	}
	return 'trebuchet';
}

/**
 * Merge color override into a legacy style string when a simple color column is set.
 */
function choosology_style_apply_color_override(string $style, ?string $color): string
{
	$color = trim((string) $color);
	if ($color === '') {
		return $style;
	}
	if (preg_match('/color\s*:/i', $style)) {
		return (string) preg_replace('/color\s*:\s*[^;]*/i', 'color:' . $color, $style);
	}
	if ($style === '') {
		return 'color:' . $color;
	}
	return rtrim($style, ';') . ';color:' . $color;
}

/**
 * CSS declarations for adventure play typography (body or choice labels).
 *
 * @param 'text'|'choice' $role
 */
function choosology_adv_play_typography_css(array $adv, string $role): string
{
	$fontKey = choosology_adv_default_font_key($adv);
	if ($role === 'choice') {
		$style = htmlspecialchars_decode((string) ($adv['linkstyle'] ?? ''));
		$style = choosology_style_apply_color_override($style, trim((string) ($adv['linkcolor'] ?? '')));
	} else {
		$style = htmlspecialchars_decode((string) ($adv['textstyle'] ?? ''));
		$style = choosology_style_apply_color_override($style, trim((string) ($adv['textcolor'] ?? '')));
	}
	$style = choosology_style_set_font_family($style, $fontKey);
	return choosology_css_decl_safe($style);
}

/**
 * Stored experiment CSS (textstyle, linkstyle, titlestyle) made safe for any
 * style attribute: only allowed properties and values survive
 * (choosology_css_sanitize()), and quotes are dropped so the result cannot
 * end a quoted attribute (unquoted font names still work).
 */
function choosology_css_decl_safe(string $css): string
{
	$css = choosology_css_sanitize(str_replace(array("\r", "\n", "\t"), ' ', $css));
	return trim(str_replace(array('"', "'"), '', $css));
}

/** A stored colour for a style attribute, or $fallback when it is not a plain colour. */
function choosology_css_color_or(?string $color, string $fallback): string
{
	return choosology_css_color_safe((string) ($color ?? ''), $fallback);
}

/**
 * Allow the color forms authors store (hex, rgb/rgba, or a plain name).
 */
function choosology_css_color_safe(string $color, string $fallback): string
{
	$color = trim($color);
	if (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color)) {
		return $color;
	}
	if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/i', $color)) {
		return $color;
	}
	if (preg_match('/^[a-z]{3,20}$/i', $color)) {
		return $color;
	}
	return $fallback;
}

/**
 * Reading surface for Classic and Lite. Screen colors override the adventure
 * the same way view.php does; typography comes from the adventure style columns.
 *
 * @param array<string,mixed> $adv
 * @param array<string,mixed> $screen
 * @return array{background:string,panel:string,text:string,choice:string,title:string,title_html:string}
 */
function choosology_adv_reading_presentation(array $adv, array $screen = array()): array
{
	$screenBg = trim((string) ($screen['screenbgcolor'] ?? ''));
	$bgPic = (string) ($adv['bgpic'] ?? '');
	if ($screenBg !== '') {
		$background = 'background-color:' . choosology_css_color_safe($screenBg, '#edf3ff') . ';';
	} elseif ($bgPic !== '' && function_exists('choosology_adv_pic_usable_for_display') && choosology_adv_pic_usable_for_display($bgPic) && function_exists('getPicUrl')) {
		$url = getPicUrl($bgPic, false);
		if ($url !== '') {
			$background = 'background-image:url("' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '");background-size:cover;background-position:center center;background-repeat:no-repeat;';
		} else {
			$background = 'background-color:' . choosology_css_color_safe((string) ($adv['bg'] ?? ''), '#edf3ff') . ';';
		}
	} else {
		$background = 'background-color:' . choosology_css_color_safe((string) ($adv['bg'] ?? ''), '#edf3ff') . ';';
	}

	$box = trim((string) ($screen['screenboxcolor'] ?? ''));
	if ($box === '') {
		$box = trim((string) ($adv['box'] ?? ''));
	}
	$box = choosology_css_color_safe($box, '#f5f3e5');
	$bw = (int) ($adv['borderwidth'] ?? 2);
	if ($bw < 0) {
		$bw = 0;
	}
	if ($bw > 24) {
		$bw = 24;
	}
	$border = choosology_css_color_safe((string) ($adv['border'] ?? ''), '#333333');
	$panel = 'background-color:' . $box . ';border:' . $bw . 'px solid ' . $border . ';';

	return array(
		'background' => $background,
		'panel' => $panel,
		'text' => choosology_css_decl_safe(choosology_adv_play_typography_css($adv, 'text')),
		'choice' => choosology_css_decl_safe(choosology_adv_play_typography_css($adv, 'choice')),
		'title' => choosology_css_decl_safe(htmlspecialchars_decode((string) ($adv['titlestyle'] ?? ''))),
		'title_html' => choosology_title_html($adv['title'] ?? ''),
	);
}
