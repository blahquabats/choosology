<?php
/**
 * Shared About content for Classic (about.php) and Lite (lite/about.php).
 * Short text lives in lang/<locale>/pages.json (pages.about.*); the FAQ is the Markdown
 * document lang/<locale>/pages/faq.md, so a question is added by editing that file alone.
 */

require_once __DIR__ . '/i18n-pages.php';

function choosology_about_lead(): string
{
	return t('pages.about.lead');
}

/**
 * @return list<array{src:string,alt:string,caption:string}>
 */
function choosology_about_shots(): array
{
	return array(
		array(
			'src' => 'images/about/editor.png',
			'alt' => t('pages.about.shot_editor_alt'),
			'caption' => t('pages.about.shot_editor_caption'),
		),
		array(
			'src' => 'images/about/play.png',
			'alt' => t('pages.about.shot_play_alt'),
			'caption' => t('pages.about.shot_play_caption'),
		),
	);
}

/**
 * Author-side steps for the Running Experiments section, as plain text.
 *
 * @return list<string>
 */
function choosology_about_running(): array
{
	return array(
		t('pages.about.running_publish'),
		t('pages.about.running_notify'),
		t('pages.about.running_collaborate'),
	);
}

/**
 * Reader-side notes for the Experiencing Experiments section: each note's HTML and the
 * picture beside it ('src' is '' where no picture exists yet; 'alt' then describes the gap).
 *
 * @return list<array{html:string,src:string,alt:string}>
 */
function choosology_about_experience(): array
{
	$sign = function_exists('choosology_datascrip_sign_html') ? choosology_datascrip_sign_html() : '';
	return array(
		array(
			'html' => th('pages.about.experience_browse'),
			'src' => 'images/about/browse-slice.png',
			'alt' => t('pages.about.slice_browse_alt'),
		),
		array(
			'html' => th('pages.about.experience_rating'),
			'src' => 'images/about/rating-slice.png',
			'alt' => t('pages.about.slice_rating_alt'),
		),
		array(
			'html' => th('pages.about.experience_office', array(), array('datascrip_sign' => $sign)),
			'src' => '',
			'alt' => t('pages.about.slice_office_missing'),
		),
	);
}

/** FAQ section heading (the "# " title of pages/faq.md). */
function choosology_about_faq_heading(): string
{
	return choosology_i18n_page_sections('faq')['title'];
}

/**
 * FAQ questions (plain text) and answers (HTML) from pages/faq.md.
 *
 * @return list<array{q:string,a_html:string}>
 */
function choosology_about_faq(string $termsUrl = '#/terms'): array
{
	$out = array();
	foreach (choosology_i18n_page_sections('faq', array(), array('terms_url' => $termsUrl))['sections'] as $s) {
		$out[] = array('q' => $s['heading'], 'a_html' => $s['html']);
	}
	return $out;
}
