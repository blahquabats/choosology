<?php
    require_once("./connect.php");
    require_once("./auxfuncs.php");
    require_once("./lib/lite-helpers.php");
    require_once("./lib/date-format-helpers.php");
    require_once("./lib/guide-helpers.php");
    choosology_ui_mode_ensure_schema($db);
    choosology_date_format_ensure_schema($db);
    choosology_guide_ensure_schema($db);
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
<html lang="en">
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
    <script src="scripts/lite-route.js?v=2"></script>
    <title>Choosology</title>
    <link rel="stylesheet" href="scripts/vendor/jquery-ui-1.14.2/themes/base/jquery-ui.min.css" />
    <link rel="stylesheet" href="style/choosology.css?v=panels1" />
    <link rel="stylesheet" href="style/editor-panels.css?v=1" />
    <link rel="stylesheet" href="scripts/vendor/minicolors-2.1.12/jquery.minicolors.css" />
    <script src="scripts/vendor/jquery-3.8.0/jquery.min.js"></script>
    <!-- Migrate keeps the older plugins' APIs working on jQuery 3 (silent in this build). -->
    <script src="scripts/vendor/jquery-migrate-3.6.0/jquery-migrate.min.js"></script>
    <script>
    window.CHOOSOLOGY_BASE = <?php echo json_encode($choosology_web_base, JSON_UNESCAPED_SLASHES); ?>;
    window.CHOOSOLOGY_DATE_FMT = <?php echo json_encode($choosology_date_fmt, JSON_UNESCAPED_SLASHES); ?>;
    window.CHOOSOLOGY_GUIDE = <?php echo $choosology_guide_on ? '1' : '0'; ?>;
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
    <script src="scripts/vendor/jquery-ui-1.14.2/jquery-ui.min.js"></script>
    <script src="scripts/vendor/jquery.cycle-3.0.3/jquery.cycle.all.min.js"></script>
    <script src="scripts/vendor/jquery-dateformat-1.0.3/jquery-dateFormat.min.js"></script>
    <script src="scripts/vendor/minicolors-2.1.12/jquery.minicolors.min.js"></script>
    <script src="scripts/lib/choosology-utils.js?v=clic4"></script>
    <script src="scripts/choosology.js?v=jq3"></script>
    <script src="scripts/vendor/konva-10.3.0/konva.min.js"></script>
    <script src="scripts/vendor/sammy-0.7.5/sammy.min.js"></script>
    
    <script src='scripts/index.js?v=jq3'></script>
    <script src='scripts/messages.js?v=clic4'></script>
    <script src='scripts/clipboard.js?v=jq3'></script>
    <script src='scripts/office.js?v=shop1'></script>
    <script src='scripts/awards.js?v=1'></script>
    <script src='scripts/guide.js?v=guide2'></script>
    <script src='scripts/restricted.js?v=jq3'></script>
    <script src='scripts/office-admin.js?v=3'></script>
    <script src='scripts/routes.js?v=signin1'></script>
    <script src='scripts/lite-suggest.js?v=3'></script>
    <script src='scripts/share-story.js?v=2'></script>


</head>
<body<?php echo !empty($_SESSION['user']) ? ' data-logged-in="1"' : ''; ?>>
<div class='fakebackground' id = 'fakebackground'>
<img src='images/bg_default.jpg' id='bg-blue' />
<img src='images/bg_green.jpg' id='bg-green' />
<img src='images/bg_red.jpg' id='bg-red' />
<img src='images/bg_orange.jpg' id='bg-orange' />

</div>
<div class='fakebackground' id = 'backgrounddark'>

</div>

<div class='navbutton red navdisabled' id='home_nav' data-guide-target="home" onclick="location.href='#/home'">
    <?php echo icon("world", "64px"); ?><br />
    Home
</div>
<div class='navbutton green navdisabled' id="news_nav" data-guide-target="news" onclick="location.href='#/news'">
    <?php echo icon("news", "64px"); ?><br />
    News
