<?php
/**
 * Long documents (Terms, Privacy, the About FAQ) kept as Markdown under
 * lang/<locale>/pages/<name>.md, so each reads, reviews and translates as one document.
 *
 * Supported, and nothing else (anything else, HTML included, is shown as typed):
 *   <!-- ... -->           notes for editors and translators; never shown
 *   # Title                the page title (first one only)
 *   ## Heading             starts a section (the FAQ uses one per question)
 *   1. Item                a numbered item; consecutive items make one list
 *   blank line             ends a paragraph or item
 *   **bold**               bold
 *   [words](address)       a link; the address may be https://, http://, mailto:, #/… or a {placeholder}
 *   {name}                 filled in by the page (see each document's notes)
 *
 * A locale without the file falls back to English.
 */

require_once __DIR__ . '/i18n.php';

/** Path of a page document for a locale, falling back to the default locale; '' if none exists. */
function choosology_i18n_page_path(string $name, ?string $locale = null): string
{
	if (!preg_match('/^[a-z0-9_-]+$/', $name)) {
		return '';
	}
	$locale = $locale ?? choosology_locale();
	foreach (array_unique(array($locale, CHOOSOLOGY_I18N_DEFAULT)) as $loc) {
		$path = choosology_i18n_dir() . DIRECTORY_SEPARATOR . $loc . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . $name . '.md';
		if (is_file($path)) {
			return $path;
		}
	}
	return '';
}

/**
 * Parse a page document into its title and blocks.
 *
 * @return array{title:string,blocks:list<array{type:string,text:string}>}
 */
function choosology_i18n_page_parse(string $source): array
{
	$source = str_replace(array("\r\n", "\r"), "\n", $source);
	$source = (string) preg_replace('/<!--.*?-->/s', '', $source);
	$title = '';
	$blocks = array();
	$current = null;
	$flush = function () use (&$current, &$blocks) {
		if ($current !== null) {
			$current['text'] = trim(preg_replace('/\s+/', ' ', $current['text']));
			if ($current['text'] !== '') {
				$blocks[] = $current;
			}
			$current = null;
		}
	};
	foreach (explode("\n", $source) as $line) {
		if (trim($line) === '') {
			$flush();
			continue;
		}
		if (preg_match('/^#\s+(.*)$/', $line, $m)) {
			$flush();
			if ($title === '') {
				$title = trim($m[1]);
			}
			continue;
		}
		if (preg_match('/^##\s+(.*)$/', $line, $m)) {
			$flush();
			$blocks[] = array('type' => 'heading', 'text' => trim($m[1]));
			continue;
		}
		if (preg_match('/^\d+\.\s+(.*)$/', $line, $m)) {
			$flush();
			$current = array('type' => 'item', 'text' => $m[1]);
			continue;
		}
		if ($current === null) {
			$current = array('type' => 'para', 'text' => '');
		}
		$current['text'] .= ' ' . $line;
	}
	$flush();
	return array('title' => $title, 'blocks' => $blocks);
}

/** Address of a link, or '' when it isn't one the documents may use. */
function choosology_i18n_page_href(string $href, array $urls): string
{
	$href = trim($href);
	if (preg_match('/^\{([a-z0-9_]+)\}$/', $href, $m)) {
		return array_key_exists($m[1], $urls) ? (string) $urls[$m[1]] : '';
	}
	if (preg_match('~^(https?://|mailto:|#/)~i', $href)) {
		return $href;
	}
	return '';
}

/**
 * One line of document text as HTML: escaped, with **bold**, [links](address) and {placeholders}.
 *
 * @param array<string,string> $html Raw HTML for {name} in the text (the caller escapes it)
 * @param array<string,string> $urls Addresses for {name} used as a link target
 */
