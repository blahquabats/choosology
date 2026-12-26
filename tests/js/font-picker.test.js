/**
 * @jest-environment jsdom
 */
/* The font list shows each font in itself; the hidden select keeps the choice (ChoosologyPanels.fontPicker). */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

describe("font picker", () => {
  const el = (id) => document.getElementById(id);
  const list = () => el("as_font_list");
  const press = (key) => {
    const e = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true });
    document.activeElement.dispatchEvent(e);
    return e;
  };
  let changed;

  beforeAll(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    window.eval(read("scripts/editor-panels.js"));
  });

  beforeEach(() => {
    document.body.innerHTML = `<label for="as_font">Font</label><select id="as_font">
      <optgroup label="Site"><option value="trebuchet" data-stack="Trebuchet MS">Trebuchet MS</option><option value="georgia" data-stack="Georgia" selected>Georgia</option></optgroup>
      <optgroup label="Symbol" data-sample="abc"><option value="wingdings" data-stack="Wingdings">Wingdings</option></optgroup></select>`;
    changed = jest.fn();
    el("as_font").addEventListener("change", changed);
    window.$("#as_font").on("change", changed);
    window.ChoosologyPanels.fontPicker(el("as_font"));
  });

  test("names are in their own font, except the ones nobody could read", () => {
    const options = [...list().querySelectorAll("[role=option]")];
    expect(options[0].firstChild.style.fontFamily).toContain("Trebuchet MS");
    expect(options[2].firstChild.style.fontFamily).toBe("");
    expect(options[2].lastChild.style.fontFamily).toBe("Wingdings");
    expect(el("as_font").hidden).toBe(true);
    expect(el("as_font_button").textContent).toBe("Georgia");
    expect(document.querySelector("label").htmlFor).toBe("as_font_button");
  });

  test("by keyboard: opens at the chosen one, picks, gives the button back", () => {
    el("as_font_button").focus();
    press("ArrowDown");
    expect(document.activeElement).toBe(list());
    expect(list().getAttribute("aria-activedescendant")).toBe("as_font_list_georgia");
    press("t");
    expect(list().getAttribute("aria-activedescendant")).toBe("as_font_list_trebuchet");
    press("End");
    press("Enter");
    expect(el("as_font").value).toBe("wingdings");
    expect(changed).toHaveBeenCalledTimes(1);
    expect(document.activeElement).toBe(el("as_font_button"));
    expect(list().hidden).toBe(true);
  });

  test("Escape closes only the list and changes nothing", () => {
    const heard = jest.fn();
    document.addEventListener("keydown", heard);
    el("as_font_button").click();
    press("Home");
    press("Escape");
    document.removeEventListener("keydown", heard);
    expect(heard).not.toHaveBeenCalled();
    expect(list().hidden).toBe(true);
    expect(el("as_font").value).toBe("georgia");
    expect(changed).not.toHaveBeenCalled();
  });

  test("by mouse", () => {
    el("as_font_button").click();
    el("as_font_list_trebuchet").querySelector("span").click();
    expect(el("as_font").value).toBe("trebuchet");
    expect(el("as_font_list_trebuchet").getAttribute("aria-selected")).toBe("true");
  });
});