</div>
<div class='navbutton purple navdisabled' id="browse_nav" data-guide-target="browse" onclick="location.href='#/search'">
    <?php echo icon("beaker", "64px"); ?><br />
    Browse
</div>
<?php if (!empty($_SESSION['user'])) { ?>
<div class='navbutton orange navdisabled' id="mystuff_nav" data-guide-target="office" onclick="location.href='#/mystuff'" >
    <?php echo icon("person", "64px"); ?><br />
    My&nbsp;Office
</div>
<?php if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) { ?>
<div class='navbutton maroon navdisabled' id="admin_nav" onclick="location.href='#/admin'" >
    <?php echo icon("lock", "64px"); ?><br />
    Admin
</div>
<?php } ?>
<?php } ?>
<?php
$liteSwitchHref = htmlspecialchars(choosology_lite_url('switch.php?to=lite'), ENT_QUOTES, 'UTF-8');
$liteSwitchTitle = 'Choosology 3.1 — Instrument Panel terminal UI. Lean multi-page layout with almost no JavaScript; better on slow links and small screens. Opens Lite and saves your preference.';
$liteBtnDismissed = choosology_lite_btn_dismissed();
?>
<div class="classic-logo-cluster">
	<div class="header" id="toplogo" style="cursor: pointer;" onclick="location.href='#/home'">
		<img src="images/logo_horizontal_sm.png" alt="Choosology" />
	</div>
	<?php if (!$liteBtnDismissed) { ?>
	<div class="header" id="litebox">
		<span class="classic-lite-wrap">
			<a class="classic-lite-btn" id="classic_lite_btn" href="<?php echo $liteSwitchHref; ?>" title="<?php echo htmlspecialchars($liteSwitchTitle, ENT_QUOTES, 'UTF-8'); ?>">Lite</a>
			<button type="button" class="classic-lite-dismiss" id="classic_lite_dismiss" aria-label="Hide Lite button" title="Hide">&times;</button>
		</span>
	</div>
	<?php } ?>
	<div class="header" id="contextlink">
	</div>
</div>

<div class="header" id='alertbox'>
</div>

<div class="classic-top-cluster">
	<div class="header" id="topbox">
	    <?php
	    if (empty($_SESSION['user']))
	    {
	        /* Visitors get a slim strip like the signed-in one; the sign-in form folds down
	           beneath it, at the strip's width, only when asked for (scripts/index.js). */
	        echo "<div class='msg-login-row msg-login-row--compact visitor-row'>";
	        echo "<span class='msg-login-as'>Visitor</span><span class='visitor-sep' aria-hidden='true'>&middot;</span>";
	        echo "<button type='button' class='login-signup-link visitor-signin' id='visitor_signin' aria-expanded='false' aria-controls='loginbox-inner'>Sign in</button>";
	        echo "<span class='visitor-sep' aria-hidden='true'>&middot;</span>";
	        echo "<span class='login-signup-apply'><button type='button' class='login-signup-link' id='opensignup'>Apply for lab access</button>" . choosology_hint('lab_access', '', 'right') . "</span>";
	        echo "</div>\n";
	        echo "<div id='loginbox-inner' class='loginbox-inner loginbox-drop' hidden>\n";
	        echo "<label class='loginbox-field' for='loginuser'><span class='loginbox-label'>User name</span><input type='text' name='logname' id='loginuser' autocomplete='username' /></label>\n";
	        echo "<label class='loginbox-field' for='loginpass'><span class='loginbox-label'>Password</span><input type='password' name='logpass' id='loginpass' autocomplete='current-password' /></label>\n";
	        echo "<div class='loginbox-actions'><div class='rememberme'><input type='checkbox' name='rememberlogin' id='rememberlogin'> <label for='rememberlogin'>Remember me</label></div>";
	        echo "<button type='button' id='loginsubmit'>Sign in</button></div>\n";
	        echo "<div class='login-signup-row login-signup-row--end'><button type='button' class='login-signup-link' id='openforgot'>Forgot credentials?</button></div>\n";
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
	        echo "<span class='msg-login-as'>Logged in as " . htmlspecialchars((string) $_SESSION['user'], ENT_QUOTES, 'UTF-8') . "</span>";
	        echo "<span class='msg-login-scrip'><strong class='msg-login-scrip-amt'>{$scripFmtHtml}</strong>" . choosology_hint('datascrip', '', 'right') . "</span>";
	        echo "<button type='button' class='msg-login-notify msg-login-icon-btn ms-clipboard-btn' id='clipboard_office_btn' title='Open clipboard' aria-label='Open clipboard'>";
	        echo "<img class='msg-login-icon' src='{$clipIcon}' alt='' width='16' height='14' decoding='async'>";
	        echo "</button>";
	        echo "<button type='button' class='msg-login-notify msg-login-icon-btn' id='msg_login_notify_btn' data-unread='{$unreadAttr}' title='CLIC — Choosology Labs Internal Communications' aria-label='CLIC messages'>";
	        echo "<img class='msg-login-icon' src='{$mailIcon}' alt='' width='16' height='11' decoding='async'>";
	        echo "<span class='msg-unread-badge' id='msg_unread_badge'" . ($unreadMsg > 0 ? '' : ' hidden') . " aria-hidden='" . ($unreadMsg > 0 ? 'false' : 'true') . "'>" . htmlspecialchars($unreadLabel, ENT_QUOTES, 'UTF-8') . "</span>";
	        echo "</button>";
	        echo "<span id='logoutsubmit'><a href='#'>log out</a></span>";
	        echo "</div>";
	    }
	    ?>
	</div>
