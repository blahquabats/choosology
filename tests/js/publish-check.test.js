/**
 * The warning shown when publishing an experiment in which the publish check
 * found something (scripts/publish-check.js, opened by scripts/adv-settings.js).
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const src = read("scripts/publish-check.js");
const settings = read("scripts/adv-settings.js");
const catalog = JSON.parse(read("lang/en/editor.json"));
const text = (k) => catalog["editor.publish_check." + k].message;

function load() {
  const win = {
    i18n: {
      t: (key, params) => catalog[key].message.replace(/\{(\w+)\}/g, (m, n) => (params && n in params ? params[n] : m)),
    },
  };
  new Function("window", src)(win);
  return win.ChoosologyPublishCheck;
}

describe("Empty screens on the graph", () => {
  const panels = require("../../scripts/editor-panels.js");
  const vised = read("vised/vised.js");

  test("empty means no words and no picture", () => {
    ["", null, "<p>&nbsp;</p>", "<p><br></p>", "&lt;p&gt;&amp;nbsp;&lt;/p&gt;", " \u200b "].forEach((h) => expect(panels.screenIsEmpty(h)).toBe(true));
    ["<p>Hi</p>", '<p><img src="a.png"></p>', '&lt;img src="a.png"&gt;', "0", "&copy;"].forEach((h) => expect(panels.screenIsEmpty(h)).toBe(false));
  });

  test("their cards are grey, repainted whenever the counts refresh", () => {
    expect(vised).toContain("boxes[k].fill(empty ? config.box_color_empty : config.box_color);");
    expect(vised).toMatch(/function visedRefreshStats\(\) \{\s*visedPaintEmptyScreens\(\);/);
    expect(read("vised/config.js")).toContain("box_color_empty:");
  });
});

describe("Publish check warning", () => {
  const check = load();

  test("says where a word was found", () => {
    expect(check.placesText({ places: [{ field: "title" }, { field: "screen", id: 5, name: "Cellar" }, { field: "screen", id: 6, name: "" }] }))
      .toBe([text("place_title"), text("place_screen").replace("{name}", "Cellar"), text("place_screen_unnamed").replace("{id}", "6")].join(", "));
  });

  test("offers the Mature themes flag only where it helps", () => {
    expect(check.offersMature([{ category: "slur" }])).toBe(false);
    expect(check.offersMature([{ category: "slur" }, { category: "strong" }])).toBe(true);
    expect(check.offersMature([{ category: "sexual" }])).toBe(true);
    expect(check.offersMature([{ category: "empty" }])).toBe(false);
  });

  test("author text is only ever set as text", () => {
    expect(src).toContain(".text(item.word)");
    expect(src).toContain('.text(T("editor.publish_check.where", { n: item.count, places: placesText(item) }))');
    expect(src).not.toContain(".html(");
  });

  test("settings show it, and Publish anyway sends back the fingerprint", () => {
    expect(settings).toContain("if (res && res.check) {");
    expect(settings).toContain('save(String(check.fingerprint || ""));');
    expect(settings).toContain("data.check_ack = checkAck;");
    expect(settings).toContain('$("#as_save").on("click", function () { save(); });');
    expect(settings).toContain("root.ChoosologyPublishCheck.back();");
    expect(read("vised.php").indexOf("scripts/publish-check.js")).toBeLessThan(read("vised.php").indexOf("scripts/adv-settings.js"));
    expect(read("vised/advsettings.php")).toContain('id="as_check" role="alertdialog"');
  });

  test("the admin review card lists what was found", () => {
    expect(read("scripts/restricted.js")).toContain("(adv.publish_check || []).forEach(");
  });
});
