/** The card over a member's name (scripts/member-card.js): on a rest of the mouse, for members only. */
const fs = require("fs");
const path = require("path");
const SRC = fs.readFileSync(path.join(__dirname, "../../scripts/member-card.js"), "utf8");

const link = (i = 0) => document.querySelectorAll("a[data-t]")[i];
const card = () => document.querySelector(".member-card");
function pointer(type, el, to, kind = "mouse") {
  const e = new Event(type, { bubbles: true });
  Object.assign(e, { pointerType: kind, relatedTarget: to || null });
  el.dispatchEvent(e);
}

describe("Member card", () => {
  let asked, answer;
  beforeAll(() => {
    window.choosologyUrl = (p) => "/" + p;
    window.jQuery = { getJSON: (url, data) => {
      asked.push(data.user);
      const r = { done(f) { if (answer) f(answer); return r; }, fail(f) { if (!answer) f({}); return r; } };
      return r;
    } };
    Element.prototype.getClientRects = () => [{ left: 10, top: 10, bottom: 20 }];
    window.eval(SRC);
  });
  beforeEach(() => {
    jest.useFakeTimers();
    window.dispatchEvent(new Event("hashchange"));
    document.body.innerHTML = '<a data-t href="#/author/Ada%20L">Ada L</a><a data-t href="#/author/me">Me</a><button data-follow-user="Ada L"></button><p>x</p>';
    document.body.setAttribute("data-logged-in", "1");
    document.body.setAttribute("data-user", "Me");
    document.querySelector("button").click(); /* forgets what earlier tests fetched */
    asked = [];
    answer = { ok: 1, html: '<b>Ada</b><button data-message-to="Ada L">Message</button>' };
  });
  afterEach(() => jest.useRealTimers());

  test("opens after a rest, stays while pointed at, and is asked for once", () => {
    pointer("pointerover", link());
    jest.advanceTimersByTime(200);
    expect(asked).toEqual([]);
    jest.advanceTimersByTime(200);
    expect(asked).toEqual(["Ada L"]);
    expect(card().textContent).toContain("Ada");
    pointer("pointerout", link(), document.querySelector("p"));
    jest.advanceTimersByTime(100);
    pointer("pointerover", card());
    jest.advanceTimersByTime(1000);
    expect(card()).not.toBeNull();
    pointer("pointerout", card(), document.querySelector("p"));
    jest.advanceTimersByTime(300);
    expect(card()).toBeNull();
    pointer("pointerover", link());
    jest.advanceTimersByTime(400);
    expect(card()).not.toBeNull();
    expect(asked).toHaveLength(1);
  });

  test("passing over a name asks for nothing", () => {
    pointer("pointerover", link());
    pointer("pointerout", link(), document.querySelector("p"));
    jest.advanceTimersByTime(2000);
    expect(asked).toEqual([]);
    expect(card()).toBeNull();
  });

  test("not for your own name, a finger, or someone signed out", () => {
    pointer("pointerover", link(1));
    jest.advanceTimersByTime(500);
    pointer("pointerover", link(), null, "touch");
    jest.advanceTimersByTime(500);
    document.body.removeAttribute("data-logged-in");
    pointer("pointerover", link());
    jest.advanceTimersByTime(500);
    expect(asked).toEqual([]);
  });

  test.each([
    ["Escape", () => document.dispatchEvent(Object.assign(new Event("keydown", { bubbles: true }), { key: "Escape" }))],
    ["scrolling", () => document.dispatchEvent(new Event("scroll"))],
    ["a new page", () => window.dispatchEvent(new Event("hashchange"))],
    ["Message", () => card().querySelector("button").click()],
    ["a click elsewhere", () => document.querySelector("p").click()],
  ])("%s closes it", (_, act) => {
    pointer("pointerover", link());
    jest.advanceTimersByTime(400);
    expect(card()).not.toBeNull();
    act();
    expect(card()).toBeNull();
  });

  test("no card for a removed member, and none when the request fails", () => {
    answer = { ok: 0 };
    pointer("pointerover", link());
    jest.advanceTimersByTime(400);
    expect(card()).toBeNull();
    pointer("pointerout", link(), document.querySelector("p"));
    jest.advanceTimersByTime(10);
    document.querySelector("button").click();
    answer = null;
    pointer("pointerover", link());
    jest.advanceTimersByTime(400);
    expect(card()).toBeNull();
  });
});
