/**
 * Share buttons ([data-share-url], Classic and Lite story pages).
 * Phones: the system share sheet. Otherwise: copy the link and say so.
 * Without JavaScript the button is a plain link to the story's share URL.
 */
(function () {
	if (window.__choosologyShareInit) {
		return;
	}
	window.__choosologyShareInit = true;

	function flash(el, text) {
		if (!el.getAttribute('data-share-label')) {
			el.setAttribute('data-share-label', el.textContent);
		}
		el.textContent = text;
		window.setTimeout(function () {
			el.textContent = el.getAttribute('data-share-label');
		}, 2200);
	}

	function copyFallback(url) {
		var ta = document.createElement('textarea');
		ta.value = url;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.left = '-9999px';
		document.body.appendChild(ta);
		ta.select();
		var ok = false;
		try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
		document.body.removeChild(ta);
		return ok;
	}

	/* Last resort: show the link, selected, for copying by hand. */
	function showLink(el, url) {
		var box = el.nextElementSibling;
		if (!box || !box.classList || !box.classList.contains('share-link-box')) {
			box = document.createElement('input');
			box.type = 'text';
			box.readOnly = true;
			box.className = 'share-link-box';
			box.setAttribute('aria-label', window.i18n.t('reader.share.link_box_label'));
			box.style.cssText = 'display:block;width:100%;box-sizing:border-box;margin-top:4px;font-size:0.8rem;';
			el.parentNode.insertBefore(box, el.nextSibling);
		}
		box.value = url;
		box.focus();
		box.select();
	}

	function failed(el, url) {
		flash(el, window.i18n.t('reader.share.copy_this'));
		showLink(el, url);
	}

	function isTouch() {
		return (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) || (navigator.maxTouchPoints || 0) > 0;
	}

	/* done(true) once the link is on the clipboard, done(false) when it can't be. */
	function copyLink(url, done) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(function () { done(true); }, function () { done(copyFallback(url)); });
			return;
		}
		done(copyFallback(url));
	}
	window.choosologyCopyLink = copyLink;

	document.addEventListener('click', function (e) {
		var el = e.target && e.target.closest ? e.target.closest('[data-share-url]') : null;
		if (!el) {
			return;
		}
		e.preventDefault();
		var url = el.getAttribute('data-share-url');
		var title = el.getAttribute('data-share-title') || document.title;
		if (navigator.share && isTouch()) {
			navigator.share({ title: title, url: url }).catch(function () { /* cancelled */ });
			return;
		}
		copyLink(url, function (ok) {
			if (ok) { flash(el, window.i18n.t('reader.share.copied')); } else { failed(el, url); }
		});
	});
})();
