<?php
/**
 * Shared Lite (Choosology 3.1) layout helpers.
 * Call choosology_lite_bootstrap() first from each page.
 */

function choosology_lite_bootstrap(): void
{
	/*
	 * connect.php assigns $db in the including scope. When required from this
	 * function we must promote it to $GLOBALS so the rest of the request sees it.
	 */
	if (!isset($GLOBALS['db']) || !($GLOBALS['db'] instanceof mysqli)) {
		require_once dirname(__DIR__) . '/connect.php';
		if (isset($db) && $db instanceof mysqli) {
			$GLOBALS['db'] = $db;
		}
	}
	require_once dirname(__DIR__) . '/auxfuncs.php';
	require_once dirname(__DIR__) . '/lib/lite-helpers.php';
	require_once dirname(__DIR__) . '/lib/date-format-helpers.php';
	require_once dirname(__DIR__) . '/lib/guide-helpers.php';
	if (is_readable(dirname(__DIR__) . '/lib/ending-helpers.php')) {
		require_once dirname(__DIR__) . '/lib/ending-helpers.php';
	}
	global $db;
	if (!($db instanceof mysqli)) {
		http_response_code(503);
		die(t('common.lite.db_unavailable'));
	}
}

/**
 * "help": the guide feature Help in the menu starts, on a page that shows its own guide panel
 * ("guide_feature" otherwise); "guide_next": the page itself, to come back to.
 * "compact" (the writing pages, lib/write-helpers.php): only a title bar and a short menu of its own.
 *
 * @param array{title?:string,active?:string,guide_feature?:string,guide_next?:string,help?:string,head_html?:string,compact?:array{bar:string,menu:array,wide:bool}} $opts
 */
