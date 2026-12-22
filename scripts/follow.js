/**
 * "Follow Career With Interest" buttons ([data-follow-user], Classic story sidebar and
 * public profile; markup from choosology_follow_button_html()). Saves through
 * ajax/follow.php, then updates every button for that member on the page.
 */
(function () {
	if (window.__choosologyFollowInit) {
		return;
	}
	window.__choosologyFollowInit = true;

	function T(key, params) {
		return window.i18n.t(key, params);
	}

	/* The story and profile windows can both be in the page, so there may be several. */
	function buttonsFor(name) {
		return Array.prototype.filter.call(document.querySelectorAll("[data-follow-user]"), function (b) {
			return b.getAttribute("data-follow-user") === name;
		});
	}

	function show(name, following) {
		buttonsFor(name).forEach(function (b) {
			b.setAttribute("data-following", following ? "1" : "0");
			b.classList.toggle("is-following", following);
			b.textContent = T(following ? "reader.follow.following" : "reader.follow.follow");
			b.title = T(following ? "reader.follow.stop_title" : "reader.follow.follow_title", { name: name });
		});
	}

	function alertText(text, type) {
		if (typeof window.showAlert === "function") {
			/* showAlert() takes HTML. */
			var d = document.createElement("div");
			d.textContent = text;
			window.showAlert(d.innerHTML, type);
		}
	}

	document.addEventListener("click", function (e) {
		var btn = e.target && e.target.closest ? e.target.closest("[data-follow-user]") : null;
		if (!btn || btn.disabled) {
			return;
		}
		var name = btn.getAttribute("data-follow-user");
		var follow = btn.getAttribute("data-following") !== "1";
		var all = buttonsFor(name);
		all.forEach(function (b) { b.disabled = true; });
		fetch(window.choosologyUrl("ajax/follow.php"), {
			method: "POST",
			credentials: "same-origin",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({ user: name, follow: follow ? 1 : 0 })
		}).then(function (r) {
			return r.json();
		}).then(function (res) {
			if (!res || !res.ok) {
				alertText((res && res.error) || T("reader.follow.error_save"), "error");
				return;
			}
			show(name, !!res.following);
			alertText(T(res.following ? "reader.follow.started" : "reader.follow.stopped", { name: name }), "success");
		}).catch(function () {
			alertText(T("common.network_error"), "error");
		}).then(function () {
			all.forEach(function (b) { b.disabled = false; });
		});
	});
})();
