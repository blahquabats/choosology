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
      "<h3 id='ms_room_overlay_title'></h3><div id='ms_room_panel_body'></div></div></div>" +
      [0, 1, 2].map((i) => "<div class='ms-room-pedestal' data-pedestal='" + i + "'></div>").join("") + "</div>";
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
    Element.prototype.getClientRects = () => [{}]; /* jsdom lays nothing out: everything counts as visible */
    window.eval(read("scripts/dialogs.js"));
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

  test("it stands beside the room; anything else opens over it, and its button shuts it", () => {
    const room = document.getElementById("ms_room_page");
    const panel = document.querySelector(".ms-room-overlay-panel");
    const how = () => [room.classList.contains("is-furnishing"), panel.getAttribute("aria-modal")];
    expect(how()).toEqual([true, "false"]);
    const answers = window.$.ajax;
    window.$.ajax = () => Object.assign(window.$.Deferred(), { abort() {} });
    window.ChoosologyOffice.openHotspot("degrees");
    window.$.ajax = answers;
    expect(how()).toEqual([false, "true"]);
    room.insertAdjacentHTML("beforeend", "<button id='ms_room_furnishings' data-office-panel='furnishings' aria-expanded='false'></button>");
    const button = document.getElementById("ms_room_furnishings");
    button.click();
    expect(how()).toEqual([true, "false"]);
    expect(button.getAttribute("aria-expanded")).toBe("true");
    button.click();
    expect(how()).toEqual([false, "true"]);
    expect(document.getElementById("ms_room_overlay").classList.contains("ms-room-overlay--hidden")).toBe(true);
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

  describe("equipping", () => {
    let calls;
    const btn = (key) => document.querySelector("[data-equip-key='" + key + "']");
    const worn = () => Array.from(document.querySelectorAll(".ms-room-btn--on")).map((b) => b.dataset.equipKey);
    beforeEach(() => {
      state.catalog.push(decor("desk", "Old", { owned: true, asset_url: "/old.png" }), decor("desk", "New", { owned: true, asset_url: "/new.png" }));
      state.layers = { desk: { item_key: "desk__Old", label: "Old", asset_url: "/old.png" } };
      window.ChoosologyOffice.refresh();
      window.ChoosologyOffice.openHotspot("furnishings");
      calls = [];
      window.$.ajax = jest.fn((o) => {
        const d = window.$.Deferred();
        calls.push({ key: JSON.parse(o.data).item_key, d });
        return d;
      });
    });
    const saved = (key) => ({ ok: 1, state: Object.assign({}, state, { layers: { desk: { item_key: key, label: key, asset_url: "/x.png" } } }) });

    test("Equipped is greyed out, named as such and does nothing", () => {
      expect(worn()).toEqual(["desk__Old"]);
      expect(btn("desk__Old").getAttribute("aria-disabled")).toBe("true");
      expect(btn("desk__Old").textContent).toBe(text("shop.equipped"));
      expect(btn("desk__New").hasAttribute("aria-disabled")).toBe(false);
      btn("desk__Old").click();
      expect(calls).toHaveLength(0);
    });

    test("shows before the server answers, in the same tile", () => {
      const before = btn("desk__New");
      before.click();
      expect(worn()).toEqual(["desk__New"]);
      expect(btn("desk__New")).toBe(before);
      expect(btn("desk__Old").textContent).toBe(text("shop.equip"));
      calls[0].d.resolve(saved("desk__New"));
      expect(worn()).toEqual(["desk__New"]);
    });

    test("a refused or failed save puts the old item back", () => {
      btn("desk__New").click();
      calls[0].d.resolve({ ok: 0, error: "Nope" });
      expect(worn()).toEqual(["desk__Old"]);
      expect(window.showAlert).toHaveBeenCalledWith("Nope", "error");
      btn("desk__New").click();
      calls[1].d.reject();
      expect(worn()).toEqual(["desk__Old"]);
      expect(window.showAlert).toHaveBeenCalledWith(text("room.equip_failed"), "error");
    });

    test("changing your mind while it saves ends on the last pick", () => {
      btn("desk__New").click();
      btn("desk__Old").click();
      expect(calls.map((c) => c.key)).toEqual(["desk__New"]);
      calls[0].d.resolve(saved("desk__New"));
      expect(calls.map((c) => c.key)).toEqual(["desk__New", "desk__Old"]);
      expect(worn()).toEqual(["desk__Old"]);
      calls[1].d.resolve({ ok: 0, error: "Nope" });
      expect(worn()).toEqual(["desk__New"]);
    });
  });

  describe("trinkets", () => {
    let calls;
    const btn = (key) => document.querySelector("[data-display-key='trinket__" + key + "']");
    const spot = (i) => document.querySelector(".ms-room-pedestal[data-pedestal='" + i + "']");
    const shelf = () => [0, 1, 2].map((i) => (spot(i).querySelector("strong") || { textContent: null }).textContent);
    const swap = () => document.querySelector(".ms-room-swap");
    const trinket = (key, extra) => Object.assign({ item_key: "trinket__" + key, kind: "trinket", slot: null, label: key, blurb: "About " + key, earned: "How " + key, since: "Jan 1", asset_url: "/" + key + ".png", in_shop: false, owned: true }, extra);
    const start = (...keys) => {
      state.catalog = ["a", "b", "c", "d"].map((k) => trinket(k));
      state.pedestals = [0, 1, 2].map((index) => ({ index, item_key: keys[index] ? "trinket__" + keys[index] : null, label: keys[index] || null, asset_url: keys[index] ? "/x.png" : null }));
      window.ChoosologyOffice.refresh();
      window.ChoosologyOffice.openHotspot("furnishings");
      calls = [];
      window.confirm = jest.fn();
      window.prompt = jest.fn();
      window.$.ajax = jest.fn((o) => {
        const d = window.$.Deferred();
        calls.push(Object.assign({ d }, JSON.parse(o.data)));
        return d;
      });
    };
    afterEach(() => {
      expect(window.confirm).not.toHaveBeenCalled();
      expect(window.prompt).not.toHaveBeenCalled();
    });

    test("one on the shelf reads On display, greyed, and does nothing", () => {
      start("a");
      expect(btn("a").textContent).toBe(text("shop.on_display"));
      expect(btn("a").getAttribute("aria-disabled")).toBe("true");
      expect(btn("a").closest(".ms-room-tile").className).toContain("is-equipped");
      expect(btn("b").textContent).toBe(text("shop.display"));
      expect(btn("b").closest(".ms-room-tile").querySelector(".ms-room-tile-pic").title).toBe("How b");
      btn("a").click();
      expect(calls).toHaveLength(0);
    });

    test("its card says what it is and how it was earned, as text", () => {
      start("a");
      const card = document.getElementById(spot(0).querySelector("button").getAttribute("aria-describedby"));
      ["a", "About a", "How a", "Jan 1"].forEach((s) => expect(card.textContent).toContain(s));
      state.catalog[1].earned = "<img src=x>";
      state.pedestals[1] = { index: 1, item_key: "trinket__b", label: "b", asset_url: "/b.png" };
      window.$.ajax = jest.fn(() => window.$.Deferred().resolve(state));
      window.ChoosologyOffice.refresh();
      expect(spot(1).querySelectorAll("img")).toHaveLength(1);
      expect(spot(1).textContent).toContain("<img src=x>");
    });

    test("a higher Degree level changes the stand, the picture and the tag", () => {
      start("a");
      const raise = (level, level_label) => {
        Object.assign(state.catalog[0], { level, level_label, raised: "Raised", next: "More", asset_url: "/a" + level + ".png" });
        Object.assign(state.pedestals[0], { level, asset_url: "/a" + level + ".png" });
        state.pedestal_art = { 2: "/copper.png", 3: "/silver.png" };
        window.$.ajax = jest.fn(() => window.$.Deferred().resolve(JSON.parse(JSON.stringify(state))));
        window.ChoosologyOffice.refresh();
      };
      const stand = () => (spot(0).querySelector(".ms-room-pedestal-stand") || { getAttribute: () => null }).getAttribute("src");
      raise(1, "Associate's");
      expect(stand()).toBeNull();
      raise(2, "Bachelor's");
      expect(stand()).toBe("/copper.png");
      raise(3, "Master's");
      expect(stand()).toBe("/silver.png");
      expect(spot(0).querySelector(".ms-room-pedestal-spot img").getAttribute("src")).toBe("/a3.png");
      expect(spot(0).querySelector(".degree-level--3").textContent).toBe("Master's");
      expect(spot(0).textContent).toContain("Raised");
      window.ChoosologyOffice.openHotspot("furnishings");
      expect(btn("a").closest(".ms-room-tile").querySelector(".ms-room-tile-slot").textContent.trim()).toBe("Master's");
      expect(btn("b").closest(".ms-room-tile").querySelector(".ms-room-tile-slot").textContent).toBe("");
    });

    test("displaying and putting away show at once and save in order", () => {
      start("a");
      btn("b").click();
      expect(shelf()).toEqual(["a", "b", null]);
      expect(btn("b").textContent).toBe(text("shop.on_display"));
      spot(0).querySelector("[data-putaway]").click();
      expect(shelf()).toEqual([null, "b", null]);
      expect(btn("a").hasAttribute("aria-disabled")).toBe(false);
      expect(calls.map((c) => [c.action, c.pedestal_index])).toEqual([["place_trinket", 1]]);
      calls[0].d.resolve({ ok: 1, state });
      expect(calls.map((c) => [c.action, c.pedestal_index])).toEqual([["place_trinket", 1], ["clear_trinket", 0]]);
      expect(shelf()).toEqual([null, "b", null]);
    });

    test("a refused change goes back to what the server has", () => {
      start("a");
      btn("b").click();
      calls[0].d.resolve({ ok: 0, error: "Nope" });
      expect(window.showAlert).toHaveBeenCalledWith("Nope", "error");
      state.pedestals = state.pedestals.map((p) => (p.index ? { index: p.index, item_key: null } : p));
      calls[1].d.resolve(state);
      expect(shelf()).toEqual(["a", null, null]);
      expect(btn("b").textContent).toBe(text("shop.display"));
    });

    test("a full shelf asks which one makes room; Escape closes only the question", () => {
      start("a", "b", "c");
      btn("d").click();
      expect(Array.from(swap().querySelectorAll("[data-swap]")).map((b) => b.textContent)).toEqual(["a", "b", "c"]);
      document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));
      expect(swap()).toBeNull();
      expect(document.getElementById("ms_room_overlay").className).not.toContain("hidden");
      expect(document.activeElement).toBe(btn("d"));
      btn("d").click();
      swap().querySelector("[data-swap='1']").click();
      expect(swap()).toBeNull();
      expect(shelf()).toEqual(["a", "d", "c"]);
      expect(btn("b").textContent).toBe(text("shop.display"));
      expect(calls).toHaveLength(1);
    });

    test("an empty pedestal and old Trophy Room links open Furnishings at Trinkets", () => {
      start("a");
      window.ChoosologyOffice.closeOverlay();
      spot(2).querySelector("button").click();
      expect(active()).toEqual(["trinket"]);
      tab("all").click();
      window.ChoosologyOffice.openHotspot("trophy");
      expect(active()).toEqual(["trinket"]);
    });
  });

  test("a refused purchase stays put and can be tried again", () => {
    answer = () => ({ ok: 0, error: "Not enough" });
    buy("desk__Oak");
    expect(window.showAlert).toHaveBeenCalledWith("Not enough", "error");
    expect(document.querySelector("[data-buy-key='desk__Oak']").disabled).toBe(false);
    expect(shown("available")).toContain("Oak");
  });

  describe("panel pages", () => {
    let calls;
    const body = () => document.getElementById("ms_room_panel_body").innerHTML;
    beforeEach(() => {
      calls = [];
      window.$.ajax = jest.fn((o) => {
        const d = window.$.Deferred();
        d.abort = jest.fn(() => d.reject());
        calls.push({ url: o.url, d });
        return d;
      });
    });
    const ledger = (page) =>
      (page > 1 ? "<button data-ledger-page='" + (page - 1) + "' data-ledger-dir='newer'>Newer</button>" : "") + "<i>page " + page + "</i>" +
      (page < 3 ? "<button data-ledger-page='" + (page + 1) + "' data-ledger-dir='older'>Older</button>" : "");

    test("a slow page never lands in a panel opened on something else, or closed", () => {
      window.ChoosologyOffice.openHotspot("ledger");
      window.ChoosologyOffice.openHotspot("degrees");
      expect(calls[0].d.abort).toHaveBeenCalled();
      calls[1].d.resolve("<b>degrees</b>");
      expect(body()).toBe("<b>degrees</b>");
      window.ChoosologyOffice.openHotspot("ledger");
      window.ChoosologyOffice.closeOverlay();
      calls[2].d.resolve("late");
      expect(body()).toBe("");
    });

    test("a page that fails says so", () => {
      window.ChoosologyOffice.openHotspot("ledger");
      calls[0].d.reject();
      expect(body()).toContain(text("room.panel_failed"));
    });

    test("the ledger pager loads the page and keeps the keyboard on it", () => {
      window.ChoosologyOffice.openHotspot("ledger");
      calls[0].d.resolve(ledger(1));
      document.querySelector("[data-ledger-page='2']").click();
      expect(calls[1].url).toBe("mystuff/ledger.php?page=2");
      calls[1].d.resolve(ledger(2));
      expect(document.activeElement.textContent).toBe("Older");
      document.activeElement.click();
      calls[2].d.resolve(ledger(3));
      expect(document.activeElement.textContent).toBe("Newer");
      document.activeElement.click();
      calls[3].d.resolve(ledger(2));
      expect(document.activeElement.textContent).toBe("Newer");
    });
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
