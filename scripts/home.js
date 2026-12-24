/**
 * Classic Home (home.php): swap the open story for another approved one, say when its first page
 * is longer than its box, and start a new experiment straight from Home.
 */
(function (window, $) {
	"use strict";

	/* Cards a wall has no room for are left out, whole. A few always stay. */
	function fitCards(wall) {
		var cards = $(wall).children(".home-card").prop("hidden", false).get();
		while (cards.length > 2 && wall.scrollHeight > wall.clientHeight + 1) {
			cards.pop().hidden = true;
		}
	}

	/* How tall it is with nothing cut off: it never grows past that. */
	function measure(box) {
		box.style.removeProperty("--all");
		$(box).css({ flex: "none", maxHeight: "none" });
		var all = box.offsetHeight;
		$(box).css({ flex: "", maxHeight: "" });
		box.style.setProperty("--all", all + "px");
	}

	/* An excerpt ends at a whole line, with "…". */
	function fitExcerpt(quote) {
		$(quote).removeClass("is-cut").css("-webkit-line-clamp", "");
		measure(quote);
		if (quote.scrollHeight > quote.clientHeight + 1) {
			var line = parseFloat(window.getComputedStyle(quote).lineHeight) || 22;
			var lines = Math.max(1, Math.floor(quote.clientHeight / line));
			$(quote).css("-webkit-line-clamp", String(lines)).addClass("is-cut");
			quote.style.setProperty("--all", lines * line + "px");
		}
	}

	/* Home is as tall as its window (style/choosology.css): shorten what has to give way. A long
	   first page is cut off with a fade, never given a scrollbar of its own. */
	function fit(home) {
		if (home.clientHeight > 0) {
			$(home).find(".home-wall").each(function () { fitCards(this); });
			$(home).find(".home-daily blockquote").each(function () { fitExcerpt(this); });
		}
		$(home).find(".home-page").each(function () {
			var text = this.querySelector(".home-page-text");
			var more = this.querySelector(".home-page-more");
			var check = function () {
				more.hidden = true; /* it takes a little room itself */
				measure(text);
				var long = text.scrollHeight > text.clientHeight + 4;
				text.classList.toggle("is-long", long);
				more.hidden = !long;
			};
			check();
			$(text).find("img").off(".home").on("load.home error.home", check);
		});
	}

	function another(button) {
		var $story = $(button).prop("disabled", true).closest(".home-story");
		$.ajax({ url: window.choosologyUrlSafeGlobal("ajax/homestory.php"), data: { after: $story.attr("data-story") }, dataType: "html" }).done(function (html) {
			var $next = $($.parseHTML(String(html || ""))).filter(".home-story");
			if (!$next.length) {
				$(button).remove();
				return;
			}
			var home = $story.closest(".home")[0];
			$story.replaceWith($next);
			fit(home);
			$next.find("[data-home-another]").trigger("focus");
		}).fail(function (xhr) {
			$(button).prop("disabled", false);
			window.showAlert(window.requestErrorText(xhr), "error");
		});
	}

	function init() {
		$(".home:not([data-ready])").attr("data-ready", "1").each(function () {
			var home = this;
			fit(home);
			if (window.ResizeObserver) {
				/* Its window opened, or changed size. */
				new window.ResizeObserver(function () { fit(home); }).observe(home);
			}
			if (document.fonts && document.fonts.ready) {
				document.fonts.ready.then(function () { fit(home); });
			}
			$(home).on("click", "[data-home-another]", function () { another(this); });
			$(home).on("click", "[data-home-new]", function () {
				window.makeNewExperiment(this.getAttribute("data-home-new"), { openSettings: true, button: this });
			});
			$(home).on("submit", "[data-home-first]", function (e) {
				e.preventDefault();
				window.makeNewExperiment($(this).find("input").val(), { button: $(this).find("button")[0] });
			});
		});
	}

	window.ChoosologyHome = { init: init, fit: fit };
})(window, jQuery);
