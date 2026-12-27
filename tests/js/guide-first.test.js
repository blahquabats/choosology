/**
 * The Lab guide and the Clipboard both open by themselves: the guide goes first
 * (scripts/guide.js, scripts/clipboard.js).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");

describe("the Lab guide before the Clipboard", () => {
  let sent, asked;
  beforeEach(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    document.body.innerHTML = "";
    window.CHOOSOLOGY_GUIDE = 1;
    window.CHOOSOLOGY_FIRST_LOGIN = 0;
    window.CHOOSOLOGY_GUIDE_FEATURES = ["first_login", "try_writing", "graph_editor", "screen_editor"];
    asked = [];
    sent = [];
    window.jQuery.ajax = (o) => { asked.push(JSON.parse(o.data)); const d = window.jQuery.Deferred(); sent.push(d); return d; };
    window.eval(read("scripts/guide.js"));
  });
  const tick = () => new Promise((r) => setTimeout(r, 20)); /* $.when() answers a moment later */
  afterEach(() => { window.jQuery(window).off("hashchange.guide"); window.CHOOSOLOGY_FIRST_LOGIN = 0; window.location.hash = ""; });
  const speaks = { ok: 1, offer: { html: "<div id='guide_panel' data-feature='first_login'></div>" } };

  test("nothing asked: decided at once, and quiet", () => {
    const decided = jest.fn();
    window.ChoosologyGuide.whenDecided(decided);
    expect(decided).toHaveBeenCalledWith(false);
  });

  test("waits for the answer, then says whether the guide is speaking", async () => {
    const decided = jest.fn();
    window.ChoosologyGuide.signal("first_login");
    window.ChoosologyGuide.whenDecided(decided);
    expect(decided).not.toHaveBeenCalled();
    sent[0].resolve(speaks);
    await tick();
    expect(decided).toHaveBeenCalledTimes(1);
    expect(decided).toHaveBeenCalledWith(true);
  });

  test("a second question asked meanwhile is waited for too; a failed one doesn't hold things up", async () => {
    const decided = jest.fn();
    window.ChoosologyGuide.signal("first_login");
    window.ChoosologyGuide.whenDecided(decided);
    window.ChoosologyGuide.signal("graph_editor");
    sent[0].resolve({ ok: 1, offer: null });
    await tick();
    expect(decided).not.toHaveBeenCalled();
    sent[1].reject();
    await tick();
    expect(decided).toHaveBeenCalledWith(false);
  });

  const panel = (feature, highlight) => ({ ok: 1, offer: { html: `<div id='guide_panel' data-feature='${feature}' data-highlight='${highlight || ""}'></div>` } });
  const speaking = () => (document.getElementById("guide_panel") || { dataset: {} }).dataset.feature;

  test("a tip takes the tour's place while its panel is open, then the tour goes on", () => {
    window.ChoosologyGuide.signal("try_writing");
    sent[0].resolve(panel("try_writing"));
    window.ChoosologyGuide.signal("screen_editor");
    sent[1].resolve(panel("screen_editor"));
    expect(speaking()).toBe("screen_editor");
    window.ChoosologyGuide.resume("screen_editor");
    expect(speaking()).toBeUndefined();
    sent[2].resolve(panel("try_writing"));
    expect(speaking()).toBe("try_writing");
    window.ChoosologyGuide.resume("screen_editor");
    expect(sent.length).toBe(3);
  });

  test("a feature with nothing to say is asked about once a page", () => {
    window.ChoosologyGuide.signal("screen_editor");
    sent[0].resolve({ ok: 1, offer: null });
    window.ChoosologyGuide.signal("screen_editor");
    expect(sent.length).toBe(1);
  });

  test("points at the first card, also when the graph is drawn later, and stops on leaving", () => {
    window.visedGlowStart = undefined;
    window.ChoosologyGuide.signal("try_writing");
    sent[0].resolve(panel("try_writing", "start_card"));
    window.visedGlowStart = jest.fn();
    window.jQuery(document).trigger("choosology:vised-screens");
    expect(window.visedGlowStart).toHaveBeenLastCalledWith(true);
    window.location.hash = "#/browse";
    window.jQuery(window).trigger("hashchange");
    expect(window.visedGlowStart).toHaveBeenLastCalledWith(false);
    expect(speaking()).toBeUndefined();
  });

  test("a new member's tour waits for Home, and so does the Clipboard", async () => {
    window.CHOOSOLOGY_FIRST_LOGIN = 1;
    window.location.hash = "#/edit/12";
    await tick();
    expect(sent.length).toBe(0);
    const decided = jest.fn();
    window.ChoosologyGuide.whenDecided(decided);
    expect(decided).toHaveBeenCalledWith(true);
    window.location.hash = "#/home";
    await tick();
    await tick();
    expect(sent.length).toBe(1);
    sent[0].resolve({ ok: 1, offer: null });
    window.ChoosologyGuide.whenDecided(decided);
    await tick();
    expect(decided).toHaveBeenLastCalledWith(false);
  });

  test("the next step takes the focus from the button that was pressed; one that comes by itself doesn't", () => {
    const step = (text) => ({ ok: 1, offer: { html: `<div id='guide_panel' data-interaction='t'><p class='guide-text'>${text}</p><button data-guide-choice='next'>Next</button></div>` } });
    window.ChoosologyGuide.signal("first_login");
    sent[0].resolve(step("One"));
    expect(document.activeElement).toBe(document.body);
    document.querySelector("[data-guide-choice]").focus();
    document.querySelector("[data-guide-choice]").click();
    sent[1].resolve(step("Two"));
    expect(document.activeElement.textContent).toBe("Two");
  });

  test("a page is asked about only if something is written for it, and its tip goes when you leave", async () => {
    window.CHOOSOLOGY_GUIDE_FEATURES = ["browse"];
    window.location.hash = "#/news";
    await tick(); await tick();
    expect(sent.length).toBe(0);
    window.location.hash = "#/browse/newest";
    await tick(); await tick();
    expect(asked.map((a) => a.feature)).toEqual(["browse"]);
    sent[0].resolve(panel("browse"));
    expect(speaking()).toBe("browse");
    window.location.hash = "#/news";
    await tick(); await tick();
    expect(speaking()).toBeUndefined();
  });

  test("with no tour left, the editor asks about the story, each time its screen editor shuts", async () => {
    window.CHOOSOLOGY_GUIDE_FEATURES = ["story_first_screen"];
    window.location.hash = "#/edit/42";
    window.ChoosologyGuide.signal("graph_editor");
    expect(asked).toEqual([{ action: "signal", feature: "story", id: 42, surface: "classic" }]);
    sent[0].resolve({ ok: 1, offer: null });
    window.ChoosologyGuide.resume("screen_editor");
    await new Promise((r) => setTimeout(r, 750));
    expect(asked.length).toBeGreaterThan(1);
  });

  test("opening the Clipboard answers the tip that points at it", () => {
    document.body.innerHTML = "<button id='clipboard_office_btn' data-guide-target='clipboard'></button>";
    window.CHOOSOLOGY_GUIDE_FEATURES = ["home"];
    window.ChoosologyGuide.signal("home");
    sent[0].resolve({ ok: 1, offer: { html: "<div id='guide_panel' data-feature='home' data-interaction='meet_clipboard' data-highlight='clipboard'><button data-guide-choice='done'></button></div>" } });
    expect(document.querySelector("#clipboard_office_btn").className).toBe("guide-target");
    document.querySelector("#clipboard_office_btn").click();
    expect(asked[1]).toMatchObject({ action: "respond", interaction_key: "meet_clipboard", choice: "done" });
  });

  test("after signing up, the draft is opened once, by the reload", () => {
    const js = read("scripts/index.js");
    const at = js.slice(js.indexOf("if (res.draft_id)"));
    expect(at.slice(0, at.indexOf("choosologyShowLoginReloadSpinner"))).toMatch(/history\.replaceState\(null, "", "#\/edit\/"/);
  });

  test("the Clipboard asks before opening by itself", () => {
    const js = read("scripts/clipboard.js");
    const auto = js.slice(js.indexOf("function maybeAutoOpen"), js.indexOf("window.ChoosologyClipboard ="));
    expect(auto).toMatch(/whenDecided\(function \(speaking\) \{\s*if \(!speaking && shouldAutoOpen\(\)\)/);
  });
});
