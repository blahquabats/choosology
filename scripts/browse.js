/**
 * Classic Browse (browse.php): one title search with suggestions, the preset lists, and the
 * results in three columns. searchadv.php answers with HTML parts split by "!@!@!".
 */
(function (window, $) {
	"use strict";

	var PER_COLUMN = 4;
	var MIN_LETTERS = 3;
	var state = null;

	function T(key, params) { return window.i18n.t(key, params); }

	function closeSuggestions() {
		if (!state) return;
		clearTimeout(state.typing);
		state.lookup++;                 /* an answer still on its way is out of date */
		$("#results").empty().hide();
	}

	function suggest() {
		var term = String($("#experimentsearch").val()).trim();
		if (term.length < MIN_LETTERS) {
			closeSuggestions();
			return;
		}
		var mine = ++state.lookup;
		$.ajax({ type: "POST", url: "searchadv.php", data: { searchval: term } }).done(function (html) {
			if (state && mine === state.lookup && html) $("#results").html(html).show();
		});
	}

	/* The stacked layout: a toolbar over three columns that share one list. */
	function showList(parts) {
		var $oe = $("#oecont");
		var $tb = $("#browse-column-toolbar");
		fillColumns(parts.slice(1));
		$tb.html(parts[0]).attr("aria-hidden", "false");
		if ($oe.hasClass("browse-oecont--unified")) {
			$tb.addClass("browse-column-toolbar--open");
			return;
		}
		$tb.removeClass("browse-column-toolbar--open");
		$oe.removeClass("browse-oecont--triptych").addClass("browse-oecont--unified");
		window.requestAnimationFrame(function () {
			window.requestAnimationFrame(function () { $tb.addClass("browse-column-toolbar--open"); });
		});
	}

	/* General Survey: three short lists, each under its own heading. */
	function showSurvey(parts) {
		$("#browse-column-toolbar").removeClass("browse-column-toolbar--open").empty().attr("aria-hidden", "true");
		$("#oecont").removeClass("browse-oecont--unified").addClass("browse-oecont--triptych");
		fillColumns(parts);
	}

	function fillColumns(parts) {
		$("#oecont .advcolumn").each(function (i) { $(this).html(parts[i] || ""); });
	}

	/** Show a preset ("gs", "tr", …) or, for "as", the titles containing `term`. */
	function load(which, page, term) {
		var mine = ++state.loading;
		state.which = which;
		state.term = which === "as" ? term : "";
		closeSuggestions();
		$("#viewselect").val(which);
		if (which !== "as") $("#experimentsearch").val("");
		$("#oecont").stop(true, true).slideUp(400);
		$("#searchloading").show();
		$.ajax({
			type: "POST",
			url: "searchadv.php",
			data: { which: which, limit: PER_COLUMN, page: page || 1, title: state.term, seed: state.seed }
		}).done(function (html) {
			if (!state || mine !== state.loading) return;
			var parts = String(html).split("!@!@!");
			if (which === "gs") showSurvey(parts);
			else showList(parts);
			if (typeof window.listenToEdit === "function") window.listenToEdit();
		}).fail(function () {
			if (state && mine === state.loading) window.showAlert(T("common.network_error"), "error");
		}).always(function () {
			if (!state || mine !== state.loading) return;
			$("#searchloading").hide();
			$("#oecont").slideDown(400);
		});
	}

	function search() {
		var term = String($("#experimentsearch").val()).trim();
		if (term !== "") load("as", 1, term);
		else if (state.which === "as") load("gs", 1);
	}

	function init() {
		var $page = $("#wholepage");
		/* One shuffle per visit, so From The Archives pages through without repeats. */
		state = { which: "", term: "", loading: 0, lookup: 0, typing: 0, seed: 1 + Math.floor(Math.random() * 1000000) };

		$page.on("click", ".seemore[data-which]", function () {
			var $b = $(this);
			load($b.attr("data-which"), parseInt($b.attr("data-page"), 10) || 1, state.term);
		});
		$("#viewselect").on("change", function () { load($(this).val(), 1); });
		$("#browse_search").on("submit", function (e) {
			e.preventDefault();
			search();
		});
		$("#experimentsearch")
			.on("input", function () {
				clearTimeout(state.typing);
				state.typing = setTimeout(suggest, 200);
				/* Emptied (the field's own × too): back from the search to the lists. */
				if (this.value === "" && state.which === "as") load("gs", 1);
			})
			.on("focus", function () { if (!$("#results").is(":visible")) suggest(); });
		$page.on("click", "[data-browse-all]", search);

		/* Suggestions: arrows move through them, Escape or leaving the field closes them. */
		$(".browse-search-field")
			.on("keydown", function (e) {
				if (e.key === "Escape" && $("#results").is(":visible")) {
					e.preventDefault();
					$("#experimentsearch").trigger("focus");
					closeSuggestions();
				} else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
					var $stops = $("#experimentsearch").add($("#results").find("a, button"));
					var next = $stops.get($stops.index(e.target) + (e.key === "ArrowDown" ? 1 : -1));
					if (!next || $stops.index(e.target) < 0) return;
					e.preventDefault();
					next.focus();
				}
			})
			.on("focusout", function (e) {
				if (e.relatedTarget && !this.contains(e.relatedTarget)) closeSuggestions();
			});
		$(document).off("mousedown.browse").on("mousedown.browse", function (e) {
			if (!$(e.target).closest(".browse-search-field").length) closeSuggestions();
		});

		$("#oecont").on("click", ".miniflag", function (e) {
			/* Opening a card's content labels isn't opening the story. */
			if ($(e.target).closest(".story-labels-fold, a").length) return;
			window.location.href = "#/view/" + $(this).attr("data-viewid");
		});
		load("gs", 1);
	}

	window.ChoosologyBrowse = { init: init };
})(window, jQuery);
