/**
 * Classic Home (home.php): swap the open story for another approved one, say when its first page
 * is longer than its box, and start a new experiment straight from Home.
 */
(function (window, $) {
	"use strict";

	/* A long first page is cut off with a fade, never given a scrollbar of its own. */
	function fit(home) {
		$(home).find(".home-page").each(function () {
			var text = this.querySelector(".home-page-text");
			var check = function () {
				var long = text.scrollHeight > text.clientHeight + 4;
				text.classList.toggle("is-long", long);
				this.querySelector(".home-page-more").hidden = !long;
			}.bind(this);
			check();
			$(text).find("img").on("load error", check);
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
