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
 * "compact" (the writing pages, lib/write-helpers.php): only a title bar and a short menu of its own.
 *
 * @param array{title?:string,active?:string,guide_feature?:string,head_html?:string,compact?:array{bar:string,menu:array,wide:bool}} $opts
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
	$ledger = htmlspecialchars(choosology_lite_url('ledger.php'), ENT_QUOTES, 'UTF-8');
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
	$guideHighlight = is_array($guideOffer) ? (string) ($guideOffer['beat']['highlight'] ?? '') : '';

	$nav = static function (string $key, string $href, string $label) use ($active, $guideHighlight): string {
		$cur = ($active === $key) ? ' aria-current="page"' : '';
		$target = $key === 'ledger' ? 'office' : $key;
		$guideAttr = '';
		if (in_array($target, array('home', 'news', 'browse', 'office'), true)) {
			$cls = ($guideHighlight === $target) ? ' class="guide-target"' : '';
			$guideAttr = $cls . ' data-guide-target="' . $target . '"';
		}
		return '<a href="' . $href . '"' . $guideAttr . $cur . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
	};

	echo '<!DOCTYPE html>' . "\n";
	echo '<html lang="' . htmlspecialchars(choosology_locale(), ENT_QUOTES, 'UTF-8') . '">' . "\n";
	echo '<head>' . "\n";
	echo '<meta charset="utf-8">' . "\n";
	echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
	echo '<title>' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '</title>' . "\n";
	if (!empty($opts['head_html'])) {
		echo (string) $opts['head_html'];
	}
	echo '<link rel="stylesheet" href="' . $css . '">' . "\n";
	echo '</head>' . "\n";
	echo '<body>' . "\n";
	echo '<a class="lite-skip" href="#main">' . th('common.lite.skip') . '</a>' . "\n";
	echo '<div class="lite-wrap' . (!empty($compact['wide']) ? ' lite-wrap--wide' : '') . '">' . "\n";
	echo '<div class="lite-win">' . "\n";
	if ($compact) {
		echo '<div class="lite-titlebar"><span class="lite-titlebar-name">' . htmlspecialchars($compact['bar'], ENT_QUOTES, 'UTF-8') . '</span><span class="lite-titlebar-sys" aria-hidden="true">_ □ ×</span></div>' . "\n";
		echo '<nav class="lite-menubar lite-menubar--compact" aria-label="' . ta('common.lite.menu_label') . '">' . "\n";
		foreach ($compact['menu'] as $item) {
			[$label, $href] = $item;
			echo '<a href="' . $href . '"' . (!empty($item[2]) ? ' aria-current="page"' : '') . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>' . "\n";
		}
		echo '</nav>' . "\n" . '<div class="lite-inner write-page"><main id="main" tabindex="-1">' . "\n";
		return;
	}
	echo '<div class="lite-titlebar"><span>' . th('common.lite.titlebar') . '</span><span class="lite-titlebar-sys" aria-hidden="true">_ □ ×</span></div>' . "\n";
	echo '<div class="lite-inner">' . "\n";
	echo '<div class="lite-brand-row">' . "\n";
	echo '<p class="lite-brand">' . th('common.lite.brand') . '</p>' . "\n";
	/* Who is signed in, and the way in or out: top right on every page. */
	$loginHere = $active === 'login' ? ' aria-current="page"' : '';
	$accountHere = $active === 'account' ? ' aria-current="page"' : '';
	if ($user !== '') {
		echo '<p class="lite-userbox"><span>' . th('auth.nav.signed_in_as', array('name' => $user), array('link_start' => '<a href="' . htmlspecialchars(choosology_lite_url('account.php'), ENT_QUOTES, 'UTF-8') . '">', 'link_end' => '</a>'))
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
	echo '<div class="lite-mode"><p class="lite-mode-note">' . th('common.lite.mode_note') . '</p>'
		. '<a class="lite-btn lite-mode-btn" href="' . $switchClassic . '" title="' . ta('common.lite.switch_classic_title') . '">' . th('common.lite.switch_classic') . '</a></div>' . "\n";
	echo '</div>' . "\n";
	echo '<nav class="lite-menubar" aria-label="' . ta('common.lite.menu_label') . '">' . "\n";
	echo $nav('home', $home, t('common.nav.home')) . "\n";
	echo $nav('news', $news, t('common.nav.news')) . "\n";
	echo $nav('browse', $browse, t('common.nav.browse')) . "\n";
	if ($user !== '') {
		echo $nav('ledger', $ledger, t('common.nav.ledger')) . "\n";
		if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) {
			echo $nav('admin', $admin, t('common.nav.admin')) . "\n";
		}
	}
	echo '</nav>' . "\n" . '<main id="main" tabindex="-1">' . "\n";
	/* Every page has one h1. Most show their name as a frame's label instead, so this one is only heard. */
	if (empty($opts['own_h1'])) {
		echo '<h1 class="lite-sr">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>' . "\n";
	}
	if (is_array($guideOffer)) {
		echo choosology_guide_render_panel($guideOffer, 'lite', array(
			'action' => choosology_lite_url('guide.php'),
			'next' => 'index.php',
		));
	}
	if ($user !== '') {
		/* "Degree granted": new Degrees and office items granted automatically, shown once. */
		global $db;
		if ($db instanceof mysqli) {
			if (!function_exists('choosology_awards_collect')) {
				require_once dirname(__DIR__) . '/lib/office-admin-helpers.php';
			}
			echo choosology_awards_lite_html(choosology_awards_collect($db, $user));
		}
	}
}

