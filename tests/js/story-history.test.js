/**
 * Back, Forward and refresh inside a Classic story (scripts/view.js, scripts/routes.js), and a
 * page that learns its member was signed out (scripts/index.js).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");

describe("the reader's place in a story", () => {
  let api, went;
  const open = (screen, from) => { document.getElementById("story_here").dataset.screen = screen; document.getElementById("story_here").dataset.from = from; };
  beforeEach(() => {
    const js = read("scripts/view.js");
    const code = js.slice(js.indexOf("var storyDepth = 0;"), js.indexOf("function goToScreen("));
    document.body.innerHTML = '<div id="viewwindow"><div id="story_here" data-story="5" data-screen="70" data-from="0"></div></div>';
    window.history.replaceState(null, "", "/index.php#/view/5/70");
    went = jest.fn();
    api = new Function("goToScreen", "screenNavBusy", "$", code + "return { rememberStoryStart, rememberStoryStep, previousScreen, followStoryHistory };")(went, false, () => ({ is: () => true }));
    api.rememberStoryStart();
  });

  test("opening one tidies the address and notes the first screen", () => {
    expect(window.location.hash).toBe("#/view/5");
    expect(window.history.state).toEqual({ story: "5", screen: "70", from: "0", depth: 0 });
  });

  test("a choice is a step the browser can undo, under the same address", () => {
    const before = window.history.length;
    api.rememberStoryStep(71, 70);
    expect(window.history.length).toBe(before + 1);
    expect(window.location.hash).toBe("#/view/5");
    expect(window.history.state).toEqual({ story: "5", screen: "71", from: "70", depth: 1 });
  });

  test("Back shows the screen it lands on, without adding a step; the same screen does nothing", () => {
    api.rememberStoryStep(71, 70);
    open("71", "70");
    window.history.replaceState({ story: "5", screen: "70", from: "0", depth: 0 }, "");
    api.followStoryHistory();
    expect(went).toHaveBeenCalledWith("70", "0", true, null, 0);
    open("70", "0");
    api.followStoryHistory();
    expect(went).toHaveBeenCalledTimes(1);
  });

  test("the story's own Previous goes back in the browser when that is the same step", () => {
    const back = jest.spyOn(window.history, "back").mockImplementation(() => {});
    api.rememberStoryStep(71, 70);
    api.previousScreen(70, 71, null);
    expect(back).toHaveBeenCalledTimes(1);
    api.previousScreen(69, 71, null);
    expect(went).toHaveBeenCalledWith(69, 71, 1, null);
    back.mockRestore();
  });

  test("a refresh asks for the same place, and only for the same story", () => {
    const js = read("scripts/routes.js");
    const from = js.indexOf("function storyPlaceParam");
    const place = new Function(js.slice(from, js.indexOf("\n    }\n", from) + 6) + "return storyPlaceParam;")();
    api.rememberStoryStep(71, 70);
    expect(place(5)).toBe("&screen=71&from=70");
    expect(place(6)).toBe("");
    expect(js).toMatch(/#\/view\/:id\/comments[\s\S]*#\/view\/:id\/:screen/);
  });
});

describe("a sign-in that ended while the page was open", () => {
  let signInChanged;
  const xhr = (v) => ({ getResponseHeader: () => v });
  beforeEach(() => {
    const js = read("scripts/index.js");
    const from = js.indexOf("function signInChanged");
    signInChanged = new Function(js.slice(from, js.indexOf("\n}\n", from) + 3) + "return signInChanged;")();
    window.choosologyReload = jest.fn();
    sessionStorage.clear();
    document.body.dataset.loggedIn = "1";
  });
  test("starts the page again, with a note to say why", () => {
    expect(signInChanged(xhr("0"))).toBe(true);
    expect(window.choosologyReload).toHaveBeenCalledTimes(1);
    expect(sessionStorage.getItem("choosology_signed_out")).toBe("1");
  });
  test("does nothing while both agree, or when the answer doesn't say", () => {
    expect(signInChanged(xhr("1"))).toBe(false);
    expect(signInChanged(xhr(null))).toBe(false);
    document.body.removeAttribute("data-logged-in");
    expect(signInChanged(xhr("0"))).toBe(false);
    expect(window.choosologyReload).not.toHaveBeenCalled();
    expect(sessionStorage.getItem("choosology_signed_out")).toBeNull();
  });
  test("someone who signed in in another tab gets the member's page, without the note", () => {
    document.body.removeAttribute("data-logged-in");
    expect(signInChanged(xhr("1"))).toBe(true);
    expect(sessionStorage.getItem("choosology_signed_out")).toBeNull();
  });
});
