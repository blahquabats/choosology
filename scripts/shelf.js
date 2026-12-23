/**
 * My Experiments: the bookshelf (mystuff/experiments.php). Clicking a spine opens that binder on
 * the desk. In Organize mode the binders move instead: drag them, use the arrow keys, or sort
 * them. A binder stays on its own shelf (unpublished or not). The arrangement shows at once and
 * is saved behind it (ajax/shelf.php). Every binder carries its place in each order
 * (data-rank-*), so sorting needs no answer from the server.
 */
(function (window, $) {
	"use strict";

	var T = function (key, params) { return window.i18n.t(key, params); };
	var SAVE_DELAY = 500;

	function send(url, body) {
		return $.ajax({
			url: window.choosologyUrlSafeGlobal(url),
			method: "POST",
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify(body)
		}).then(function (res) {
			return res && res.ok ? res : $.Deferred().reject(res);
		});
	}

	function complain(res, key) {
		var said = (res && (res.error || (res.responseJSON && res.responseJSON.error))) || T(key);
		window.showAlert(said, "error");
	}

	function calm() {
		return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
	}

	/* Put item before or after ref by moving the binders between them, never item itself:
	   taking it out of the page would drop its focus and end a touch drag. */
	function place(item, ref, after) {
		var row = item.parentNode;
		var all = Array.from(row.querySelectorAll(".binder"));
		var from = all.indexOf(item);
		var to = all.indexOf(ref) + (after ? 1 : 0);
		if (to > from) to--;
		if (to === from) return false;
		if (to > from) {
			all.slice(from + 1, to + 1).forEach(function (el) { row.insertBefore(el, item); });
		} else {
			var next = item.nextSibling;
			all.slice(to, from).forEach(function (el) { row.insertBefore(el, next); });
		}
		return true;
	}

	/* Which binder the pointer is over, and on which half; past the last one counts as after it. */
	function target(item, x, y) {
		var best = null;
		Array.from(item.parentNode.querySelectorAll(".binder")).forEach(function (el) {
			if (el === item) return;
			var r = el.getBoundingClientRect();
			if (y < r.top - 20 || y > r.bottom + 24) return;
			var gap = x < r.left ? r.left - x : x > r.right ? x - r.right : 0;
			if (!best || gap < best.gap) best = { el: el, gap: gap, after: x > (r.left + r.right) / 2 };
		});
		if (!best) return null;
		/* Still over its own place: leave it. */
		var own = item.getBoundingClientRect();
		return best.gap > 0 && best.gap > own.width ? null : best;
	}

	function setup(page) {
		var $page = $(page);
		var organizing = false;
		var timer = null;

		function binders() {
			return Array.from(page.querySelectorAll(".binder"));
		}

		function open(id) {
			closeColors();
			binders().forEach(function (el) {
				var on = el.getAttribute("data-id") === String(id);
				el.classList.toggle("is-open", on);
				el.setAttribute("aria-pressed", on ? "true" : "false");
			});
			page.querySelectorAll(".folio").forEach(function (el) {
				el.hidden = el.getAttribute("data-folio") !== String(id);
			});
			page.querySelector(".shelf-empty").hidden = binders().length > 0;
		}

		/* Run a change and let the binders slide from where they were. */
		function slide(change) {
			var was = binders().map(function (el) { return [el, el.getBoundingClientRect()]; });
			change();
			if (calm() || !Element.prototype.animate) return;
			was.forEach(function (w) {
				var now = w[0].getBoundingClientRect();
				var dx = w[1].left - now.left;
				var dy = w[1].top - now.top;
				if (dx || dy) w[0].animate([{ transform: "translate(" + dx + "px," + dy + "px)" }, { transform: "none" }], { duration: 260, easing: "ease-out" });
			});
		}

		function showSort(sort) {
			page.setAttribute("data-sort", sort);
			$page.find("[data-sort-by]").each(function () {
				this.setAttribute("aria-pressed", this.getAttribute("data-sort-by") === sort ? "true" : "false");
			});
		}

		function save(wait) {
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				timer = null;
				var sort = page.getAttribute("data-sort");
				var body = { sort: sort };
				if (sort === "hand") body.order = binders().map(function (el) { return parseInt(el.getAttribute("data-id"), 10); });
				send("ajax/shelf.php", body).fail(function (res) { complain(res, "editor.shelf.save_failed"); });
			}, wait);
		}

		function arrange(sort) {
			/* "By hand" before anything was moved keeps what's on the shelf as the start. */
			if (sort !== "hand" || page.hasAttribute("data-by-hand")) slide(function () {
				page.querySelectorAll(".shelf-row").forEach(function (row) {
					var end = row.querySelector(".binder-new");
					Array.from(row.querySelectorAll(".binder")).sort(function (a, b) {
						return (a.getAttribute("data-rank-" + sort) - b.getAttribute("data-rank-" + sort)) || (a.getAttribute("data-rank-edited") - b.getAttribute("data-rank-edited"));
					}).forEach(function (el) { row.insertBefore(el, end); });
				});
			});
		}

		function sortBy(sort) {
			arrange(sort);
			showSort(sort);
			byHand(sort === "hand");
			save(0);
		}

		/* What's on the shelf now is the hand-made order from here on. */
		function byHand(yes) {
			if (!yes) return;
			page.setAttribute("data-by-hand", "");
			binders().forEach(function (el, i) { el.setAttribute("data-rank-hand", i); });
			showSort("hand");
		}

		function setOrganizing(on) {
			organizing = on;
			page.classList.toggle("is-organizing", on);
			$page.find(".shelf-sorts").prop("hidden", !on);
			$page.find(".shelf-organize").text(T(on ? "editor.shelf.done" : "editor.shelf.organize"));
			tip(null);
		}

		function tip(el) {
			var box = page.querySelector(".shelf-tip");
			box.hidden = !el;
			if (!el) return;
			box.textContent = el.getAttribute("data-title");
			var p = page.getBoundingClientRect();
			var r = el.getBoundingClientRect();
			var left = r.left - p.left + r.width / 2 - box.offsetWidth / 2;
			box.style.left = Math.max(6, Math.min(left, p.width - box.offsetWidth - 6)) + "px";
			box.style.top = Math.max(2, r.top - p.top - box.offsetHeight - 4) + "px";
		}

		/* Binder color: shows at once and saves behind it; a refused save is put back. */
		var colors = page.querySelector(".shelf-colors");

		function current() {
			return page.querySelector(".binder.is-open");
		}
		function look(el) {
			return { color: el.getAttribute("data-color") || "", spine: el.style.getPropertyValue("--spine").trim(), band: el.style.getPropertyValue("--band").trim(), sort: el.getAttribute("data-rank-color") };
		}
		function paint(el, to) {
			if (to.color !== undefined) el.setAttribute("data-color", to.color);
			if (to.sort !== undefined) el.setAttribute("data-rank-color", to.sort);
			if (to.band) el.style.setProperty("--band", to.band);
			if (to.spine) {
				el.style.setProperty("--spine", to.spine);
				page.querySelector('.folio[data-folio="' + el.getAttribute("data-id") + '"]').style.setProperty("--spine", to.spine);
			}
			markColors();
		}
		function markColors() {
			var el = current();
			if (!el) return;
			var now = look(el);
			var listed = false;
			$(colors).find("[data-color-set]").each(function () {
				var on = this.getAttribute("data-color-set") === now.color;
				listed = listed || on;
				this.setAttribute("aria-pressed", on ? "true" : "false");
			});
			$(colors).find(".shelf-other").toggleClass("is-on", !listed);
			colors.querySelector("[data-color-other]").value = now.spine;
		}
		function closeColors(refocus) {
			if (colors.hidden) return;
			colors.hidden = true;
			page.classList.remove("is-coloring");
			$page.find("[data-color-open]").attr("aria-expanded", "false");
			if (refocus) $page.find(".folio:not([hidden]) [data-color-open]").trigger("focus");
		}
		var saves = 0;
		var before = null;
		function setColor(color) {
			var el = current();
			if (!el) return;
			var was = before || look(el);
			var mine = ++saves;
			before = null;
			if (color === was.color) return paint(el, was);
			paint(el, color ? { color: color, spine: color } : { color: "" });
			send("ajax/shelf.php", { id: parseInt(el.getAttribute("data-id"), 10), color: color }).done(function (res) {
				if (mine !== saves) return; /* a later pick is on its way */
				paint(el, { spine: res.spine, band: res.band, sort: res.sort });
				if (page.getAttribute("data-sort") === "color") arrange("color");
			}).fail(function (res) {
				if (mine === saves) paint(el, was);
				complain(res, "editor.shelf.save_failed");
			});
		}

		$page.on("click", "[data-color-open]", function () {
			if (!colors.hidden) return closeColors(true);
			markColors();
			colors.hidden = false;
			page.classList.add("is-coloring");
			this.setAttribute("aria-expanded", "true");
			$(colors).find('[aria-pressed="true"], [data-color-other]').first().trigger("focus");
		});
		$page.on("click", "[data-color-set]", function () { setColor(this.getAttribute("data-color-set")); });
		/* The browser's own picker: show each colour tried, save the one settled on. */
		$page.on("input", "[data-color-other]", function () {
			before = before || look(current());
			paint(current(), { spine: this.value });
		});
		$page.on("change", "[data-color-other]", function () { setColor(this.value.toLowerCase()); });
		$page.on("keydown", ".shelf-colors, [data-color-open]", function (e) {
			if (e.key !== "Escape" || colors.hidden) return;
			e.stopPropagation();
			closeColors(true);
		});
		$page.on("mousedown", function (e) {
			if (!$(e.target).closest(".shelf-colors, [data-color-open]").length) closeColors();
		});

		$page.on("click", ".binder", function () {
			if (!organizing) open(this.getAttribute("data-id"));
		});
		$page.on("mouseenter focusin", ".binder", function () { if (!page.classList.contains("is-dragging")) tip(this); });
		$page.on("mouseleave focusout", ".binder", function () { tip(null); });
		$page.on("click", ".shelf-organize", function () { setOrganizing(!organizing); });
		$page.on("click", "[data-sort-by]", function () { sortBy(this.getAttribute("data-sort-by")); });
		$page.on("click", ".binder-new", function () {
			window.makeNewExperiment(T("editor.experiments.default_title"), { openSettings: true, button: this });
		});

		$page.on("keydown", ".binder", function (e) {
			if (!organizing || (e.key !== "ArrowLeft" && e.key !== "ArrowRight")) return;
			e.preventDefault();
			var right = e.key === "ArrowRight";
			var row = Array.from(this.parentNode.querySelectorAll(".binder"));
			var ref = row[row.indexOf(this) + (right ? 1 : -1)];
			var item = this;
			if (!ref) return;
			slide(function () { place(item, ref, right); });
			byHand(true);
			tip(item);
			page.querySelector(".shelf-said").textContent = T("editor.shelf.moved", {
				title: item.getAttribute("data-title"), n: row.indexOf(ref) + 1, total: row.length
			});
			save(SAVE_DELAY);
		});

		$page.on("pointerdown", ".binder", function (e) {
			if (!organizing || e.button > 0) return;
			var item = this;
			var box = item.getBoundingClientRect();
			var grab = { x: e.clientX, y: e.clientY, dx: e.clientX - box.left, dy: e.clientY - box.top };
			var dragging = false;
			var moved = false;

			function follow(x, y) {
				item.style.transform = "none";
				var r = item.getBoundingClientRect();
				item.style.transform = "translate(" + (x - grab.dx - r.left) + "px," + (y - grab.dy - r.top) + "px)";
			}
			function onMove(ev) {
				var x = ev.clientX;
				var y = ev.clientY;
				if (!dragging) {
					if (Math.abs(x - grab.x) + Math.abs(y - grab.y) < 5) return;
					dragging = true;
					page.classList.add("is-dragging");
					item.classList.add("is-dragged");
					tip(null);
				}
				ev.preventDefault();
				item.style.transform = "none";
				var t = target(item, x, y);
				if (t && place(item, t.el, t.after)) moved = true;
				follow(x, y);
			}
			function onEnd() {
				$(document).off(".shelfdrag");
				item.style.transform = "";
				item.classList.remove("is-dragged");
				page.classList.remove("is-dragging");
				if (!moved) return;
				byHand(true);
				save(0);
			}
			$(document).on("pointermove.shelfdrag", function (ev) { onMove(ev.originalEvent || ev); })
				.on("pointerup.shelfdrag pointercancel.shelfdrag", onEnd);
		});

		$page.on("change", "[data-todo]", function () {
			var box = this;
			$(box).closest(".folio-line").toggleClass("is-done", box.checked);
			send("ajax/clipboard.php", { action: "toggle_todo", id: parseInt(box.getAttribute("data-todo"), 10), done: box.checked }).fail(function (res) {
				box.checked = !box.checked;
				$(box).closest(".folio-line").toggleClass("is-done", box.checked);
				complain(res, "editor.shelf.save_failed");
			});
		});

		function asking(folio, on) {
			folio.find(".folio-actions").not(".folio-confirm").prop("hidden", on);
			folio.find(".folio-confirm").prop("hidden", !on);
			folio.find(on ? "[data-delete-no]" : "[data-delete]").trigger("focus");
		}
		$page.on("click", "[data-delete]", function () { asking($(this).closest(".folio"), true); });
		$page.on("click", "[data-delete-no]", function () { asking($(this).closest(".folio"), false); });
		$page.on("click", "[data-delete-yes]", function () {
			var $yes = $(this).prop("disabled", true);
			var $folio = $yes.closest(".folio");
			var id = $folio.attr("data-folio");
			send("ajax/deleteadventure.php", { advid: id }).done(function () {
				var gone = page.querySelector('.binder[data-id="' + id + '"]');
				slide(function () { $(gone).remove(); });
				$folio.remove();
				var left = binders().sort(function (a, b) { return a.getAttribute("data-rank-edited") - b.getAttribute("data-rank-edited"); });
				$page.find(".shelf-organize").prop("hidden", left.length < 2);
				if (left.length < 2) setOrganizing(false);
				open(left.length ? left[0].getAttribute("data-id") : 0);
				if (left.length) left[0].focus();
				window.showAlert(T("editor.experiments.deleted"), "success");
			}).fail(function (res) {
				$yes.prop("disabled", false);
				complain(res, "editor.experiments.delete_failed");
			});
		});
	}

	window.ChoosologyShelf = {
		init: function () {
			document.querySelectorAll(".shelf-page:not([data-ready])").forEach(function (page) {
				page.setAttribute("data-ready", "1");
				setup(page);
			});
		}
	};
})(window, jQuery);
