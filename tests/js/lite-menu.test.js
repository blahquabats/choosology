/** @jest-environment jsdom */
const fs = require("fs");
const path = require("path");

const src = fs.readFileSync(path.join(__dirname, "../../lite/menu.js"), "utf8");
const settle = () => new Promise((r) => setTimeout(r, 0));
const panel = (step, target) => "<form id='guide_panel' action='/lite/guide.php'" + (target ? " data-highlight='" + target + "'" : "") + "><p>" + step + "</p><button name='choice' value='next'>Next</button></form>";

describe("Choosology 3.1's Help menu", () => {
  let asked, answer;
  const $ = (s) => document.querySelector(s);
  const press = (button) => {
    const e = new Event("submit", { bubbles: true, cancelable: true });
    e.submitter = button;
    button.form.dispatchEvent(e);
    return e;
  };

  beforeEach(() => {
    document.body.innerHTML = "<a data-guide-target='news'>News</a><details id='lite_menu'><summary tabindex='0'>Help</summary>"
      + "<form action='/lite/guide.php'><button name='help' value='write_screen'>Help</button><button type='button' id='lite_about_open'>About...</button></form></details>"
      + "<main id='main' tabindex='-1'><div><h1 class='lite-sr'>Deep down</h1><textarea>typed</textarea></div></main>"
      + "<dialog id='lite_about'><button data-about-close>OK</button></dialog>";
    asked = [];
    window.fetch = (url, o) => { asked.push(Object.fromEntries(o.body)); return Promise.resolve({ json: () => Promise.resolve(answer) }); };
    const d = $("#lite_about");
    d.showModal = () => { d.open = true; };
    d.close = () => { d.open = false; d.dispatchEvent(new Event("close")); };
    window.eval(src);
  });

  test("Help puts the tour on the page and its steps take each other's place; what was typed stays", async () => {
    $("textarea").value = "more";
    $("#lite_menu").open = true;
    answer = { goto: "", html: panel("one") };
    expect(press($("[name=help]")).defaultPrevented).toBe(true);
    await settle();
    expect(asked).toEqual([{ help: "write_screen", panel: "1" }]);
    expect($("#lite_menu").open).toBe(false);
    expect($("#main").firstElementChild.id).toBe("guide_panel");
    expect(document.activeElement.id).toBe("guide_panel");
    answer = { goto: "", html: panel("two", "news") };
    press($("#guide_panel button"));
    await settle();
    expect($("#guide_panel").textContent).toContain("two");
    expect($("[data-guide-target=news]").className).toBe("guide-target");
    answer = { goto: "", html: "" };
    press($("#guide_panel button"));
    await settle();
    expect($("#guide_panel")).toBeNull();
    expect($("[data-guide-target=news]").className).toBe("");
    expect($("textarea").value).toBe("more");
  });

  test("a click elsewhere or Escape shuts the menu; the arrows walk it", () => {
    $("#lite_menu").open = true;
    $("textarea").click();
    expect($("#lite_menu").open).toBe(false);
    const key = (k) => document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: k, bubbles: true }));
    $("summary").focus();
    key("ArrowDown");
    expect(document.activeElement.name).toBe("help");
    key("ArrowDown");
    expect(document.activeElement.id).toBe("lite_about_open");
    key("Escape");
    expect($("#lite_menu").open).toBe(false);
    expect(document.activeElement.tagName).toBe("SUMMARY");
  });

  test("About... opens its window, and closing it goes back to the menu", () => {
    $("#lite_menu").open = true;
    $("#lite_about_open").click();
    expect($("#lite_about").open).toBe(true);
    expect($("#lite_menu").open).toBe(false);
    $("[data-about-close]").click();
    expect($("#lite_about").open).toBe(false);
    expect(document.activeElement.tagName).toBe("SUMMARY");
  });
});
