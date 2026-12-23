/**
 * Admin → Degrees editor (scripts/degree-admin.js) on the real form markup.
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

const form = () => {
  const page = read("mystuff/restricted.php");
  const html = page.slice(page.indexOf('<form class="restricted-card restricted-form degree-admin"'));
  const [head, rest] = html.slice(0, html.indexOf("</form>") + 7).split(/<\?php for [^>]*\?>/);
  const [row, tail] = rest.split("<?php } ?>");
  const rows = [1, 2, 3, 4].map((l) => row.replace(/<\?php echo \$l; \?>/g, l).replace(/<\?php[^>]*\$l > 1[^?]*\?[^?]*\?>/g, ""));
  return "<div id='c'>" + (head + rows.join("") + tail).replace(/<\?php[\s\S]*?\?>/g, "160") + "</div>";
};
const degree = (key, extra) => Object.assign({
  key, label: key, blurb: "Did it.", group: "office", metric: "plays", levels: { 1: 1, 2: 10 }, images: { 2: "x" }, reward: 10, built_in: true, active: true,
  pictures: { 1: "/1.png", 2: "/2.png", 3: "/2.png", 4: "/2.png" }, own_pictures: { 1: false, 2: false, 3: false, 4: false },
  trinket: { label: "Pin", blurb: "A pin." }, holders: { 2: 3 },
}, extra);

let sent, reply;
const row = (l) => document.querySelector("[data-degree-level='" + l + "']");
const total = (l) => row(l).querySelector("[data-degree-total]");
const set = (el, value) => { el.value = value; el.dispatchEvent(new Event("input", { bubbles: true })); el.dispatchEvent(new Event("change", { bubbles: true })); };
const pickDegree = (key) => set(document.getElementById("degree_admin_select"), key);

describe("Degree editor", () => {
  beforeEach(() => {
    document.body.innerHTML = form();
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    sent = [];
    reply = { ok: 1, degrees: [degree("built"), degree("own", { built_in: false, levels: { 1: 2 }, images: {} })], metrics: [{ value: "plays", label: "Plays" }],
      level_names: { 1: "Associate's", 2: "Bachelor's", 3: "Master's", 4: "Doctorate" }, pedestals: { 1: "", 2: "/c.png", 3: "/s.png", 4: "/g.png" } };
    window.$.ajax = jest.fn((o) => { sent.push(JSON.parse(o.data)); return window.$.Deferred().resolve(reply); });
    window.eval(read("scripts/degree-admin.js"));
    window.ChoosologyDegreeAdmin.init(document.getElementById("c"));
  });

  test("a built-in's first level is fixed; unused levels are off", () => {
    pickDegree("built");
    expect(total(1).hidden).toBe(true);
    expect(row(1).querySelector(".degree-admin-first").textContent).toBe("The first time");
    expect(row(2).querySelector(".degree-admin-scrip").textContent).toBe("20");
    expect(row(2).querySelector(".degree-admin-holders").textContent).toBe("3");
    expect(row(2).querySelector(".degree-admin-stand").getAttribute("src")).toBe("/c.png");
    expect(row(3).className).toContain("is-off");
    set(total(3), "40");
    expect(row(3).className).not.toContain("is-off");
    expect(row(3).querySelector(".degree-admin-trinket").getAttribute("src")).toBe("/2.png");
    expect(row(3).querySelector(".degree-admin-stand").getAttribute("src")).toBe("/s.png");
  });

  test("a new Degree sets its own first total, and saving tells the rest of the page", () => {
    expect(total(1).hidden).toBe(false);
    document.getElementById("degree_admin_label").value = "Critic";
    set(total(1), "5");
    set(total(2), "20");
    const heard = jest.fn();
    window.$(document).on("choosology:degrees", heard);
    reply = Object.assign({}, reply, { key: "own" });
    document.getElementById("degree_admin_save").click();
    expect(sent[1].degree).toMatchObject({ key: "", label: "Critic", metric: "plays", levels: { 1: "5", 2: "20", 3: "", 4: "" } });
    expect(heard).toHaveBeenCalledTimes(1);
    expect(document.getElementById("degree_admin_select").value).toBe("own");
  });

  test("nothing to count leaves one level", () => {
    pickDegree("own");
    set(document.getElementById("degree_admin_metric"), "");
    expect(row(1).querySelector(".degree-admin-first").textContent).toBe("Granted by an admin");
    expect(total(2).disabled).toBe(true);
    expect(row(2).className).toContain("is-off");
  });
});
