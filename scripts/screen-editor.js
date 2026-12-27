/**
 * Screen editor (markup: vised/screeneditor.php, loaded into #editscreenwindow
 * by vised/vised.js editScreen(), which calls init() once it is in).
 *
 * Text and choice labels autosave a few seconds after typing stops
 * (scripts/screen-autosave.js); Ctrl/Cmd+S and the Save button save now.
 * A screen with an empty label or an empty choice is not saved: the field is
 * marked and the status line says why. Closing saves first, and asks before
 * dropping changes that could not be saved.
 */
(function (root) {
    "use strict";
    var $ = root.jQuery;
    var P = root.ChoosologyPanels;
    /* Set before the editor reloads itself (after adding a choice); read by the next init(). */
    var pending = null;
    /* A picture in the text that isn't uploaded yet. */
    var UNSENT = /<img\b[^>]*\ssrc="(?:data|blob):[^>]*>/i;

    function url(path) {
        return typeof root.choosologyUrl === "function" ? root.choosologyUrl(path) : "/" + String(path).replace(/^\//, "");
    }

    function init() {
        var $panel = $("#editorcontents");
        var cfgEl = document.getElementById("screeneditor_config");
        if (!$panel.length || !cfgEl || !P) {
            return;
        }
        var cfg = JSON.parse(cfgEl.textContent || "{}");
        /* This editor instance; an earlier one (before a reload) must not touch the new page. */
        var me = {};
        root.__screenEditorInstance = me;
        var screenId = String(cfg.screenId);
        var tryEditor = !!cfg.try;

        function ready() {
            $("#screenal").hide();
            $panel.prop("hidden", false);
            $(document).trigger("choosology:screen-editor");
        }

        /* This experiment's to-dos, beside the choices, with this screen picked. */
        if (root.ChoosologyEditorTodos) root.ChoosologyEditorTodos.attach(screenId);

        if (typeof root.tinymce === "undefined") {
            ready();
            return;
        }

        var base = {
            license_key: "gpl",
            promotion: false,
            branding: false,
            content_style: cfg.contentStyle,
            /* TinyMCE's own content styles plus the site's web fonts. */
            content_css: ["default", url(cfg.contentCss)],
            font_family_formats: cfg.fontFormats,
            font_size_formats: "12px 14px 16px 18px 20px 24px 28px 32px 36px 48px",
            base_url: (typeof root.__choosologyTinyMceBaseUrl === "string" && root.__choosologyTinyMceBaseUrl)
                ? root.__choosologyTinyMceBaseUrl
                : (root.CHOOSOLOGY_TINYMCE_BASE || "/scripts/vendor/tinymce-7.6.1"),
            suffix: ".min"
        };

        /* A picture pasted or dropped into the text joins the author's Resources (a visitor's is held
           for the visit), and the text gets its address. Saving waits for it: see hold below. */
        var uploads = 0;
        function uploadPicture(blobInfo) {
            var form = new root.FormData();
            form.append("use", "screen");
            form.append("image", blobInfo.blob(), blobInfo.blob().name || blobInfo.filename());
            uploads++;
            setStatus("saving", root.i18n.t("editor.screen.uploading"));
            return new Promise(function (resolve, reject) {
                function failed(why) {
                    uploads--;
                    setStatus("", "");
                    reject({ message: why, remove: true });
                }
                $.ajax({ type: "POST", url: url("ajax/uploadresource.php"), data: form, processData: false, contentType: false, dataType: "json", timeout: 120000 })
                    .done(function (res) {
                        if (!res || !res.ok) {
                            failed((res && res.error) || root.i18n.t("editor.screen.upload_failed"));
                            return;
                        }
                        uploads--;
                        setStatus("", "");
                        resolve(res.imageUrl);
                    })
                    .fail(function () { failed(root.i18n.t("editor.screen.upload_failed")); });
            });
        }
        /* Our messages are whole sentences; TinyMCE would put its own words in front of them. */
        root.tinymce.addI18n("en", { "Failed to upload image: {0}": "{0}" });

        var bodyPromise = root.tinymce.init(Object.assign({}, base, cfg.bodyRules, {
            selector: "#bodytext",
            height: 320,
            resize: false,
            plugins: "lists link image table code wordcount",
            toolbar: "undo redo | blocks fontfamily fontsize | bold italic underline forecolor backcolor | alignleft aligncenter alignright | bullist numlist | outdent indent | link image table | removeformat code",
            /* Everything the menu bar offered is on the toolbar; its row is better spent on text. */
            menubar: false,
            content_style: cfg.contentStyle + " img { max-width: 100% !important; height: auto !important; }", /* as readers see it */
            paste_data_images: true,
            images_file_types: "jpeg,jpg,jfif,png,gif,webp",
            images_upload_handler: uploadPicture,
            file_picker_types: "image",
            /* A visitor has no Resources to choose from. */
            file_picker_callback: tryEditor ? undefined : function (cb) {
                P.openImagePicker({
                    advid: cfg.advid,
                    title: root.i18n.t("editor.screen.insert_image"),
                    onPick: function (item) { cb(item.imageUrl || "", { alt: item.title || "" }); }
                });
            }
        }));

        var choicePromise = $(".choicetext").length ? root.tinymce.init(Object.assign({}, base, cfg.choiceRules, {
            selector: ".choicetext",
            inline: true,
            /* Inline editors use the page's styles; "default" would be read as a file name here. */
            content_css: [url(cfg.contentCss)],
            content_style: "", /* and its body {} rule would restyle the whole site */
            plugins: "lists link wordcount",
            toolbar: "fontfamily | bold italic underline forecolor backcolor | removeformat",
            menubar: false,
            setup: function (editor) {
                /* A choice label is one line. */
                editor.on("keydown", function (e) {
                    if (e.keyCode === 13) {
                        e.preventDefault();
                    }
                });
            }
        })) : Promise.resolve([]);

        /* Let the text area use the room the panel has (the panel is the size of the graph). */
        function fitText() {
            var box = $panel.find(".tox-tinymce")[0];
            var body = $panel.find(".labpanel-body")[0];
            if (!box || !body) {
                return;
            }
            var last = body.lastElementChild;
            var pad = parseFloat(root.getComputedStyle(body).paddingBottom) || 0;
            /* Room left under the last block; negative when the body has to scroll. */
            var visibleBottom = body.getBoundingClientRect().top + body.clientHeight - pad;
            var contentBottom = last.getBoundingClientRect().bottom + body.scrollTop;
            var spare = visibleBottom - contentBottom;
            var next = Math.max(220, Math.min(900, box.getBoundingClientRect().height + spare - 2));
            box.style.height = next + "px";
        }

        Promise.all([bodyPromise, choicePromise]).then(function () {
            ready();
            fitText();
            if (pending && pending.screenId === screenId && pending.opened) {
                $("#screenlabel").trigger("focus"); /* the button that was pressed went with the last screen */
            } else if (pending && pending.screenId === screenId) {
                var $new = $(".screened-choice[data-choice='choice" + pending.slot + "']").addClass("is-new");
                if ($new.length) $new[0].scrollIntoView({ block: "nearest" });
                setStatus("saved", pending.message, true);
            }
            pending = null;
        }, function (err) {
            if (root.console) root.console.error(err);
            ready();
        });

        var isMac = /Mac|iPhone|iPad/.test(navigator.platform || "");
        $("#savescreen").attr("title", root.i18n.t("editor.screen.save_title", { shortcut: (isMac ? "\u2318" : "Ctrl") + "+S" }));

        var choiceTargets = {};
        $(".choicetext").each(function () {
            choiceTargets[this.id] = $("#" + this.id + "id").val();
        });

        /* The editor is still on the page (not closed, not replaced by another screen). */
        function alive() {
            return $("#editorcontents").length > 0 && String($("#screenid").val()) === screenId;
        }

        function readState() {
            var ed = root.tinymce.get("bodytext");
            var state = {
                label: String($("#screenlabel").val() || ""),
                content: ed ? ed.getContent() : $("#bodytext").val(),
                choices: {}
            };
            $(".choicetext").each(function () {
                var ce = root.tinymce.get(this.id);
                state.choices[this.id] = ce ? ce.getContent() : $(this).html();
            });
            return state;
        }

        var lastSaved = null;
        var latest = null;
        var autosave = null;
        var savingSince = 0;
        var statusTimer = null;

        /* sticky: keep the message until the next change (used after adding a choice). */
        function setStatus(kind, text, sticky) {
            root.clearTimeout(statusTimer);
            if (root.__screenEditorInstance !== me) return;
            var $s = $("#savestatus");
            /* A fast save would only flash the spinner: keep it up briefly, then say "Saved". */
            if (kind === "saved" && savingSince) {
                var wait = Math.max(0, 450 - (Date.now() - savingSince));
                savingSince = 0;
                statusTimer = root.setTimeout(function () { setStatus("saved", text); }, wait);
                return;
            }
            savingSince = kind === "saving" ? (savingSince || Date.now()) : 0;
            $s.removeClass("is-saving is-dirty is-error is-saved").text(text || "");
            if (kind) {
                $s.addClass("is-" + kind);
            }
            if (kind === "saved" && !sticky) {
                statusTimer = root.setTimeout(function () { $s.removeClass("is-saved").text(""); }, 2000);
            }
        }

        /* Mark (or clear) the fields that stop a save. Returns the problems. */
        function markProblems(state) {
            var pr = P.screenProblems(state);
            $("#screenlabel").toggleClass("is-invalid", !!pr.label).attr("aria-invalid", pr.label ? "true" : null);
            $("#screenlabel_error").text(pr.label || "").prop("hidden", !pr.label);
            $(".screened-choice").each(function () {
                var cid = $(this).attr("data-choice");
                var msg = pr.choices[cid] || "";
                $(this).toggleClass("is-invalid", !!msg);
                $("#" + cid).attr("aria-invalid", msg ? "true" : null);
                $("#" + cid + "_error").text(msg).prop("hidden", !msg);
            });
            return pr;
        }

        function graphNeedsReload(state) {
            if (state.label !== lastSaved.label) return true;
            for (var cid in state.choices) {
                if (state.choices[cid] !== lastSaved.choices[cid]) return true;
            }
            return false;
        }

        function postData(state) {
            var data = { sid: screenId, content: state.content, screenlabel: state.label };
            Object.keys(choiceTargets).forEach(function (cid) {
                data[cid] = state.choices[cid];
                data[cid + "id"] = choiceTargets[cid];
            });
            return data;
        }

        function tryPayload(state) {
            return JSON.stringify({ op: "savetext", id: screenId, name: state.label, text: state.content, choices: state.choices });
        }

        function updateSaveTime() {
            var when = typeof root.nicedatetime === "function" ? root.nicedatetime(new Date()) : new Date().toLocaleTimeString();
            $("#savetime").text(root.i18n.t("editor.screen.last_saved", { when: when }));
        }

        function saved(state, done) {
            var reload = graphNeedsReload(state);
            lastSaved = state;
            updateSaveTime();
            if (typeof root.visedScreenTextSaved === "function") {
                root.visedScreenTextSaved(screenId, state.content);
            }
            done(true);
            if (reload && typeof root.loadAdv === "function" && $("#visedcontainer").length) {
                root.loadAdv(tryEditor ? "try" : String(cfg.advid));
            }
        }

        /* Signed out meanwhile: the save is made again once they are back. */
        var awaited = false;
        function saveWhenBack(xhr, asked) {
            var again = root.choosologySignInAgain && root.choosologySignInAgain(xhr, asked);
            if (!again || awaited) return;
            awaited = true;
            again.done(function () {
                awaited = false;
                if (alive() && autosave) autosave.flush();
            });
        }

        function saveState(raw, reason, done) {
            var state = JSON.parse(raw);
            var pr = markProblems(state);
            if (pr.count) {
                var first = pr.label || pr.choices[Object.keys(pr.choices)[0]];
                setStatus("error", root.i18n.t("editor.screen.not_saved_problem", { problem: first }));
                done(false, false);
                return;
            }
            $("#savescreen").prop("disabled", true);
            setStatus("saving", root.i18n.t("editor.screen.saving"));
            var req = tryEditor
                ? $.ajax({ type: "POST", url: url("ajax/trydraft.php"), contentType: "application/json; charset=UTF-8", dataType: "json", data: tryPayload(state) })
                : $.ajax({ type: "POST", url: url("vised/saveadvscreen.php"), data: postData(state) });
            req.done(function (response, status, xhr) {
                $("#savescreen").prop("disabled", false);
                var failed = tryEditor ? !(response && response.ok) : /^\s*Error/.test(String(response || ""));
                if (failed) {
                    done(false, false);
                    setStatus("error", tryEditor ? root.i18n.t("editor.screen.not_saved_draft") : root.i18n.t("editor.screen.not_saved_server", { reason: String(response).replace(/^\s*Error:\s*/, "") }));
                    saveWhenBack(xhr, reason !== "auto");
                    return;
                }
                saved(state, done);
            }).fail(function () {
                $("#savescreen").prop("disabled", false);
                done(false, true);
                setStatus("error", root.i18n.t("editor.screen.not_saved_connection"));
            });
        }

        function isSaveKey(e) {
            return (e.ctrlKey || e.metaKey) && !e.altKey && (e.key === "s" || e.key === "S");
        }

        function wireEditor(ed) {
            if (!ed || ed.__choosologyAutosave) return;
            ed.__choosologyAutosave = true;
            ed.on("input change undo redo keyup SetContent ExecCommand", function () {
                if (autosave) autosave.changed();
            });
            /* The body editor is an iframe: its keys never reach the page's handler. */
            ed.on("keydown", function (e) {
                if (isSaveKey(e) && ed.id === "bodytext") {
                    e.preventDefault();
                    if (autosave) autosave.flush();
                }
            });
        }

        function start() {
            if (autosave || !alive()) return;
            latest = readState();
            lastSaved = latest;
            autosave = root.ChoosologyAutosave.create({
                snapshot: function () {
                    if (alive()) latest = readState();
                    return JSON.stringify(latest);
                },
                save: saveState,
                hold: function () {
                    var ed = root.tinymce.get("bodytext");
                    return ed && (uploads > 0 || UNSENT.test(ed.getContent())) ? ed.uploadImages() : null;
                },
                idleMs: 3000,
                maxWaitMs: 30000,
                onState: function (s) {
                    /* A fixed field loses its mark as soon as it is fixed, saved or not. */
                    if (s !== "saving" && s !== "error" && $(".is-invalid", $panel).length && !markProblems(readState()).count
                        && $("#savestatus").hasClass("is-error")) {
                        setStatus("", "");
                    }
                    if (s === "saving") setStatus("saving", root.i18n.t("editor.screen.saving"));
                    else if (s === "dirty") {
                        if (!$("#savestatus").hasClass("is-error")) setStatus("dirty", root.i18n.t("editor.screen.unsaved"));
                    } else if (s === "saved") {
                        var wasSaving = $("#savestatus").hasClass("is-saving");
                        if (wasSaving || !$("#savestatus").hasClass("is-error")) setStatus(wasSaving ? "saved" : "", wasSaving ? root.i18n.t("editor.screen.saved") : "");
                    }
                    /* "error": saveState already set the message. */
                }
            });
            root.choosologyScreenAutosave = autosave;
            wireEditor(root.tinymce.get("bodytext"));
            $(".choicetext").each(function () { wireEditor(root.tinymce.get(this.id)); });
            $("#screenlabel").on("input", function () { autosave.changed(); });
        }

        /* Start once TinyMCE has loaded the text, so its formatting isn't mistaken for an edit. */
        Promise.all([bodyPromise, choicePromise]).then(start, start);

        /* Enter in the label would do nothing useful; keep it from submitting anything. */
        $("#screenlabel").on("keydown", function (e) {
            if (e.key === "Enter") e.preventDefault();
        });

        function teardown() {
            root.clearTimeout(statusTimer);
            if (autosave) autosave.stop();
            $(document).off("keydown.screeneditor");
            $(root).off("beforeunload.screeneditor hashchange.screeneditor resize.screeneditor");
            if (root.choosologyScreenAutosave === autosave) root.choosologyScreenAutosave = null;
        }

        $(document).off("keydown.screeneditor").on("keydown.screeneditor", function (e) {
            if (!alive()) return;
            if (isSaveKey(e)) {
                e.preventDefault();
                if (autosave) autosave.flush();
            } else if (e.key === "Escape" && !P.isImagePickerOpen() && !$(".tox-dialog, .tox-menu, .tox-collection--list:visible").length) {
                e.preventDefault();
                requestClose();
            }
        });

        $(root).off("resize.screeneditor").on("resize.screeneditor", function () {
            root.clearTimeout(root.__screenEditorFit);
            root.__screenEditorFit = root.setTimeout(fitText, 150);
        });

        /* Leaving the page with unsaved text: send it without waiting. */
        $(root).off("beforeunload.screeneditor").on("beforeunload.screeneditor", function () {
            if (!autosave || !autosave.isDirty() || !navigator.sendBeacon || !latest || P.screenProblems(latest).count) return;
            /* A picture still on its way is too big to send like this, and would take the words with it. */
            latest.content = latest.content.replace(new RegExp(UNSENT.source, "gi"), "");
            if (tryEditor) {
                navigator.sendBeacon(url("ajax/trydraft.php"), new Blob([tryPayload(latest)], { type: "application/json" }));
            } else {
                navigator.sendBeacon(url("vised/saveadvscreen.php"), new URLSearchParams(postData(latest)));
            }
        });

        /* Moving to another page of the site: save what was typed, then stop. */
        $(root).off("hashchange.screeneditor").on("hashchange.screeneditor", function () {
            if (!autosave) {
                teardown();
                return;
            }
            var a = autosave;
            a.flushIfDirty(function () { a.stop(); });
            $(document).off("keydown.screeneditor");
            $(root).off("beforeunload.screeneditor hashchange.screeneditor resize.screeneditor");
        });

        function requestClose() {
            if (!autosave) {
                teardown();
                if (root.ChoosologyEditorTodos) root.ChoosologyEditorTodos.detach();
                root.closeScreenEditor(screenId);
                return;
            }
            if (autosave.isDirty()) setStatus("saving", root.i18n.t("editor.screen.saving"));
            autosave.flushIfDirty(function (ok) {
                if (!ok && !root.confirm(root.i18n.t("editor.screen.close_unsaved"))) {
                    return;
                }
                teardown();
                if (root.ChoosologyEditorTodos) root.ChoosologyEditorTodos.detach();
                root.closeScreenEditor(screenId);
            });
        }

        /* ---- A choice that leads to a new screen ---- */

        function addChoiceError(msg) {
            $("#addchoice_error").text(msg || "").prop("hidden", !msg);
            $("#addchoice_label").toggleClass("is-invalid", !!msg).attr("aria-invalid", msg ? "true" : null);
        }

        function showAddChoice(open) {
            $("#addchoice_form").prop("hidden", !open);
            $("#addchoice_open").prop("hidden", open).attr("aria-expanded", open ? "true" : "false");
            addChoiceError("");
            /* The text area gives up (or takes back) the room the form needs. */
            fitText();
            if (open) {
                $("#addchoice_form")[0].scrollIntoView({ block: "nearest" });
                $("#addchoice_label").trigger("focus");
            } else {
                $("#addchoice_label, #addchoice_name").val("");
                $("#addchoice_open").trigger("focus");
            }
        }

        /* Where the graph's own "New" action would put the card. */
        function newCardSpot() {
            var key = "box_" + screenId;
            if (typeof root.nextSlot !== "function" || !root.boxgroups || !root.boxgroups[key]) return {};
            try {
                var s = root.nextSlot(key);
                var spot = { x: Math.round(s.x), y: Math.round(s.y) };
                if (root.visedSnapOn && typeof root.visedSnapPoint === "function") {
                    var snapped = root.visedSnapPoint(spot.x, spot.y);
                    spot = { x: Math.round(snapped.x), y: Math.round(snapped.y) };
                }
                return spot;
            } catch (e) {
                return {};
            }
        }

        /* This screen again, or another one of the experiment in its place. */
        function reloadEditor(id) {
            id = id || screenId;
            teardown();
            if (root.ChoosologyEditorTodos) root.ChoosologyEditorTodos.detach(true);
            if (root.tinymce && typeof root.tinymce.remove === "function") {
                try { root.tinymce.remove(); } catch (e) { /* ignore */ }
            }
            $("#editscreenwindow").load(url("vised/screeneditor.php?screenid=" + encodeURIComponent(id) + (tryEditor ? "&try=1" : "")), function (response, status, xhr) {
                var again = root.choosologySignInAgain && root.choosologySignInAgain(xhr, true);
                if (again) again.done(function () { reloadEditor(id); });
                else if (status !== "error") init();
            });
        }

        /* A screen that leads here, or that a choice leads to. What was typed is saved first; if it
           can't be, the status line says why and this screen stays. */
        function openScreen(id) {
            if (autosave && autosave.isDirty()) setStatus("saving", root.i18n.t("editor.screen.saving"));
            (autosave ? autosave.flushIfDirty.bind(autosave) : function (cb) { cb(true); })(function (ok) {
                if (!ok || !alive()) return;
                pending = { screenId: String(id), opened: true };
                reloadEditor(String(id));
            });
        }

        function addChoice() {
            var label = String($("#addchoice_label").val() || "").trim();
            var name = String($("#addchoice_name").val() || "").trim();
            if (!label) {
                addChoiceError(root.i18n.t("editor.screen.add_write_first"));
                $("#addchoice_label").trigger("focus");
                return;
            }
            var $buttons = $("#addchoice_add, #addchoice_cancel").prop("disabled", true);
            function done(msg) {
                $buttons.prop("disabled", false);
                if (msg) addChoiceError(msg);
            }
            /* Save this screen first, so the reload shows exactly what was typed. */
            var flush = autosave ? autosave.flushIfDirty.bind(autosave) : function (cb) { cb(true); };
            flush(function (ok) {
                if (!ok) {
                    done(root.i18n.t("editor.screen.add_fix_first"));
                    return;
                }
                var spot = newCardSpot();
                var req = tryEditor
                    ? { u: "ajax/trydraft.php", body: { op: "addchoice", id: screenId, label: label, name: name, x: spot.x, y: spot.y } }
                    : { u: "ajax/addchoicescreen.php", body: { screen: parseInt(screenId, 10), label: label, name: name, x: spot.x, y: spot.y } };
                $.ajax({ type: "POST", url: url(req.u), contentType: "application/json; charset=UTF-8", dataType: "json", data: JSON.stringify(req.body) })
                    .done(function (res) {
                        if (!res || !res.ok) {
                            done((res && res.error) ? res.error : root.i18n.t("editor.screen.add_failed"));
                            return;
                        }
                        pending = {
                            screenId: screenId,
                            slot: res.slot,
                            message: root.i18n.t("editor.screen.added", { slot: res.slot, name: name || label })
                        };
                        if (typeof root.loadAdv === "function" && $("#visedcontainer").length) {
                            root.loadAdv(tryEditor ? "try" : String(cfg.advid));
                        }
                        reloadEditor();
                    })
                    .fail(function () { done(root.i18n.t("editor.screen.add_failed_connection")); });
            });
        }

        $("#addchoice_open").on("click", function () { showAddChoice(true); });
        $("#addchoice_cancel").on("click", function () { showAddChoice(false); });
        $("#addchoice_add").on("click", addChoice);
        $("#addchoice_label, #addchoice_name").on("keydown", function (e) {
            if (e.key === "Enter") {
                e.preventDefault();
                addChoice();
            } else if (e.key === "Escape") {
                e.preventDefault();
                e.stopPropagation();
                showAddChoice(false);
            }
        }).on("input", function () {
            if (this.id === "addchoice_label" && $(this).hasClass("is-invalid")) addChoiceError("");
        });

        $panel.on("click", "[data-open-screen]", function () { openScreen($(this).attr("data-open-screen")); });

        /* The ways in: shut, unless this browser left them open. */
        $panel.find("[data-ways-in]").each(function () {
            try { this.open = root.localStorage.getItem("choosology_ways_open") === "1"; } catch (e) { /* storage off: shut */ }
            $(this).on("toggle", function () {
                try { root.localStorage.setItem("choosology_ways_open", this.open ? "1" : "0"); } catch (e) { /* not remembered */ }
                fitText();
            });
        });

        $("#screened_close, #screened_done").on("click", requestClose);
        $("#savescreen").on("click", function () {
            if (autosave) autosave.flush();
        });
    }

    root.ChoosologyScreenEditor = { init: init };
})(window);
