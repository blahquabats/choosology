/**
 * Resting the pointer on another member's name opens a small card: who they are, Follow, Message and
 * their full profile (ajax/membercard.php). Only for the mouse, and only for members: a click, a tap
 * or Enter on the name goes to the profile, which has everything the card has.
 */
(function () {
	if (window.__choosologyMemberCard) return;
	window.__choosologyMemberCard = true;

	var OPEN_AFTER = 350, CLOSE_AFTER = 250;
	var known = {};     /* name -> the card's HTML, or false for nobody; for as long as the page is open */
	var card = null, link = null, timer = 0;

	function nameOf(a) {
		var raw = a.getAttribute("href").replace(/^#\/author\//, "");
		try { return decodeURIComponent(raw); } catch (e) { return raw; }
	}

	function close() {
		clearTimeout(timer);
		link = null;
		if (!card) return;
		card.parentNode.removeChild(card);
		card = null;
	}

	function later(fn, ms) {
		clearTimeout(timer);
		timer = setTimeout(fn, ms);
	}

	function place(a) {
		var at = a.getClientRects()[0];
		if (!at) return close();
		var w = card.offsetWidth, h = card.offsetHeight;
		card.style.left = Math.max(8, Math.min(at.left, document.documentElement.clientWidth - w - 8)) + "px";
		card.style.top = (at.bottom + 6 + h > window.innerHeight && at.top - h - 6 > 0 ? at.top - h - 6 : at.bottom + 6) + "px";
	}

	function show(a, name) {
		if (!known[name] || link !== a) return;
		if (card) card.parentNode.removeChild(card);
		card = document.createElement("div");
		card.className = "member-card";
		card.innerHTML = known[name];
		document.body.appendChild(card);
		place(a);
	}

	function open(a) {
		var name = nameOf(a);
		if (Object.prototype.hasOwnProperty.call(known, name)) return show(a, name);
		window.jQuery.getJSON(window.choosologyUrl("ajax/membercard.php"), { user: name }).done(function (res) {
			known[name] = res && res.ok ? res.html : false;
			show(a, name);
		}).fail(function () { /* No card this time: the name is still a link to the profile. */
			if (link === a) close();
		});
	}

	document.addEventListener("pointerover", function (e) {
		if (e.pointerType !== "mouse" || document.body.getAttribute("data-logged-in") !== "1" || !e.target.closest) return;
		if (card && card.contains(e.target)) return clearTimeout(timer);
		var a = e.target.closest("a[href^='#/author/']");
		if (!a) return;
		if (a === link) return card ? clearTimeout(timer) : undefined;
		if (nameOf(a).toLowerCase() === String(document.body.getAttribute("data-user") || "").toLowerCase()) return;
		close();
		link = a;
		later(function () { open(a); }, OPEN_AFTER);
	});
	document.addEventListener("pointerout", function (e) {
		if (!link) return;
		var to = e.relatedTarget;
		if (to && (link.contains(to) || (card && card.contains(to)))) return;
		if (link.contains(e.target) || (card && card.contains(e.target))) later(close, card ? CLOSE_AFTER : 0);
	});
	document.addEventListener("click", function (e) {
		if (!e.target.closest) return;
		if (e.target.closest("[data-follow-user]")) { known = {}; return; } /* the card would say the old thing */
		if (!card || !card.contains(e.target) || e.target.closest("a, [data-message-to]")) close();
	});
	document.addEventListener("keydown", function (e) {
		if (e.key === "Escape") close();
	});
	document.addEventListener("scroll", close, true);
	window.addEventListener("hashchange", close);
})();
