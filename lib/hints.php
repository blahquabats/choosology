<?php
/**
 * Plain-text hints: a word or short phrase with a small "?" beside it. Hover,
 * or tap (the hint takes focus), shows a short clarifying line. CSS only, so
 * it works in Lite too (style/choosology.css, lite/style.css: .hint).
 *
 * Screen readers read the clarifying text as part of the sentence.
 *
 * Hints are for newcomers: signed-in members don't see them (the term shows plain).
 */

require_once __DIR__ . '/i18n.php';

/** Whether hints are shown on this request: only to visitors who aren't signed in. */
function choosology_hints_enabled(): bool
{
	return empty($_SESSION['user']);
}

/**
 * @param string $text     the clarifying line (plain text)
 * @param string $termHtml the word or phrase it explains, already escaped
 *                         HTML; '' for a bare "?" after something that cannot
 *                         hold it (a button or a link)
 * @param string $align    'left' (tooltip opens rightwards) or 'right'
 *                         (opens leftwards, for things near the right edge)
 */
function choosology_hint_html(string $text, string $termHtml = '', string $align = 'left'): string
{
	if (!choosology_hints_enabled()) {
		return $termHtml;
	}
	$cls = 'hint' . ($termHtml === '' ? ' hint--bare' : '') . ($align === 'right' ? ' hint--right' : '');
	return '<span class="' . $cls . '" tabindex="0">' . $termHtml
		. '<span class="hint-mark" aria-hidden="true">?</span>'
		. '<span class="hint-text" role="tooltip">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span></span>';
}

/** Hint text for the common lab terms, so Classic and Lite say the same thing. */
function choosology_hint_text(string $key): string
{
	switch ($key) {
		case 'experiments':
			return t('common.hint.experiments');
		case 'choosologists':
			return t('common.hint.choosologists');
		case 'lab_access':
			return t('common.hint.lab_access');
		case 'datascrip':
			return t('common.hint.datascrip');
		case 'end_node':
			return t('common.hint.end_node');
	}
	return '';
}

function choosology_hint(string $key, string $termHtml = '', string $align = 'left'): string
{
	$text = choosology_hint_text($key);
	return $text === '' ? $termHtml : choosology_hint_html($text, $termHtml, $align);
}
