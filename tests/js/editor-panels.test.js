/**
 * Shared editor-panel logic (scripts/editor-panels.js): the checks that stop
 * a save, the Save button's wording, "Automatic" colours, the picker filter.
 */
const P = require("../../scripts/editor-panels.js");
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");
require("./helpers/i18n")(["common", "editor"]);

describe("Editor panels", () => {
  test("Save says when it publishes or unpublishes", () => {
    expect(P.saveLabel("none", "none")).toBe("Save");
    expect(P.saveLabel("none", "public")).toBe("Save and publish");
    expect(P.saveLabel("private", "public")).toBe("Save and publish");
    expect(P.saveLabel("public", "private")).toBe("Save and unpublish");
    expect(P.saveLabel("restricted", "none")).toBe("Save and unpublish");
    expect(P.saveLabel("restricted", "restricted")).toBe("Save");
    expect(P.saveLabel("public", "public")).toBe("Save");
  });

  test("settings need a title, and a starting screen once shared", () => {
    expect(P.settingsProblems({ title: "A", avail: "none", begin: "" })).toEqual([]);
    expect(P.settingsProblems({ title: "  ", avail: "none", begin: "" }).map((p) => p.field)).toEqual(["title"]);
    expect(P.settingsProblems({ title: "A", avail: "private", begin: "" }).map((p) => p.field)).toEqual(["begin"]);
    expect(P.settingsProblems({ title: "A", avail: "public", begin: "12", labels_stated: "all" })).toEqual([]);
    expect(P.settingsProblems({ title: "A", avail: "public", begin: "12", labels_stated: "" }).map((p) => p.field)).toEqual(["labels"]);
    expect(P.settingsProblems({ title: "A", avail: "private", begin: "12", labels_stated: "" })).toEqual([]);
  });

  test("a screen needs a label and words in every choice", () => {
    const ok = P.screenProblems({ label: "Start", choices: { choice1: "<p>Go</p>" } });
    expect(ok.count).toBe(0);
    const bad = P.screenProblems({ label: " ", choices: { choice1: "<p>&nbsp;</p>", choice2: "<b>x</b>" } });
    expect(bad.count).toBe(2);
    expect(bad.label).toBeTruthy();
    expect(Object.keys(bad.choices)).toEqual(["choice1"]);
  });

  test("Automatic colours match font-options.php", () => {
    expect(P.readableColor("#000000", "#ccddff")).toBe("#000000");
    expect(P.readableColor("#3333ff", "#ffffff")).toBe("#3333ff");
    expect(P.readableColor("", "#ccddff")).toBe("");
    expect(P.readableColor("#000000", "#1f2a3c")).toBe("#e4e5e8");
    expect(P.readableColor("#eeeeee", "#ffffff")).toBe("#000000");
    expect(P.readableColor("rgb(1,2,3)", "#000")).toBe("rgb(1,2,3)");
  });

  test("the picker filters by search text and tag", () => {
    const items = [
      { id: 1, title: "Dark alley", filename: "alley.png", cat: "scenes", tags: ["night"] },
      { id: 2, title: "Beaker", filename: "beaker.jpg", cat: "props", tags: [] },
    ];
    expect(P.filterImages(items, "ALLEY", "").map((i) => i.id)).toEqual([1]);
    expect(P.filterImages(items, "", "props").map((i) => i.id)).toEqual([2]);
    expect(P.filterImages(items, "", "night").map((i) => i.id)).toEqual([1]);
    expect(P.filterImages(items, "zzz", "")).toEqual([]);
    expect(P.filterImages(null, "", "")).toEqual([]);
  });

  test("closing either panel goes through its guarded close", () => {
    const vised = read("vised/vised.js");
    expect(vised).toContain("ChoosologyAdvSettings.requestClose()");
    expect(vised).toContain("ChoosologyScreenEditor.init()");
    const settings = read("scripts/adv-settings.js");
    expect(settings).toContain('root.i18n.t("editor.settings.close_unsaved")');
    expect(window.i18n.t("editor.settings.close_unsaved")).toContain("Close without saving?");
    expect(settings).toMatch(/if \(e\.key === "Enter"\) \{\s*e\.preventDefault\(\);\s*\}/);
    const editor = read("scripts/screen-editor.js");
    expect(editor).toContain('root.i18n.t("editor.screen.close_unsaved")');
    expect(window.i18n.t("editor.screen.close_unsaved")).toContain("could not be saved");
    expect(editor).toContain("P.screenProblems(latest).count");
  });

  test("the picker's Escape never reaches the panel underneath", () => {
    const src = read("scripts/editor-panels.js");
    expect(src).toContain('root.addEventListener("keydown", onKey, true)');
    expect(src).toContain("stopImmediatePropagation");
  });
});
