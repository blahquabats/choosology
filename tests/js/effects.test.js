/**
 * Classic's window motion (scripts/effects.js).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

describe("windowEffect", () => {
  let el, drawn;
  beforeAll(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    window.eval(read("scripts/effects.js"));
  });
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML = "<div id='w' style='display:none'></div>";
    el = document.getElementById("w");
    el.getClientRects = () => (el.style.display === "none" ? [] : [1]);
    drawn = [];
    el.animate = (frames, o) => { const a = { frames, ms: o.duration, cancel: jest.fn() }; drawn.push(a); return a; };
    window.matchMedia = undefined;
  });
  afterEach(() => jest.useRealTimers());

  test("shows, then says so once, by the clock", () => {
    const done = jest.fn();
    window.windowEffect("#w", true, { effect: "slide", direction: "down", duration: 600 }, done);
    expect(el.style.display).not.toBe("none");
    expect(drawn[0].frames[0]).toEqual({ transform: "translateY(100%)", clipPath: "inset(-20px -20px 100% -20px)" });
    jest.advanceTimersByTime(599);
    expect(done).not.toHaveBeenCalled();
    jest.advanceTimersByTime(1);
    expect(done).toHaveBeenCalledTimes(1);
    expect(drawn[0].cancel).toHaveBeenCalled(); // leaves no transform behind
  });

  test("hides at the end, not before", () => {
    window.windowEffect(el, true, {});
    jest.runAllTimers();
    window.windowEffect(el, false, { effect: "blind", direction: "up", duration: 200 });
    expect(el.style.display).not.toBe("none");
    expect(drawn[1].frames[1].clipPath).toBe("inset(-20px -20px 100% -20px)");
    jest.advanceTimersByTime(200);
    expect(el.style.display).toBe("none");
  });

  test("a new one replaces the one under way, whose ending never comes", () => {
    const hidden = jest.fn();
    window.windowEffect(el, true, {});
    jest.runAllTimers();
    window.windowEffect(el, false, { duration: 600 }, hidden);
    jest.advanceTimersByTime(300);
    window.windowEffect(el, true, { duration: 600 });
    jest.runAllTimers();
    expect(hidden).not.toHaveBeenCalled();
    expect(el.style.display).not.toBe("none");
  });

  test("no motion for people who asked for none", () => {
    window.matchMedia = () => ({ matches: true });
    const done = jest.fn();
    window.windowEffect(el, true, { duration: 600 }, done);
    jest.advanceTimersByTime(0);
    expect(done).toHaveBeenCalled();
    expect(drawn).toHaveLength(0);
  });
});