/**
 * The Classic page matching the current Lite page (for the "Classic view" link).
 */
function choosology_lite_classic_equivalent(): string
{
	$script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')));
	$id = (int) ($_GET['id'] ?? 0);
	switch ($script) {
		case 'view.php':
			$at = (int) ($_GET['screen'] ?? 0);
			$key = choosology_get('key');
			$story = preg_match(CHOOSOLOGY_PRIVATE_KEY, $key) ? $key : ($id > 0 ? (string) $id : '');
			$route = $story !== '' ? '#/view/' . $story . ($at > 0 ? '/' . $at : '') : '#/browse';
			break;
		case 'comments.php':
			$news = (int) ($_GET['news'] ?? 0);
			$route = $news > 0 ? '#/news/' . $news : ($id > 0 ? '#/view/' . $id . '/comments' : '#/browse');
			break;
		case 'browse.php':
			$route = '#/browse';
			break;
		case 'news.php':
			$route = $id > 0 ? '#/news/' . $id : '#/news';
			break;
		case 'author.php':
			$u = choosology_get('user');
			$route = $u !== '' ? '#/author/' . rawurlencode($u) : '#/home';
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
		case 'account.php':
			$route = '#/mystuff';
			break;
		default:
			$route = '#/home';
	}
	return choosology_site_url('index.php') . $route;
}

function choosology_lite_footer(): void
{
	echo '</main></div></div></div>' . "\n";
	echo '</body></html>' . "\n";
}

/**
 * Compact date-format preference form for Lite pages.
 */
function choosology_lite_date_format_form(string $nextPath = 'ledger.php'): void
{
	global $db;
	$current = choosology_date_format_preferred($db instanceof mysqli ? $db : null);
	$action = htmlspecialchars(choosology_lite_url('prefs.php'), ENT_QUOTES, 'UTF-8');
	$next = htmlspecialchars($nextPath, ENT_QUOTES, 'UTF-8');
	$mdy = ($current === CHOOSOLOGY_DATE_FMT_MDY) ? ' checked' : '';
	$dmy = ($current === CHOOSOLOGY_DATE_FMT_DMY) ? ' checked' : '';
	echo '<fieldset class="lite-panel lite-prefs">' . "\n";
	echo '<legend>' . th('common.prefs.date_format') . '</legend>' . "\n";
	echo '<form method="post" action="' . $action . '" class="lite-date-form">' . "\n";
	echo '<input type="hidden" name="next" value="' . $next . '">' . "\n";
	echo '<label class="lite-radio"><input type="radio" name="date_format" value="mdy"' . $mdy . '> mm/dd/yyyy</label> ';
	echo '<label class="lite-radio"><input type="radio" name="date_format" value="dmy"' . $dmy . '> dd/mm/yyyy</label> ';
	echo '<button type="submit" class="lite-btn">' . th('common.prefs.save') . '</button>' . "\n";
	echo '</form>' . "\n";
	echo '</fieldset>' . "\n";
}

/**
 * Lab guide offer for this Lite page, when an interaction matches.
 */
function choosology_lite_guide_panel(string $feature, string $nextPath): void
{
	global $db;
	if (!($db instanceof mysqli) || !function_exists('choosology_guide_signal')) {
		return;
	}
	$offer = choosology_guide_signal($db, $feature, 'lite');
	if (!is_array($offer)) {
		return;
	}
	echo choosology_guide_render_panel($offer, 'lite', array(
		'action' => choosology_lite_url('guide.php'),
		'next' => $nextPath,
	));
}

