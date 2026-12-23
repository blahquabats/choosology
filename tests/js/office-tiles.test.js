/**
 * Shop and Inventory tiles are one size: nothing in a tile may grow with its text.
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const css = read("style/choosology.css");
const js = read("scripts/office.js");
const rule = (sel) => (css.match(new RegExp("(?:^|\\n)" + sel.replace(/\./g, "\\.") + "\\n\\{([^}]*)\\}")) || [])[1] || "";

describe("Shop and Inventory tiles", () => {
  const render = js.slice(js.indexOf("function renderShopOrInventory("), js.indexOf("function firstFreePedestal("));

  test("text, slot line, buttons and picture have fixed heights", () => {
    expect(rule(".ms-room-tile-text")).toMatch(/height: 5em;[\s\S]*overflow: hidden;/);
    expect(rule(".ms-room-tile-text")).toContain("-webkit-line-clamp: 4;");
    expect(rule(".ms-room-tile-slot")).toMatch(/height: 1\.25em;[\s\S]*white-space: nowrap;/);
    expect(rule(".ms-room-tile-actions")).toContain("height: 2.1rem;");
    expect(rule(".ms-room-tile-pic")).toContain("aspect-ratio: 4 / 3;");
  });

  test("a requirement sits on the picture, and trinkets keep a blank slot line", () => {
    expect(rule(".ms-room-tile-req")).toContain("position: absolute;");
    expect(render.indexOf("ms-room-tile-req")).toBeLessThan(render.indexOf("ms-room-tile-meta"));
    expect(render).toMatch(/ms-room-tile-slot">' \+\s*\(item\.kind === "decor" \?/);
  });
});
