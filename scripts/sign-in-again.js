/**
 * Signed out while the editor is open (the sign-in ended, or was ended in another tab): the strip at
 * the top turns back into the sign-in form, over whatever is open, and nothing on the page is touched.
 * Signing in puts the strip back and lets the save that failed go ahead.
 *
 * choosologySignInAgain(xhr, asked) is for a request that failed: null when being signed out isn't
 * why, otherwise a promise for the moment they are back. `asked`: they are waiting for it (a button,
 * not an autosave), so the keyboard goes to the form.
 */
(function (window, $) {
	var back = null;      /* the promise, while the form is there */
	var strip = null;     /* what the form took the place of */
	var backAt = 0, was = null;

	function member(xhr) {
		return xhr && xhr.getResponseHeader ? xhr.getResponseHeader("X-Choosology-Member") : null;
	}
	function typing() {
		return $(document.activeElement).is("input, textarea, select, iframe, [contenteditable='true']");
	}

	window.choosologySignInAgain = function (xhr, asked) {
		if (member(xhr) !== "0" || document.body.getAttribute("data-logged-in") !== "1" || !$("#visedcontainer").length) return null;
		if (xhr.sentAt && xhr.sentAt < backAt) return $.Deferred().resolve().promise(); /* asked before they came back */
		var fresh = !back;
		if (fresh) {
			back = $.Deferred();
			var $top = $("#topbox");
			strip = $top.contents().detach();
			$top.html($("#signin_again").html()).addClass("is-signin-again");
			$("#loginuser").val(document.body.getAttribute("data-user"));
		}
		if (fresh || asked) {
			var focus = asked || !typing();
			if (focus && !$(document.activeElement).closest("#topbox").length) was = document.activeElement;
			window.choosologyOpenSignIn(focus);
		}
		return back.promise();
	};

	/* From the form's own handler (scripts/index.js). False: somebody else, so the page starts again. */
	window.choosologySignedInAgain = function (name) {
		if (!back || String(name).toLowerCase() !== String(document.body.getAttribute("data-user")).toLowerCase()) return false;
		$("#topbox").empty().append(strip).removeClass("is-signin-again is-signin-open");
		if (was && document.contains(was)) was.focus({ preventScroll: true });
		var done = back;
		back = strip = was = null;
		backAt = Date.now();
		done.resolve();
		return true;
	};

	$(document).ajaxSend(function (e, xhr) { xhr.sentAt = Date.now(); });
	/* Any other request of the editor's that finds out first. */
	$(document).ajaxComplete(function (e, xhr, settings) {
		if (/authentajax/.test(settings.url || "") || back) return;
		if (window.choosologySignInAgain(xhr, false) && back) window.showAlert(window.i18n.t("common.signed_out_away"));
	});

	/* The other way round: trying it out, and signed in since in another tab. */
	$(document).ajaxComplete(function (e, xhr, settings) {
		if (/authentajax|signup/.test(settings.url || "") || member(xhr) !== "1" || document.body.getAttribute("data-logged-in") === "1") return;
		if (!window.choosologyTryDraft || !$("#visedcontainer").length) return;
		window.history.replaceState(null, "", "#/mystuff/experiments");
		window.choosologyReload();
	});
})(window, jQuery);
