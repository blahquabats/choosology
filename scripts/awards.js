/**
 * The "Degree granted" toast (Classic): new Degrees and office items granted
 * automatically (a reached requirement, a gift, a Degree's trinket). Checked on
 * page load and after navigating; each award is announced once (ajax/awards.php).
 */
(function (window, $) {
	"use strict";

	var lastCheck = 0;
	var busy = false;
	var hideTimer = null;

	function esc(s) {
		return $("<div>").text(String(s == null ? "" : s)).html();
	}

	function itemHtml(a) {
		if (a.kind === "degree") {
			return '<li class="awards-toast-item awards-toast-item--degree' + (a.raised ? ' is-raised' : '') + '">' +
				'<span class="awards-toast-seal awards-toast-seal--' + (parseInt(a.level, 10) || 1) + '" aria-hidden="true">&#10022;</span><div>' +
				'<strong>' + esc(a.label) + '</strong>' +
				(a.blurb ? '<span>' + esc(a.blurb) + '</span>' : '') +
				(a.reason ? '<span>' + esc(a.reason) + '</span>' : '') +
				(a.scrip > 0 ? '<small>' + window.i18n.th("office.awards.scrip", { amount: a.scrip }) + '</small>' : '') +
				'</div></li>';
		}
		return '<li class="awards-toast-item awards-toast-item--item">' +
			(a.thumb_url ? '<img src="' + esc(a.thumb_url) + '" alt="">' : '') + '<div>' +
			'<strong>' + window.i18n.th("office.awards.new_item", { label: a.label }) + '</strong>' +
			(a.blurb ? '<span>' + esc(a.blurb) + '</span>' : '') +
			'<small>' + esc(a.reason ? a.reason + ' ' : '') + window.i18n.th("office.awards.find_it") + '</small>' +
			'</div></li>';
	}

	function show(awards) {
		var $toast = $("#awards_toast");
		if (!$toast.length) {
			$toast = $('<div id="awards_toast" class="awards-toast" role="status" aria-live="polite">' +
				'<div class="awards-toast-head"><strong class="awards-toast-title"></strong>' +
				'<button type="button" class="awards-toast-x" aria-label="' + esc(window.i18n.t("office.awards.dismiss")) + '">&times;</button></div>' +
				'<ul class="awards-toast-list"></ul></div>').appendTo("body");
			$toast.on("click", ".awards-toast-x", function () { $toast.remove(); });
			$toast.on("mouseenter", function () { clearTimeout(hideTimer); });
			$toast.on("mouseleave", function () { schedule($toast); });
		}
		var $list = $toast.find(".awards-toast-list");
		awards.forEach(function (a) { $list.append(itemHtml(a)); });
		var $degrees = $list.find(".awards-toast-item--degree");
		var title = !$degrees.length ? "office.awards.item_title" : $degrees.not(".is-raised").length ? "office.awards.degree_title" : "office.awards.raised_title";
		$toast.find(".awards-toast-title").text(window.i18n.t(title));
		schedule($toast);
	}

	/* The Lab guide and this message both come up at the bottom right. */
	function coversGuide() {
		var guide = document.getElementById("guide_panel");
		var at = guide && guide.getBoundingClientRect();
		return !!at && at.bottom > window.innerHeight - 60 && at.right > window.innerWidth - 380;
	}

	/* Its place is over the screen editor's Save and Close, so it waits until that is shut, and
	   until the guide has been answered. */
	function schedule($toast) {
		clearTimeout(hideTimer);
		if ($("#editorcontents:visible").length || coversGuide()) {
			$toast.hide();
			hideTimer = setTimeout(function () { schedule($toast); }, 1000);
			return;
		}
		$toast.show();
		hideTimer = setTimeout(function () {
			$toast.fadeOut(400, function () { $toast.remove(); });
		}, 14000);
	}

	function check(force) {
		if ($("body").attr("data-logged-in") !== "1") return;
		var now = Date.now();
		if (busy || (!force && now - lastCheck < 4000)) return;
		lastCheck = now;
		busy = true;
		var url = typeof window.choosologyUrl === "function" ? window.choosologyUrl("ajax/awards.php") : "/ajax/awards.php";
		$.ajax({ url: url, method: "POST", dataType: "json" }).done(function (res) {
			if (res && res.awards && res.awards.length) show(res.awards);
		}).always(function () { busy = false; });
	}

	$(function () {
		check(true);
		/* One already up when the screen editor opens steps aside. */
		$(document).on("choosology:screen-editor choosology:guide", function () {
			if ($("#awards_toast").length) schedule($("#awards_toast"));
		});
		$(window).on("hashchange.awards", function () { setTimeout(check, 900); });
	});

	window.ChoosologyAwards = { check: function () { check(true); } };
})(window, jQuery);
