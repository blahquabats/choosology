<?php
/**
 * Author HTML, cleaned against an allowlist.
 *
 * Authors style their writing in the editor (TinyMCE) and by pasting into it;
 * they never write HTML themselves, and nothing they save can run script.
 * Everything authors write as HTML (screen text, choice labels, profile
 * notes) goes through choosology_html_sanitize() when it is saved and again
 * when it is shown, so rows saved before this existed are cleaned too.
 *
 * Kept: the formatting tags the editor and ordinary pastes produce (paragraphs,
 * headings, lists, tables, links, images from the lab or ordinary image URLs,
 * fonts, colours) and a list of harmless CSS properties.
 * Removed with their contents: script, style, embedded frames and objects,
 * forms, SVG/MathML. Other unknown tags are unwrapped (their text stays).
 * Removed attributes: every on* handler, id, class, name, data-* and anything
 * not on the list; links and images must use http(s), mailto (links) or a
 * relative address. CSS loses url(), expressions, positioning and z-index.
 *
 * The editor's settings mirror these lists (choosology_html_editor_config())
 * so what an author sees while writing is what gets saved.
 */

/** Elements removed together with everything inside them. */
const CHOOSOLOGY_HTML_DROP = array(
	'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'noembed',
	'template', 'svg', 'math', 'form', 'input', 'button', 'select', 'option', 'optgroup', 'textarea',
	'link', 'meta', 'base', 'title', 'head', 'audio', 'video', 'source', 'track', 'canvas', 'dialog',
	'portal', 'slot', 'xml', 'param', 'marquee', 'blink',
);

/**
 * Elements each profile keeps, with the attributes each may carry beyond the
 * shared ones (style, title, dir, lang).
 */
function choosology_html_profile(string $profile): array
{
	static $inline = null, $block = null, $bio = null, $title = null;
	if ($inline === null) {
		$inline = array(
			'span' => array(), 'b' => array(), 'strong' => array(), 'i' => array(), 'em' => array(),
			'u' => array(), 's' => array(), 'strike' => array(), 'del' => array(), 'ins' => array(),
			'sub' => array(), 'sup' => array(), 'small' => array(), 'big' => array(), 'mark' => array(),
			'abbr' => array(), 'cite' => array(), 'q' => array('cite'), 'code' => array(), 'br' => array(),
			'font' => array('color', 'face', 'size'), 'p' => array('align'), 'div' => array('align'),
			'img' => array('src', 'alt', 'width', 'height', 'border', 'align', 'hspace', 'vspace'),
		);
		$block = $inline + array(
			'a' => array('href', 'target', 'rel'),
			'h1' => array('align'), 'h2' => array('align'), 'h3' => array('align'),
			'h4' => array('align'), 'h5' => array('align'), 'h6' => array('align'),
			'blockquote' => array('cite'), 'pre' => array(), 'hr' => array('align', 'width', 'size', 'noshade'),
			'center' => array(), 'address' => array(), 'figure' => array(), 'figcaption' => array(),
			'ul' => array('type'), 'ol' => array('type', 'start', 'reversed'), 'li' => array('value', 'type'),
			'dl' => array(), 'dt' => array(), 'dd' => array(),
			'table' => array('border', 'cellpadding', 'cellspacing', 'width', 'height', 'align', 'bgcolor', 'summary'),
			'caption' => array('align'), 'colgroup' => array('span', 'width'), 'col' => array('span', 'width'),
			'thead' => array('align', 'valign'), 'tbody' => array('align', 'valign'), 'tfoot' => array('align', 'valign'),
			'tr' => array('align', 'valign', 'bgcolor'),
			'td' => array('colspan', 'rowspan', 'width', 'height', 'align', 'valign', 'bgcolor', 'nowrap', 'scope'),
			'th' => array('colspan', 'rowspan', 'width', 'height', 'align', 'valign', 'bgcolor', 'nowrap', 'scope'),
		);
		$bio = array_intersect_key($block, array_flip(array(
			'p', 'br', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'a', 'ul', 'ol', 'li', 'blockquote',
			'font', 'sub', 'sup', 'small',
		)));
		$title = array_intersect_key($inline, array_flip(array(
			'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'sub', 'sup', 'small', 'big', 'font',
		)));
	}
	if ($profile === 'inline') {
		return $inline;
	}
	if ($profile === 'title') {
		return $title;
	}
	if ($profile === 'bio') {
		return $bio;
	}
	return $block;
}

