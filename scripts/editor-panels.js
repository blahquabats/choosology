/**
 * Shared pieces of the two editor panels (Experiment settings and the screen
 * editor): the checks run before saving, the Save button's wording, the
 * automatic text colour, and the image picker both of them open.
 *
 * The pure helpers are exported for Jest; in the page they live on
 * window.ChoosologyPanels.
 */
(function (root, factory) {
    var api = factory(root);
    if (typeof module === "object" && module.exports) {
        module.exports = api;
    } else {
        root.ChoosologyPanels = api;
    }
})(typeof self !== "undefined" ? self : this, function (root) {
    "use strict";

    /* Mirrors choosology_readable_color() in font-options.php. */
    var DARK_PANEL_LUMINANCE = 0.38;
    var MIN_TEXT_CONTRAST = 3.0;

    function hexToRgb(hex) {
        hex = String(hex || "").trim().replace(/^#/, "");
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        if (!/^[0-9a-fA-F]{6}$/.test(hex)) {
            return null;
        }
        return { r: parseInt(hex.slice(0, 2), 16), g: parseInt(hex.slice(2, 4), 16), b: parseInt(hex.slice(4, 6), 16) };
    }

    function luminance(rgb) {
        function f(c) {
            c = c / 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        }
        return 0.2126 * f(rgb.r) + 0.7152 * f(rgb.g) + 0.0722 * f(rgb.b);
    }

    /**
     * The "Automatic" colour: the story's own colour ("" = the page's black)
     * while it is readable on the panel, otherwise light text on a dark panel
     * or black on a light one. Colours that are not plain hex stay as they are.
     */
    function readableColor(color, panelHex) {
        color = String(color || "").trim();
        var panel = hexToRgb(panelHex);
        var c = color === "" ? { r: 0, g: 0, b: 0 } : hexToRgb(color);
        if (!panel || !c) {
            return color;
        }
        var lp = luminance(panel);
        var lc = luminance(c);
        if ((Math.max(lp, lc) + 0.05) / (Math.min(lp, lc) + 0.05) >= MIN_TEXT_CONTRAST) {
            return color;
        }
        if (lp >= DARK_PANEL_LUMINANCE) {
            return "#000000";
        }
        function mix(v) {
            var h = Math.round(v * 0.12 + 255 * 0.88).toString(16);
            return h.length === 1 ? "0" + h : h;
        }
        return "#" + mix(panel.r) + mix(panel.g) + mix(panel.b);
    }

    /* Wording comes from lang/<locale>/editor.json via scripts/i18n.js. */
    function msg(key, params) {
        return root.i18n ? root.i18n.t(key, params) : key;
    }

    function isListed(avail) {
        return avail === "public" || avail === "restricted";
    }

    /** The settings Save button says what saving will do to the listing. */
    function saveLabel(savedAvail, chosenAvail) {
        if (isListed(chosenAvail) && !isListed(savedAvail)) {
            return msg("editor.settings.save_publish");
        }
        if (!isListed(chosenAvail) && isListed(savedAvail)) {
            return msg("editor.settings.save_unpublish");
        }
        return msg("editor.settings.save");
    }

    /**
     * Problems that stop Experiment settings from saving, each tied to a field.
     * values: { title, avail, begin }
     */
    function settingsProblems(values) {
        var out = [];
        if (!String(values.title || "").trim()) {
            out.push({ field: "title", message: msg("editor.settings.error_title") });
        }
        if (values.avail && values.avail !== "none" && !String(values.begin || "").trim()) {
            out.push({ field: "begin", message: msg("editor.settings.error_begin") });
        }
        if ((values.avail === "public" || values.avail === "restricted") && !values.labels_stated) {
            out.push({ field: "labels", message: msg("editor.settings.error_labels") });
        }
        return out;
    }

    /**
     * Whether a screen gives readers nothing: no words and no picture or video in
     * its text. Greys its card on the graph; the publish warning uses the same rule
     * (choosology_publish_check_screen_empty() in lib/publish-check.php).
     */
    function screenIsEmpty(html) {
        var s = String(html || "");
        /* Older screens are stored with their tags encoded, some of them twice. */
        for (var i = 0; i < 2; i++) {
            s = s.replace(/&lt;/gi, "<").replace(/&gt;/gi, ">").replace(/&amp;/gi, "&");
        }
        if (/<(?:img|video|audio|iframe|svg|object|embed)\b/i.test(s)) {
            return false;
        }
        return s.replace(/<[^>]*>/g, "").replace(/&(?:nbsp|#160|#xa0|shy|#8203);/gi, "").replace(/[\s\u00a0\u00ad\u200b\ufeff]+/g, "") === "";
    }

    function plainText(html) {
        if (typeof document === "undefined") {
            return String(html || "").replace(/<[^>]*>/g, "").replace(/&nbsp;/g, " ").trim();
        }
        var d = document.createElement("div");
        d.innerHTML = String(html || "");
        return String(d.textContent || "").replace(/\u00a0/g, " ").trim();
    }

    /**
     * Problems that stop a screen from saving.
     * state: { label, choices: { choice1: html, ... } }
     * Returns { label: message|null, choices: { choiceN: message } , count }.
     */
    function screenProblems(state) {
        var res = { label: null, choices: {}, count: 0 };
        if (!String(state.label || "").trim()) {
            res.label = msg("editor.screen.error_label");
            res.count++;
        }
        var choices = state.choices || {};
        Object.keys(choices).forEach(function (cid) {
            if (!plainText(choices[cid])) {
                res.choices[cid] = msg("editor.screen.error_choice");
                res.count++;
            }
        });
        return res;
    }

    /** Images matching a search (title, filename, category) and a tag. */
    function filterImages(items, q, tag) {
        if (!Array.isArray(items)) {
            return [];
        }
        var qn = String(q || "").toLowerCase().trim();
        var tn = String(tag || "").toLowerCase().trim();
        return items.filter(function (it) {
            if (tn) {
                var tags = Array.isArray(it.tags) ? it.tags : [];
                var hit = tags.some(function (t) { return String(t).toLowerCase() === tn; })
                    || String(it.cat || "").toLowerCase() === tn;
                if (!hit) {
                    return false;
                }
            }
            if (qn) {
                var blob = [it.title, it.filename, it.cat].map(function (s) { return String(s || "").toLowerCase(); }).join("\n");
                if (blob.indexOf(qn) === -1) {
                    return false;
                }
            }
            return true;
        });
    }

    /* ---- Image picker (needs jQuery and a page) ---- */

    var libraryCache = {};
    var picker = null;

    function siteUrl(path) {
        if (root && typeof root.choosologyUrl === "function") {
            return root.choosologyUrl(path);
        }
        return "/" + String(path || "").replace(/^\//, "");
    }

    function closeImagePicker() {
        if (!picker) {
            return;
        }
        var p = picker;
        picker = null;
        p.$el.remove();
        root.removeEventListener("keydown", p.onKey, true);
        if (p.returnFocus && p.returnFocus.focus) {
            try { p.returnFocus.focus(); } catch (e) { /* the element may be gone */ }
        }
    }

    function isImagePickerOpen() {
        return picker !== null;
    }

    /**
     * Open the picker over everything else.
     * opts: { advid, title, selectedId, onPick(item) }
     * item: { id, title, imageUrl, thumbUrl, width, height, ... }
     */
    function openImagePicker(opts) {
        var $ = root.jQuery;
        closeImagePicker();
        opts = opts || {};
        var advid = String(opts.advid || "");
        var esc = function (key) { return root.i18n ? root.i18n.escapeHtml(msg(key)) : key; };
        var $el = $(
            "<div class='imgpick' role='dialog' aria-modal='true' aria-labelledby='imgpick_title'>" +
            "<div class='imgpick-backdrop'></div>" +
            "<div class='imgpick-panel labpanel'>" +
            "<div class='labpanel-head'><div class='labpanel-head-text'>" +
            "<p class='labpanel-eyebrow'>" + esc("editor.images.eyebrow") + "</p>" +
            "<h2 class='labpanel-title' id='imgpick_title'></h2></div>" +
            "<button type='button' class='labpanel-close' aria-label='" + esc("common.close") + "'>&times;</button></div>" +
            "<div class='imgpick-toolbar'>" +
            "<input type='search' class='labpanel-input imgpick-q' placeholder='" + esc("editor.images.search") + "' autocomplete='off' aria-label='" + esc("editor.images.search_label") + "'>" +
            "<select class='labpanel-input imgpick-tag' aria-label='" + esc("editor.images.tag_filter") + "'><option value=''>" + esc("editor.images.all_tags") + "</option></select>" +
            "</div>" +
            "<p class='imgpick-status labpanel-hint' aria-live='polite'>" + esc("editor.images.loading") + "</p>" +
            "<div class='imgpick-grid'></div>" +
            "<p class='imgpick-foot labpanel-hint'>" + esc("editor.images.upload_hint") + "</p>" +
            "</div></div>"
        );
        $el.find("#imgpick_title").text(opts.title || msg("editor.images.choose"));
        $("body").append($el);
        /* Escape closes only the picker: caught before the panel or a TinyMCE dialog underneath sees it. */
        function onKey(e) {
            if (e.key === "Escape") {
                e.preventDefault();
                e.stopImmediatePropagation();
                closeImagePicker();
                /* TinyMCE closes its dialogs on key-up: swallow this Escape's key-up too. */
                root.addEventListener("keyup", function swallow(u) {
                    if (u.key === "Escape") {
                        u.preventDefault();
                        u.stopImmediatePropagation();
                    }
                    root.removeEventListener("keyup", swallow, true);
                }, true);
            }
        }
        root.addEventListener("keydown", onKey, true);
        picker = { $el: $el, returnFocus: root.document.activeElement, opts: opts, onKey: onKey };
        var mine = picker;

        function pick(item) {
            closeImagePicker();
            if (typeof opts.onPick === "function") {
                opts.onPick(item);
            }
        }

        $el.on("click", ".imgpick-backdrop, .labpanel-close", function () { closeImagePicker(); });

        function render(res) {
            if (picker !== mine) {
                return;
            }
            var items = res.items || [];
            var $tag = $el.find(".imgpick-tag");
            (res.tagOptions || []).forEach(function (t) { $tag.append($("<option/>").val(t).text(t)); });
            $tag.prop("disabled", !(res.tagOptions || []).length);
            function draw() {
                var list = filterImages(items, $el.find(".imgpick-q").val(), $tag.val());
                var $grid = $el.find(".imgpick-grid").empty();
                var status;
                if (!items.length) {
                    status = msg("editor.images.none");
                } else if (!list.length) {
                    status = msg("editor.images.no_match");
                } else {
                    status = list.length === items.length
                        ? msg("editor.images.count", { total: items.length })
                        : msg("editor.images.count_filtered", { shown: list.length, total: items.length });
                }
                $el.find(".imgpick-status").text((res.notice ? res.notice + " " : "") + status);
                list.forEach(function (it) {
                    var cap = String(it.title || msg("editor.images.untitled", { id: it.id }));
                    var $t = $("<button type='button' class='imgpick-tile'/>").attr("title", cap);
                    if (opts.selectedId && String(opts.selectedId) === String(it.id)) {
                        $t.addClass("is-selected").attr("aria-pressed", "true");
                    }
                    $t.append($("<span class='imgpick-tile-img'/>").append($("<img alt='' loading='lazy'/>").attr("src", it.thumbUrl || it.imageUrl || "")));
                    $t.append($("<span class='imgpick-tile-cap'/>").text(cap));
                    $t.on("click", function () { pick(it); });
                    $grid.append($t);
                });
            }
            var timer = null;
            $el.find(".imgpick-q").on("input", function () {
                root.clearTimeout(timer);
                timer = root.setTimeout(draw, 100);
            });
            $tag.on("change", draw);
            draw();
        }

        root.setTimeout(function () { $el.find(".imgpick-q").trigger("focus"); }, 0);
        if (libraryCache[advid]) {
            render(libraryCache[advid]);
            return;
        }
        $.getJSON(siteUrl("ajax/listuserpics.php"), { advid: advid }).done(function (res) {
            if (!res || !res.ok) {
                $el.find(".imgpick-status").text((res && res.error) ? res.error : msg("editor.images.load_failed"));
                return;
            }
            libraryCache[advid] = res;
            render(res);
        }).fail(function () {
            $el.find(".imgpick-status").text(msg("editor.images.load_failed_connection"));
        });
    }

    return {
        readableColor: readableColor,
        saveLabel: saveLabel,
        settingsProblems: settingsProblems,
        screenProblems: screenProblems,
        filterImages: filterImages,
        plainText: plainText,
        screenIsEmpty: screenIsEmpty,
        openImagePicker: openImagePicker,
        closeImagePicker: closeImagePicker,
        isImagePickerOpen: isImagePickerOpen
    };
});
