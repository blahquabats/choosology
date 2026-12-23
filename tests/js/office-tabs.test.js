/**
 * Shop and Inventory tabs by item type (scripts/office.js), with the server's answers faked.
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");
const decor = (slot, key, extra) => Object.assign({ item_key: slot + "__" + key, kind: "decor", slot, slot_label: "The " + slot, label: key, blurb: "", in_shop: true, owned: false, buyable: true, price: 5 }, extra);

let state;
const tabs = () => Array.from(document.querySelectorAll(".ms-room-tab"));
const active = () => tabs().filter((t) => t.getAttribute("aria-selected") === "true").map((t) => t.dataset.tab);
const shown = () => Array.from(document.querySelectorAll(".ms-room-tile")).filter((t) => !t.hidden).map((t) => t.querySelector("strong").textContent);
const tab = (key) => document.querySelector('.ms-room-tab[data-tab="' + key + '"]');

describe("Shop and Inventory tabs", () => {
  beforeEach(() => {
    document.body.innerHTML =
      "<div class='ms-room-page' id='ms_room_page'><div id='ms_room_overlay' class='ms-room-overlay--hidden'><h3 id='ms_room_overlay_title'></h3>" +
      "<div id='ms_room_panel_body'></div></div><div id='ms_trophy_view' class='ms-trophy-view--hidden'></div></div>";
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    require("./helpers/i18n")(["common", "office"]);
    state = {
      ok: 1, slots: ["wallpaper", "computer", "desk"], layers: {}, pedestals: [],
      catalog: [
        decor("desk", "Bench"), decor("wallpaper", "Cork"), decor("desk", "Oak"),
        decor("computer", "CRT", { in_shop: false, owned: true }),
        { item_key: "trinket__x", kind: "trinket", slot: null, label: "Pin", blurb: "", in_shop: true, owned: true },
      ],
    };
    window.$.ajax = jest.fn(() => window.$.Deferred().resolve(state));
    window.eval(read("scripts/office.js"));
    window.ChoosologyOffice.mount(document.getElementById("ms_room_page"));
    window.ChoosologyOffice.openHotspot("shop");
  });

  test("All first, then only the slots with items in the room's order, then trinkets", () => {
    expect(tabs().map((t) => t.dataset.tab)).toEqual(["all", "wallpaper", "desk", "trinket"]);
    expect(tab("desk").textContent).toBe("The desk");
    expect(active()).toEqual(["all"]);
    expect(shown()).toHaveLength(4);
  });

  test("a tab shows its own items and stays open after buying", () => {
    tab("desk").click();
    expect(shown()).toEqual(["Bench", "Oak"]);
    document.querySelector("[data-buy-key='desk__Oak']").click();
    expect(active()).toEqual(["desk"]);
    expect(shown()).toEqual(["Bench", "Oak"]);
  });

  test("each list keeps its own tab; one that's gone falls back to All", () => {
    tab("desk").click();
    window.ChoosologyOffice.openHotspot("inventory");
    expect(tabs().map((t) => t.dataset.tab)).toEqual(["all", "computer", "trinket"]);
    expect(active()).toEqual(["all"]);
    window.ChoosologyOffice.openHotspot("shop");
    expect(active()).toEqual(["desk"]);
    state.catalog = state.catalog.filter((c) => c.slot !== "desk");
    window.ChoosologyOffice.openHotspot("shop");
    expect(active()).toEqual(["all"]);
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