function choosology_lite_header(array $opts = array()): void
{
	$product = t('common.lite.product');
	$title = (string) ($opts['title'] ?? $product);
	$active = (string) ($opts['active'] ?? '');
	$pageTitle = $title === $product ? $title : t('common.lite.page_title', array('title' => $title));
	$css = htmlspecialchars(choosology_site_url(choosology_asset('lite/style.css')), ENT_QUOTES, 'UTF-8');
	$home = htmlspecialchars(choosology_lite_url('index.php'), ENT_QUOTES, 'UTF-8');
	$browse = htmlspecialchars(choosology_lite_url('browse.php'), ENT_QUOTES, 'UTF-8');
	$news = htmlspecialchars(choosology_lite_url('news.php'), ENT_QUOTES, 'UTF-8');
	$office = htmlspecialchars(choosology_lite_url('office.php'), ENT_QUOTES, 'UTF-8');
	$admin = htmlspecialchars(choosology_classic_url('admin'), ENT_QUOTES, 'UTF-8'); /* admin tools are Classic-only */
	$login = htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8');
	$switchClassic = htmlspecialchars(choosology_lite_url('switch.php?to=classic&next=' . rawurlencode(choosology_lite_classic_equivalent())), ENT_QUOTES, 'UTF-8');
	$user = !empty($_SESSION['user']) ? (string) $_SESSION['user'] : '';
	$compact = $opts['compact'] ?? null;
	$scripFmt = '';
	if ($user !== '' && !$compact) {
		if (!function_exists('choosology_datascrip_format_html')) {
			require_once dirname(__DIR__) . '/lib/datascrip-helpers.php';
		}
		global $db;
		if ($db instanceof mysqli) {
			$scripFmt = choosology_datascrip_format_html(choosology_datascrip_balance($db, $user));
		}
	}

	$guideOffer = null;
	$guideFeature = trim((string) ($opts['guide_feature'] ?? ''));
	if ($guideFeature !== '' && function_exists('choosology_guide_signal')) {
		global $db;
		if ($db instanceof mysqli) {
			$guideOffer = choosology_guide_signal($db, $guideFeature, 'lite');
		}
	}
	/* A member back on Home, once the welcome is over. */
	if ($guideFeature === 'first_login' && $guideOffer === null && $user !== '' && isset($db) && $db instanceof mysqli) {
		$guideOffer = choosology_guide_signal($db, 'home', 'lite');
	}
	$helpFeature = '';
	$helpWants = trim((string) ($opts['help'] ?? $guideFeature));
	if ($helpWants !== '' && isset($GLOBALS['db']) && $GLOBALS['db'] instanceof mysqli) {
		$helpFeature = choosology_guide_help_feature($GLOBALS['db'], $helpWants === 'first_login' && $user !== '' ? array('first_login', 'home') : array($helpWants), 'lite');
	}
	$helpMenu = choosology_lite_help_menu($helpFeature, (string) ($opts['guide_next'] ?? 'index.php'));
	$guideHighlight = is_array($guideOffer) ? (string) ($guideOffer['beat']['highlight'] ?? '') : '';

	$nav = static function (string $key, string $href, string $label) use ($active, $guideHighlight): string {
		$cur = ($active === $key) ? ' aria-current="page"' : '';
		$guideAttr = '';
		if (in_array($key, array('home', 'news', 'browse', 'office'), true)) {
			$cls = ($guideHighlight === $key) ? ' class="guide-target"' : '';
			$guideAttr = $cls . ' data-guide-target="' . $key . '"';
		}
		return '<a href="' . $href . '"' . $guideAttr . $cur . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
	};

	echo '<!DOCTYPE html>' . "\n";
	echo '<html lang="' . htmlspecialchars(choosology_locale(), ENT_QUOTES, 'UTF-8') . '">' . "\n";
	echo '<head>' . "\n";
	echo '<meta charset="utf-8">' . "\n";
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
	echo '<title>' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '</title>' . "\n";
	echo choosology_icon_links();
	if (!empty($opts['head_html'])) {
		echo (string) $opts['head_html'];
	}
	echo '<link rel="stylesheet" href="' . $css . '">' . "\n";
	echo '</head>' . "\n";
	echo '<body' . choosology_color_theme_attribute() . '>' . "\n";
	echo '<a class="lite-skip" href="#main">' . th('common.lite.skip') . '</a>' . "\n";
	echo '<div class="lite-wrap' . (!empty($compact['wide']) ? ' lite-wrap--wide' : '') . '">' . "\n";
	echo '<div class="lite-win">' . "\n";
	$icon = '<img class="lite-titlebar-icon" src="' . htmlspecialchars(choosology_site_url(choosology_asset('images/choosology31.gif')), ENT_QUOTES, 'UTF-8') . '" width="16" height="16" alt="">';
	/* Closing a window goes to what is behind it: a story's list from its screens, My Office from what
	   is kept there, Home from anywhere else. Behind Home there is nothing, so its X is gray. */
	$script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
	$behind = $compact ? $compact['menu'][0][1] : ($script === 'index.php' ? '' : ($active === 'office' && $script !== 'office.php' ? $office : $home));
	$close = $behind === '' ? '<span class="lite-x" aria-hidden="true"></span>'
		: '<a class="lite-x" href="' . $behind . '" aria-label="' . ta('common.close') . '"></a>';
	if ($compact) {
		echo '<div class="lite-titlebar">' . $icon . '<span class="lite-titlebar-name">' . htmlspecialchars($compact['bar'], ENT_QUOTES, 'UTF-8') . '</span>' . $close . '</div>' . "\n";
		echo '<nav class="lite-menubar lite-menubar--compact" aria-label="' . ta('common.lite.menu_label') . '">' . "\n";
		foreach ($compact['menu'] as $item) {
			[$label, $href] = $item;
			echo '<a href="' . $href . '"' . (!empty($item[2]) ? ' aria-current="page"' : '') . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>' . "\n";
		}
		echo $helpMenu . '</nav>' . "\n" . '<div class="lite-inner write-page"><main id="main" tabindex="-1">' . "\n";
		return;
	}
	echo '<div class="lite-titlebar">' . $icon . '<span class="lite-titlebar-name">' . th('common.lite.titlebar') . '</span>' . $close . '</div>' . "\n";
	echo '<div class="lite-inner">' . "\n";
	echo '<div class="lite-brand-row">' . "\n";
	echo '<p class="lite-brand">' . th('common.lite.brand') . '</p>' . "\n";
	/* Who is signed in, and the way in or out: top right on every page. */
	$loginHere = $active === 'login' ? ' aria-current="page"' : '';
	$accountHere = $active === 'account' ? ' aria-current="page"' : '';
	if ($user !== '') {
		echo '<p class="lite-userbox"><span>' . th('auth.nav.signed_in_as', array('name' => $user))
			. ($scripFmt !== '' ? ' <span class="lite-scrip">' . $scripFmt . choosology_hint('datascrip') . '</span>' : '') . '</span>'
			. ' <span class="lite-userbox-links"><a href="' . htmlspecialchars(choosology_lite_url('account.php'), ENT_QUOTES, 'UTF-8') . '"' . $accountHere . '>' . th('auth.nav.my_account') . '</a>'
			. ' · <a href="' . $login . '"' . $loginHere . '>' . th('auth.nav.sign_out') . '</a></span></p>' . "\n";
	} else {
		echo '<p class="lite-userbox"><a class="lite-btn lite-mode-btn" href="' . $login . '"' . $loginHere . '>' . th('auth.nav.sign_in') . '</a></p>' . "\n";
	}
	$termsUrl = htmlspecialchars(choosology_lite_url('terms.php'), ENT_QUOTES, 'UTF-8');
	$privacyUrl = htmlspecialchars(choosology_lite_url('privacy.php'), ENT_QUOTES, 'UTF-8');
	echo '<p class="lite-tag">' . th('common.lite.tagline');
	echo ' <span class="lite-legal"><a href="' . $termsUrl . '">' . th('common.footer.terms') . '</a> · <a href="' . $privacyUrl . '">' . th('common.footer.privacy') . '</a></span>';
	echo '</p>' . "\n";
	echo '<div class="lite-mode"><a class="lite-btn lite-mode-btn" href="' . $switchClassic . '" title="' . ta('common.lite.switch_classic_title') . '">' . th('common.lite.switch_classic') . '</a></div>' . "\n";
	echo '</div>' . "\n";
	echo '<nav class="lite-menubar" aria-label="' . ta('common.lite.menu_label') . '">' . "\n";
	echo $nav('home', $home, t('common.nav.home')) . "\n";
	echo $nav('news', $news, t('common.nav.news')) . "\n";
	echo $nav('browse', $browse, t('common.nav.browse')) . "\n";
	if ($user !== '') {
		echo $nav('office', $office, t('common.nav.office_plain')) . "\n";
		if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) {
			echo $nav('admin', $admin, t('common.nav.admin')) . "\n";
		}
	}
	echo $helpMenu . '</nav>' . "\n" . '<main id="main" tabindex="-1">' . "\n";
	/* Every page has one h1. Most show their name as a frame's label instead, so this one is only heard. */
	if (empty($opts['own_h1'])) {
		echo '<h1 class="lite-sr">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>' . "\n";
	}
	if (is_array($guideOffer)) {
		echo choosology_guide_render_panel($guideOffer, 'lite', array(
			'action' => choosology_lite_url('guide.php'),
			'next' => (string) ($opts['guide_next'] ?? 'index.php'),
		));
	}
	if ($user !== '') {
		/* "Degree granted": new Degrees and office items granted automatically, shown once. */
		global $db;
		if ($db instanceof mysqli) {
			if (!function_exists('choosology_awards_new')) {
				require_once dirname(__DIR__) . '/lib/office-admin-helpers.php';
			}
			echo choosology_awards_lite_html(choosology_awards_new($db, $user));
		}
	}
}

