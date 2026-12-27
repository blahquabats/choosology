/**
 * Choosology 3.1: the Help menu, its About... window, and the Lab guide's panel. Help and the guide
 * are plain forms (lite/guide.php) that work without this; with it they change the panel where it
 * is, so whatever has been typed or searched for on the page stays.
 */
(function (root) {
    "use strict";
    var doc = root.document;
    var menu = doc.getElementById("lite_menu");
    var about = doc.getElementById("lite_about");
    if (!menu) return;
    var title = menu.querySelector("summary");

    function shut(back) {
        menu.open = false;
        if (back) title.focus();
    }

    doc.addEventListener("click", function (e) {
        if (menu.open && !menu.contains(e.target)) shut();
    });
    menu.addEventListener("focusout", function (e) {
        if (e.relatedTarget && !menu.contains(e.relatedTarget)) shut();
    });
    menu.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && menu.open) {
            shut(true);
        } else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
            e.preventDefault();
            menu.open = true;
            var items = Array.prototype.slice.call(menu.querySelectorAll("button:not([disabled])"));
            var at = items.indexOf(doc.activeElement);
            var step = e.key === "ArrowDown" ? 1 : -1;
            items[at < 0 ? (step > 0 ? 0 : items.length - 1) : (at + step + items.length) % items.length].focus();
        }
    });

    if (about && about.showModal) {
        doc.getElementById("lite_about_open").addEventListener("click", function () {
            shut();
            about.showModal();
        });
        about.addEventListener("click", function (e) {
            if (e.target.closest("[data-about-close]")) about.close();
        });
        about.addEventListener("close", function () { title.focus(); });
    }

    function point(at) {
        Array.prototype.forEach.call(doc.querySelectorAll(".guide-target"), function (el) { el.classList.remove("guide-target"); });
        var el = at && doc.querySelector("[data-guide-target='" + at + "']");
        if (el) el.classList.add("guide-target");
    }

    /* The next step, or none, in the panel's place. */
    function say(html) {
        var old = doc.getElementById("guide_panel");
        var main = doc.getElementById("main");
        var box = doc.createElement("div");
        box.innerHTML = html;
        var panel = box.firstElementChild;
        if (panel && old) {
            old.parentNode.replaceChild(panel, old);
        } else if (panel) {
            var first = main.firstElementChild;
            main.insertBefore(panel, first && first.classList.contains("lite-sr") ? first.nextSibling : first);
        } else if (old) {
            old.parentNode.removeChild(old);
        }
        point(panel && panel.getAttribute("data-highlight"));
        if (!panel) {
            main.focus({ preventScroll: true });
            return;
        }
        panel.tabIndex = -1;
        panel.focus({ preventScroll: true });
        if (panel.scrollIntoView) panel.scrollIntoView({ block: "nearest" });
    }

    doc.addEventListener("submit", function (e) {
        var form = e.target, pressed = e.submitter;
        if (!pressed || !root.fetch || (form.id !== "guide_panel" && !menu.contains(form))) return;
        e.preventDefault();
        shut();
        var asked = new root.URLSearchParams(new root.FormData(form));
        asked.set(pressed.name, pressed.value);
        asked.set("panel", "1");
        root.fetch(form.action, { method: "POST", body: asked, credentials: "same-origin" })
            .then(function (res) { return res.json(); })
            .then(function (said) {
                if (said.goto) root.location.assign(said.goto);
                else say(said.html);
            })
            /* An answer that got lost: the guide steps aside and asks again next time. */
            .catch(function () { if (form.id === "guide_panel") say(""); });
    });
})(typeof window !== "undefined" ? window : this);
