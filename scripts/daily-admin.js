/**
 * Admin → Experiment of the Day: the approved list Home draws from, and finding stories to
 * approve (API ajax/restricted.php, rules lib/daily-adventure.php). #/admin/daily/12 opens
 * with experiment 12 found. Loads before restricted.js reads and clears the route's focus.
 */
(function (window, $) {
	"use strict";

	var STATES = {
		ready: "",
		changed: "Changed since you approved it, so not shown. Read it and approve it again.",
		held: "Held for review, so not shown.",
		unlisted: "No longer public, so not shown."
	};
	var root = null;
	var term = "";

	function api(action, payload) {
		return $.ajax({
			url: window.choosologyUrlSafeGlobal("ajax/restricted.php"),
			method: "POST",
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify($.extend({ action: action }, payload || {}))
		}).then(function (res) {
			return res && res.ok ? res : $.Deferred().reject({ responseJSON: res });
		});
	}
	function status(text, isError) {
		root.find("#restricted_global_status").toggleClass("is-error", !!isError).text(text || "");
	}
	function failed(xhr) { status(window.requestErrorText(xhr), true); }

	function row(story, note, buttons) {
		var $row = $("<div>").addClass("daily-admin-row").attr("data-adventure-id", story.id);
		var $text = $("<div>").appendTo($row);
		$("<p>").addClass("daily-admin-title").text(story.title || "Untitled").appendTo($text);
		$("<p>").addClass("restricted-comment-meta").text("#" + story.id + " · " + story.user + (note ? " · " + note : "")).appendTo($text);
		var $actions = $("<div>").addClass("restricted-actions").appendTo($row);
		$("<a>").addClass("restricted-btn").attr("href", "#/view/" + story.id).text("Read it").appendTo($actions);
		buttons.forEach(function (b) {
			$("<button>").attr({ type: "button", "data-daily": b[0] }).addClass("restricted-btn" + (b[2] ? " restricted-btn--primary" : "")).text(b[1]).appendTo($actions);
		});
		return $row;
	}

	function render(res) {
		var waiting = res.approved.filter(function (s) { return s.state === "changed"; }).length;
		root.find("#daily_admin_badge").text(waiting ? "(" + waiting + ")" : "");
		var $list = root.find("#daily_admin_list").empty();
		if (!res.approved.length) {
			$("<p>").addClass("restricted-empty").text("Nothing approved yet. Find an experiment above.").appendTo($list);
		}
		res.approved.sort(function (a, b) { return (b.id === res.today) - (a.id === res.today); }).forEach(function (s) {
			var today = s.id === res.today;
			var note = today ? "showing today" : s.last_shown ? "last shown " + s.last_shown : "not shown yet";
			var buttons = [];
			if (s.state === "changed") buttons.push(["approve", "Approve again", true]);
			if (s.state === "ready" && !today) buttons.push(["today", "Show today"]);
			buttons.push(["remove", "Take off the list"]);
			var $row = row(s, note, buttons).toggleClass("is-today", today).appendTo($list);
			if (STATES[s.state]) $("<p>").addClass("daily-admin-why").text(STATES[s.state]).appendTo($row.children().first());
		});
		var $found = root.find("#daily_admin_found").empty();
		if (term && !res.found.length) {
			$("<p>").addClass("restricted-empty").text("No public experiment matches.").appendTo($found);
		}
		res.found.forEach(function (s) {
			row(s, s.approved ? "approved" : "", s.approved ? [] : [["approve", "Approve", true]]).appendTo($found);
		});
	}

	function load(said) {
		return api("daily", { find: term }).done(function (res) {
			render(res);
			if (said) status(said);
		}).fail(failed);
	}

	function init(node) {
		var focus = window.ChoosologyRestrictedFocus;
		root = $(node);
		if (!root.length) return;
		term = focus && focus.view === "daily" && focus.id ? String(focus.id) : "";
		root.find("#daily_admin_term").val(term);
		root.off(".daily");
		root.on("submit.daily", "#daily_admin_find", function () {
			term = String(root.find("#daily_admin_term").val() || "").trim();
			load();
		});
		root.on("click.daily", "[data-daily]", function () {
			var what = $(this).prop("disabled", true).attr("data-daily");
			var button = this;
			var id = parseInt($(this).closest("[data-adventure-id]").attr("data-adventure-id"), 10) || 0;
			var done = { approve: "Approved.", remove: "Taken off the list.", today: "Showing it today." }[what];
			(what === "today" ? api("daily_today", { adventure_id: id }) : api("daily_approve", { adventure_id: id, on: what === "approve" ? 1 : 0 }))
				.done(function () { load(done); })
				.fail(function (xhr) { $(button).prop("disabled", false); failed(xhr); });
		});
		load();
	}

	window.ChoosologyDailyAdmin = { init: init };
})(window, jQuery);
