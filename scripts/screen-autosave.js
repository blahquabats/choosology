/**
 * Autosave timing for the screen editor.
 *
 * Saves a few seconds after typing stops, and at least every maxWaitMs while
 * changes keep coming. One save runs at a time; changes made during a save
 * are saved right after it. The page supplies snapshot() (the current state
 * as a string) and save(state, reason, done), where done(ok, retry) reports
 * the result: retry=true schedules another try (a network error), false waits
 * for the next change (a check the author has to fix, like an empty label).
 * hold() may answer with a promise (a picture still uploading): the save waits for it.
 */
(function (root, factory) {
    var api = factory();
    if (typeof module === "object" && module.exports) {
        module.exports = api;
    } else {
        root.ChoosologyAutosave = api;
    }
})(typeof self !== "undefined" ? self : this, function () {
    function create(opts) {
        var idleMs = opts.idleMs || 4000;
        var maxWaitMs = opts.maxWaitMs || 30000;
        var setT = opts.setTimeout || function (fn, ms) { return setTimeout(fn, ms); };
        var clearT = opts.clearTimeout || function (t) { clearTimeout(t); };
        var now = opts.now || function () { return Date.now(); };
        var onState = opts.onState || function () {};
        var snapshot = opts.snapshot;
        var save = opts.save;

        var saved = snapshot();
        var timer = null;
        var firstChange = 0;
        var inFlight = false;
        var again = false;
        var waiters = [];
        var stopped = false;

        function isDirty() {
            return snapshot() !== saved;
        }

        function clearTimer() {
            if (timer !== null) {
                clearT(timer);
                timer = null;
            }
        }

        function changed() {
            if (stopped) return;
            if (inFlight) {
                again = true;
                return;
            }
            if (!isDirty()) {
                clearTimer();
                firstChange = 0;
                onState("saved");
                return;
            }
            var t = now();
            if (!firstChange) firstChange = t;
            var wait = Math.max(0, Math.min(idleMs, firstChange + maxWaitMs - t));
            clearTimer();
            timer = setT(function () { run("auto"); }, wait);
            onState("dirty");
        }

        function finish(ok) {
            var list = waiters;
            waiters = [];
            for (var i = 0; i < list.length; i++) {
                list[i](ok);
            }
        }

        function run(reason) {
            timer = null;
            if (stopped) return;
            if (inFlight) {
                again = true;
                return;
            }
            var wait = opts.hold ? opts.hold() : null;
            if (wait) {
                inFlight = true;
                var go = function () {
                    inFlight = false;
                    again = false;
                    if (stopped) finish(false);
                    else run(reason);
                };
                wait.then(go, go);
                return;
            }
            var state = snapshot();
            if (reason === "auto" && state === saved) {
                firstChange = 0;
                onState("saved");
                finish(true);
                return;
            }
            inFlight = true;
            firstChange = 0;
            onState("saving");
            save(state, reason, function (ok, retry) {
                inFlight = false;
                if (ok) saved = state;
                if (stopped) {
                    finish(ok);
                    return;
                }
                if (!ok) {
                    onState("error");
                    if (retry) {
                        clearTimer();
                        timer = setT(function () { run("auto"); }, maxWaitMs);
                    }
                    again = false;
                    finish(false);
                    return;
                }
                if (again || isDirty()) {
                    again = false;
                    if (waiters.length) {
                        run(reason);
                        return;
                    }
                    changed();
                    return;
                }
                onState("saved");
                finish(true);
            });
        }

        /* Save now (Ctrl+S, the Save button, closing the editor). */
        function flush(done) {
            if (typeof done === "function") waiters.push(done);
            clearTimer();
            if (inFlight) {
                again = true;
                return;
            }
            run("manual");
        }

        /* Save only if something changed; done(true) at once otherwise. */
        function flushIfDirty(done) {
            if (!isDirty() && !inFlight) {
                if (typeof done === "function") done(true);
                return;
            }
            flush(done);
        }

        function stop() {
            stopped = true;
            clearTimer();
        }

        return {
            changed: changed,
            flush: flush,
            flushIfDirty: flushIfDirty,
            isDirty: isDirty,
            isSaving: function () { return inFlight; },
            stop: stop
        };
    }

    return { create: create };
});