/** CSS properties authors may set (the editor's valid_styles uses the same list). */
const CHOOSOLOGY_CSS_PROPERTIES = array(
	'color', 'background-color', 'background', 'opacity',
	'font', 'font-family', 'font-size', 'font-style', 'font-weight', 'font-variant',
	'text-align', 'text-decoration', 'text-decoration-line', 'text-decoration-color', 'text-decoration-style',
	'text-indent', 'text-transform', 'text-shadow', 'letter-spacing', 'word-spacing', 'line-height',
	'white-space', 'vertical-align', 'direction', 'word-break', 'overflow-wrap', 'word-wrap',
	'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
	'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
	'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
	'border-color', 'border-style', 'border-width', 'border-radius',
	'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
	'border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style',
	'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
	'border-collapse', 'border-spacing', 'box-shadow',
	'width', 'height', 'max-width', 'max-height', 'min-width', 'min-height',
	'float', 'clear', 'display', 'overflow', 'visibility',
	'list-style', 'list-style-type', 'list-style-position',
	'caption-side', 'table-layout', 'empty-cells',
);

/** Pure: a style attribute with only allowed, harmless declarations ('' if none). */
function choosology_css_sanitize(string $style): string
{
	$style = html_entity_decode($style, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	if (strlen($style) > 2000) {
		$style = substr($style, 0, 2000);
	}
	/* Escapes, comments, markup and braces only serve to hide something. */
	if (preg_match('/[\\\\<>{}]|\/\*/', $style)) {
		return '';
	}
	$allowed = array_flip(CHOOSOLOGY_CSS_PROPERTIES);
	$keep = array();
	foreach (preg_split('/;(?=(?:[^"\']*["\'][^"\']*["\'])*[^"\']*$)/', $style) as $decl) {
		$parts = explode(':', $decl, 2);
		if (count($parts) !== 2) {
			continue;
		}
		$prop = strtolower(trim($parts[0]));
		$value = trim(preg_replace('/\s+/', ' ', $parts[1]));
		if ($value === '' || !isset($allowed[$prop]) || strlen($value) > 300) {
			continue;
		}
		if (preg_match('/url\s*\(|expression|javascript|vbscript|behavior|binding|@|image-set|element\s*\(|attr\s*\(/i', $value)) {
			continue;
		}
		/* No pulling text over the page around it. */
		if (strpos($prop, 'margin') === 0 && preg_match('/(^|[\s(])-\s*\d/', $value)) {
			continue;
		}
		if ($prop === 'display' && !preg_match('/^(block|inline|inline-block|none|list-item|table|table-row|table-cell|table-caption|table-row-group|table-header-group|table-footer-group|table-column|table-column-group|flex|inline-flex)(\s*!important)?$/i', $value)) {
			continue;
		}
		if (!preg_match('/^[#%(),.\/\'"!\w\s+-]+$/u', $value)) {
			continue;
		}
		/* Sizes that would push the page around it out of shape. */
		if (choosology_css_length_too_large($value)) {
			continue;
		}
		$keep[] = $prop . ': ' . $value;
	}
	return implode('; ', $keep);
}

/** Pure: does a CSS value hold a length past what a story page can hold (2000px, 100em, 100vw)? */
function choosology_css_length_too_large(string $value): bool
{
	if (!preg_match_all('/(\d+(?:\.\d+)?)\s*(px|pt|pc|cm|mm|in|em|rem|vw|vh|vmin|vmax|ch|ex)\b/i', $value, $m, PREG_SET_ORDER)) {
		return false;
	}
	$limits = array('px' => 2000, 'pt' => 1500, 'pc' => 125, 'cm' => 53, 'mm' => 530, 'in' => 21,
		'em' => 100, 'rem' => 100, 'ch' => 200, 'ex' => 200, 'vw' => 100, 'vh' => 100, 'vmin' => 100, 'vmax' => 100);
	foreach ($m as $hit) {
		if ((float) $hit[1] > $limits[strtolower($hit[2])]) {
			return true;
		}
	}
	return false;
}

/** Pure: may this address be a link (href) or quotation source? */
function choosology_html_link_ok(string $url): bool
{
	$url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	/* Browsers ignore tabs, newlines and control characters inside a scheme ("java\tscript:"). */
	$probe = preg_replace('/[\x00-\x20\x7f]+/', '', $url);
	if ($url === '' || strlen($url) > 2000) {
		return false;
	}
	if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $probe, $m)) {
		return in_array(strtolower($m[1]), array('http', 'https', 'mailto'), true);
	}
	return strpos($probe, '\\') === false;
}

