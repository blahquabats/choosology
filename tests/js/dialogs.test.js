/**
 * @jest-environment jsdom
 */
/* Windows that open over the page keep the keyboard, and give it back (scripts/dialogs.js). */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

describe("dialogs", () => {
  const press = (key, more = {}) => {
    const e = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...more });
    document.activeElement.dispatchEvent(e);
    return e;
  };
  const el = (id) => document.getElementById(id);

  beforeAll(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    Element.prototype.getClientRects = function () { return this.closest("[hidden]") ? [] : [{}]; };
    window.eval(read("scripts/dialogs.js"));
  });

  beforeEach(() => {
    document.body.innerHTML = `
      <button id="opener">Open</button>
      <div id="one" role="dialog"><button id="a">A</button><input id="b"><button id="c">C</button></div>
      <div id="two" role="dialog"><button id="d">D</button></div>`;
    el("opener").focus();
  });

  afterEach(() => { window.dialogClosed(el("one")); window.dialogClosed(el("two")); });

  test("opening moves the keyboard in, closing gives it back", () => {
    window.dialogOpened(el("one"), () => {});
    expect(document.activeElement).toBe(el("one"));
    window.dialogClosed(el("one"));
    expect(document.activeElement).toBe(el("opener"));
  });

  test("a panel beside the page lets the keyboard out, and Escape still closes it", () => {
    const close = jest.fn();
    el("one").setAttribute("aria-modal", "false");
    window.dialogOpened(el("one"), close);
    el("c").focus();
    expect(press("Tab").defaultPrevented).toBe(false);
    el("opener").focus();
    expect(press("Tab").defaultPrevented).toBe(false);
    press("Escape");
    expect(close).toHaveBeenCalledTimes(1);
  });

  test("closing leaves the keyboard alone when it already went somewhere else", () => {
    window.dialogOpened(el("one"), () => {});
    el("d").focus();
    window.dialogClosed(el("one"));
    expect(document.activeElement).toBe(el("d"));
  });

  test("Tab goes round inside, both ways", () => {
    window.dialogOpened(el("one"), () => {}, el("c"));
    expect(document.activeElement).toBe(el("c"));
    press("Tab");
    expect(document.activeElement).toBe(el("a"));
    press("Tab", { shiftKey: true });
    expect(document.activeElement).toBe(el("c"));
    el("b").focus();
    expect(press("Tab").defaultPrevented).toBe(false);
  });

  test("Escape closes only the top one, and nothing else hears it", () => {
    const heard = jest.fn();
    const closed = [];
    document.addEventListener("keydown", heard);
    window.dialogOpened(el("one"), () => { closed.push("one"); window.dialogClosed(el("one")); });
    window.dialogOpened(el("two"), () => { closed.push("two"); window.dialogClosed(el("two")); });
    press("Escape");
    expect(closed).toEqual(["two"]);
    expect(document.activeElement).toBe(el("one"));
    press("Escape");
    expect(closed).toEqual(["two", "one"]);
    expect(document.activeElement).toBe(el("opener"));
    expect(heard).not.toHaveBeenCalled();
    press("Escape");
    expect(heard).toHaveBeenCalledTimes(1);
    document.removeEventListener("keydown", heard);
  });

  test("a window whose page went away no longer holds the keyboard", () => {
    const close = jest.fn();
    window.dialogOpened(el("one"), close);
    el("one").hidden = true;
    el("opener").focus();
    press("Escape");
    expect(close).not.toHaveBeenCalled();
    expect(press("Tab").defaultPrevented).toBe(false);
  });
});
