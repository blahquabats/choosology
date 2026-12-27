<?php
    require_once("./connect.php");
    require_once("./auxfuncs.php");
    require_once("./lib/lite-helpers.php");
    require_once("./lib/date-format-helpers.php");
    require_once("./lib/guide-helpers.php");
    require_once("./lib/password-helpers.php");
    $choosology_date_fmt = choosology_date_format_preferred($db);
    $choosology_guide_on = choosology_guide_enabled($db) ? 1 : 0;
    /*
     * Lite routing happens in scripts/lite-route.js (top of <head>) so the hash route
     * (#/view/123) survives: Lite preference, or a phone without an explicit Classic choice.
     */
    $choosology_ui_route = array(
        'pref' => choosology_ui_preferred_mode($db),
        'explicitClassic' => choosology_ui_cookie_get() === 'classic',
        'stay' => !empty($_GET['stay']),
        'base' => rtrim(choosology_web_base(), '/'),
    );
    $choosology_member = !empty($_SESSION['user']);
    /* What a few windows need and most visits don't: fetched when one is first opened (needPart(), scripts/index.js). */
    $choosology_parts = array(
        'editor' => array(
            choosology_asset('style/editor-panels.css'),
            'scripts/vendor/minicolors-2.1.12/jquery.minicolors.css',
            'scripts/vendor/minicolors-2.1.12/jquery.minicolors.min.js',
            'scripts/vendor/konva-10.3.0/konva.min.js',
        ),
    );
    if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) {
        $choosology_parts['admin'] = array(
            'scripts/vendor/minicolors-2.1.12/jquery.minicolors.css',
            'scripts/vendor/minicolors-2.1.12/jquery.minicolors.min.js',
            choosology_asset('scripts/restricted.js'),
            choosology_asset('scripts/office-admin.js'),
            choosology_asset('scripts/degree-admin.js'),
            choosology_asset('scripts/daily-admin.js'),
        );
    }
    /* Web path to app root (empty when installed at domain root, e.g. "/choosology" in a subfolder). */
    $choosology_web_base = '';
    if (!empty($_SERVER['SCRIPT_NAME'])) {
        $sd = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        if ($sd !== '/' && $sd !== '.' && $sd !== '') {
            $choosology_web_base = rtrim($sd, '/');
        }
    }
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars(choosology_locale(), ENT_QUOTES, 'UTF-8'); ?>">
<head>
	<?php
    
   // require_once("./authent.php");
    /*
     * <div class='chalkmenu'>
    <a class='chalkoption blue' onclick="return showMenuOption('home');" >HomE</a><br>
    <a class='chalkoption orange' onclick="return showMenuOption('news');" >News</a><br>
    <a class='chalkoption red' onclick="return showMenuOption('browse')" >ExperimeNts</a><br>
    <a class='chalkoption green' onclick="return showMenuOption('mystuff')" >My Office</a>
</div>

     */
    ?>
    <meta charset="utf-8" />
    <script>window.CHOOSOLOGY_UI = <?php echo json_encode($choosology_ui_route); ?>;</script>
    <script src="<?php echo choosology_asset('scripts/lite-route.js'); ?>"></script>
    <title>Choosology</title>
    <?php echo choosology_icon_links(); ?>
    <link rel="stylesheet" href="<?php echo choosology_asset('style/choosology.css'); ?>" />
