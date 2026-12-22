/**
 * "Follow Career With Interest" buttons (scripts/follow.js): save, then update every
 * button for that member; a failed save changes nothing and says why.
 */
const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "../..");
const SRC = fs.readFileSync(path.join(root, "scripts/follow.js"), "utf8");
const READER = JSON.parse(fs.readFileSync(path.join(root, "lang/en/reader.json"), "utf8"));
const text = (key) => READER["reader.follow." + key].message;
const settle = () => new Promise((r) => setTimeout(r, 0));

function answer(body) {
  window.fetch = jest.fn(() => Promise.resolve({ json: () => Promise.resolve(body) }));
}

describe("Follow button", () => {
  beforeEach(() => {
    document.body.innerHTML = ["Ada", "Ada", "Bob"]
      .map((n) => `<button data-follow-user="${n}" data-following="0">${text("follow")}</button>`)
      .join("");
    window.choosologyUrl = (p) => "/" + p;
    window.showAlert = jest.fn();
    require("./helpers/i18n")(["reader", "common"]);
    if (!window.__choosologyFollowInit) window.eval(SRC);
  });

  test("follows, updates every button for that member, and stops again", async () => {
    const [a, a2, b] = document.querySelectorAll("button");
    answer({ ok: 1, following: 1, name: "Ada" });
    a.click();
    expect(a.disabled).toBe(true);
    await settle();
    expect(window.fetch.mock.calls[0][0]).toBe("/ajax/follow.php");
    expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({ user: "Ada", follow: 1 });
    [a, a2].forEach((el) => {
      expect(el.textContent).toBe(text("following"));
      expect(el.classList.contains("is-following")).toBe(true);
      expect(el.disabled).toBe(false);
    });
    expect(b.textContent).toBe(text("follow"));

    answer({ ok: 1, following: 0, name: "Ada" });
    a2.click();
    await settle();
    expect(JSON.parse(window.fetch.mock.calls[0][1].body).follow).toBe(0);
    expect(a.textContent).toBe(text("follow"));
  });

  test("a refused save changes nothing and shows the reason as text", async () => {
    const a = document.querySelector("button");
    answer({ ok: 0, error: "No <b>way</b>" });
    a.click();
    await settle();
    expect(a.textContent).toBe(text("follow"));
    expect(a.disabled).toBe(false);
    expect(window.showAlert).toHaveBeenCalledWith("No &lt;b&gt;way&lt;/b&gt;", "error");
  });
});
