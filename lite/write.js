/**
 * The Lite writing pages (lib/write-helpers.php): holding a screen's name in the list to rename it,
 * and the box a screen's words are written in, which shows and keeps the formatting they have.
 */
(function (root) {
    "use strict";

    var HOLD_MS = 550;
    var MOVE_PX = 10;

    /** Pure: words in a text, counted as the server does. */
    function countWords(text) {
        var m = String(text || "").replace(/[\u00a0\u200b]/g, " ").trim();
        return m ? m.split(/\s+/).length : 0;
    }

    /** Pure: pasted plain text as paragraphs; one line stays a piece of the paragraph it lands in. */
    function pasteHtml(text) {
        var esc = String(text || "").replace(/\r\n?/g, "\n").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
        if (esc.indexOf("\n") === -1) return esc;
        return esc.split(/\n\s*\n/).filter(function (p) { return p.trim() !== ""; })
            .map(function (p) { return "<p>" + p.trim().replace(/\n/g, "<br>") + "</p>"; }).join("");
    }

    /**
     * Calls held(el, event) when a press on something matching `selector` lasts HOLD_MS without
     * moving. The click that would follow is dropped.
     */
    function onHold(area, selector, held) {
        var timer = null, at = null, swallow = false;
        function stop() {
            clearTimeout(timer);
            timer = null;
        }
        area.addEventListener("pointerdown", function (e) {
            var el = e.target.closest(selector);
            stop();
            swallow = false;
            if (!el || e.button > 0) return;
            at = { x: e.clientX, y: e.clientY };
            timer = setTimeout(function () {
                timer = null;
                swallow = true;
                held(el);
            }, HOLD_MS);
        });
        area.addEventListener("pointermove", function (e) {
            if (timer && (Math.abs(e.clientX - at.x) > MOVE_PX || Math.abs(e.clientY - at.y) > MOVE_PX)) stop();
        });
        ["pointerup", "pointercancel", "pointerleave"].forEach(function (type) { area.addEventListener(type, stop); });
        /* A phone's own menu for a held link would cover the box. */
        area.addEventListener("contextmenu", function (e) {
            if (e.target.closest(selector) && (timer || swallow)) e.preventDefault();
        });
        area.addEventListener("click", function (e) {
            if (!swallow) return;
            swallow = false;
            if (e.target.closest(selector)) {
                e.preventDefault();
                e.stopPropagation();
            }
        }, true);
    }

    function setUpRename(doc) {
        var tpl = doc.getElementById("rename_form");
        if (!tpl) return;
        var open = null;
        function close(focus) {
            if (!open) return;
            open.form.remove();
            open.row.hidden = false;
            if (focus) open.row.focus();
            open = null;
        }
        function rename(row) {
            close(false);
            var form = tpl.content.firstElementChild.cloneNode(true);
            var name = form.querySelector("[name=name]");
            form.querySelector("[name=screen]").value = row.getAttribute("data-screen");
            name.value = row.querySelector(".write-name").textContent;
            form.querySelector("[data-cancel]").addEventListener("click", function () { close(true); });
            form.addEventListener("keydown", function (e) { if (e.key === "Escape") close(true); });
            row.parentNode.insertBefore(form, row);
            row.hidden = true;
            open = { form: form, row: row };
            name.focus();
            name.select();
            /* Phones only bring up their keyboard while a finger is lifting. */
            doc.addEventListener("pointerup", function () {
                if (open && open.form === form) { name.focus(); name.select(); }
            }, { once: true });
        }
        Array.prototype.forEach.call(doc.querySelectorAll(".write-panel"), function (panel) {
            if (panel.querySelector(".write-row[data-screen]")) onHold(panel, ".write-row[data-screen]", rename);
        });
        doc.getElementById("rename_tip").hidden = false;
    }

    /* Words not saved yet, for this tab only: a phone may close a page that is out of sight. */
    var copies = {
        key: function (id) { return "choosology-write-" + id; },
        get: function (id) {
            try { return JSON.parse(root.sessionStorage.getItem(this.key(id)) || "null"); } catch (e) { return null; }
        },
        set: function (id, copy) {
            try { root.sessionStorage.setItem(this.key(id), JSON.stringify(copy)); } catch (e) { /* no storage: nothing kept */ }
        },
        drop: function (id) {
            try { if (id) root.sessionStorage.removeItem(this.key(id)); } catch (e) { /* no storage */ }
        }
    };

    function setUpBox(doc) {
        var form = doc.getElementById("write_form");
        if (!form) return;
        var box = doc.getElementById("text");
        var name = form.elements.name;
        var seen = form.elements.seen;
        var id = form.getAttribute("data-copy");
        var nameWas = name.value;
        var changed = box.hasAttribute("data-changed");
        var leaving = false;

        box.contentEditable = "true";
        doc.querySelector(".write-tools").hidden = false;
        try {
            doc.execCommand("defaultParagraphSeparator", false, "p");
            doc.execCommand("styleWithCSS", false, false);
        } catch (e) { /* older browsers use their own paragraphs */ }

        function blank() {
            return !box.textContent.replace(/[\u00a0\u200b\s]/g, "") && !box.querySelector("img, video, audio, iframe, hr, table");
        }
        function dirty() { return changed || name.value !== nameWas; }
        function show() {
            box.classList.toggle("is-empty", blank());
            doc.getElementById("write_words").textContent = root.i18n.t("write.screen.words", { n: countWords(box.innerText) });
            doc.getElementById("write_unsaved").textContent = dirty() ? root.i18n.t("write.screen.unsaved") : "";
        }
        var saving = null;
        function keep() {
            clearTimeout(saving);
            saving = setTimeout(function () {
                if (dirty()) copies.set(id, { seen: seen.value, name: name.value, text: changed ? box.innerHTML : null });
            }, 400);
        }
        function touched() {
            show();
            keep();
        }

        var copy = copies.get(id);
        if (copy && !changed) {
            /* Its "seen" comes along, so if the screen was saved elsewhere meanwhile, Save still asks. */
            seen.value = copy.seen;
            name.value = copy.name;
            if (copy.text !== null) {
                box.innerHTML = copy.text;
                changed = true;
            }
        }
        show();

        box.addEventListener("input", function () {
            changed = true;
            touched();
        });
        name.addEventListener("input", touched);
        box.addEventListener("focus", function () {
            if (blank() && !box.querySelector("p")) {
                box.innerHTML = "<p><br></p>";
                var range = doc.createRange();
                range.setStart(box.firstChild, 0);
                var sel = root.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            }
        });
        box.addEventListener("paste", function (e) {
            var text = e.clipboardData && e.clipboardData.getData("text/plain");
            if (!text) return;
            e.preventDefault();
            doc.execCommand("insertHTML", false, pasteHtml(text));
        });

        var tools = Array.prototype.slice.call(doc.querySelectorAll(".write-tool"));
        function showTools() {
            if (!box.contains(root.getSelection().anchorNode)) return;
            tools.forEach(function (b) { b.setAttribute("aria-pressed", String(doc.queryCommandState(b.getAttribute("data-format")))); });
        }
        tools.forEach(function (b) {
            /* Keep the selection, and the phone's keyboard, where they are. */
            b.addEventListener("pointerdown", function (e) { e.preventDefault(); });
            b.addEventListener("mousedown", function (e) { e.preventDefault(); });
            b.addEventListener("click", function () {
                box.focus();
                doc.execCommand(b.getAttribute("data-format"), false, null);
                showTools();
            });
        });
        doc.addEventListener("selectionchange", showTools);

        /* The ways in: shut, unless this browser left them open (Classic's screen editor remembers it too). */
        var ways = doc.querySelector("[data-ways-in]");
        if (ways) {
            try { ways.open = root.localStorage.getItem("choosology_ways_open") === "1"; } catch (e) { /* storage off: shut */ }
            ways.addEventListener("toggle", function () {
                try { root.localStorage.setItem("choosology_ways_open", ways.open ? "1" : "0"); } catch (e) { /* not remembered */ }
            });
        }

        /* Enter in the to-do field adds the to-do; without scripts it saves the screen as well. */
        var todo = doc.getElementById("todo_body");
        if (todo) todo.addEventListener("keydown", function (e) {
            if (e.key !== "Enter" || e.isComposing) return;
            e.preventDefault();
            doc.getElementById("todo_add").click();
        });

        form.addEventListener("submit", function () {
            leaving = true;
            var old = form.elements.text;
            if (old) old.remove();
            if (changed) {
                var field = doc.createElement("input");
                field.type = "hidden";
                field.name = "text";
                field.value = blank() ? "" : box.innerHTML;
                form.appendChild(field);
            }
        });
        root.addEventListener("beforeunload", function (e) {
            if (!leaving && dirty()) {
                e.preventDefault();
                e.returnValue = "";
            }
        });
        root.addEventListener("pageshow", function () { leaving = false; });
    }

    var api = { countWords: countWords, pasteHtml: pasteHtml, onHold: onHold, setUpRename: setUpRename, HOLD_MS: HOLD_MS };
    if (typeof module !== "undefined" && module.exports) {
        module.exports = api;
        return;
    }
    var doc = root.document;
    var saved = doc.querySelector("[data-saved]");
    if (saved) copies.drop(saved.getAttribute("data-saved"));
    var forget = doc.querySelector("[data-forget]");
    if (forget) forget.addEventListener("click", function () { copies.drop(forget.getAttribute("data-forget")); });
    setUpRename(doc);
    setUpBox(doc);

    /* Answering the lab guide leaves the page as it is, with whatever has been typed on it. */
    var guide = doc.getElementById("guide_panel");
    if (guide && root.fetch) guide.addEventListener("submit", function (e) {
        var pressed = e.submitter;
        if (!pressed) return;
        e.preventDefault();
        var answer = new root.URLSearchParams(new root.FormData(guide));
        answer.set(pressed.name, pressed.value);
        root.fetch(guide.action, { method: "POST", body: answer, redirect: "manual", credentials: "same-origin" }).catch(function () { /* it asks again next time */ });
        guide.remove();
    });
})(typeof window !== "undefined" ? window : this);
