/**
 * Classic lab guide. Paints server-rendered HTML; the script does not know
 * which mascot is speaking.
 */
(function (window, $) {
	"use strict";

	function apiUrl() {
		if (typeof choosologyUrl === "function") {
			return choosologyUrl("ajax/guide.php");
		}
		return "ajax/guide.php";
	}

	/* The last question sent to the server, until it is answered. */
	var asking = null;
	/* The tour a tip took the place of: resume() goes back to it. */
	var interrupted = "";
	/* Features with nothing to say on this page. */
	var quiet = {};
	var glowing = false;
	/* One of its buttons was pressed; pressing it turned it off, which drops the focus. */
	var answered = false;

	function post(payload) {
		return $.ajax({
			type: "POST",
			url: apiUrl(),
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify(payload)
		});
	}

	function enabled() {
		return window.CHOOSOLOGY_GUIDE !== 0 && window.CHOOSOLOGY_GUIDE !== "0";
	}

	function clearHighlight() {
		$(".guide-target").removeClass("guide-target");
		if (glowing && window.visedGlowStart) {
			window.visedGlowStart(false);
		}
		glowing = false;
	}

	function applyHighlight(target) {
		clearHighlight();
		target = String(target || "");
		if (!target) {
			return;
		}
		if (target === "start_card") { /* drawn by the graph editor; it says when it's ready */
			glowing = true;
			if (window.visedGlowStart) {
				window.visedGlowStart(true);
			}
			return;
		}
		var $el = $('[data-guide-target="' + target.replace(/"/g, "") + '"]');
		if ($el.length) {
			$el.addClass("guide-target");
		}
	}

	function paint(html) {
		var before = String($("#guide_panel").attr("data-feature") || "");
		var hadFocus = answered || $("#guide_panel").find(document.activeElement).length > 0;
		answered = false;
		$("#guide_panel").remove();
		clearHighlight();
		if (!html) {
			return;
		}
		$("body").append(html);
		applyHighlight($("#guide_panel").attr("data-highlight"));
		if (hadFocus) { /* the button that was pressed went with the last step */
			$("#guide_panel .guide-text").attr("tabindex", "-1").addClass("focus-quiet").trigger("focus");
		} else { /* it came by itself: a screen reader hears it without being moved */
			$("#guide_said").text($("#guide_panel .guide-text").text());
		}
		if (before && before !== $("#guide_panel").attr("data-feature")) {
			interrupted = before;
		}
	}

	function clearFeature(feature) {
		var $panel = $("#guide_panel");
		if ($panel.length && String($panel.attr("data-feature") || "") === String(feature || "")) {
			$panel.remove();
			clearHighlight();
		}
	}

	function signal(feature) {
		feature = String(feature || "");
		if (!feature) {
			return;
		}
		if (!enabled()) {
			$("#guide_panel").remove();
			return;
		}
		if (quiet[feature]) {
			return;
		}
		asking = post({ action: "signal", feature: feature, surface: "classic" });
		asking.done(function (res) {
			if (!res || !res.ok) {
				return;
			}
			if (res.offer && res.offer.html) {
				paint(res.offer.html);
				return;
			}
			quiet[feature] = true;
			if (feature === "first_login") {
				window.CHOOSOLOGY_FIRST_LOGIN = 0;
			}
			clearFeature(res.feature || feature);
		});
	}

	$(document).on("click", "#guide_panel [data-guide-choice]", function () {
		var $btn = $(this);
		var $panel = $("#guide_panel");
		var choice = String($btn.attr("data-guide-choice") || "");
		var key = String($panel.attr("data-interaction") || "");
		if (!choice || !key) {
			return;
		}
		answered = true;
		$panel.find("[data-guide-choice]").prop("disabled", true);
		post({ action: "respond", interaction_key: key, choice: choice, surface: "classic" }).done(function (res) {
			if (res && res.ok && res.offer && res.offer.html) {
				paint(res.offer.html);
				return;
			}
			answered = false;
			$panel.remove();
			clearHighlight();
			if (key === "first_login_tour") {
				window.CHOOSOLOGY_FIRST_LOGIN = 0;
			}
			if (res && res.goto) {
				var dest = String(res.goto);
				if (dest === "#/home" && window.location.hash === dest) {
					$("[data-home-first] input[name=title]").trigger("focus");
				} else if (dest.charAt(0) === "#") {
					window.location.hash = dest;
				} else if (dest) {
					window.location.href = dest;
				}
			}
		}).fail(function () {
			answered = false;
			$panel.find("[data-guide-choice]").prop("disabled", false);
		});
	});

	$(function () {
		$("<div id='guide_said' role='status' aria-live='polite'>").css({ position: "absolute", width: 1, height: 1, overflow: "hidden", clipPath: "inset(50%)" }).appendTo("body");
		startTourAtHome();
	});

	/** What a tip was about has closed: take it away and carry on with the tour it interrupted. */
	function resume(feature) {
		var tour = interrupted;
		clearFeature(feature);
		interrupted = "";
		if (tour) {
			signal(tour);
		}
	}

	/* A new member's tour of the side buttons starts on Home, whenever they get there: someone who
	   signed up while writing is taken to their draft first. */
	function tourPending() {
		return enabled() && Number(window.CHOOSOLOGY_FIRST_LOGIN) === 1;
	}

	function startTourAtHome() {
		if (tourPending() && /^(#?\/?|#\/home.*)$/.test(window.location.hash) && !$("#guide_panel").length) {
			signal("first_login");
		}
	}

	/* A tour of the editor doesn't follow you out of it. */
	$(window).on("hashchange.guide", function () {
		window.setTimeout(startTourAtHome, 0); /* after what's below has cleared the way */
		if (/^#\/(try$|edit\/)/.test(window.location.hash)) {
			return;
		}
		interrupted = "";
		["try_writing", "graph_editor", "screen_editor"].forEach(clearFeature);
	});
	$(document).on("choosology:vised-screens", function () {
		if (glowing && window.visedGlowStart) {
			window.visedGlowStart(true);
		}
	});

	/**
	 * Calls back once the guide knows whether it has something to say, with true when it is
	 * speaking, or a new member's tour is still to come. Whatever opens by itself asks first, so that it doesn't cover the guide.
	 */
	function whenDecided(callback) {
		var waiting = asking;
		$.when(waiting).always(function () {
			if (waiting !== asking) {
				whenDecided(callback);
				return;
			}
			callback($("#guide_panel").length > 0 || tourPending());
		});
	}

	window.ChoosologyGuide = {
		signal: signal,
		whenDecided: whenDecided,
		resume: resume,
		close: function () {
			$("#guide_panel").remove();
			clearHighlight();
		}
	};
})(window, jQuery);