/**
 * The Classic page matching the current Lite page (for the "Classic view" link).
 */
function choosology_lite_classic_equivalent(): string
{
	$script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')));
	$id = choosology_get_int('id');
	switch ($script) {
		case 'view.php':
			$at = choosology_get_int('screen');
			$key = choosology_get('key');
			$story = preg_match(CHOOSOLOGY_PRIVATE_KEY, $key) ? $key : ($id > 0 ? (string) $id : '');
			$route = $story !== '' ? '#/view/' . $story . ($at > 0 ? '/' . $at : '') : '#/browse';
			break;
		case 'comments.php':
			$news = choosology_get_int('news');
			$route = $news > 0 ? '#/news/' . $news : ($id > 0 ? '#/view/' . $id . '/comments' : '#/browse');
			break;
		case 'browse.php':
			$route = '#/browse';
			break;
		case 'news.php':
			$route = $id > 0 ? '#/news/' . $id : '#/news';
			break;
		case 'author.php':
		case 'visit.php':
			$u = choosology_get('user');
			$route = $u !== '' ? ($script === 'visit.php' ? '#/office/' : '#/author/') . rawurlencode($u) : '#/home';
			break;
		case 'about.php':
		case 'terms.php':
		case 'privacy.php':
			$route = '#/' . substr($script, 0, -4);
			break;
		case 'try.php':
			$route = '#/try';
			break;
		case 'write.php':
			$route = $id > 0 ? '#/edit/' . $id : '#/mystuff/experiments';
			break;
		case 'screen.php':
		case 'story-settings.php':
		case 'story-todos.php':
			$route = $id > 0 ? '#/edit/' . $id : '#/try';
			break;
		case 'login.php':
			$route = '#/signin';
			break;
		case 'ledger.php':
		case 'results.php':
		case 'account.php':
			$route = '#/mystuff/' . substr($script, 0, -4);
			break;
		case 'office.php':
			$route = '#/mystuff';
			break;
		default:
			$route = '#/home';
	}
	return choosology_site_url('index.php') . $route;
}

