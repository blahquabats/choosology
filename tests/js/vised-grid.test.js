/**
 * Graph editor grid: screen cards are exactly three 57px squares wide, and a
 * "Snap to grid" checkbox lines dragged and new cards up with the squares.
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const setup = read("vised/setup.js");
const vised = read("vised/vised.js");
const page = read("vised.php");

describe("Starting structures", () => {
  test("are offered only while there is just the starting screen, and never flash up while loading", () => {
    expect(page).toMatch(/id='vised_structure'[^\n]* hidden>/);
    expect(read("style/choosology.css")).toMatch(/\.vised-structure\[hidden\]\s*\{\s*display: none;/);
    document.body.innerHTML = "<span id='vised_structure' hidden><select id='vised_structure_select'><option value=''></option><option value='quick'></option></select><span id='vised_structure_add'></span></span>";
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    const from = vised.indexOf("function visedRefreshStructurePicker(");
    const refresh = new Function("$", vised.slice(from, vised.indexOf("\n    }\n", from) + 7) + "return visedRefreshStructurePicker;")(window.$);
    const hidden = (screens) => { refresh({ screens }); return document.getElementById("vised_structure").hidden; };
    expect([1, 2, 7, 1].map(hidden)).toEqual([false, true, true, false]);
    expect(document.getElementById("vised_structure_add").getAttribute("aria-disabled")).toBe("true");
    document.getElementById("vised_structure_select").value = "quick";
    hidden(1);
    expect(document.getElementById("vised_structure_add").getAttribute("aria-disabled")).toBe("false");
  });
});

describe("Visual editor grid", () => {
  test("cards fill three squares line to line (168px + 2px border = 3 * 57 - 1)", () => {
    expect(setup).toContain("var VISED_GRID = 57;");
    expect(setup).toContain("var VISED_CARD_W = 3 * VISED_GRID - 3;");
    expect(3 * 57 - 3 + 2).toBe(3 * 57 - 1);
    // no card part keeps the old 184px width
    expect(setup).not.toMatch(/width:\s*184/);
    expect(vised).not.toMatch(/width:\s*184|\|\|\s*184|,\s*176,/);
    expect(vised).toContain("VISED_CARD_W - 8, config.to_color");
  });

  test("the snap point lands a card inside whole cells", () => {
    const fn = setup.slice(setup.indexOf("function visedSnapPoint("), setup.indexOf("}\n", setup.indexOf("function visedSnapPoint(")) + 2);
    const visedSnapPoint = new Function("VISED_GRID", "visedGridOffsetX", "visedGridOffsetY", fn + "; return visedSnapPoint;")(57, 35, 33);
    const p = visedSnapPoint(300, 205);
    expect((p.x - 2 - 35) % 57).toBe(0);
    expect((p.y - 2 - 33) % 57).toBe(0);
    expect(visedSnapPoint(37, 149)).toEqual({ x: 37, y: 149 });
  });

  test("both toolbars carry the checkbox, remembered per browser, and it drives dragging and new screens", () => {
    expect(page.match(/<input type='checkbox' id='vised_snap'>/g)).toHaveLength(2);
    expect(vised).toContain('localStorage.getItem(VISED_SNAP_KEY) === "1"');
    expect(vised).toMatch(/dragBoundFunc\(function \(pos\) \{\n\s*if \(!visedSnapOn\) return pos;/);
    expect(vised).toMatch(/var newcoords = nextSlot\(box1\);\n\s*if \(visedSnapOn\)/);
  });
});

describe("Leaving the editor", () => {
  test("every handler and drawing surface it adds outside its window is cleared", () => {
    // Anything on the document or window needs a name, so the next visit (or leaving) can clear it.
    expect(vised).not.toMatch(/\$\((document|window)\)\.on\("[a-z]+"/);
    const names = [...vised.matchAll(/\$\((?:document|window)\)(?:\.off\("[^"]*"\))?\.on\("([a-z]+\.\w+)"/g)].map((m) => m[1]);
    expect(names.length).toBeGreaterThan(8);
    const from = vised.indexOf("window.visedTeardown = function");
    const teardown = vised.slice(from, vised.indexOf("\n    };\n", from));
    names.forEach((n) => expect(teardown).toContain(n));
    expect(teardown).toContain("stage.destroy()");
    expect(setup.indexOf("window.visedTeardown()")).toBeLessThan(setup.indexOf("new Konva.Stage("));
    expect(read("scripts/index.js")).toMatch(/window\.visedTeardown\(\);\s*\$\(hideconf\.show\)\.html\(/);
  });

  test("a new screen without a name is sent without one: the server gives it its number", () => {
    expect(vised).toContain('boxgroups[name].title = /^box_/.test(name) ? title : given;');
  });

  test("the graph is sent as JSON, which has no limit on the number of fields", () => {
    const from = vised.indexOf("function sendGraph(");
    const post = vised.slice(from, vised.indexOf("\n    }\n", from));
    expect(post).toContain('contentType: "application/json');
    expect(post).toContain("JSON.stringify({ advid: advid, boxes: adventureBoxPayload() })");
    expect(vised.match(/vised\/saveadv\.php/g)).toHaveLength(1);
  });
});
