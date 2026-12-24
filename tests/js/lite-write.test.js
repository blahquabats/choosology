/** Lite's writing pages (lite/write.js): counting words, pasting, and holding a screen's name. */
const { countWords, pasteHtml, setUpRename, HOLD_MS } = require("../../lite/write.js");

test("words are counted as the server counts them", () => {
  expect(countWords("")).toBe(0);
  expect(countWords(" \u00a0\n")).toBe(0);
  expect(countWords("Wet\u00a0oars, again.\nTwice")).toBe(4);
});

test("pasted text arrives without markup, in paragraphs", () => {
  expect(pasteHtml("one <b> & two")).toBe("one &lt;b&gt; &amp; two");
  expect(pasteHtml("One\r\nline\r\n\r\n\r\nTwo\n")).toBe("<p>One<br>line</p><p>Two</p>");
});

describe("holding a screen's name", () => {
  let row;
  const press = (type, x = 5, y = 5) => {
    const e = new MouseEvent(type, { bubbles: true, cancelable: true, clientX: x, clientY: y, button: 0 });
    row.querySelector("b").dispatchEvent(e);
    return e;
  };
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML = `<div class="write-panel"><ul><li><a class="write-row" data-screen="12" href="#x"><b class="write-name">The boat</b></a></li></ul></div>
      <p id="rename_tip" hidden></p>
      <template id="rename_form"><form><input type="hidden" name="screen"><input name="name"><button type="button" data-cancel>Cancel</button></form></template>`;
    setUpRename(document);
    row = document.querySelector(".write-row");
  });
  afterEach(() => jest.useRealTimers());

  test("opens a box with its name, and the click that ends the press goes nowhere", () => {
    press("pointerdown");
    jest.advanceTimersByTime(HOLD_MS);
    const form = document.querySelector("li form");
    expect(form.querySelector("[name=screen]").value).toBe("12");
    expect(form.querySelector("[name=name]").value).toBe("The boat");
    expect(row.hidden).toBe(true);
    expect(press("click").defaultPrevented).toBe(true);
    form.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));
    expect(document.querySelector("li form")).toBeNull();
    expect(row.hidden).toBe(false);
    press("pointerdown");
    press("pointerup");
    expect(press("click").defaultPrevented).toBe(false);
  });

  test("scrolling or a short press doesn't", () => {
    press("pointerdown");
    press("pointermove", 5, 40);
    jest.advanceTimersByTime(HOLD_MS * 2);
    press("pointerdown");
    jest.advanceTimersByTime(HOLD_MS / 2);
    press("pointerup");
    jest.advanceTimersByTime(HOLD_MS);
    expect(document.querySelector("li form")).toBeNull();
  });

  test("the tip only shows where it works", () => expect(document.getElementById("rename_tip").hidden).toBe(false));
});
