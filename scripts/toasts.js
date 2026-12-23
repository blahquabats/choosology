/**
 * Short messages (Classic): showAlert(text, type, options) puts a slip at the top
 * centre of the page, in the "Degree granted" toast's paper, border and seal.
 * type: "success" | "info" (default) | "warning" | "error". text is plain text.
 * options.action = { label, title, run } adds one button (e.g. Undo).
 * Returns { close } so a caller can withdraw a slip that no longer applies.
 */
(function (window) {
	"use strict";

	var MAX = 3;
	var SEALS = { success: "\u2713", info: "i", warning: "!", error: "\u00d7" };
	var live = [];

	/* Long enough to read: problems, buttons and longer sentences stay longer. */
	function duration(text, type, hasAction) {
		var base = hasAction || type === "warning" || type === "error" ? 8000 : 4000;
		return Math.min(20000, Math.max(base, String(text).length * 75));
	}

	function el(tag, className, text) {
		var n = document.createElement(tag);
		n.className = className;
		if (text != null) n.textContent = text;
		return n;
	}

	function box() {
		var b = document.getElementById("alertbox");
		if (!b) {
			b = document.createElement("div");
			b.id = "alertbox";
			document.body.appendChild(b);
		}
		b.className = "slips";
		b.setAttribute("aria-live", "polite");
		return b;
	}

	function close(slip) {
		var i = live.indexOf(slip);
		if (i < 0) return;
		live.splice(i, 1);
		window.clearTimeout(slip.timer);
		slip.node.classList.add("is-leaving");
		window.setTimeout(function () {
			if (slip.node.parentNode) slip.node.parentNode.removeChild(slip.node);
		}, 200);
	}

	function start(slip) {
		window.clearTimeout(slip.timer);
		slip.timer = window.setTimeout(function () { close(slip); }, slip.ms);
	}

	function handle(slip) {
		return { close: function () { close(slip); } };
	}

	function showAlert(text, type, options) {
		text = String(text == null ? "" : text);
		if (!Object.prototype.hasOwnProperty.call(SEALS, type)) type = "info";
		var action = options && options.action;

		/* The same message again: keep the slip that's up, for longer. */
		for (var i = 0; i < live.length; i++) {
			if (!action && !live[i].action && live[i].text === text && live[i].type === type) {
				start(live[i]);
				return handle(live[i]);
			}
		}
		while (live.length >= MAX) close(live[0]);

		var slip = { text: text, type: type, action: action, ms: duration(text, type, !!action) };
		var node = slip.node = el("div", "slip slip--" + type);
		if (type === "error") node.setAttribute("role", "alert");
		var seal = el("span", "slip-seal", SEALS[type]);
		seal.setAttribute("aria-hidden", "true");
		node.appendChild(seal);
		node.appendChild(el("span", "slip-text", text));
		if (action) {
			var b = el("button", "slip-action", action.label);
			b.type = "button";
			if (action.title) b.title = action.title;
			b.addEventListener("click", function () {
				close(slip);
				action.run();
			});
			node.appendChild(b);
		}
		var x = el("button", "slip-x", "\u00d7");
		x.type = "button";
		x.setAttribute("aria-label", window.i18n.t("common.slip_dismiss"));
		x.addEventListener("click", function () { close(slip); });
		node.appendChild(x);

		/* Reading it, or tabbing into it, holds it open. */
		["mouseenter", "focusin"].forEach(function (e) {
			node.addEventListener(e, function () { window.clearTimeout(slip.timer); });
		});
		["mouseleave", "focusout"].forEach(function (e) {
			node.addEventListener(e, function () { if (live.indexOf(slip) >= 0) start(slip); });
		});

		live.push(slip);
		box().appendChild(node);
		start(slip);
		return handle(slip);
	}

	window.showAlert = showAlert;
})(window);
