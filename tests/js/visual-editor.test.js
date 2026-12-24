/**
 * Guards for the graph editor status pill and icon ring.
 */
const fs = require("fs");
const path = require("path");

describe("Visual editor status pill and icon ring", () => {
  const setup = fs.readFileSync(path.join(__dirname, "../../vised/setup.js"), "utf8");
  const vised = fs.readFileSync(path.join(__dirname, "../../vised/vised.js"), "utf8");

  test("one status pill replaces the NOR CON DIS bar", () => {
    expect(setup).toContain('id: "status_pill"');
    expect(setup).toContain('text: i18n.t("editor.graph.status_ready")');
    expect(setup).toContain('text: i18n.t("editor.graph.cancel")');
    expect(setup).not.toContain('setText("NOR")');
    expect(setup).not.toContain('setText("CON")');
    expect(setup).not.toContain('setText("DIS")');
    expect(setup).not.toContain('id: "topbar"');
    expect(vised).toContain("function statusPillCopy");
    expect(vised).toContain('i18n.t("editor.graph.status_connecting", { title: raw })');
    expect(vised).toContain('i18n.t("editor.graph.status_unlinking", { title: raw })');
    const editor = JSON.parse(fs.readFileSync(path.join(__dirname, "../../lang/en/editor.json"), "utf8"));
    expect(editor["editor.graph.status_connecting"].message).toContain("click the next screen");
    expect(editor["editor.graph.status_unlinking"].message).toContain("click either end");
    expect(vised).toContain("function refreshStatusPill");
    expect(vised).toContain("function applyModeOutline");
    expect(vised).toContain("keydown.visedmode");
    expect(vised).toContain("resetView()");
  });

  test("empty canvas and Cancel return to normal", () => {
    expect(setup).toMatch(/bgrect\.on\('click'[\s\S]*modename !== "normal"[\s\S]*resetView\(\)/);
    expect(setup).toMatch(/status_pill_cancel[\s\S]*resetView\(\)/);
  });

  test("icon ring has five actions and no dead wedge", () => {
    expect(setup).toContain('id: "icon_ring"');
    expect(setup).toContain("function visedIconChain");
    expect(setup).toContain("function visedIconPen");
    expect(setup).toContain("function visedIconPage");
    expect(setup).toContain("function visedIconTrash");
    expect(setup).toContain('key: "connect"');
    expect(setup).toContain('key: "unlink"');
    expect(setup).toContain('key: "edit"');
    expect(setup).toContain('key: "new"');
    expect(setup).toContain('key: "delete"');
    expect(setup).toContain("startConnect(menubox)");
    expect(setup).toContain("startDisconnect(menubox)");
    expect(setup).toContain("editScreen(menubox)");
    expect(setup).toContain("createChild(menubox)");
    expect(setup).toContain("deleteBox(menubox)");
    expect(setup).toContain("context.arc(0, 0, 92");
    expect(setup).toContain("context.arc(0, 0, 120");
    expect(setup).toContain("Math.cos(rad) * 106");
    expect(setup).toContain('fill("evenodd")');
    expect(setup).toContain("strokeEnabled: false");
    expect(setup).toContain('name: "icon_ring_outer"');
    expect(setup).toContain('name: "icon_ring_inner"');
    expect(setup).toContain("radius: 28");
    expect(setup).toContain("function visedNearestRingAction");
    expect(setup).toContain('name: "icon_ring_donut"');
    expect(setup).not.toContain('name: "icon_ring_disk"');
    expect(setup).not.toContain('id: "save"');
    expect(setup).not.toContain('id: "reload"');
    expect(setup).toContain('id: "graph_pan"');
    expect(setup).toContain('id: "status_pan_text"');
    expect(setup).toContain("mousemove.visedpan");
    expect(vised).toContain("function layoutStatusPill");
    expect(vised).toContain("function formatPanCoord");
    expect(vised).toContain("function refreshOffscreenArrows");
    expect(vised).toContain('name: "offscreen_arrow"');
    expect(vised).toContain('"#fff8dc"');
    expect(vised).toContain("statusPanText.width(null)"); // the pan readout sizes to its text
    expect(vised).toContain("measureText(");
    expect(vised).toContain('stage.off("mouseup.connect")');
    expect(vised).not.toContain('stage.off("mouseup");');
    expect(setup).not.toContain("[none]");
    expect(setup).not.toContain("function pieDraw");
    expect(vised).toContain("BackEaseOut");
    expect(vised).toContain("x: 0.08");
    expect(vised).toContain("if(mode.nomenu == 1) return false;");
  });
});

describe("room for the ring", () => {
  const setup = fs.readFileSync(path.join(__dirname, "../../vised/setup.js"), "utf8").replace(/\r\n/g, "\n");
  const from = setup.indexOf("    function visedRingShift");
  const shift = new Function("VISED_RING_REACH", setup.slice(from, setup.indexOf("\n    }\n", from) + 6) + "return visedRingShift;")(134);
  const view = { w: 930, h: 680 };

  test("nothing moves when it is all in view", () => {
    expect(shift(400, 300, view, null)).toEqual({ x: 0, y: 0 });
  });
  test("a card at an edge brings the graph in", () => {
    expect(shift(104, 47, view, null)).toEqual({ x: 38, y: 95 });
    expect(shift(900, 670, view, null)).toEqual({ x: -112, y: -132 });
  });
  test("clear of the to-do panel in the corner, by the shorter way", () => {
    expect(shift(780, 400, view, { w: 270, h: 180 })).toEqual({ x: 0, y: -42 });
    expect(shift(540, 530, view, { w: 270, h: 180 })).toEqual({ x: -22, y: 0 });
  });
  test("the first card's own ring needs no moving, and clears the status box", () => {
    const php = fs.readFileSync(path.join(__dirname, "../../lib/choosology-core.php"), "utf8");
    const at = (k) => Number(php.match(new RegExp("START_SCREEN_" + k + " = (\\d+)"))[1]);
    const x = at("X") + 84, y = at("Y") + 27;
    expect(shift(x, y, view, null)).toEqual({ x: 0, y: 0 });
    expect(y - 134).toBeGreaterThan(85);
  });
  test("choice boxes don't restyle the page they are in", () => {
    const js = fs.readFileSync(path.join(__dirname, "../../scripts/screen-editor.js"), "utf8");
    expect(js.slice(js.indexOf("inline: true"))).toMatch(/content_style: ""/);
  });
});
