/**
 * My Office → Furnishings (scripts/office.js): owned items, then what's available, with a
 * tab per item type; buying moves an item up. The server's answers are faked.
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");
const decor = (slot, key, extra) => Object.assign({ item_key: slot + "__" + key, kind: "decor", slot, slot_label: "The " + slot, label: key, blurb: "", in_shop: true, owned: false, buyable: true, price: 5 }, extra);
const strings = JSON.parse(read("lang/en/office.json"));
const text = (k) => strings["office." + k].message;

let state, answer;
const tabs = () => Array.from(document.querySelectorAll(".ms-room-tab"));
const active = () => tabs().filter((t) => t.getAttribute("aria-selected") === "true").map((t) => t.dataset.tab);
const tab = (key) => document.querySelector('.ms-room-tab[data-tab="' + key + '"]');
const section = (name) => document.querySelector('[data-section="' + name + '"]');
const shown = (name) => Array.from(section(name).querySelectorAll(".ms-room-tile")).filter((t) => !t.hidden).map((t) => t.querySelector("strong").textContent);
const buy = (key) => document.querySelector("[data-buy-key='" + key + "']").click();

describe("Furnishings", () => {
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML =
      "<div class='ms-room-page' id='ms_room_page'><div id='ms_room_overlay' class='ms-room-overlay--hidden'><div class='ms-room-overlay-panel'>" +
      "<h3 id='ms_room_overlay_title'></h3><div id='ms_room_panel_body'></div></div></div><div id='ms_trophy_view' class='ms-trophy-view--hidden'></div></div>";
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    require("./helpers/i18n")(["common", "office"]);
    window.showAlert = jest.fn();
    delete Element.prototype.animate;
    state = {
      ok: 1, slots: ["wallpaper", "computer", "desk"], layers: {}, pedestals: [],
      catalog: [
        decor("desk", "Bench"), decor("wallpaper", "Cork"), decor("desk", "Oak"),
        decor("computer", "CRT", { in_shop: false, owned: true }),
        { item_key: "trinket__x", kind: "trinket", slot: null, label: "Pin", blurb: "", in_shop: true, owned: true },
        decor("desk", "Retired", { in_shop: false }),
      ],
    };
    answer = (body) => {
      if (body.action !== "buy") return state;
      state = JSON.parse(JSON.stringify(state));
      state.catalog.find((c) => c.item_key === body.item_key).owned = true;
      return { ok: 1, state };
    };
    window.$.ajax = jest.fn((o) => window.$.Deferred().resolve(answer(JSON.parse(o.data))));
    window.eval(read("scripts/office.js"));
    window.ChoosologyOffice.mount(document.getElementById("ms_room_page"));
    window.ChoosologyOffice.openHotspot("furnishings");
  });
  afterEach(() => {
    delete Element.prototype.animate;
    jest.useRealTimers();
  });

  test("owned items come first, then what's still on offer", () => {
    expect(Array.from(document.querySelectorAll(".ms-room-section")).map((s) => s.dataset.section)).toEqual(["owned", "available"]);
    expect(shown("owned")).toEqual(["CRT", "Pin"]);
    expect(shown("available")).toEqual(["Bench", "Cork", "Oak"]);
    expect(section("available").querySelector(".ms-room-section-count").textContent).toBe("3");
  });

  test("old shop and inventory links open it", () => {
    ["shop", "inventory"].forEach((name) => {
      window.ChoosologyOffice.closeOverlay();
      window.ChoosologyOffice.openHotspot(name);
      expect(document.getElementById("ms_room_overlay_title").textContent).toBe(text("room.furnishings"));
    });
  });

  test("tabs follow the room's order and filter both sections, with a note when one is empty", () => {
    expect(tabs().map((t) => t.dataset.tab)).toEqual(["all", "wallpaper", "computer", "desk", "trinket"]);
    tab("desk").click();
    expect(shown("owned")).toEqual([]);
    expect(section("owned").querySelector(".ms-room-empty").hidden).toBe(false);
    expect(shown("available")).toEqual(["Bench", "Oak"]);
    expect(section("available").querySelector(".ms-room-empty").hidden).toBe(true);
  });

  test("a purchase moves to Owned on the same tab and says so", () => {
    tab("desk").click();
    buy("desk__Oak");
    expect(active()).toEqual(["desk"]);
    expect(shown("owned")).toEqual(["Oak"]);
    expect(shown("available")).toEqual(["Bench"]);
    expect(window.showAlert).toHaveBeenCalledWith(text("shop.bought").replace("{item}", "Oak"), "success");
    expect(document.activeElement.getAttribute("data-equip-key")).toBe("desk__Oak");
    expect(document.querySelector(".is-new strong").textContent).toBe("Oak");
  });

  test("with motion, confetti first, then the move; closing in between is safe", () => {
    Element.prototype.animate = jest.fn(() => ({}));
    buy("desk__Oak");
    expect(document.querySelectorAll(".ms-room-confetti").length).toBeGreaterThan(10);
    expect(shown("available")).toContain("Oak");
    jest.advanceTimersByTime(600);
    expect(shown("owned")).toContain("Oak");
    buy("desk__Bench");
    window.ChoosologyOffice.closeOverlay();
    jest.advanceTimersByTime(600);
    expect(document.getElementById("ms_room_overlay").className).toContain("ms-room-overlay--hidden");
  });

  test("a refused purchase stays put and can be tried again", () => {
    answer = () => ({ ok: 0, error: "Not enough" });
    buy("desk__Oak");
    expect(window.showAlert).toHaveBeenCalledWith("Not enough", "error");
    expect(document.querySelector("[data-buy-key='desk__Oak']").disabled).toBe(false);
    expect(shown("available")).toContain("Oak");
  });

  test("arrow keys move between tabs", () => {
    tab("all").focus();
    const key = (k) => document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: k, bubbles: true }));
    key("ArrowRight");
    expect(active()).toEqual(["wallpaper"]);
    expect(document.activeElement).toBe(tab("wallpaper"));
    key("End");
    key("ArrowRight");
    expect(active()).toEqual(["all"]);
  });
});