/** Pure: may this address be an image? Our pictures, or an ordinary image URL. */
function choosology_html_image_ok(string $src): bool
{
	$probe = preg_replace('/[\x00-\x20\x7f]+/', '', trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $probe, $m) && !in_array(strtolower($m[1]), array('http', 'https'), true)) {
		return false;
	}
	return choosology_screen_html_img_src_allowed($src);
}

/** Pure: one attribute value checked for its kind; null drops the attribute. */
function choosology_html_attr_value(string $tag, string $name, string $value): ?string
{
	switch ($name) {
		case 'href':
		case 'cite':
			return choosology_html_link_ok($value) ? trim($value) : null;
		case 'src':
			return choosology_html_image_ok($value) ? trim($value) : null;
		case 'style':
			$css = choosology_css_sanitize($value);
			return $css === '' ? null : $css;
		case 'target':
			return strtolower(trim($value)) === '_blank' ? '_blank' : null;
		case 'rel':
			return null; /* set by the sanitizer for links that open a new window */
		case 'width':
		case 'height':
		case 'border':
		case 'cellpadding':
		case 'cellspacing':
		case 'hspace':
		case 'vspace':
		case 'size':
			if ($tag === 'font') {
				return preg_match('/^[+-]?[1-7]$/', trim($value)) ? trim($value) : null;
			}
			return preg_match('/^\d{1,4}(px|%)?$/', trim($value)) ? trim($value) : null;
		case 'colspan':
		case 'rowspan':
		case 'start':
		case 'value':
		case 'span':
			return preg_match('/^\d{1,4}$/', trim($value)) ? trim($value) : null;
		case 'color':
		case 'bgcolor':
			return preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i', trim($value)) ? trim($value) : null;
		case 'face':
			return preg_match('/^[\w\s,\'"-]{1,120}$/u', $value) ? $value : null;
		case 'align':
			return in_array(strtolower(trim($value)), array('left', 'right', 'center', 'justify', 'top', 'middle', 'bottom'), true) ? strtolower(trim($value)) : null;
		case 'valign':
			return in_array(strtolower(trim($value)), array('top', 'middle', 'bottom', 'baseline'), true) ? strtolower(trim($value)) : null;
		case 'dir':
			return in_array(strtolower(trim($value)), array('ltr', 'rtl', 'auto'), true) ? strtolower(trim($value)) : null;
		case 'type':
			return preg_match('/^(1|a|A|i|I|disc|circle|square)$/', trim($value)) ? trim($value) : null;
		case 'scope':
			return in_array(strtolower(trim($value)), array('row', 'col', 'rowgroup', 'colgroup'), true) ? strtolower(trim($value)) : null;
		case 'nowrap':
		case 'noshade':
		case 'reversed':
			return $name;
		case 'lang':
			return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/i', trim($value)) ? trim($value) : null;
		case 'title':
		case 'alt':
		case 'summary':
			return mb_substr($value, 0, 300);
	}
	return null;
}

/** Walk $parent's children, keeping only what $allowed lists. */
function choosology_html_clean_children(DOMNode $parent, array $allowed): void
{
	$drop = array_flip(CHOOSOLOGY_HTML_DROP);
	$shared = array('style', 'title', 'dir', 'lang');
	$child = $parent->firstChild;
	while ($child !== null) {
		$next = $child->nextSibling;
		if ($child instanceof DOMText && !($child instanceof DOMCdataSection)) {
			$child = $next;
			continue;
		}
		if (!($child instanceof DOMElement)) {
			$parent->removeChild($child); /* comments (Word's conditional ones too), CDATA, processing instructions */
			$child = $next;
			continue;
		}
		$tag = strtolower($child->nodeName);
		if (isset($drop[$tag])) {
			$parent->removeChild($child);
			$child = $next;
			continue;
		}
		if (!isset($allowed[$tag])) {
			/* Unknown wrapper: keep its contents in its place, then clean them. */
			$first = $child->firstChild;
			while ($child->firstChild !== null) {
				$parent->insertBefore($child->firstChild, $child);
			}
			$parent->removeChild($child);
			$child = $first ?? $next;
			continue;
		}
		$ok = array_flip(array_merge($shared, $allowed[$tag]));
		$attrs = array();
		foreach ($child->attributes as $attr) {
			$attrs[] = array(strtolower($attr->nodeName), $attr->nodeValue ?? '');
		}
		foreach ($attrs as list($name, $_)) {
			$child->removeAttribute($name);
		}
		$keepNode = true;
		foreach ($attrs as list($name, $value)) {
			if (!isset($ok[$name])) {
				continue;
			}
			$clean = choosology_html_attr_value($tag, $name, (string) $value);
			if ($clean === null) {
				if ($tag === 'img' && $name === 'src') {
					$keepNode = false;
				}
				continue;
			}
			$child->setAttribute($name, $clean);
		}
		if ($tag === 'img' && !$child->hasAttribute('src')) {
			$keepNode = false;
		}
		if (!$keepNode) {
			$parent->removeChild($child);
			$child = $next;
			continue;
		}
		if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
			$child->setAttribute('rel', 'noopener noreferrer nofollow');
		} elseif ($tag === 'a' && $child->hasAttribute('href')) {
			$child->setAttribute('rel', 'nofollow');
		}
		choosology_html_clean_children($child, $allowed);
		$child = $next;
	}
}

