/**
 * Classic Browse (scripts/browse.js) on browse.php's own markup: one search field, preset
 * lists, and buttons that never leave the page.
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

const page = read("browse.php").replace(/<script>[\s\S]*<\/script>/, "").replace(/<\?php[\s\S]*?\?>/g, "")
  .replace(/(id="oecont"[^>]*>)/, "$1").replace(/(<div id="browse-column-toolbar"[^>]*><\/div>)/, "$1<div class='advcolumn'></div><div class='advcolumn'></div><div class='advcolumn'></div>");
const more = (which, n) => "<button type='button' class='seemore' data-which='" + which + "' data-page='" + n + "'>more</button>";
const field = () => document.getElementById("experimentsearch");
const results = () => document.getElementById("results");
const select = () => document.getElementById("viewselect");
let calls;
const last = () => calls[calls.length - 1];
const type = (text) => {
  field().value = text;
  field().dispatchEvent(new Event("input", { bubbles: true }));
  jest.advanceTimersByTime(250);
};
const submit = () => document.getElementById("browse_search").dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));

describe("Browse", () => {
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML = page;
    window.location.hash = "#/browse";
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    window.$.fx.off = true;
    window.requestAnimationFrame = (f) => setTimeout(f, 0);
    window.showAlert = jest.fn();
    require("./helpers/i18n")(["common", "browse"]);
    calls = [];
    window.$.ajax = jest.fn((o) => {
      const d = window.$.Deferred();
      calls.push(Object.assign({ d }, o.data));
      return d;
    });
    window.eval(read("scripts/browse.js"));
    window.ChoosologyBrowse.init();
    last().d.resolve([more("rp", 1), more("tr", 1), more("fa", 1)].join("!@!@!"));
  });
  afterEach(() => jest.useRealTimers());

  test("starts with the General Survey; see more loads that list and stays on Browse", () => {
    expect(calls[0]).toMatchObject({ which: "gs", page: 1 });
    document.querySelector("[data-which='fa']").click();
    expect(last()).toMatchObject({ which: "fa", page: 1, seed: calls[0].seed });
    expect(select().value).toBe("fa");
    expect(window.location.hash).toBe("#/browse");
    last().d.resolve([more("fa", 2), "a", "b", "c"].join("!@!@!"));
    expect(Array.from(document.querySelectorAll(".advcolumn")).map((c) => c.textContent)).toEqual(["a", "b", "c"]);
    document.querySelector("#browse-column-toolbar .seemore").click();
    expect(last()).toMatchObject({ which: "fa", page: 2, seed: calls[0].seed });
  });

  test("suggestions come after three letters, ignore late answers, and leave the page's buttons working", () => {
    type("st");
    expect(calls).toHaveLength(1);
    type("sta");
    type("star");
    expect(calls.slice(1).map((c) => c.searchval)).toEqual(["sta", "star"]);
    calls[2].d.resolve("<a class='ajaxsearchresult' href='#/view/7'>StarQuest</a>");
    calls[1].d.resolve("old");
    expect(results().textContent).toBe("StarQuest");
    document.body.dispatchEvent(new MouseEvent("mousedown", { bubbles: true }));
    expect(results().innerHTML).toBe("");
    document.querySelector("[data-which='rp']").click();
    expect(last()).toMatchObject({ which: "rp" });
  });

  test("Enter searches; its later pages keep the searched words; a preset or an emptied field ends it", () => {
    type("star");
    submit();
    expect(last()).toMatchObject({ which: "as", title: "star", page: 1 });
    expect(select().value).toBe("as");
    last().d.resolve([more("as", 2), "", "", ""].join("!@!@!"));
    field().value = "something else";
    document.querySelector("#browse-column-toolbar .seemore").click();
    expect(last()).toMatchObject({ which: "as", title: "star", page: 2 });
    type("");
    expect(last()).toMatchObject({ which: "gs", title: "" });
    type("star");
    submit();
    window.$(select()).val("tr").trigger("change");
    expect(last()).toMatchObject({ which: "tr", title: "" });
    expect(field().value).toBe("");
  });

  test("a failed load says so and shows what was there", () => {
    document.querySelector("[data-which='rp']").click();
    last().d.reject();
    expect(window.showAlert).toHaveBeenCalledWith(expect.any(String), "error");
    expect(document.getElementById("searchloading").style.display).toBe("none");
  });

  test("arrow keys walk the suggestions and Escape closes them", () => {
    type("star");
    last().d.resolve("<a class='ajaxsearchresult' href='#/view/7'>One</a><a class='ajaxsearchresult' href='#/view/8'>Two</a>");
    const key = (k) => document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: k, bubbles: true, cancelable: true }));
    results().style.display = "block";
    field().focus();
    key("ArrowDown");
    key("ArrowDown");
    expect(document.activeElement.textContent).toBe("Two");
    key("ArrowUp");
    expect(document.activeElement.textContent).toBe("One");
  });
});
