/**
 * How Classic's windows come and go: "blind" (unrolls from an edge) and "slide" (moves in from
 * one), drawn by the browser itself. One at a time per element: a new one replaces the last.
 *
 *   windowEffect(el, true,  { effect: "slide", direction: "down", duration: 600 }, done)   show
 *   windowEffect(el, false, { effect: "blind", direction: "up" }, done)                    hide
 *
 * `direction` is the edge it unrolls from or slides in over. `done` runs once, when it ends, by the
 * clock rather than the drawing, so a page in a hidden tab still gets there.
 */
(function (root) {
    "use strict";

    var FULL = "inset(-20px -20px -20px -20px)"; /* leaves room for the window's shadow */

    /* What the element looks like when it is just gone. */
    function away(effect, direction) {
        /* The side to clip: a blind closes toward its edge, a slide is cut where it leaves the frame. */
        var clip = {
            up: "inset(-20px -20px 100% -20px)",
            down: "inset(100% -20px -20px -20px)",
            left: "inset(-20px 100% -20px -20px)",
            right: "inset(-20px -20px -20px 100%)"
        };
        if (effect !== "slide") {
            return { transform: "none", clipPath: clip[direction] || clip.up };
        }
        var move = { up: "translateY(-100%)", down: "translateY(100%)", left: "translateX(-100%)", right: "translateX(100%)" };
        var opposite = { up: "down", down: "up", left: "right", right: "left" };
        direction = move[direction] ? direction : "left";
        return { transform: move[direction], clipPath: clip[opposite[direction]] };
    }

    function calm() {
        return !!(root.matchMedia && root.matchMedia("(prefers-reduced-motion: reduce)").matches);
    }

    function stop(el) {
        var last = el.__windowEffect;
        if (!last) return;
        root.clearTimeout(last.timer);
        if (last.drawing) last.drawing.cancel();
        el.__windowEffect = null;
    }

    root.windowEffect = function (target, showing, options, done) {
        var $el = root.jQuery(target);
        var el = $el[0];
        if (!el) {
            if (done) done();
            return;
        }
        var o = options || {};
        var ms = calm() ? 0 : (o.duration || 400);
        stop(el);
        if (showing) $el.show();
        var gone = away(o.effect, o.direction);
        var here = { transform: "none", clipPath: FULL };
        var mine = el.__windowEffect = { drawing: null, timer: 0 };
        if (ms && el.animate && $el.is(":visible")) {
            mine.drawing = el.animate(showing ? [gone, here] : [here, gone], { duration: ms, easing: o.easing || "ease-in-out", fill: "both" });
        }
        mine.timer = root.setTimeout(function () {
            if (el.__windowEffect !== mine) return;
            if (!showing) $el.hide();
            stop(el);
            if (done) done();
        }, ms);
    };
})(window);