/**
 * Clean author HTML. $profile: 'block' (screen text), 'inline' (choice
 * labels), 'bio' (profile notes, experiment notes), 'title' (experiment
 * titles: older ones carry <font> and similar markup). Safe to run on already-clean HTML: the
 * result does not change.
 */
function choosology_html_sanitize(string $html, string $profile = 'block'): string
{
	if ($html === '' || (strpos($html, '<') === false && strpos($html, '&') === false && strpos($html, '>') === false)) {
		return $html;
	}
	/* libxml reads Word's prefixed tags (<o:p>) as their bare names (<p>): take the tags out, keep their text. */
	$html = (string) preg_replace('#</?[a-z][a-z0-9]*:[a-z][a-z0-9_.-]*\b[^>]*>#i', '', $html);
	/* Document tags would end the fragment early; their contents stay (and are cleaned). */
	$html = (string) preg_replace('#<(?:!doctype|/?html|/?head|/?body)\b[^>]*>#i', '', $html);
	$doc = new DOMDocument('1.0', 'UTF-8');
	$prev = libxml_use_internal_errors(true);
	/* The fragment's root is <body> itself, so stray closing tags (</div>, </body>)
	   are ignored by the parser instead of ending the fragment early. */
	$doc->loadHTML(
		'<?xml encoding="UTF-8"?><!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html,
		LIBXML_NONET | LIBXML_COMPACT | LIBXML_HTML_NODEFDTD
	);
	libxml_clear_errors();
	libxml_use_internal_errors($prev);
	$root = $doc->getElementsByTagName('body')->item(0);
	if ($root === null) {
		return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
	}
	choosology_html_clean_children($root, choosology_html_profile($profile));
	$out = '';
	foreach ($root->childNodes as $node) {
		$out .= $doc->saveHTML($node);
	}
	return $out;
}

/*
 * How author text is stored. The site's first years saved it entity-encoded, most of it twice
 * ("&amp;lt;p&amp;gt;"), and those rows are still there, so reading undoes that encoding. A "<" the
 * author typed must come through the same reading as a "<", not as the start of a tag: it is stored
 * as a number ("&#60;"), which the old encoding never used.
 *   Rich text (screens, choice labels): choosology_author_html() saves, choosology_stored_html() reads.
 *   Plain fields (titles, notes, tags, screen names): choosology_plain_store() saves exactly what was
 *   typed, choosology_plain_text() reads.
 */

/** Pure: HTML an author wrote, cleaned and as it is stored. Doing it twice changes nothing. */
function choosology_author_html(string $html, string $profile): string
{
	$html = (string) preg_replace('/&amp;(?=#?\w+;)/', '&#38;', choosology_html_sanitize($html, $profile));
	return strtr($html, array('&lt;' => '&#60;', '&gt;' => '&#62;', '&quot;' => '&#34;'));
}

/** Pure: stored rich text as HTML, not yet cleaned. Text with real tags in it was never encoded. */
function choosology_stored_html($stored): string
{
	$html = (string) ($stored ?? '');
	for ($i = 0; $i < 2 && !preg_match('#</?[a-z][^<>]*>#i', $html); $i++) {
		/* Not htmlspecialchars_decode(): that also decodes "&#60;". */
		$html = strtr($html, array('&amp;' => '&', '&lt;' => '<', '&gt;' => '>', '&quot;' => '"', '&#039;' => "'", '&#39;' => "'"));
	}
	return $html;
}