function choosology_i18n_page_inline(string $text, array $html = array(), array $urls = array()): string
{
	$out = '';
	$pos = 0;
	$len = strlen($text);
	$pattern = '/\*\*(.+?)\*\*|\[([^\]]+)\]\(([^)\s]+)\)|\{([a-z0-9_]+)\}/';
	while ($pos < $len && preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE, $pos)) {
		$at = $m[0][1];
		$out .= htmlspecialchars(substr($text, $pos, $at - $pos), ENT_QUOTES, 'UTF-8');
		if (isset($m[1]) && $m[1][1] >= 0) {
			$out .= '<b>' . choosology_i18n_page_inline($m[1][0], $html, $urls) . '</b>';
		} elseif (isset($m[2]) && $m[2][1] >= 0) {
			$href = choosology_i18n_page_href($m[3][0], $urls);
			$words = choosology_i18n_page_inline($m[2][0], $html, $urls);
			$out .= $href !== ''
				? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $words . '</a>'
				: $words;
		} else {
			$name = $m[4][0];
			$out .= array_key_exists($name, $html) ? (string) $html[$name] : htmlspecialchars($m[0][0], ENT_QUOTES, 'UTF-8');
		}
		$pos = $at + strlen($m[0][0]);
	}
	return $out . htmlspecialchars(substr($text, $pos), ENT_QUOTES, 'UTF-8');
}

/**
 * HTML for a list of blocks: paragraphs as <p>, consecutive items as one <ol>, headings as <h3>.
 * With $inline, paragraphs are joined by a blank line (<br><br>) instead, for text that sits
 * inside an inline element.
 *
 * @param list<array{type:string,text:string}> $blocks
 */
function choosology_i18n_page_blocks_html(array $blocks, array $html = array(), array $urls = array(), string $listClass = '', bool $inline = false): string
{
	if ($inline) {
		$parts = array();
		foreach ($blocks as $b) {
			$parts[] = choosology_i18n_page_inline($b['text'], $html, $urls);
		}
		return implode('<br><br>', $parts);
	}
	$out = '';
	$inList = false;
	foreach ($blocks as $b) {
		if ($b['type'] !== 'item' && $inList) {
			$out .= '</ol>';
			$inList = false;
		}
		$inner = choosology_i18n_page_inline($b['text'], $html, $urls);
		if ($b['type'] === 'item') {
			if (!$inList) {
				$out .= $listClass !== '' ? '<ol class="' . htmlspecialchars($listClass, ENT_QUOTES, 'UTF-8') . '">' : '<ol>';
				$inList = true;
			}
			$out .= '<li>' . $inner . '</li>';
		} elseif ($b['type'] === 'heading') {
			$out .= '<h3>' . $inner . '</h3>';
		} else {
			$out .= '<p>' . $inner . '</p>';
		}
	}
	return $inList ? $out . '</ol>' : $out;
}

/**
 * A page document ready to show.
 *
 * @return array{title:string,html:string}
 */
function choosology_i18n_page(string $name, array $html = array(), array $urls = array(), string $listClass = '', ?string $locale = null): array
{
	$path = choosology_i18n_page_path($name, $locale);
	if ($path === '') {
		choosology_i18n_missing('pages/' . $name . '.md');
		return array('title' => '', 'html' => '');
	}
	$doc = choosology_i18n_page_parse((string) file_get_contents($path));
	return array(
		'title' => $doc['title'],
		'html' => choosology_i18n_page_blocks_html($doc['blocks'], $html, $urls, $listClass),
	);
}

/**
 * A page document split at its "## " headings (the FAQ): the title, plus each heading
 * (plain text: escape it when showing it) with the HTML of the blocks under it, paragraphs
 * joined by <br><br> so it can sit inside an inline element.
 *
 * @return array{title:string,sections:list<array{heading:string,html:string}>}
 */
function choosology_i18n_page_sections(string $name, array $html = array(), array $urls = array(), ?string $locale = null): array
{
	$path = choosology_i18n_page_path($name, $locale);
	if ($path === '') {
		choosology_i18n_missing('pages/' . $name . '.md');
		return array('title' => '', 'sections' => array());
	}
	$doc = choosology_i18n_page_parse((string) file_get_contents($path));
	$sections = array();
	$i = -1;
	foreach ($doc['blocks'] as $b) {
		if ($b['type'] === 'heading') {
			$sections[] = array('heading' => $b['text'], 'blocks' => array());
			$i++;
			continue;
		}
		if ($i >= 0) {
			$sections[$i]['blocks'][] = $b;
		}
	}
	$out = array();
	foreach ($sections as $s) {
		$out[] = array(
			'heading' => $s['heading'],
			'html' => choosology_i18n_page_blocks_html($s['blocks'], $html, $urls, '', true),
		);
	}
	return array('title' => $doc['title'], 'sections' => $out);
}