<?php if ($choosology_member) { ?>
    <link rel="stylesheet" href="<?php echo choosology_asset('style/shelf.css'); ?>" />
<?php } ?>
    <script src="scripts/vendor/jquery-3.8.0/jquery.min.js"></script>
    <!-- Migrate keeps the older plugins' APIs working on jQuery 3 (silent in this build). -->
    <script src="scripts/vendor/jquery-migrate-3.6.0/jquery-migrate.min.js"></script>
    <script>
    window.CHOOSOLOGY_BASE = <?php echo json_encode($choosology_web_base, JSON_UNESCAPED_SLASHES); ?>;
    window.CHOOSOLOGY_PARTS = <?php echo json_encode($choosology_parts, JSON_UNESCAPED_SLASHES); ?>;
    window.CHOOSOLOGY_DATE_FMT = <?php echo json_encode($choosology_date_fmt, JSON_UNESCAPED_SLASHES); ?>;
    window.CHOOSOLOGY_GUIDE = <?php echo $choosology_guide_on ? '1' : '0'; ?>;
    window.CHOOSOLOGY_GUIDE_FEATURES = <?php echo json_encode($choosology_guide_on ? choosology_guide_features_here(choosology_guide_load_interactions($db), choosology_guide_load_progress($db, choosology_guide_subject_key()), 'classic', empty($_SESSION['user']) ? 'anonymous' : 'logged_in') : array()); ?>;
    window.CHOOSOLOGY_FIRST_LOGIN = <?php echo !empty($_SESSION['choosology_first_login']) ? '1' : '0'; ?>;
    /* Set when this visit is a first one or follows a few days away (lib/visit-helpers.php). */
    window.CHOOSOLOGY_CLIPBOARD_AUTO = <?php echo !empty($_SESSION['user']) && !empty($_SESSION['clipboard_auto_pending']) ? '1' : '0'; ?>;
    function choosologyUrl(path) {
        path = String(path || '').replace(/^\//, '');
        var b = typeof window.CHOOSOLOGY_BASE === 'string' ? window.CHOOSOLOGY_BASE : '';
        if (!path) {
            return b ? (b + '/') : '/';
        }
        if (!b) {
            return '/' + path;
        }
        return b + '/' + path;
    }
    /* TinyMCE is vendored (only the parts the editors use); see scripts/vendor/README.md. */
    window.CHOOSOLOGY_TINYMCE_BASE = choosologyUrl('scripts/vendor/tinymce-7.6.1');
    </script>
    <!-- Third-party libraries are vendored under scripts/vendor/ (versions and hashes: scripts/vendor/README.md). -->
    <script src="scripts/vendor/jquery-dateformat-1.0.3/jquery-dateFormat.min.js"></script>
    <?php /* Messages for scripts (lang/<locale>/<namespace>.json); add namespaces as areas are converted. */ ?>
    <?php echo choosology_i18n_script_html($choosology_member
        ? array('common', 'auth', 'account', 'reader', 'editor', 'office', 'browse', 'messages', 'resources')
        : array('common', 'auth', 'reader', 'browse', 'messages')); ?>
    <script src="<?php echo choosology_asset('scripts/i18n.js'); ?>"></script>
    <script src="<?php echo choosology_asset('scripts/lib/choosology-utils.js'); ?>"></script>
    <script src="<?php echo choosology_asset('scripts/toasts.js'); ?>"></script>
    <script src="<?php echo choosology_asset('scripts/effects.js'); ?>"></script>
    <script src="<?php echo choosology_asset('scripts/dialogs.js'); ?>"></script>
    <script src="<?php echo choosology_asset('scripts/choosology.js'); ?>"></script>
    <script src="scripts/vendor/sammy-0.7.5/sammy.min.js"></script>
    
    <script src='<?php echo choosology_asset('scripts/index.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/home.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/browse.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/guide.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/routes.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/lite-suggest.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/share-story.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/follow.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/labels.js'); ?>'></script>
<?php if ($choosology_member) { /* Signing in reloads the page, so visitors never need these. */ ?>
    <script src='<?php echo choosology_asset('scripts/messages.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/member-card.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/clipboard.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/office.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/shelf.js'); ?>'></script>
    <script src='<?php echo choosology_asset('scripts/awards.js'); ?>'></script>
<?php } ?>


</head>
<body<?php echo !empty($_SESSION['user']) ? ' data-logged-in="1" data-user="' . htmlspecialchars((string) $_SESSION['user'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
<?php /* Home's picture; the others are fetched when a window that shows them opens (bgcol in scripts/index.js). */ ?>
<div class='fakebackground' id = 'fakebackground'>
<img src='images/bg_default.jpg' id='bg-blue' class='is-shown' alt='' />
<img data-src='images/bg_green.jpg' id='bg-green' alt='' />
<img data-src='images/bg_red.jpg' id='bg-red' alt='' />
</div>
<div class='fakebackground' id = 'backgrounddark'>

</div>

<nav aria-label="<?php echo ta('common.nav.label'); ?>">
<a class='navbutton red navdisabled' id="home_nav" data-guide-target="home" href="#/home">
    <?php echo icon("world", "64px"); ?><br />
    <?php echo th('common.nav.home'); ?>
</a>
<a class='navbutton green navdisabled' id="news_nav" data-guide-target="news" href="#/news">
    <?php echo icon("news", "64px"); ?><br />
    <?php echo th('common.nav.news'); ?>
</a>
<a class='navbutton purple navdisabled' id="browse_nav" data-guide-target="browse" href="#/search">
    <?php echo icon("beaker", "64px"); ?><br />
    <?php echo th('common.nav.browse'); ?>
</a>
<?php if (!empty($_SESSION['user'])) { ?>
<a class='navbutton orange navdisabled' id="mystuff_nav" data-guide-target="office" href="#/mystuff">
    <?php echo icon("person", "64px"); ?><br />
    <?php echo str_replace(' ', '&nbsp;', th('common.nav.office_plain')); /* keeps the button label on one line */ ?>
</a>
<?php if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) { ?>
<a class='navbutton maroon navdisabled' id="admin_nav" href="#/admin">
    <?php echo icon("lock", "64px"); ?><br />
    <?php echo th('common.nav.admin'); ?>
</a>
<?php } ?>
<?php } ?>
</nav>
<?php
$liteSwitchHref = htmlspecialchars(choosology_lite_url('switch.php?to=lite'), ENT_QUOTES, 'UTF-8');
$liteSwitchTitle = t('common.lite_btn.title');
$liteBtnDismissed = choosology_lite_btn_dismissed();
?>
<div class="classic-logo-cluster">
	<a class="header" id="toplogo" href="#/home">
		<img src="images/logo_horizontal_sm.png" alt="<?php echo ta('common.nav.logo_alt'); ?>" />
	</a>
	<?php if (!$liteBtnDismissed) { ?>
	<div class="header" id="litebox">
		<span class="classic-lite-wrap">
			<a class="classic-lite-btn" id="classic_lite_btn" href="<?php echo $liteSwitchHref; ?>" title="<?php echo htmlspecialchars($liteSwitchTitle, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('common.lite_btn.label'); ?></a>
			<button type="button" class="classic-lite-dismiss" id="classic_lite_dismiss" aria-label="<?php echo ta('common.lite_btn.hide'); ?>" title="<?php echo ta('common.lite_btn.hide_title'); ?>">&times;</button>
		</span>
	</div>
	<?php } ?>
	<div class="header" id="contextlink">
	</div>
</div>

<div class="slips" id="alertbox" aria-live="polite"></div>

<div class="classic-top-cluster">
	<div class="header" id="topbox">
	    <?php
	    if (empty($_SESSION['user']))
	    {
	        /* Visitors get a slim strip like the signed-in one; the sign-in form folds down
	           beneath it, at the strip's width, only when asked for (scripts/index.js). */
	        echo "<div class='msg-login-row msg-login-row--compact visitor-row'>";
	        echo "<span class='msg-login-as'>" . th('auth.strip.visitor') . "</span><span class='visitor-sep' aria-hidden='true'>&middot;</span>";
	        echo "<button type='button' class='login-signup-link visitor-signin' id='visitor_signin' aria-expanded='false' aria-controls='loginbox-inner'>" . th('auth.strip.sign_in') . "</button>";
	        echo "<span class='visitor-sep' aria-hidden='true'>&middot;</span>";
	        echo "<span class='login-signup-apply'><button type='button' class='login-signup-link' id='opensignup' data-guide-target='apply'>" . th('auth.strip.apply') . "</button>" . choosology_hint('lab_access', '', 'right') . "</span>";
	        echo "</div>\n";
	        echo "<div id='loginbox-inner' class='loginbox-inner loginbox-drop' hidden>\n";
	        echo "<label class='loginbox-field' for='loginuser'><span class='loginbox-label'>" . th('auth.signin.user_name') . "</span><input type='text' name='logname' id='loginuser' autocomplete='username' /></label>\n";
	        echo "<label class='loginbox-field' for='loginpass'><span class='loginbox-label'>" . th('auth.signin.password') . "</span><input type='password' name='logpass' id='loginpass' autocomplete='current-password' /></label>\n";
	        echo "<div class='loginbox-actions'><div class='rememberme'><input type='checkbox' name='rememberlogin' id='rememberlogin'> <label for='rememberlogin'>" . th('auth.signin.remember') . "</label></div>";
	        echo "<button type='button' id='loginsubmit'>" . th('auth.signin.submit') . "</button></div>\n";
	        echo "<div class='login-signup-row login-signup-row--end'><button type='button' class='login-signup-link' id='openforgot'>" . th('auth.signin.forgot') . "</button></div>\n";
	        echo "</div>\n";
	    }
	    else
	    {
	        require_once __DIR__ . '/lib/datascrip-helpers.php';
	        $scripBal = choosology_datascrip_balance($db, (string) $_SESSION['user']);
	        $scripFmtHtml = choosology_datascrip_format_html($scripBal);
	        $unreadMsg = (int) getNewMessages();
	        $unreadAttr = $unreadMsg > 0 ? (string) $unreadMsg : '0';
	        $unreadLabel = $unreadMsg > 99 ? '99+' : (string) $unreadMsg;
	        $clipIcon = htmlspecialchars(choosology_site_url('images/icons/linecons-black/clip.png'), ENT_QUOTES, 'UTF-8');
	        $mailIcon = htmlspecialchars(choosology_site_url('images/icons/linecons-black/mail.png'), ENT_QUOTES, 'UTF-8');
	        echo "<div class='msg-login-row msg-login-row--compact'>";
	        echo "<span class='msg-login-as'>" . th('auth.strip.logged_in_as', array('name' => (string) $_SESSION['user']), array('link_start' => "<a href='#/mystuff/account'>", 'link_end' => '</a>')) . "</span>";
	        echo "<span class='msg-login-scrip'><strong class='msg-login-scrip-amt'>{$scripFmtHtml}</strong>" . choosology_hint('datascrip', '', 'right') . "</span>";
	        echo "<button type='button' class='msg-login-notify msg-login-icon-btn ms-clipboard-btn' id='clipboard_office_btn' data-guide-target='clipboard' title='" . ta('common.header.clipboard') . "' aria-label='" . ta('common.header.clipboard') . "'>";
	        echo "<img class='msg-login-icon' src='{$clipIcon}' alt='' width='16' height='14' decoding='async'>";
	        echo "</button>";
	        echo "<button type='button' class='msg-login-notify msg-login-icon-btn' id='msg_login_notify_btn' data-unread='{$unreadAttr}' title='" . ta('common.header.clic_title') . "' aria-label='" . ta('common.header.clic_label', array('n' => $unreadMsg)) . "'>";
	        echo "<img class='msg-login-icon' src='{$mailIcon}' alt='' width='16' height='11' decoding='async'>";
	        echo "<span class='msg-unread-badge' id='msg_unread_badge'" . ($unreadMsg > 0 ? '' : ' hidden') . " aria-hidden='true'>" . htmlspecialchars($unreadLabel, ENT_QUOTES, 'UTF-8') . "</span>";
	        echo "</button>";
	        echo "<span id='logoutsubmit'><a href='#'>" . th('auth.strip.log_out') . "</a></span>";
	        echo "</div>";
	    }
	    ?>
	</div>
</div>
<div class='contentcontainer'>
<?php if (!empty($_SESSION['user'])) { ?>
<div id="officewindow" class="office-window">
    <div class="office-panel"></div>
</div>
<?php } ?>
<div class='genericwindow' id="homewindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="aboutwindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="termswindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="privacywindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="labelswindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="authorwindow">
    <div class='ajaxloader'></div>
</div>
<?php if (!empty($_SESSION['user'])) { ?>
<div class='genericwindow' id="visitwindow">
    <div class='ajaxloader'></div>
</div>
<?php } ?>
<div class='genericwindow' id="newswindow">

    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="browsewindow">
    <div class='ajaxloader'></div>
</div>
<?php if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) { ?>
<div class='genericwindow' id="adminwindow">
    <div class='ajaxloader'></div>
</div>
<?php } ?>

<div class='genericwindow' id="viewwindow">
    <div class='ajaxloader'></div>
</div>
<div class='genericwindow' id="editadvwindow">
    <div class='ajaxloader'></div>
</div>
<div class='editscreenclosed' id="editscreenwindow">
    <div class='ajaxloader' id='screenal'></div>
    <div id = 'editscreenwindowcontents'></div>
</div>

</div>

<?php /* Signup intake modal: kept in DOM even when logged in so logout → apply still works. */ ?>
<div id="signupmodal" class="signup-modal signup-modal--hidden" aria-hidden="true">
	<div class="signup-modal-backdrop" tabindex="-1"></div>
	<div class="signup-modal-panel" role="dialog" aria-modal="true" aria-labelledby="signupmodal_title">
		<div class="signup-modal-header">
			<div class="signup-modal-heading">
				<p class="signup-modal-eyebrow"><?php echo th('auth.signup.eyebrow'); ?> <span class="signup-modal-eyebrow-tag"><?php echo th('auth.signup.eyebrow_tag'); ?></span></p>
				<h2 class="signup-modal-title" id="signupmodal_title"><?php echo th('auth.signup.title'); ?></h2>
			</div>
			<button type="button" class="signup-modal-x" id="signupmodal_close" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
		</div>
		<form id="signup-form" class="signup-form" action="ajax/signup.php" method="post" novalidate>
			<p class="signup-lede"><?php echo th('auth.signup.lede'); ?></p>
			<p class="signup-privacy"><?php echo th('auth.signup.under13_note'); ?></p>

			<label class="signup-label" for="signup-age"><?php echo th('auth.signup.age'); ?></label>
			<input type="number" id="signup-age" name="age" class="signup-input" min="0" max="100" inputmode="numeric" autocomplete="off" required aria-describedby="signup-age-note">
			<p class="signup-privacy" id="signup-age-note"><?php echo th('auth.signup.age_note'); ?></p>

			<label class="signup-label" for="signup-name"><?php echo th('auth.signup.handle'); ?></label>
			<input type="text" id="signup-name" name="name" class="signup-input" maxlength="45" autocomplete="username" required>

			<label class="signup-label" for="signup-email"><?php echo th('auth.signup.email'); ?></label>
			<input type="email" id="signup-email" name="email" class="signup-input signup-input--email" maxlength="45" autocomplete="email" required aria-describedby="signup-email-policy">
			<div class="signup-email-inset">
				<p class="signup-email-policy" id="signup-email-policy"><?php echo th('auth.signup.email_policy'); ?></p>
				<label class="signup-check">
					<input type="checkbox" id="signup-welcome" name="welcome_email" checked>
					<span><?php echo th('auth.signup.welcome_email'); ?></span>
				</label>
				<label class="signup-check">
					<input type="checkbox" id="signup-newsletter" name="newsletter">
					<span><?php echo th('auth.signup.bulletin_classic'); ?></span>
				</label>
			</div>

			<label class="signup-label" for="signup-pass1"><?php echo th('auth.signup.password'); ?></label>
			<input type="password" id="signup-pass1" name="pass1" class="signup-input" minlength="<?php echo CHOOSOLOGY_PASSWORD_MIN_BYTES; ?>" maxlength="<?php echo CHOOSOLOGY_PASSWORD_MAX_BYTES; ?>" autocomplete="new-password" required>

			<label class="signup-label" for="signup-pass2"><?php echo th('auth.signup.confirm'); ?></label>
			<input type="password" id="signup-pass2" name="pass2" class="signup-input" minlength="<?php echo CHOOSOLOGY_PASSWORD_MIN_BYTES; ?>" maxlength="<?php echo CHOOSOLOGY_PASSWORD_MAX_BYTES; ?>" autocomplete="new-password" required>

			<label class="signup-label" for="signup-human" id="signup-human-label"><?php echo th('auth.signup.human'); ?></label>
			<input type="text" id="signup-human" name="human_check" class="signup-input" inputmode="numeric" autocomplete="off" required>

			<!-- Honeypot: leave blank -->
			<div class="signup-honeypot" aria-hidden="true">
				<label for="signup-fax">Lab fax</label>
				<input type="text" id="signup-fax" name="lab_fax" tabindex="-1" autocomplete="off">
			</div>

			<input type="hidden" id="signup-nonce" name="nonce" value="">

			<label class="signup-check" id="signup-keep-draft-row" hidden>
				<input type="checkbox" id="signup-keep-draft" name="keep_draft" checked>
				<span><?php echo th('auth.signup.keep_draft'); ?></span>
			</label>

			<div class="signup-actions">
				<button type="submit" id="signup-submit"><?php echo th('auth.signup.submit'); ?></button>
				<button type="button" id="signup-cancel" class="signup-cancel"><?php echo th('common.cancel'); ?></button>
				<span id="signup-status" class="signup-status" aria-live="polite"></span>
			</div>
		</form>
	</div>
</div>

<?php /* Forgot credentials modal — request email reset link. */ ?>
<div id="forgotmodal" class="signup-modal signup-modal--hidden" aria-hidden="true">
	<div class="signup-modal-backdrop" tabindex="-1"></div>
	<div class="signup-modal-panel" role="dialog" aria-modal="true" aria-labelledby="forgotmodal_title">
		<div class="signup-modal-header">
			<div class="signup-modal-heading">
				<p class="signup-modal-eyebrow"><?php echo th('auth.reset.eyebrow'); ?> <span class="signup-modal-eyebrow-tag"><?php echo th('auth.reset.eyebrow_tag'); ?></span></p>
				<h2 class="signup-modal-title" id="forgotmodal_title"><?php echo th('auth.reset.title'); ?></h2>
			</div>
			<button type="button" class="signup-modal-x" id="forgotmodal_close" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
		</div>
		<form id="forgot-form" class="signup-form" action="ajax/passwordreset.php" method="post" novalidate>
			<p class="signup-lede"><?php echo th('auth.reset.lede'); ?></p>
			<label class="signup-label" for="forgot-identity"><?php echo th('auth.reset.identity'); ?></label>
			<input type="text" id="forgot-identity" name="identity" class="signup-input" maxlength="100" autocomplete="username" required>
			<div class="signup-honeypot" aria-hidden="true">
				<label for="forgot-fax">Lab fax</label>
				<input type="text" id="forgot-fax" name="lab_fax" tabindex="-1" autocomplete="off">
			</div>
			<div class="signup-actions">
				<button type="submit" id="forgot-submit"><?php echo th('auth.reset.submit'); ?></button>
				<button type="button" id="forgot-cancel" class="signup-cancel"><?php echo th('common.cancel'); ?></button>
				<span id="forgot-status" class="signup-status" aria-live="polite"></span>
			</div>
		</form>
	</div>
</div>

<div class='footer' id='footer'>
    <?php echo th('common.footer.copyright', array('year' => date('Y'))); ?>
    <span class="footer-legal"><a href="#/terms"><?php echo th('common.footer.terms'); ?></a> · <a href="#/privacy"><?php echo th('common.footer.privacy'); ?></a></span>
</div>

</body>
</html>