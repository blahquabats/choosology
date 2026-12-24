/**
 * Classic → Lite suggest banner (viewport + latency). Never shown inside Lite.
 * Dismiss persists in sessionStorage for the tab; cookie tracks 7-day soft dismiss.
 * Also wires the header Lite button × (long-lived dismiss + brief Settings note).
 */
(function () {
	if (window.__choosologyLiteSuggestInit) {
		return;
	}
	window.__choosologyLiteSuggestInit = true;

	function cookieGet(name) {
		var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
		return m ? decodeURIComponent(m[1]) : '';
	}

	function cookieSet(name, value, days) {
		var max = days ? (';Max-Age=' + (days * 86400)) : '';
		document.cookie = name + '=' + encodeURIComponent(value) + '; path=/; SameSite=Lax; ' + max;
	}

	function wireLiteBtnDismiss() {
		var btn = document.getElementById('classic_lite_dismiss');
		var box = document.getElementById('litebox');
		if (!btn || !box) {
			return;
		}
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			cookieSet('choosology_lite_btn_dismiss', '1', 3650);
			if (box.parentNode) {
				box.parentNode.removeChild(box);
			}
			if (typeof showAlert === 'function') {
				showAlert(window.i18n.t('common.lite_btn.hidden_alert'));
			}
		});
	}

	function preferredIsLite() {
		return cookieGet('choosology_ui') === 'lite';
	}

	/* Someone who explicitly chose Classic (Lite's "Classic view" link, or the Interface setting). */
	function explicitlyClassic() {
		return cookieGet('choosology_ui') === 'classic';
	}

	function dismissed() {
		try {
			if (sessionStorage.getItem('choosology_lite_suggest_dismiss') === '1') {
				return true;
			}
		} catch (e) {}
		return cookieGet('choosology_ui_suggest_dismiss') === '1';
	}

	function markDismiss() {
		try {
			sessionStorage.setItem('choosology_lite_suggest_dismiss', '1');
		} catch (e) {}
		cookieSet('choosology_ui_suggest_dismiss', '1', 7);
	}

	/*
	 * Classic has no viewport tag (its fixed, full-window layout would be cut off at
	 * phone width), so phones lay it out at ~980px and the media query alone never
	 * matches there. Also check the physical screen of touch devices.
	 */
	function smallViewport() {
		if (window.matchMedia && window.matchMedia('(max-width: 720px)').matches) {
			return true;
		}
		var touch = (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) || (navigator.maxTouchPoints || 0) > 0;
		var s = window.screen || {};
		var shortSide = Math.min(s.width || 9999, s.height || 9999);
		return touch && shortSide <= 720;
	}

	/* Keep the banner readable when a phone shows Classic zoomed out. */
	function phoneBannerStyle(el) {
		var scale = (window.visualViewport && window.visualViewport.scale) || 1;
		if (scale >= 0.95) {
			var sw = (window.screen && window.screen.width) || 0;
			scale = sw > 0 && window.innerWidth > sw ? sw / window.innerWidth : 1;
		}
		el.classList.add('lite-suggest--phone');
		el.style.fontSize = Math.round(16 / Math.max(scale, 0.2)) + 'px';
	}

	function probeLatency(cb) {
		var start = (window.performance && performance.now) ? performance.now() : Date.now();
		var url = (typeof choosologyUrl === 'function' ? choosologyUrl('images/logo_horizontal_sm.png') : '/images/logo_horizontal_sm.png');
		url += (url.indexOf('?') >= 0 ? '&' : '?') + '_liteprobe=' + Date.now();
		var img = new Image();
		var done = false;
		function finish(slow) {
			if (done) return;
			done = true;
			cb(!!slow);
		}
		img.onload = function () {
			var end = (window.performance && performance.now) ? performance.now() : Date.now();
			finish((end - start) > 1200);
		};
		img.onerror = function () {
			finish(true);
		};
		setTimeout(function () { finish(true); }, 2500);
		img.src = url;
	}

	function showBanner() {
		if (document.getElementById('lite_suggest_banner')) {
			return;
		}
		var switchUrl = (typeof choosologyUrl === 'function' ? choosologyUrl('lite/switch.php?to=lite') : '/lite/switch.php?to=lite');
		var el = document.createElement('div');
		el.id = 'lite_suggest_banner';
		el.className = 'lite-suggest';
		el.setAttribute('role', 'region');
		el.setAttribute('aria-label', window.i18n.t('common.lite_suggest.label'));
		el.innerHTML =
			window.i18n.th('common.lite_suggest.text') +
			'<div class="lite-suggest-actions">' +
			'<a href="' + switchUrl + '">' + window.i18n.th('common.lite_suggest.switch') + '</a>' +
			'<a href="#" id="lite_suggest_dismiss">' + window.i18n.th('common.lite_suggest.dismiss') + '</a>' +
			'</div>';
		var anchor = document.querySelector('.contentcontainer') || document.body;
		if (smallViewport()) {
			anchor = document.body;
			phoneBannerStyle(el);
		}
		anchor.insertBefore(el, anchor.firstChild);
		var dismiss = document.getElementById('lite_suggest_dismiss');
		if (dismiss) {
			dismiss.addEventListener('click', function (e) {
				e.preventDefault();
				markDismiss();
				el.parentNode && el.parentNode.removeChild(el);
			});
		}
	}

	function maybeSuggest() {
		if (preferredIsLite() || explicitlyClassic() || dismissed()) {
			return;
		}
		if (smallViewport()) {
			showBanner();
			return;
		}
		probeLatency(function (slow) {
			if (slow && !dismissed() && !preferredIsLite()) {
				showBanner();
			}
		});
	}

	/* Lite opens on the page the reader is on, not Lite's Home. */
	function wireSwitch() {
		document.addEventListener('click', function (e) {
			var a = e.target && e.target.closest ? e.target.closest('a[href*="lite/switch.php?to=lite"]') : null;
			var route = window.choosologyLiteRoute;
			var page = a && route ? route.liteHere(window.location.hash, window.history && window.history.state) : null;
			if (page) {
				var base = ((window.CHOOSOLOGY_UI && window.CHOOSOLOGY_UI.base) || '') + '/';
				a.href = a.href.split('&next=')[0] + '&next=' + encodeURIComponent(base + page);
			}
		});
	}

	function boot() {
		wireSwitch();
		wireLiteBtnDismiss();
		maybeSuggest();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
