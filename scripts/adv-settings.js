/**
 * Experiment settings panel (markup: vised/advsettings.php, loaded into
 * #advsettingscontents by vised/vised.js, which calls init() once it is in).
 *
 * Guards against the usual slips: closing with unsaved changes asks first,
 * Escape in the image picker closes only the picker, a title is required, a
 * shared experiment needs a starting screen, and the Save button says when
 * saving publishes or unpublishes.
 */
(function (root) {
    "use strict";
    var $ = root.jQuery;
    var P = root.ChoosologyPanels;

    var state = null;

    function url(path) {
        return typeof root.choosologyUrl === "function" ? root.choosologyUrl(path) : "/" + path;
    }

    function chosenAvail() {
        var v = String($("input[name='as_avail']:checked").val() || "none");
        return v;
    }

    /* What Save sends; also the snapshot that tells whether anything changed. */
    function payload() {
        var avail = chosenAvail();
        if (avail === "public" && $("#as_was_restricted").val() === "1") {
            avail = "restricted";
        }
        var bw = parseInt($("#as_borderwidth").val(), 10);
        return {
            advid: parseInt($("#as_advid").val(), 10) || 0,
            title: String($("#as_title").val() || ""),
            description: String($("#as_description").val() || ""),
            tags: String($("#as_tags").val() || ""),
            avail: avail,
            begin: String($("#as_begin").val() || ""),
            pic: String($("#as_pic").val() || ""),
            bgpic: parseInt($("#as_bgpic").val(), 10) || 0,
            bg: String($("#as_bg").val() || ""),
            box: String($("#as_box").val() || ""),
            border: String($("#as_border").val() || ""),
            borderwidth: isNaN(bw) ? 2 : Math.max(0, Math.min(20, bw)),
            textcolor: $("#as_use_auto_text").is(":checked") ? "" : String($("#as_textcolor").val() || "").trim(),
            linkcolor: $("#as_use_auto_link").is(":checked") ? "" : String($("#as_linkcolor").val() || "").trim(),
            font: String($("#as_font").val() || "trebuchet"),
            digest_notify: String($("#as_digest_notify").val() || "off"),
            choice_blind: $("#as_choice_blind").is(":checked") ? 1 : 0,
            content_labels: $("#as_labels_field input[name='content_labels[]']:checked").map(function () { return this.value; }).get(),
            labels_stated: String($("#as_labels_field input[name='labels_stated']:checked").val() || "")
        };
    }

    function isDirty() {
        return !!state && JSON.stringify(payload()) !== state.saved;
    }

    /* ---- Status line, Save label, publish note ---- */

    function setStatus(kind, text) {
        $("#as_status").removeClass("is-dirty is-error is-saving").addClass(kind ? "is-" + kind : "").text(text || "");
    }

    function refreshFooter() {
        if (!state) {
            return;
        }
        var savedAvail = state.savedAvail;
        var avail = chosenAvail();
        $("#as_save").text(P.saveLabel(savedAvail, avail === "public" && savedAvail === "restricted" ? "restricted" : avail));
        var note = "";
        var listed = savedAvail === "public" || savedAvail === "restricted";
        if (avail === "public" && !listed) {
            /* A Restricted one, or one an administrator unpublished, says what happens in its own note. */
            note = $("#as_was_restricted").val() === "1" || $("#advsettings_panel [data-takedown]").length ? "" : root.i18n.t("editor.settings.publish_note_public");
        } else if (avail === "private" && listed) {
            note = root.i18n.t("editor.settings.publish_note_private");
        } else if (avail === "none" && savedAvail !== "none") {
            note = root.i18n.t("editor.settings.publish_note_none");
        }
        $("#as_listed_note").prop("hidden", avail !== (savedAvail === "private" ? "private" : "public"));
        $("#advsettings_panel [data-private-link]").prop("hidden", avail !== "private");
        $("#as_publish_note").text(note).prop("hidden", note === "");
        if (!$("#as_status").hasClass("is-error") && !$("#as_status").hasClass("is-saving")) {
            setStatus(isDirty() ? "dirty" : "", isDirty() ? root.i18n.t("editor.settings.unsaved") : "");
        }
    }

    function showProblems(problems) {
        $("#advsettings_panel .labpanel-error").prop("hidden", true).text("");
        $("#advsettings_panel .is-invalid").removeClass("is-invalid").removeAttr("aria-invalid");
        problems.forEach(function (p) {
            var $f = $("#as_" + p.field);
            $f.addClass("is-invalid").attr("aria-invalid", "true");
            $("#as_" + p.field + "_error").text(p.message).prop("hidden", false);
        });
        if (problems.length) {
            setStatus("error", problems.length === 1 ? root.i18n.t("editor.settings.not_saved_one", { problem: problems[0].message }) : root.i18n.t("editor.settings.not_saved_many"));
            var $first = $("#as_" + problems[0].field);
            if ($first.length) {
                $first[0].scrollIntoView({ block: "center" });
                $first.trigger("focus");
            }
        }
    }

    /* ---- Look & feel: automatic colours and the live preview ---- */

    var silent = false;

    /* What "Automatic" shows readers: the story's own colour, unless unreadable on the panel. */
    function autoColor(kind) {
        var own = String($("#advsettings_panel").attr(kind === "choice" ? "data-style-choice" : "data-style-text") || "");
        return P.readableColor(own, $("#as_box").val()) || "#000000";
    }

    function refreshAutoColors() {
        [["#as_use_auto_text", "#as_textcolor", "text"], ["#as_use_auto_link", "#as_linkcolor", "choice"]].forEach(function (pair) {
            var auto = $(pair[0]).is(":checked");
            var $inp = $(pair[1]);
            $inp.prop("disabled", auto).closest(".adv-autocolor").toggleClass("is-auto", auto);
            if (auto) {
                silent = true;
                try {
                    if ($inp.data("minicolors-initialized")) {
                        $inp.minicolors("value", autoColor(pair[2]));
                    } else {
                        $inp.val(autoColor(pair[2]));
                    }
                } finally {
                    silent = false;
                }
            }
        });
    }

    function colorOf(sel, fallback) {
        var v = String($(sel).val() || "").trim();
        return v || fallback;
    }

    function refreshPreview() {
        var box = colorOf("#as_box", "#ccddff");
        var border = colorOf("#as_border", "#9999cc");
        var bw = Math.max(0, Math.min(20, parseInt($("#as_borderwidth").val(), 10) || 0));
        var text = $("#as_use_auto_text").is(":checked") ? autoColor("text") : colorOf("#as_textcolor", "#000000");
        var choice = $("#as_use_auto_link").is(":checked") ? autoColor("choice") : colorOf("#as_linkcolor", "#000000");
        var font = String($("#as_font option:selected").attr("data-stack") || "");
        var page = $("#as_livepreview_chrome")[0];
        if (!page) {
            return;
        }
        page.style.backgroundColor = colorOf("#as_bg", "#ffffff");
        var $bgImg = $("#as_bgpic_preview");
        page.style.backgroundImage = ($bgImg.is("img") && $bgImg.attr("src")) ? "url(\"" + $bgImg.attr("src").replace(/"/g, "%22") + "\")" : "";
        $("#as_livepreview_chrome .advsettings-livepreview-panel").css({ backgroundColor: box, border: bw + "px solid " + border });
        $("#as_livepreview_text").css({ color: text, fontFamily: font });
        var rgb = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(border);
        $("#as_livepreview_link").css({
            color: choice,
            fontFamily: font,
            borderColor: rgb ? "rgba(" + parseInt(rgb[1], 16) + "," + parseInt(rgb[2], 16) + "," + parseInt(rgb[3], 16) + ",.5)" : border
        });
    }

    function lookChanged() {
        if (silent) {
            return;
        }
        refreshAutoColors();
        refreshPreview();
        refreshFooter();
    }

    /* ---- Images ---- */

    function setMedia(which, item) {
        var empty = root.i18n.t(which === "bgpic" ? "editor.settings.bg_empty" : "editor.settings.icon_empty");
        var $slot = $("#as_" + which + "_slot");
        $("#as_" + which).val(item ? String(item.id) : (which === "bgpic" ? "0" : ""));
        $slot.empty().toggleClass("is-empty", !item);
        if (item) {
            $slot.append($("<img alt=''/>").attr({ id: "as_" + which + "_preview", src: item.thumbUrl || item.imageUrl || "" }));
        } else {
            $slot.append($("<span/>").attr("id", "as_" + which + "_preview").text(empty));
        }
        $("#as_" + which + "_clear").prop("hidden", !item);
        if (which === "pic") {
            iconAspect(item ? item.width : 0, item ? item.height : 0);
        }
        refreshPreview();
        refreshFooter();
    }

    function iconAspect(w, h) {
        w = parseInt(w, 10) || 0;
        h = parseInt(h, 10) || 0;
        var square = w < 1 || h < 1 || (Math.max(w, h) - Math.min(w, h)) / Math.max(w, h) <= 0.05;
        $("#as_pic_aspect_warn").prop("hidden", square)
            .text(square ? "" : root.i18n.t("editor.settings.icon_not_square", { w: w, h: h }));
    }

    function wireMedia() {
        $("#advsettings_panel").on("click", "[data-media-pick]", function () {
            var which = $(this).attr("data-media-pick");
            P.openImagePicker({
                advid: $("#as_advid").val(),
                title: root.i18n.t(which === "bgpic" ? "editor.settings.bg_choose" : "editor.settings.icon_choose"),
                selectedId: $("#as_" + which).val(),
                onPick: function (item) {
                    setMedia(which, item);
                    $("#as_" + which + "_change").trigger("focus");
                }
            });
        });
        $("#as_pic_clear").on("click", function () { setMedia("pic", null); $("#as_pic_change").trigger("focus"); });
        $("#as_bgpic_clear").on("click", function () { setMedia("bgpic", null); $("#as_bgpic_change").trigger("focus"); });
        var $icon = $("#as_pic_preview");
        if ($icon.is("img")) {
            var img = new root.Image();
            img.onload = function () { iconAspect(img.naturalWidth, img.naturalHeight); };
            img.src = $icon.attr("src");
        }
    }

    /* ---- Tags ---- */

    var flushTag = function () {};

    function wireTags() {
        var $hidden = $("#as_tags");
        var $pills = $("#as_tags_pills");
        var $input = $("#as_tags_input");
        var maxLen = 50;
        var maxCount = 10;

        function list() {
            return $pills.find(".adv-tags-pill").map(function () { return String($(this).data("tagText")); }).get();
        }
        function sync() {
            $hidden.val(list().join(","));
            refreshFooter();
        }
        function add(text) {
            var t = String(text || "").replace(/,/g, " ").trim().slice(0, maxLen);
            var have = list();
            if (!t || have.length >= maxCount || have.some(function (x) { return x.toLowerCase() === t.toLowerCase(); })) {
                return false;
            }
            var $pill = $("<span class='adv-tags-pill'/>").data("tagText", t);
            $pill.append($("<span class='adv-tags-pill-text'/>").text(t));
            $pill.append($("<button type='button' class='adv-tags-pill-remove'>\u00d7</button>").attr("aria-label", root.i18n.t("editor.settings.tag_remove", { tag: t })));
            $pills.append($pill);
            return true;
        }
        String($hidden.val() || "").split(",").forEach(function (t) { add(t); });
        $hidden.val(list().join(","));
        flushTag = function () {
            if (add($input.val())) {
                $input.val("");
                sync();
            }
        };
        $input.on("keydown", function (e) {
            if (e.key === "Enter" || e.key === ",") {
                e.preventDefault();
                flushTag();
            } else if (e.key === "Backspace" && !$input.val()) {
                $pills.find(".adv-tags-pill").last().remove();
                sync();
            }
        });
        $pills.on("click", ".adv-tags-pill-remove", function (e) {
            e.preventDefault();
            $(this).closest(".adv-tags-pill").remove();
            sync();
            $input.trigger("focus");
        });
    }

    /* ---- Save and close ---- */

    /* checkAck: the warning the author chose to publish past (see showCheck). */
    function save(checkAck) {
        flushTag();
        var data = payload();
        var snapshot = JSON.stringify(data);
        if (typeof checkAck === "string") {
            data.check_ack = checkAck;
        }
        var problems = P.settingsProblems({ title: data.title, avail: data.avail, begin: data.begin, labels_stated: data.labels_stated });
        showProblems(problems);
        if (problems.length) {
            return;
        }
        var $btn = $("#as_save").prop("disabled", true);
        setStatus("saving", root.i18n.t("editor.settings.saving"));
        $.ajax({
            type: "POST",
            url: url("ajax/saveadvmeta.php"),
            contentType: "application/json; charset=utf-8",
            dataType: "json",
            data: JSON.stringify(data)
        }).done(function (res, status, xhr) {
            $btn.prop("disabled", false);
            if (res && res.ok) {
                state.saved = snapshot;
                if (typeof root.showAlert === "function") {
                    /* Just made Private: its link is what the author wants next. */
                    var copy = res.private_link && state.savedAvail !== "private" && root.choosologyCopyLink && {
                        label: root.i18n.t("editor.settings.copy_link"),
                        run: function () {
                            root.choosologyCopyLink(res.private_link, function (ok) {
                                if (ok) root.showAlert(root.i18n.t("reader.share.copied"), "success");
                                else $("#vised_opensettings").trigger("click"); /* the link is in there */
                            });
                        }
                    };
                    root.showAlert(root.i18n.t(!res.review_hold ? "editor.settings.saved" : data.avail === "private" ? "editor.settings.review_held_private" : "editor.settings.review_held"), res.review_hold ? "info" : "success", copy ? { action: copy } : undefined);
                }
                if (typeof root.loadAdv === "function" && typeof root.advid !== "undefined") {
                    root.loadAdv(String(root.advid));
                }
                close();
                return;
            }
            if (res && res.check) {
                showCheck(res.check);
                return;
            }
            failed(res);
            saveWhenBack(xhr, checkAck);
        }).fail(function (xhr) {
            $btn.prop("disabled", false);
            failed(xhr.responseJSON || { error: root.i18n.t("editor.settings.not_saved_connection") });
        });
    }

    /* Signed out meanwhile: what was asked for is done once they are back. */
    function saveWhenBack(xhr, checkAck) {
        var form = $("#advsettings_panel")[0];
        var again = root.choosologySignInAgain && root.choosologySignInAgain(xhr, true);
        if (!again) return;
        setStatus("error", root.i18n.t("editor.graph.save_signed_out"));
        again.done(function () { if (form && document.contains(form)) save(checkAck); });
    }

    /* The publish check found something: show it in place of the form. Nothing is saved yet. */
    function showCheck(check) {
        setStatus("", "");
        root.ChoosologyPublishCheck.open(check, {
            onBack: function () {
                setStatus("dirty", root.i18n.t("editor.publish_check.status"));
                $("#as_save").trigger("focus");
            },
            onPublish: function (labels) {
                $("#as_labels_field input[name='content_labels[]']").filter(function () { return labels.indexOf(this.value) >= 0; }).prop("checked", true);
                save(String(check.fingerprint || ""));
            }
        });
    }

    function failed(res) {
        var msg = (res && res.error) ? String(res.error) : root.i18n.t("editor.settings.not_saved");
        if (res && res.field && $("#as_" + res.field).length) {
            showProblems([{ field: String(res.field), message: msg }]);
        } else {
            setStatus("error", msg);
        }
    }

    /* Its own request: nothing else in the panel is saved or lost. */
    function requestRereview() {
        var $button = $("#as_rereview").prop("disabled", true);
        $.ajax({
            type: "POST",
            url: url("ajax/saveadvmeta.php"),
            contentType: "application/json; charset=utf-8",
            dataType: "json",
            data: JSON.stringify({ advid: parseInt($("#as_advid").val(), 10) || 0, request_rereview: 1 })
        }).done(function (res) {
            if (res && res.ok) {
                $button.parent().replaceWith($("<p class='labpanel-note' role='status'>").text(res.said));
                return;
            }
            $button.prop("disabled", false);
            setStatus("error", (res && res.error) || root.i18n.t("common.network_error"));
        }).fail(function (xhr) {
            $button.prop("disabled", false);
            setStatus("error", root.requestErrorText(xhr));
        });
    }

    /* The same for a new private link. */
    function requestNewLink() {
        var $button = $("#as_new_link").prop("disabled", true);
        $.ajax({
            type: "POST",
            url: url("ajax/saveadvmeta.php"),
            contentType: "application/json; charset=utf-8",
            dataType: "json",
            data: JSON.stringify({ advid: parseInt($("#as_advid").val(), 10) || 0, new_private_link: 1 })
        }).done(function (res) {
            $button.prop("disabled", false);
            if (res && res.ok) {
                var $box = $("#advsettings_panel [data-private-link]");
                $box.find("details").prop("open", false).find("summary").trigger("focus");
                $box.find("[data-share-url]").attr({ href: res.private_link, "data-share-url": res.private_link });
                $box.find("#private_link, .share-link-box").val(res.private_link);
                if (typeof root.showAlert === "function") root.showAlert(res.said, "success");
                return;
            }
            setStatus("error", (res && res.error) || root.i18n.t("common.network_error"));
        }).fail(function (xhr) {
            $button.prop("disabled", false);
            setStatus("error", root.requestErrorText(xhr));
        });
    }

    function close() {
        P.closeImagePicker();
        state = null;
        if (typeof root.closeAdvSettings === "function") {
            root.closeAdvSettings();
        }
    }

    /** Close if nothing would be lost, or the author agrees to lose it. */
    function requestClose() {
        if (P.isImagePickerOpen()) {
            P.closeImagePicker();
            return false;
        }
        if (root.ChoosologyPublishCheck && root.ChoosologyPublishCheck.isOpen()) {
            root.ChoosologyPublishCheck.back();
            return false;
        }
        if (isDirty() && !root.confirm(root.i18n.t("editor.settings.close_unsaved"))) {
            return false;
        }
        close();
        return true;
    }

    function init() {
        if (!$("#advsettings_panel").length || !P) {
            return;
        }
        state = { savedAvail: String($("#advsettings_panel").attr("data-saved-avail") || "none"), saved: "" };
        wireTags();
        wireMedia();
        if (typeof $.fn.minicolors === "function") {
            $("#advsettingsform .adv-color").minicolors({ theme: "default", change: lookChanged });
        }
        P.fontPicker($("#as_font")[0]);
        $("#advsettingsform").on("input change", "input, select, textarea", function (e) {
            var id = e.target.id || "";
            if (/^as_(bg|box|border|borderwidth|textcolor|linkcolor|font|use_auto_text|use_auto_link)$/.test(id)) {
                lookChanged();
                return;
            }
            if (e.target.name === "labels_stated" && $("#as_labels").hasClass("is-invalid")) {
                $("#as_labels").removeClass("is-invalid").removeAttr("aria-invalid");
                $("#as_labels_error").prop("hidden", true);
                setStatus("", "");
            }
            if ($(e.target).hasClass("is-invalid")) {
                $(e.target).removeClass("is-invalid").removeAttr("aria-invalid");
                $("#" + id + "_error").prop("hidden", true);
                if ($("#as_status").hasClass("is-error")) {
                    setStatus("", "");
                }
            }
            refreshFooter();
        });
        var $desc = $("#as_description");
        var max = parseInt($desc.attr("data-max"), 10) || 275;
        function count() {
            var left = max - String($desc.val() || "").length;
            $("#as_description_count").text(left <= 40 ? root.i18n.t("editor.settings.description_left", { n: left }) : "").toggleClass("is-low", left <= 10);
        }
        $desc.on("input", count);
        count();
        refreshAutoColors();
        refreshPreview();
        state.saved = JSON.stringify(payload());
        refreshFooter();
        $("#as_save").on("click", function () { save(); });
        $("#as_rereview").on("click", requestRereview);
        $("#as_new_link").on("click", requestNewLink);
        $("#as_cancel, #as_close").on("click", requestClose);
        /* Enter never saves: this panel can publish, so saving is always a deliberate click. */
        $("#advsettingsform").on("keydown", "input[type=text]:not(#as_tags_input)", function (e) {
            if (e.key === "Enter") {
                e.preventDefault();
            }
        });
        root.setTimeout(function () { $("#as_title").trigger("focus"); }, 0);
    }

    root.ChoosologyAdvSettings = { init: init, requestClose: requestClose, isDirty: isDirty };
})(window);