/** Pure: what was typed into a plain field, as it is stored, in at most $max characters. For typed text only, once. */
function choosology_plain_store(string $typed, int $max): string
{
	$typed = mb_substr(mb_scrub(trim($typed), 'UTF-8'), 0, $max, 'UTF-8');
	do {
		$out = str_replace('<', '&#60;', (string) preg_replace('/&(?=#?\w+;)/', '&#38;', $typed));
		$over = mb_strlen($out, 'UTF-8') - $max;
		$typed = $over > 0 ? mb_substr($typed, 0, -1, 'UTF-8') : $typed;
	} while ($over > 0);
	return rtrim($out);
}

/** Pure: a stored plain field as text, not escaped. Tags in it are old formatting, and go. */
function choosology_plain_text($stored): string
{
	return trim(html_entity_decode(strip_tags(choosology_stored_html($stored)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** The same, escaped for HTML. */
function choosology_plain_text_html($value): string
{
	return htmlspecialchars(choosology_plain_text($value), ENT_QUOTES, 'UTF-8');
}

/** A screen's stored text, ready to show. */
function choosology_screen_body_html($stored): string
{
	$html = choosology_html_sanitize(choosology_stored_html($stored), 'block');
	if (function_exists('choosology_omit_unreachable_pic_images')) {
		$html = choosology_omit_unreachable_pic_images($html);
	}
	return choosology_screen_line_breaks($html);
}

/**
 * Pure: older screens were typed as plain text, so their line breaks are bare newlines. They
 * become <br>, except beside a tag that already breaks the line, and nowhere in a screen made
 * of paragraphs: there, newlines only lay out the source.
 */
function choosology_screen_line_breaks(string $html): string
{
	if (strpbrk($html, "\r\n") === false || preg_match('/<p\b/i', $html)) {
		return $html;
	}
	$breaks = '(?:p|div|ul|ol|li|table|tbody|thead|tr|td|th|h[1-6]|blockquote|pre|hr|br|center)';
	$out = '';
	$lines = preg_split('/\r\n|\r|\n/', $html);
	foreach ($lines as $i => $line) {
		if ($i > 0) {
			$before = rtrim($lines[$i - 1]);
			$given = preg_match("~</?$breaks\b[^>]*>$~i", $before) || preg_match("~^</?$breaks\b~i", ltrim($line));
			$out .= ($given ? '' : '<br>') . "\n";
		}
		$out .= $line;
	}
	return $out;
}

/** A choice's stored label (the part before "|Q-D-|"), ready to show. */
function choosology_choice_label_html($stored): string
{
	return choosology_html_sanitize(choosology_stored_html($stored), 'inline');
}

/** The same as plain text, not escaped. */
function choosology_choice_label_text($stored): string
{
	return trim(html_entity_decode(strip_tags(choosology_choice_label_html($stored)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** An experiment title as HTML: older titles keep their inline font markup, nothing else. */
function choosology_title_html($stored): string
{
	return choosology_html_sanitize(choosology_stored_html($stored), 'title');
}

/** An experiment title as plain text (not yet escaped), without the markup older ones hold. */
function choosology_title_text($stored): string
{
	return trim(html_entity_decode(strip_tags(choosology_title_html($stored)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Experiment notes (advs.description) as HTML: text, line breaks, simple formatting and links. */
function choosology_description_html($stored): string
{
	return choosology_html_sanitize(choosology_stored_html($stored), 'bio');
}

/**
 * TinyMCE settings that mirror the allowlist, so the editor (including its
 * source-code view) keeps exactly what the server will keep. Merge into
 * tinymce.init(): element and style lists, plus TinyMCE's own XSS cleaning.
 *
 * @return array<string,mixed>
 */
function choosology_html_editor_config(string $profile = 'block'): array
{
	$shared = array('style', 'title', 'dir', 'lang');
	$elements = array();
	foreach (choosology_html_profile($profile) as $tag => $attrs) {
		/* "alt=": a picture nobody described says so, or a screen reader would read out its address. */
		$attrs = $tag === 'img' ? str_replace('alt', 'alt=', $attrs) : $attrs;
		$elements[] = $tag . '[' . implode('|', array_merge($shared, $attrs)) . ']';
	}
	return array(
		'valid_elements' => implode(',', $elements),
		'invalid_elements' => implode(',', CHOOSOLOGY_HTML_DROP),
		'valid_styles' => array('*' => implode(',', CHOOSOLOGY_CSS_PROPERTIES)),
		'allow_script_urls' => false,
		'allow_conditional_comments' => false,
		'allow_html_data_urls' => false,
		'convert_unsafe_embeds' => true,
		'xss_sanitization' => true,
	);
}
