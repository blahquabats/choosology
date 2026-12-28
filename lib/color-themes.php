<?php
/**
 * A member's color theme (users.color_theme), for Classic and Choosology 3.1. Empty is the site's own
 * colors. The colors themselves are at the end of style/choosology.css and in lite/style.css.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/member-row.php';

const CHOOSOLOGY_COLOR_THEMES = array('amber', 'violet', 'slate');

function choosology_color_theme_normalize($theme): string
{
	return is_string($theme) && in_array($theme, CHOOSOLOGY_COLOR_THEMES, true) ? $theme : '';
}

/** What to choose from: value => name. */
function choosology_color_theme_names(): array
{
	return array(
		'' => t('account.display.theme_standard'),
		'amber' => t('account.display.theme_amber'),
		'violet' => t('account.display.theme_violet'),
		'slate' => t('account.display.theme_slate'),
	);
}

/** For the <body> tag. The member's row was read when the page started, so this asks the database nothing. */
function choosology_color_theme_attribute(): string
{
	$row = choosology_member_known((string) ($_SESSION['user'] ?? ''));
	$theme = choosology_color_theme_normalize($row['color_theme'] ?? '');
	return $theme === '' ? '' : ' data-theme="' . $theme . '"';
}
