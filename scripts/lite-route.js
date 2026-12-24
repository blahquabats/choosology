/**
 * Classic -> Lite routing, run at the top of index.php's <head> before anything renders.
 *
 * Goes to the matching Lite page when the visitor prefers Lite, or is on a phone and
 * has not explicitly chosen Classic (cookie choosology_ui=classic, set by Lite's
 * "Classic view" link or by saving the Interface setting). ?stay=1 always stays.
 * Classic-only pages (editor, My Office, admin) stay in Classic.
 *
 * Reads window.CHOOSOLOGY_UI = { pref: "classic"|"lite", explicitClassic: bool, stay: bool, base: "" }.
 */
(function (root) {
	function liteTarget(hash) {
		var h = String(hash || "");
		var m;
		if (h === "" || h === "#" || h === "#/" || /^#\/home\b/.test(h)) return "lite/index.php";
		if ((m = h.match(/^#\/(?:view|viewadv)\/(\d+)(?:\/(\d+))?/))) return "lite/view.php?id=" + m[1] + (m[2] ? "&screen=" + m[2] : "");
		if (/^#\/(?:browse|search)\b/.test(h)) return "lite/browse.php";
		if ((m = h.match(/^#\/news\/(\d+)/))) return "lite/news.php?id=" + m[1];
		if (/^#\/news\b/.test(h)) return "lite/news.php";
		if ((m = h.match(/^#\/author\/([^/?#]+)/))) {
			var name;
			try { name = decodeURIComponent(m[1]); } catch (e) { name = m[1]; }
			return "lite/author.php?user=" + encodeURIComponent(name);
		}
		if (/^#\/try\b/.test(h)) return "lite/try.php";
		if (/^#\/signin\b/.test(h)) return "lite/login.php";
		if (/^#\/about\b/.test(h)) return "lite/about.php";
		if (/^#\/terms\b/.test(h)) return "lite/terms.php";
		if (/^#\/privacy\b/.test(h)) return "lite/privacy.php";
		if (/^#\/mystuff\/ledger\b/.test(h)) return "lite/ledger.php";
		if (/^#\/mystuff\/account\b/.test(h)) return "lite/account.php";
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

	var api = { liteTarget: liteTarget, isPhone: isPhone, decide: decide };
	if (typeof module !== "undefined" && module.exports) {
		module.exports = api;
		return;
	}
	root.choosologyLiteRoute = api;
	var dest = decide(root.CHOOSOLOGY_UI, root.location.hash, root);
	if (dest) {
		root.location.replace(dest);
	}
})(typeof window !== "undefined" ? window : this);
