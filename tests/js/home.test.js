/**
 * Classic Home (scripts/home.js) and Admin's Experiment of the Day (scripts/daily-admin.js).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

beforeEach(() => {
  document.body.innerHTML = "";
  window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
  window.choosologyUrlSafeGlobal = (u) => "/" + u;
  window.requestErrorText = () => "no luck";
  window.showAlert = jest.fn();
  window.makeNewExperiment = jest.fn();
});

const reply = (value) => window.jQuery.Deferred().resolve(value).promise();
const story = (id) => `<section class="home-story" data-story="${id}"><button data-home-another></button><div class="home-page"><div class="home-page-text"></div><a class="home-page-more" hidden></a></div></section>`;

describe("Home", () => {
  beforeEach(() => window.eval(read("scripts/home.js")));

  test("Start with another asks for the one after this and puts it in its place", () => {
    document.body.innerHTML = `<div class="home">${story(4)}</div>`;
    window.jQuery.ajax = jest.fn(() => reply(story(9)));
    window.ChoosologyHome.init();
    document.querySelector("[data-home-another]").click();
    expect(window.jQuery.ajax.mock.calls[0][0]).toMatchObject({ url: "/ajax/homestory.php", data: { after: "4" } });
    expect(document.querySelectorAll(".home-story").length).toBe(1);
    expect(document.querySelector(".home-story").getAttribute("data-story")).toBe("9");
  });

  test("no other story: the button goes, the story stays; a failure says so", () => {
    document.body.innerHTML = `<div class="home">${story(4)}</div>`;
    window.jQuery.ajax = () => window.jQuery.Deferred().reject({}).promise();
    window.ChoosologyHome.init();
    document.querySelector("[data-home-another]").click();
    expect(window.showAlert).toHaveBeenCalledWith("no luck", "error");
    expect(document.querySelector("[data-home-another]").disabled).toBe(false);
    window.jQuery.ajax = () => reply("");
    document.querySelector("[data-home-another]").click();
    expect(document.querySelector("[data-home-another]")).toBeNull();
    expect(document.querySelector("[data-story='4']")).not.toBeNull();
  });

  test("a first page longer than its box offers Keep reading", () => {
    document.body.innerHTML = `<div class="home">${story(4)}</div>`;
    const text = document.querySelector(".home-page-text");
    Object.defineProperty(text, "scrollHeight", { value: 900 });
    Object.defineProperty(text, "clientHeight", { value: 300 });
    window.ChoosologyHome.init();
    expect(document.querySelector(".home-page-more").hidden).toBe(false);
  });

  test("cards with no room are left out whole, and come back when there is room", () => {
    document.body.innerHTML = '<div class="home"><div class="home-wall">' + '<a class="home-card"></a>'.repeat(6) + "</div></div>";
    const home = document.querySelector(".home");
    const wall = document.querySelector(".home-wall");
    let room = 250;
    const shown = () => wall.querySelectorAll(".home-card:not([hidden])").length;
    Object.defineProperty(home, "clientHeight", { value: 600 });
    Object.defineProperty(wall, "clientHeight", { get: () => room });
    Object.defineProperty(wall, "scrollHeight", { get: () => shown() * 60 });
    window.ChoosologyHome.init();
    expect(shown()).toBe(4);
    room = 1000;
    window.ChoosologyHome.fit(home);
    expect(shown()).toBe(6);
    room = 10;
    window.ChoosologyHome.fit(home);
    expect(shown()).toBe(2);
  });

  test("while its window is closed (no height), every card stays", () => {
    document.body.innerHTML = '<div class="home"><div class="home-wall">' + '<a class="home-card"></a>'.repeat(6) + "</div></div>";
    window.ChoosologyHome.init();
    expect(document.querySelectorAll(".home-card:not([hidden])").length).toBe(6);
  });

  test("a first experiment opens the editor by its name", () => {
    document.body.innerHTML = '<div class="home"><form data-home-first><input value="The Pond"><button type="submit"></button></form></div>';
    window.ChoosologyHome.init();
    window.jQuery("form").trigger("submit");
    expect(window.makeNewExperiment.mock.calls[0][0]).toBe("The Pond");
    expect(window.makeNewExperiment.mock.calls[0][1].openSettings).toBeUndefined();
  });

  test("members' binders lead straight to the editor", () => {
    expect(read("home.php")).toMatch(/<a class="binder" href="#\/edit\//);
  });
});

describe("Admin: Experiment of the Day", () => {
  test("changed stories say why and can be approved again; the route's story is looked up", async () => {
    window.eval(read("scripts/daily-admin.js"));
    document.body.innerHTML = '<div id="c"><span id="daily_admin_badge"></span><form id="daily_admin_find"><input id="daily_admin_term"></form><div id="daily_admin_found"></div><div id="daily_admin_list"></div></div>';
    const sent = [];
    window.jQuery.ajax = (o) => {
      sent.push(JSON.parse(o.data));
      return reply({ ok: 1, today: 2, found: [{ id: 7, title: "<b>Seven</b>", user: "x", approved: false }], approved: [
        { id: 1, title: "One", user: "x", state: "changed", last_shown: "" },
        { id: 2, title: "Two", user: "x", state: "ready", last_shown: "2026-12-23" }
      ] });
    };
    window.ChoosologyRestrictedFocus = { view: "daily", id: 7 };
    window.ChoosologyDailyAdmin.init(document.getElementById("c"));
    await new Promise((done) => setTimeout(done, 5)); /* jQuery answers .then() a moment later */
    expect(sent[0]).toEqual({ action: "daily", find: "7" });
    const rows = document.querySelectorAll("#daily_admin_list .daily-admin-row");
    expect(rows[0].classList.contains("is-today")).toBe(true);
    expect(rows[0].querySelector("[data-daily='today']")).toBeNull();
    expect(rows[1].textContent).toContain("Changed since you approved it");
    expect(document.querySelector("#daily_admin_badge").textContent).toBe("(1)");
    expect(document.querySelector("#daily_admin_found b")).toBeNull();
    document.querySelector("#daily_admin_found [data-daily='approve']").click();
    expect(sent[1]).toEqual({ action: "daily_approve", adventure_id: 7, on: 1 });
  });
});
