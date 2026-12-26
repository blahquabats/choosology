<?php
/**
 * Story sharing: the canonical share URL (Lite's real URL, since Classic's #/view/123
 * route is invisible to link previewers) and Open Graph tags for link previews.
 * Needs paths-config.php (choosology_site_url) and db-config.php (choosology_request_is_https).
 */

require_once __DIR__ . '/choosology-core.php';

/** Absolute URL (scheme + host) for a site path, for links that leave the site. */
function choosology_absolute_url(string $path): string
{
	$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
	$rel = choosology_site_url($path);
	if ($host === '') {
		return $rel;
	}
	return (choosology_request_is_https() ? 'https' : 'http') . '://' . $host . $rel;
}

/**
 * Full URL for links in email, which works from scripts too (no web request): the
 * `public_url` config value when set (e.g. 'https://choosology.com'), else the current
 * request's host, else the usual address for the environment.
 */
function choosology_public_url(string $path): string
{
	$cfg = function_exists('choosology_config') ? choosology_config() : array();
	$base = rtrim(trim((string) ($cfg['public_url'] ?? '')), '/');
	if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
		return choosology_absolute_url($path);
	}
	if ($base === '') {
		$env = function_exists('choosology_env') ? choosology_env() : 'dev';
		$base = $env === 'production' ? 'https://choosology.com'
			: ($env === 'staging' ? 'https://staging.choosology.com' : 'http://127.0.0.1:8000');
	}
	return $base . '/' . ltrim($path, '/');
}

/** The link to hand out when sharing a story (always the story's first screen). */
function choosology_story_share_url(int $advId): string
{
	return choosology_absolute_url('lite/view.php?id=' . $advId);
}

/** Whether a Share button makes sense: listed (public or restricted) and not held for review. */
function choosology_story_is_shareable(array $adv): bool
{
	$avail = (string) ($adv['avail'] ?? '');
	return in_array($avail, array('public', 'restricted'), true) && (int) ($adv['review_hold'] ?? 0) !== 1;
}

/** Plain-text story description for previews, trimmed to about $max characters. */
function choosology_story_preview_description(array $adv, int $max = 200): string
{
	$text = trim(preg_replace('/\s+/', ' ', choosology_plain_text($adv['description'] ?? '')));
	if ($text === '') {
		$text = t('reader.share.default_description');
	}
	if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $max) {
		$text = rtrim(mb_substr($text, 0, $max - 1, 'UTF-8')) . '…';
	} elseif (!function_exists('mb_strlen') && strlen($text) > $max) {
		$text = rtrim(substr($text, 0, $max - 1)) . '…';
	}
	return $text;
}

/**
 * Open Graph / description meta for a story page: property => content.
 * Empty unless the story is public and not held, so previews never reveal private,
 * restricted or held stories (link previewers fetch anonymously anyway).
 *
 * @return array<string,string>
 */
function choosology_story_preview_meta(array $adv, int $advId): array
{
	if ((string) ($adv['avail'] ?? '') !== 'public' || (int) ($adv['review_hold'] ?? 0) === 1) {
		return array();
	}
	$title = choosology_plain_text($adv['title'] ?? '');
	if ($title === '') {
		$title = t('reader.view.untitled', array('id' => $advId));
	}
	$author = trim((string) ($adv['user'] ?? ''));
	$desc = choosology_story_preview_description($adv);
	return array(
		'description' => $desc,
		'og:type' => 'article',
		'og:site_name' => 'Choosology',
		'og:title' => $author !== '' ? t('reader.share.preview_title', array('title' => $title, 'author' => $author)) : $title,
		'og:description' => $desc,
		'og:url' => choosology_story_share_url($advId),
		'og:image' => choosology_absolute_url('images/logo_horizontal.png'),
	);
}

/** <meta> tags for choosology_story_preview_meta() output. */
function choosology_preview_meta_html(array $meta): string
{
	$out = '';
	foreach ($meta as $key => $content) {
		$attr = strpos($key, 'og:') === 0 ? 'property' : 'name';
		$out .= '<meta ' . $attr . '="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '" content="'
			. htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '">' . "\n";
	}
	return $out;
}

/** Share button / link markup; works as a plain link without JavaScript. */
function choosology_share_button_html(int $advId, string $title, string $class, string $url = ''): string
{
	$url = $url !== '' ? $url : choosology_story_share_url($advId); /* a private story has its own: lib/private-link.php */
	return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8')
		. '" data-share-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" data-share-title="'
		. htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '" title="' . ta('reader.share.button_title') . '">' . th('reader.share.button') . '</a>';
}
