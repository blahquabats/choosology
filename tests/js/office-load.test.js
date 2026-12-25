/**
 * My Office: the room is fetched once per visit, with the panel that was asked for open in it.
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const js = read("scripts/index.js");

describe("My Office loading", () => {
  let openOffice, sent, office;
  beforeEach(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    document.body.innerHTML = '<div id="officewindow"><div class="office-panel"></div></div>';
    sent = [];
    office = { mount: jest.fn(), openHotspot: jest.fn(), setPendingHotspot: jest.fn() };
    window.$.ajax = (o) => { const d = window.$.Deferred(); d.url = o.url; sent.push(d); return d; };
    const from = js.indexOf("var officeRequest = null;");
    const code = js.slice(from, js.indexOf("\n}\n", from) + 3);
    window.ChoosologyOffice = office;
    openOffice = new Function("$", "window", "ChoosologyOffice", "loadErrorHtml", "signInChanged", code + "return openOffice;")(window.$, window, office, () => "<b>failed</b>", () => false);
  });
  const panel = () => document.querySelector(".office-panel");
  const room = "<div class='ms-room-page'></div>";

  test("one request, however many places ask while it is on its way; the last one's panel opens", () => {
    openOffice("office", true);
    openOffice("ledger");
    expect(sent.map((d) => d.url)).toEqual(["mystuff/office.php"]);
    expect(office.setPendingHotspot.mock.calls).toEqual([[null], ["ledger"]]);
    sent[0].resolve(room);
    expect(office.mount).toHaveBeenCalledTimes(1);
    expect(office.openHotspot).not.toHaveBeenCalled();
  });

  test("a room that is there is used; coming back in fetches it again without emptying it first", () => {
    openOffice("office", true);
    sent[0].resolve(room);
    openOffice("degrees");
    expect(sent).toHaveLength(1);
    expect(office.openHotspot).toHaveBeenCalledWith("degrees");
    openOffice("office", true);
    expect(sent).toHaveLength(2);
    expect(panel().querySelector(".ms-room-page")).not.toBeNull();
  });

  test("a room that didn't load says so and can be asked for again", () => {
    openOffice("office", true);
    expect(panel().querySelector(".ajaxloader")).not.toBeNull();
    sent[0].reject({});
    expect(panel().textContent).toBe("failed");
    openOffice("office");
    expect(sent).toHaveLength(2);
  });

  test("the member's name opens their profile, again too once its panel was closed", () => {
    expect(read("index.php")).toContain("<a href='#/mystuff/account'>");
    const from = js.indexOf("$(document).on(\"click\", \"a[href^='#/mystuff/']\"");
    const opened = jest.fn();
    new Function("$", "openOffice", js.slice(from, js.indexOf("\n});\n", from) + 4))(window.$, opened);
    document.body.innerHTML = '<a href="#/mystuff/account">me</a><div id="ms_room_overlay" class="ms-room-overlay--hidden"></div>';
    const link = document.querySelector("a");
    window.location.hash = "#/browse";
    window.$(link).trigger("click");
    expect(opened).not.toHaveBeenCalled(); /* the router's to open */
    window.location.hash = "#/mystuff/account";
    window.$(link).trigger("click");
    expect(opened.mock.calls).toEqual([["account"]]);
    document.querySelector("#ms_room_overlay").className = "";
    window.$(link).trigger("click");
    expect(opened).toHaveBeenCalledTimes(1); /* open already: nothing typed there is lost */
  });

  test("the room is on its way while the window slides in, and nothing else mounts it", () => {
    const show = js.slice(js.indexOf("function showMenuOption("));
    expect(show.indexOf("openOffice(pendingMystuffTab, true);")).toBeGreaterThan(-1);
    expect(show.indexOf("openOffice(pendingMystuffTab, true);")).toBeLessThan(show.indexOf("windowEffect(toshow, true"));
    expect(read("mystuff/office.php")).not.toContain("ChoosologyOffice.mount");
  });
});
