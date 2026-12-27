/**
 * Classic -> Lite routing, run at the top of index.php's <head> before anything renders.
 *
 * Goes to the matching Lite page when the visitor prefers Lite, or is on a phone and
 * has not explicitly chosen Classic (cookie choosology_ui=classic, set by Lite's
 * "Classic view" link or by saving the Interface setting). ?stay=1 always stays.
 * Classic-only pages (My Office's other panels, admin) stay in Classic.
 *
 * Reads window.CHOOSOLOGY_UI = { pref: "classic"|"lite", explicitClassic: bool, stay: bool, base: "" }.
 */
(function (root) {
	function liteTarget(hash) {
		var h = String(hash || "");
		var m;
		if (h === "" || h === "#" || h === "#/" || /^#\/home\b/.test(h)) return "lite/index.php";
		if ((m = h.match(/^#\/view\/(\d+)\/comments\b/))) return "lite/comments.php?id=" + m[1];
		/* By number, or a private story by the key in its link (lib/private-link.php). */
		if ((m = h.match(/^#\/(?:view|viewadv)\/(\d+|[a-z][a-z0-9]{19})(?:\/(\d+))?(?:$|[/?])/))) return "lite/view.php?" + (/^\d/.test(m[1]) ? "id=" : "key=") + m[1] + (m[2] ? "&screen=" + m[2] : "");
		if (/^#\/(?:browse|search)\b/.test(h)) return "lite/browse.php";
		if ((m = h.match(/^#\/news\/(\d+)/))) return "lite/news.php?id=" + m[1];
		if (/^#\/news\b/.test(h)) return "lite/news.php";
		if ((m = h.match(/^#\/(author|office)\/([^/?#]+)/))) {
			var name;
			try { name = decodeURIComponent(m[2]); } catch (e) { name = m[2]; }
			return "lite/" + (m[1] === "office" ? "visit" : "author") + ".php?user=" + encodeURIComponent(name);
		}
		if (/^#\/try\b/.test(h)) return "lite/try.php";
		if ((m = h.match(/^#\/edit\/(\d+)/))) return "lite/write.php?id=" + m[1];
		if (/^#\/mystuff\/experiments\b/.test(h)) return "lite/write.php";
		if (/^#\/signin\b/.test(h)) return "lite/login.php";
		if (/^#\/about\b/.test(h)) return "lite/about.php";
		if (/^#\/terms\b/.test(h)) return "lite/terms.php";
		if (/^#\/privacy\b/.test(h)) return "lite/privacy.php";
		if (/^#\/labels\b/.test(h)) return "lite/labels.php";
		if (/^#\/mystuff\/ledger\b/.test(h)) return "lite/ledger.php";
		if (/^#\/mystuff\/results\b/.test(h)) return "lite/results.php";
		if (/^#\/mystuff\/account\b/.test(h)) return "lite/account.php";
		if (/^#\/mystuff(\/office)?\/?$/.test(h)) return "lite/office.php"; /* the rest of the furniture is Classic's */
		return null;
	}

	function isPhone(win) {
		var mm = win.matchMedia ? function (q) { return win.matchMedia(q).matches; } : function () { return false; };
		if (mm("(max-width: 720px)")) return true;
		var touch = mm("(pointer: coarse)") || ((win.navigator && win.navigator.maxTouchPoints) || 0) > 0;
		var s = win.screen || {};
		return touch && Math.min(s.width || 9999, s.height || 9999) <= 720;
	}

	function decide(cfg, hash, win) {
		cfg = cfg || {};
		if (cfg.stay) return null;
		var wantLite = cfg.pref === "lite" || (!cfg.explicitClassic && isPhone(win));
		if (!wantLite) return null;
		var t = liteTarget(hash);
		return t ? (cfg.base || "") + "/" + t : null;
	}

	/* A shared link (a Lite story page) opened from outside the site, on a computer: Classic. */
	function sharedTarget(shared, referrer, win) {
		if (!shared || !shared.classic || isPhone(win)) return null;
		var here = win.location.protocol + "//" + win.location.host + "/";
		return String(referrer || "").indexOf(here) === 0 ? null : shared.classic;
	}

	/* The Lite page for where the reader is now, part-way through a story included. */
	function liteHere(hash, place) {
		var t = liteTarget(hash);
		var m = String(hash || "").match(/^#\/view\/(\d+|[a-z][a-z0-9]{19})$/);
		return t && m && place && place.story === m[1] && place.screen
			? t + "&screen=" + encodeURIComponent(place.screen) + "&from=" + encodeURIComponent(place.from || 0)
			: t;
	}

	var api = { liteTarget: liteTarget, isPhone: isPhone, decide: decide, sharedTarget: sharedTarget, liteHere: liteHere };
	if (typeof module !== "undefined" && module.exports) {
		module.exports = api;
		return;
	}
	root.choosologyLiteRoute = api;
	var dest = root.CHOOSOLOGY_SHARED
		? sharedTarget(root.CHOOSOLOGY_SHARED, root.document.referrer, root)
		: decide(root.CHOOSOLOGY_UI, root.location.hash, root);
	if (dest) {
		root.location.replace(dest);
	}
})(typeof window !== "undefined" ? window : this);
