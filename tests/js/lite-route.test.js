/**
 * Classic -> Lite routing (scripts/lite-route.js): phones and Lite-preferring visitors go
 * to the matching Lite page unless they explicitly chose Classic or the URL says ?stay=1.
 */
const { liteTarget, decide } = require("../../scripts/lite-route.js");

const phone = { matchMedia: (q) => ({ matches: q.includes("pointer: coarse") }), screen: { width: 390, height: 844 }, navigator: {} };
const desktop = { matchMedia: () => ({ matches: false }), screen: { width: 1920, height: 1080 }, navigator: {} };

describe("liteTarget", () => {
  test.each([
    ["", "lite/index.php"],
    ["#/home", "lite/index.php"],
    ["#/view/1166", "lite/view.php?id=1166"],
    ["#/view/12/34", "lite/view.php?id=12&screen=34"],
    ["#/viewadv/42", "lite/view.php?id=42"],
    ["#/browse", "lite/browse.php"],
    ["#/news/7", "lite/news.php?id=7"],
    ["#/news", "lite/news.php"],
    ["#/author/Navy%20Alpha", "lite/author.php?user=Navy%20Alpha"],
    ["#/try/play", "lite/try.php"],
    ["#/mystuff/ledger", "lite/ledger.php"],
    ["#/signin", "lite/login.php"],
  ])("%s -> %s", (hash, target) => {
    expect(liteTarget(hash)).toBe(target);
  });

  test.each(["#/edit/12", "#/mystuff", "#/mystuff/experiments", "#/admin"])("%s stays in Classic", (hash) => {
    expect(liteTarget(hash)).toBeNull();
  });
});

describe("decide", () => {
  test("a phone with no explicit choice goes to the matching Lite page", () => {
    expect(decide({ pref: "classic", base: "" }, "#/view/5", phone)).toBe("/lite/view.php?id=5");
  });
  test("an explicit Classic choice stays on a phone", () => {
    expect(decide({ pref: "classic", explicitClassic: true }, "#/view/5", phone)).toBeNull();
  });
  test("?stay=1 always stays", () => {
    expect(decide({ pref: "lite", stay: true }, "#/view/5", phone)).toBeNull();
  });
  test("a Lite preference redirects on desktop too, keeping the story", () => {
    expect(decide({ pref: "lite", base: "/sub" }, "#/view/5", desktop)).toBe("/sub/lite/view.php?id=5");
  });
  test("desktop with no Lite preference stays", () => {
    expect(decide({ pref: "classic" }, "#/view/5", desktop)).toBeNull();
  });
  test("Classic-only pages stay even for phones", () => {
    expect(decide({ pref: "classic" }, "#/edit/9", phone)).toBeNull();
  });
});
