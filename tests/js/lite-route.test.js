/**
 * Classic -> Lite routing (scripts/lite-route.js): phones and Lite-preferring visitors go
 * to the matching Lite page unless they explicitly chose Classic or the URL says ?stay=1.
 */
const { liteTarget, decide, sharedTarget, liteHere } = require("../../scripts/lite-route.js");

const phone = { matchMedia: (q) => ({ matches: q.includes("pointer: coarse") }), screen: { width: 390, height: 844 }, navigator: {} };
const desktop = { matchMedia: () => ({ matches: false }), screen: { width: 1920, height: 1080 }, navigator: {} };

describe("liteTarget", () => {
  test.each([
    ["", "lite/index.php"],
    ["#/home", "lite/index.php"],
    ["#/view/1166", "lite/view.php?id=1166"],
    ["#/view/1166/comments", "lite/comments.php?id=1166"],
    ["#/view/12/34", "lite/view.php?id=12&screen=34"],
    ["#/view/abcdefghij2345678kmn", "lite/view.php?key=abcdefghij2345678kmn"],
    ["#/view/abcdefghij2345678kmn/34", "lite/view.php?key=abcdefghij2345678kmn&screen=34"],
    ["#/viewadv/42", "lite/view.php?id=42"],
    ["#/browse", "lite/browse.php"],
    ["#/news/7", "lite/news.php?id=7"],
    ["#/news", "lite/news.php"],
    ["#/author/Navy%20Alpha", "lite/author.php?user=Navy%20Alpha"],
    ["#/office/Navy%20Alpha", "lite/visit.php?user=Navy%20Alpha"],
    ["#/try/play", "lite/try.php"],
    ["#/mystuff/ledger", "lite/ledger.php"],
    ["#/signin", "lite/login.php"],
    ["#/edit/12", "lite/write.php?id=12"],
    ["#/mystuff/experiments", "lite/write.php"],
    ["#/mystuff/results", "lite/results.php"],
    ["#/mystuff", "lite/office.php"],
  ])("%s -> %s", (hash, target) => {
    expect(liteTarget(hash)).toBe(target);
  });

  test.each(["#/mystuff/messages", "#/mystuff/furnishings", "#/admin"])("%s stays in Classic", (hash) => {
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
    expect(decide({ pref: "classic" }, "#/admin", phone)).toBeNull();
    expect(decide({ pref: "classic" }, "#/edit/9", phone)).toBe("/lite/write.php?id=9");
  });
});

describe("a shared link (a Lite story page)", () => {
  const at = (win) => ({ ...win, location: { protocol: "https:", host: "choosology.com" } });
  const shared = { classic: "/index.php#/view/5" };
  test("opens Classic on a computer, from outside the site", () => {
    expect(sharedTarget(shared, "", at(desktop))).toBe("/index.php#/view/5");
    expect(sharedTarget(shared, "https://forum.example/choosology.com/", at(desktop))).toBe("/index.php#/view/5");
  });
  test("stays in Lite on a phone, and for someone moving about in Lite", () => {
    expect(sharedTarget(shared, "", at(phone))).toBeNull();
    expect(sharedTarget(shared, "https://choosology.com/lite/browse.php", at(desktop))).toBeNull();
    expect(sharedTarget(undefined, "", at(desktop))).toBeNull();
  });
});

describe("the Lite button", () => {
  const place = { story: "5", screen: "77", from: "70", depth: 2 };
  test("keeps the reader's place in a story", () => {
    expect(liteHere("#/view/5", place)).toBe("lite/view.php?id=5&screen=77&from=70");
    expect(liteHere("#/view/6", place)).toBe("lite/view.php?id=6");
    expect(liteHere("#/browse", place)).toBe("lite/browse.php");
    expect(liteHere("#/view/5", null)).toBe("lite/view.php?id=5");
    const byKey = { story: "abcdefghij2345678kmn", screen: "77", from: "70" };
    expect(liteHere("#/view/abcdefghij2345678kmn", byKey)).toBe("lite/view.php?key=abcdefghij2345678kmn&screen=77&from=70");
  });
});
