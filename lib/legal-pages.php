<?php
/**
 * Terms and Privacy, shared by Classic and Lite. The wording is the Markdown documents
 * lang/<locale>/pages/terms.md and privacy.md (edited from the live Choosology pages);
 * their "# " line is the page title.
 */

require_once __DIR__ . '/i18n-pages.php';

/** The under-13 rule, the same sentence the sign-up form shows. */
function choosology_legal_under13_html(): string
{
	if (!function_exists('choosology_signup_under13_policy')) {
		require_once __DIR__ . '/signup-helpers.php';
	}
	return htmlspecialchars(choosology_signup_under13_policy(), ENT_QUOTES, 'UTF-8');
}

/** @return array{title:string,html:string} */
function choosology_terms_page(): array
{
	return choosology_i18n_page('terms', array('under13_policy' => choosology_legal_under13_html()), array(), 'legal-list');
}

/** @return array{title:string,html:string} */
function choosology_privacy_page(string $termsHref): array
{
	return choosology_i18n_page(
		'privacy',
		array('under13_policy' => choosology_legal_under13_html()),
		array('terms_url' => $termsHref)
	);
}
