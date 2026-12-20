/**
 * User-facing text in the browser: the same catalogs and message syntax as lib/i18n.php.
 * Pages send the namespaces they need with choosology_i18n_script_html() (window.CHOOSOLOGY_I18N).
 *
 *   i18n.t("reader.theater.enter")                     plain text (use with .text() / textContent)
 *   i18n.t("reader.rating.yours", { rating: 4 })
 *   i18n.th("reader.rating.yours_html", { rating: 4 })  HTML: text escaped except <strong>/<em>/<b>/<i>/<br>,
 *                                                       values escaped; third argument = raw HTML values
 * Missing keys return the key itself (and warn once in the console).
 */
(function (root) {
    "use strict";

    var warned = {};

    function data() {
        var d = root.CHOOSOLOGY_I18N;
        return d && typeof d === "object" ? d : { locale: "en", messages: {} };
    }

    function locale() {
        return data().locale || "en";
    }

    function escapeHtml(s) {
        return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    /* Literal message text in element content: apostrophes stay; a few inline tags are kept. */
    function escapeText(s) {
        var e = String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
        return e.replace(/&lt;(\/?)(strong|em|b|i)&gt;|&lt;br\s*\/?&gt;/g, function (m, slash, tag) {
            return tag ? "<" + slash + tag + ">" : "<br>";
        });
    }

    var FALLBACK_RULES = {
        ja: "other", zh: "other", ko: "other", vi: "other", th: "other", id: "other"
    };

    function pluralCategory(loc, n) {
        if (typeof Intl !== "undefined" && Intl.PluralRules) {
            try {
                return new Intl.PluralRules(loc).select(n);
            } catch (e) { /* unknown locale */ }
        }
        var lang = String(loc).split("-")[0].toLowerCase();
        if (FALLBACK_RULES[lang]) {
            return FALLBACK_RULES[lang];
        }
        if (lang === "fr") {
            return Math.floor(Math.abs(n)) <= 1 ? "one" : "other";
        }
        return n === 1 ? "one" : "other";
    }

    function matching(s, i) {
        var depth = 0;
        for (var j = i; j < s.length; j++) {
            if (s[j] === "{") {
                depth++;
            } else if (s[j] === "}") {
                depth--;
                if (depth === 0) {
                    return j;
                }
            }
        }
        return -1;
    }

    function branches(s) {
        var out = {};
        var i = 0;
        while (i < s.length) {
            while (i < s.length && /\s/.test(s[i])) { i++; }
            var start = i;
            while (i < s.length && s[i] !== "{" && !/\s/.test(s[i])) { i++; }
            var sel = s.slice(start, i);
            while (i < s.length && s[i] !== "{") { i++; }
            if (i >= s.length || !sel) {
                break;
            }
            var j = matching(s, i);
            if (j < 0) {
                break;
            }
            out[sel] = s.slice(i + 1, j);
            i = j + 1;
        }
        return out;
    }

    function replaceHash(s, num) {
        var out = "";
        var depth = 0;
        for (var i = 0; i < s.length; i++) {
            var c = s[i];
            if (c === "{") {
                depth++;
            } else if (c === "}") {
                depth--;
            } else if (c === "#" && depth === 0) {
                out += num;
                continue;
            }
            out += c;
        }
        return out;
    }

    function has(o, k) {
        return o && Object.prototype.hasOwnProperty.call(o, k);
    }

    function format(msg, params, loc, text, val, html) {
        var out = "";
        var buf = "";
        var i = 0;
        while (i < msg.length) {
            var c = msg[i];
            if (c !== "{") {
                buf += c;
                i++;
                continue;
            }
            var j = matching(msg, i);
            if (j < 0) {
                buf += msg.slice(i);
                break;
            }
            out += text(buf);
            buf = "";
            out += formatArg(msg.slice(i + 1, j), params, loc, text, val, html);
            i = j + 1;
        }
        return out + text(buf);
    }

    function formatArg(inner, params, loc, text, val, html) {
        var first = inner.indexOf(",");
        var name = (first < 0 ? inner : inner.slice(0, first)).trim();
        if (first < 0) {
            if (has(html, name)) {
                return String(html[name]);
            }
            if (has(params, name)) {
                return val(String(params[name]));
            }
            return text("{" + name + "}");
        }
        var rest = inner.slice(first + 1);
        var second = rest.indexOf(",");
        var type = (second < 0 ? rest : rest.slice(0, second)).trim();
        var b = branches(second < 0 ? "" : rest.slice(second + 1));
        var value = has(params, name) ? params[name] : "";
        var choice;
        if (type === "plural") {
            var n = Number(value) || 0;
            var num = String(n);
            if (has(b, "=" + num)) {
                choice = b["=" + num];
            } else {
                var cat = pluralCategory(loc, n);
                choice = has(b, cat) ? b[cat] : (b.other || "");
            }
            choice = replaceHash(choice, num);
        } else if (type === "select") {
            choice = has(b, String(value)) ? b[String(value)] : (b.other || "");
        } else {
            return val(String(value));
        }
        return format(choice, params, loc, text, val, html);
    }

    function message(key) {
        var m = data().messages || {};
        if (has(m, key)) {
            return String(m[key]);
        }
        if (!warned[key]) {
            warned[key] = true;
            if (root.console && root.console.warn) {
                root.console.warn("choosology i18n: missing message " + key);
            }
        }
        return null;
    }

    function identity(s) {
        return s;
    }

    function t(key, params) {
        var msg = message(key);
        return msg === null ? key : format(msg, params || {}, locale(), identity, identity, {});
    }

    function th(key, params, html) {
        var msg = message(key);
        return msg === null ? escapeHtml(key) : format(msg, params || {}, locale(), escapeText, escapeHtml, html || {});
    }

    function exists(key) {
        return has(data().messages || {}, key);
    }

    var api = { t: t, th: th, has: exists, locale: locale, pluralCategory: pluralCategory, escapeHtml: escapeHtml };
    root.i18n = api;
    if (typeof module !== "undefined" && module.exports) {
        module.exports = api;
    }
})(typeof window !== "undefined" ? window : this);