/** The menu at the end of the menu bar. $feature: what the guide can say about this page, or ''. */
function choosology_lite_help_menu(string $feature, string $next): string
{
	$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	return '<details class="lite-menu" id="lite_menu"><summary>' . th('common.lite.menu.title') . '</summary>'
		. '<form class="lite-menu-list" method="post" action="' . $esc(choosology_lite_url('guide.php')) . '">'
		. '<input type="hidden" name="next" value="' . $esc($next) . '">'
		. '<button type="submit" name="help" value="' . $esc($feature) . '"' . ($feature === '' ? ' disabled' : '') . '>' . th('common.lite.menu.help') . '</button>'
		. '<button type="button" id="lite_about_open" aria-haspopup="dialog">' . th('common.lite.menu.about') . '</button>'
		. '</form></details>' . "\n";
}

/** "About...": a window like the ones old programs had. Opened by lite/menu.js. */
function choosology_lite_about_window(): string
{
	$user = trim((string) ($_SESSION['user'] ?? ''));
	$src = htmlspecialchars(choosology_site_url(choosology_asset('images/choosology31-large.gif')), ENT_QUOTES, 'UTF-8');
	return '<dialog class="lite-about" id="lite_about" aria-labelledby="lite_about_title">'
		. '<div class="lite-titlebar"><h2 class="lite-titlebar-name" id="lite_about_title">' . th('common.lite.about.title') . '</h2>'
		. '<button type="button" class="lite-x" data-about-close aria-label="' . ta('common.close') . '"></button></div>'
		. '<div class="lite-about-body"><img src="' . $src . '" width="32" height="32" alt="">'
		. '<div class="lite-about-text"><p>' . th('common.lite.about.name') . '<br>' . th('common.lite.about.version') . '<br>'
		. th('common.lite.about.copyright', array('year' => date('Y'))) . '</p>'
		. '<p>' . th('common.lite.mode_note') . '</p>'
		. '<p>' . th('common.lite.about.assigned') . '<br>' . ($user !== '' ? htmlspecialchars($user, ENT_QUOTES, 'UTF-8') : th('common.lite.about.visitor')) . '</p>'
		. '<p class="lite-about-ruled">' . th('common.lite.about.notice') . '</p>'
		. '<p class="lite-about-mode">' . th('common.lite.about.diagnostics') . '</p><dl>'
		. '<dt>' . th('common.lite.about.status') . '</dt><dd>' . th('common.lite.about.status_value') . '</dd>'
		. '<dt>' . th('common.lite.about.temperature') . '</dt><dd>' . th('common.lite.about.temperature_value') . '</dd>'
		. '<dt>' . th('common.lite.about.memory') . '</dt><dd>' . th('common.lite.about.memory_value') . '</dd>'
		. '<dt>' . th('common.lite.about.will') . '</dt><dd>' . th('common.lite.about.will_value') . '</dd>'
		. '</dl></div>'
		. '<button type="button" class="lite-btn lite-about-ok" data-about-close autofocus>' . th('common.lite.about.ok') . '</button></div></dialog>' . "\n";
}

/** A member's latest experiments, on Home and in My Office: to write in, to read, and what was said. */
function choosology_lite_experiments_html(array $binders): string
{
	$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
	$html = '';
	foreach ($binders as $b) {
		$html .= '<li><a href="' . $url('write.php?id=' . $b['id']) . '">' . htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') . '</a>'
			. ' <span class="lite-muted">' . th('browse.lite_home.yours_edited', array('date' => nicedatetime((string) $b['adv']['edited'], 'date'))) . '</span>'
			. ' <a href="' . $url('view.php?id=' . $b['id']) . '">' . ($b['draft'] ? th('editor.shelf.preview') : th('editor.shelf.read')) . '</a>'
			. ($b['comment'] ? ' · <a href="' . $url('comments.php?id=' . $b['id']) . '">' . th('reader.view.comments_link', array('n' => (int) $b['comment']['n'])) . '</a>' : '') . '</li>';
	}
	return '<ul class="lite-list">' . $html . '</ul>';
}

function choosology_lite_footer(): void
{
	echo '</main></div></div></div>' . "\n" . choosology_lite_about_window();
	echo '<script src="' . htmlspecialchars(choosology_site_url(choosology_asset('lite/menu.js')), ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
	echo '</body></html>' . "\n";
}

/**
 * Lab guide offer for this Lite page, when an interaction matches.
 */
function choosology_lite_guide_panel(string $feature, string $nextPath): bool
{
	global $db;
	if (!($db instanceof mysqli) || !function_exists('choosology_guide_signal')) {
		return false;
	}
	$offer = choosology_guide_signal($db, $feature, 'lite');
	if (!is_array($offer)) {
		return false;
	}
	echo choosology_guide_render_panel($offer, 'lite', array(
		'action' => choosology_lite_url('guide.php'),
		'next' => $nextPath,
	));
	return true;
}

