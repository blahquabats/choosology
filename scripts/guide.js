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
	}

	function applyHighlight(target) {
		clearHighlight();
		target = String(target || "");
		if (!target) {
			return;
		}
		var $el = $('[data-guide-target="' + target.replace(/"/g, "") + '"]');
		if ($el.length) {
			$el.addClass("guide-target");
		}
	}

	function paint(html) {
		$("#guide_panel").remove();
		clearHighlight();
		if (!html) {
			return;
		}
		$("body").append(html);
		applyHighlight($("#guide_panel").attr("data-highlight"));
	}

	function clearFeature(feature) {
		var $panel = $("#guide_panel");
		if ($panel.length && String($panel.attr("data-feature") || "") === String(feature || "")) {
			$panel.remove();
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
		asking = post({ action: "signal", feature: feature, surface: "classic" });
		asking.done(function (res) {
			if (!res || !res.ok) {
				return;
			}
			if (res.offer && res.offer.html) {
				paint(res.offer.html);
				return;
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
		$panel.find("[data-guide-choice]").prop("disabled", true);
		post({ action: "respond", interaction_key: key, choice: choice, surface: "classic" }).done(function (res) {
			if (res && res.ok && res.offer && res.offer.html) {
				paint(res.offer.html);
				return;
			}
			$panel.remove();
			clearHighlight();
			if (res && res.goto) {
				var dest = String(res.goto);
				if (dest.charAt(0) === "#") {
					window.location.hash = dest;
				} else if (dest) {
					window.location.href = dest;
				}
			}
		}).fail(function () {
			$panel.find("[data-guide-choice]").prop("disabled", false);
		});
	});

	$(function () {
		if (window.CHOOSOLOGY_FIRST_LOGIN === 1 || window.CHOOSOLOGY_FIRST_LOGIN === "1") {
			signal("first_login");
		}
	});

	/**
	 * Calls back once the guide knows whether it has something to say, with true when it is
	 * speaking. Whatever opens by itself asks first, so that it doesn't cover the guide.
	 */
	function whenDecided(callback) {
		var waiting = asking;
		$.when(waiting).always(function () {
			if (waiting !== asking) {
				whenDecided(callback);
				return;
			}
			callback($("#guide_panel").length > 0);
		});
	}

	window.ChoosologyGuide = {
		signal: signal,
		whenDecided: whenDecided,
		close: function () {
			$("#guide_panel").remove();
			clearHighlight();
		}
	};
})(window, jQuery);
