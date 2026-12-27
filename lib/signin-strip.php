<?php
/** The strip at the top of Classic for someone who isn't signed in, with the sign-in form folded under it. */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/hints.php';

/** $again: a member signed out while they were writing (scripts/sign-in-again.js), so nothing about joining. */
function choosology_signin_strip_html(bool $again = false): string
{
	$html = '';
	/* Visitors get a slim strip like the signed-in one; the sign-in form folds down
	   beneath it, at the strip's width, only when asked for (scripts/index.js). */
	$html .= "<div class='msg-login-row msg-login-row--compact visitor-row'>";
	$html .= "<span class='msg-login-as'>" . th('auth.strip.visitor') . "</span><span class='visitor-sep' aria-hidden='true'>&middot;</span>";
	$html .= "<button type='button' class='login-signup-link visitor-signin' id='visitor_signin' aria-expanded='false' aria-controls='loginbox-inner'>" . th('auth.strip.sign_in') . "</button>";
	if (!$again) {
		$html .= "<span class='visitor-sep' aria-hidden='true'>&middot;</span>";
		$html .= "<span class='login-signup-apply'><button type='button' class='login-signup-link' id='opensignup' data-guide-target='apply'>" . th('auth.strip.apply') . "</button>" . choosology_hint('lab_access', '', 'right') . "</span>";
	}
	$html .= "</div>\n";
	$html .= "<div id='loginbox-inner' class='loginbox-inner loginbox-drop' hidden>\n";
	$html .= "<label class='loginbox-field' for='loginuser'><span class='loginbox-label'>" . th('auth.signin.user_name') . "</span><input type='text' name='logname' id='loginuser' autocomplete='username' /></label>\n";
	$html .= "<label class='loginbox-field' for='loginpass'><span class='loginbox-label'>" . th('auth.signin.password') . "</span><input type='password' name='logpass' id='loginpass' autocomplete='current-password' /></label>\n";
	$html .= "<div class='loginbox-actions'><div class='rememberme'><input type='checkbox' name='rememberlogin' id='rememberlogin'> <label for='rememberlogin'>" . th('auth.signin.remember') . "</label></div>";
	$html .= "<button type='button' id='loginsubmit'>" . th('auth.signin.submit') . "</button></div>\n";
	$html .= "<div class='login-signup-row login-signup-row--end'><button type='button' class='login-signup-link' id='openforgot'>" . th('auth.signin.forgot') . "</button></div>\n";
	$html .= "</div>\n";
	return $html;
}