</div>
<div class='contentcontainer'>
<?php if (!empty($_SESSION['user'])) { ?>
<!-- ms-room-hub-mode from the start: the tab strip stays hidden while My Office slides in. -->
<div id="tabswindow" class="ms-room-hub-mode">
    <ul>
        
        <li><a href="mystuff/experiments.php" id='mystuff-experiments' class='tabsa' data-loc='experiments'>Experiments</a></li>
        <li><a href="mystuff/office.php" id='mystuff-office' class='tabsa' data-loc='office'>My Office</a></li>
        <li class="clic-tab"><a href="mystuff/messages.php" id='mystuff-messages' class='tabsa' data-loc='messages'>CLIC<?php
            $tabUnread = (int) getNewMessages();
            echo $tabUnread > 0 ? (' (' . $tabUnread . ')') : '';
        ?></a></li>
        <li><a href="mystuff/resources.php" id='mystuff-resources' class='tabsa' data-loc='resources'>Resources</a></li>
        <li><a href="mystuff/ledger.php" id='mystuff-ledger' class='tabsa' data-loc='ledger'>Ledger</a></li>
        <li><a href="mystuff/degrees.php" id='mystuff-degrees' class='tabsa' data-loc='degrees'>Degrees</a></li>
        <li><a href="mystuff/account.php" id='mystuff-account' class='tabsa' data-loc='account'>My Information</a></li>
    </ul>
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
<div class='genericwindow' id="authorwindow">
    <div class='ajaxloader'></div>
</div>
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
				<p class="signup-modal-eyebrow">Personnel intake <span class="signup-modal-eyebrow-tag">new researcher</span></p>
				<h2 class="signup-modal-title" id="signupmodal_title">Lab application</h2>
			</div>
			<button type="button" class="signup-modal-x" id="signupmodal_close" aria-label="Close">&times;</button>
		</div>
		<form id="signup-form" class="signup-form" action="ajax/signup.php" method="post" novalidate>
			<p class="signup-lede">Submit an application for Choosology Lab access. Approved applicants receive access immediately.</p>
			<p class="signup-privacy">Choosology does not create accounts for anyone under 13. A 13-year-old may sign up.</p>

			<label class="signup-label" for="signup-age">Age</label>
			<input type="number" id="signup-age" name="age" class="signup-input" min="1" max="120" inputmode="numeric" autocomplete="off" required>

			<label class="signup-label" for="signup-name">Lab handle</label>
			<input type="text" id="signup-name" name="name" class="signup-input" maxlength="45" autocomplete="username" required>

			<label class="signup-label" for="signup-email">Email address</label>
			<input type="email" id="signup-email" name="email" class="signup-input signup-input--email" maxlength="45" autocomplete="email" required aria-describedby="signup-email-policy">
			<div class="signup-email-inset">
				<p class="signup-email-policy" id="signup-email-policy"><strong>Email policy:</strong> we will never send mail you do not ask for.</p>
				<label class="signup-check">
					<input type="checkbox" id="signup-welcome" name="welcome_email" checked>
					<span>Send a single confirmation to this address.</span>
				</label>
				<label class="signup-check">
					<input type="checkbox" id="signup-newsletter" name="newsletter">
					<span>Send me the Lab bulletin (1–3 a month): activity on my experiments, reminders about unfinished ones, lab notes, and experiments I might like. Choose what goes in it later in My Information.</span>
				</label>
			</div>

			<label class="signup-label" for="signup-pass1">Password</label>
			<input type="password" id="signup-pass1" name="pass1" class="signup-input" maxlength="72" autocomplete="new-password" required>

			<label class="signup-label" for="signup-pass2">Confirm password</label>
			<input type="password" id="signup-pass2" name="pass2" class="signup-input" maxlength="72" autocomplete="new-password" required>

			<label class="signup-label" for="signup-human" id="signup-human-label">Human verification</label>
			<input type="text" id="signup-human" name="human_check" class="signup-input" inputmode="numeric" autocomplete="off" required>

			<!-- Honeypot: leave blank -->
			<div class="signup-honeypot" aria-hidden="true">
				<label for="signup-fax">Lab fax</label>
				<input type="text" id="signup-fax" name="lab_fax" tabindex="-1" autocomplete="off">
			</div>

			<input type="hidden" id="signup-nonce" name="nonce" value="">

			<label class="signup-check" id="signup-keep-draft-row" hidden>
				<input type="checkbox" id="signup-keep-draft" name="keep_draft" checked>
				<span>Keep my try-out draft as a private experiment.</span>
			</label>

			<div class="signup-actions">
				<button type="submit" id="signup-submit">File application</button>
				<button type="button" id="signup-cancel" class="signup-cancel">Cancel</button>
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
				<p class="signup-modal-eyebrow">Credentials <span class="signup-modal-eyebrow-tag">reset</span></p>
				<h2 class="signup-modal-title" id="forgotmodal_title">Forgot credentials?</h2>
			</div>
			<button type="button" class="signup-modal-x" id="forgotmodal_close" aria-label="Close">&times;</button>
		</div>
		<form id="forgot-form" class="signup-form" action="ajax/passwordreset.php" method="post" novalidate>
			<p class="signup-lede">Enter your lab handle or contact address. If we find a matching account, we email a one-hour reset link.</p>
			<label class="signup-label" for="forgot-identity">Lab handle or email</label>
			<input type="text" id="forgot-identity" name="identity" class="signup-input" maxlength="100" autocomplete="username" required>
			<div class="signup-honeypot" aria-hidden="true">
				<label for="forgot-fax">Lab fax</label>
				<input type="text" id="forgot-fax" name="lab_fax" tabindex="-1" autocomplete="off">
			</div>
			<div class="signup-actions">
				<button type="submit" id="forgot-submit">Send reset link</button>
				<button type="button" id="forgot-cancel" class="signup-cancel">Cancel</button>
				<span id="forgot-status" class="signup-status" aria-live="polite"></span>
			</div>
		</form>
	</div>
</div>

<div class='footer' id='footer'>
    Copyright &copy; 2015&ndash;<?php echo date('Y'); ?> The Grasssmith &amp; Grasssmithery Worldwide
    <span class="footer-legal"><a href="#/terms">Terms</a> · <a href="#/privacy">Privacy</a></span>
</div>

</body>
</html>