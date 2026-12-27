/**
 * Windows that open over the page (role="dialog"). Each one calls dialogOpened(its panel, how to
 * close it) and dialogClosed(its panel): the keyboard goes in, stays in, and goes back to where it
 * was (one with aria-modal="false" stands beside the page and lets it out). Escape closes the top one only. Without a `close`, the window looks after Escape itself.
 */
var openDialogs = [];

function dialogOpened(panel, close, first)
{
    if (!panel) return;
    var known = openDialogs.filter(function (d) { return d.panel === panel; })[0];
    if (!known) openDialogs.push({ panel: panel, close: close, back: document.activeElement });
    if (known && panel.contains(document.activeElement)) return;
    panel.classList.add("focus-quiet");
    if (!panel.hasAttribute("tabindex")) panel.setAttribute("tabindex", "-1");
    (first || panel).focus({ preventScroll: true });
}

function dialogClosed(panel)
{
    var was = openDialogs.filter(function (d) { return d.panel === panel; })[0];
    if (!was) return;
    openDialogs = openDialogs.filter(function (d) { return d !== was; });
    var lost = !document.activeElement || document.activeElement === document.body || panel.contains(document.activeElement) || !document.activeElement.getClientRects().length;
    if (!lost) return;
    var back = was.back && was.back !== document.body && document.contains(was.back) ? was.back : null;
    /* Opened from an address, not a button: the page under it (scripts/index.js windowArrived). */
    if (!back) back = $("[role='main']").filter(function () { return this.getClientRects().length > 0; })[0];
    if (back) back.focus({ preventScroll: true });
}

function topDialog()
{
    /* One whose page went away while it was open doesn't count. */
    openDialogs = openDialogs.filter(function (d) { return document.contains(d.panel) && d.panel.getClientRects().length; });
    return openDialogs[openDialogs.length - 1] || null;
}

document.addEventListener("keydown", function (e) {
    if (e.key !== "Tab" && e.key !== "Escape") return;
    var top = topDialog();
    if (!top || e.defaultPrevented) return;
    var at = document.activeElement;
    if (e.key === "Escape") {
        if (!top.close || $(e.target).closest(".minicolors, #topbox.is-signin-again").length) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        top.close();
        return;
    }
    /* A panel beside the page, not over it: the keyboard may go from one to the other. */
    if (top.panel.getAttribute("aria-modal") === "false") return;
    /* Pickers that sit outside the window but belong to it. */
    if (at && !top.panel.contains(at) && $(at).closest(".tox, .imgpick, #alertbox, #topbox.is-signin-again").length) return;
    var stops = $(top.panel).find("a[href], button, input, select, textarea, summary, [tabindex]").filter(function () {
        return !this.disabled && this.tabIndex >= 0 && this.getClientRects().length > 0 && getComputedStyle(this).visibility !== "hidden";
    });
    var i = stops.index(at);
    var inside = top.panel.contains(at);
    if (inside && at !== top.panel && !(e.shiftKey ? i === 0 : i === stops.length - 1)) return;
    if (inside && at === top.panel && !e.shiftKey && stops.length) return;
    e.preventDefault();
    var next = stops[e.shiftKey ? stops.length - 1 : 0];
    if (next) next.focus();
});
