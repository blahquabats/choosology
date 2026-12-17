/**
 * My Office loads its room once, and signed-in pages don't preload the Experiments list.
 */
const fs = require("fs");
const path = require("path");

const js = fs.readFileSync(path.join(__dirname, "../../scripts/index.js"), "utf8").replace(/\r\n/g, "\n");

describe("My Office loading", () => {
  test("the tabs start with no panel open, so Experiments isn't fetched on every page", () => {
    const init = js.slice(js.indexOf('$( "#tabswindow" ).tabs({'), js.indexOf("beforeLoad"));
    expect(init).toContain("collapsible: true");
    expect(init).toContain("active: false");
  });

  test("opening the room either selects the tab or reloads it, never both", () => {
    const loadTab = js.slice(js.indexOf("function loadTab("), js.indexOf("function choosologyOpenOfficePanel("));
    const open = js.slice(js.indexOf("function choosologyOpenOfficePanel("), js.indexOf("function showMenuOption("));
    expect(loadTab).not.toContain('tabs("load", which)');
    expect(loadTab.match(/choosologyOpenOfficePanel\(tabs, which\)/g)).toHaveLength(2);
    expect(open).toMatch(/if \(tabs\.tabs\("option", "active"\) === which\) \{\n\s*try \{ tabs\.tabs\("load", which\); \}[^\n]*\n\s*\} else \{\n\s*tabs\.tabs\("option", "active", which\);/);
  });
  test("the tab strip is hidden from the start and the room loads as the window slides in", () => {
    const index = fs.readFileSync(path.join(__dirname, "../../index.php"), "utf8");
    expect(index).toContain('<div id="tabswindow" class="ms-room-hub-mode">');
    const show = js.slice(js.indexOf("function showMenuOption("));
    const loadAt = show.indexOf('loadTab(pendingMystuffTab || "office", true);');
    expect(loadAt).toBeGreaterThan(-1);
    expect(loadAt).toBeLessThan(show.indexOf("toshow.show({"));
    expect(show).not.toContain('loadTab("office", true);');
  });
});
