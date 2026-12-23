/**
 * What a visitor sees when a page, the comments or a save fails (lib/errors.php on the server).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

describe("failures in Classic", () => {
  let load, reason;
  beforeAll(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    require("./helpers/i18n")(["common", "messages"]);
    window.eval(read("scripts/choosology.js"));
    load = window.loadErrorHtml;
    reason = window.requestErrorText;
  });

  test("a window shows the server's notice, and only that", () => {
    const html = load({ responseText: "<p>half a page</p><div class='site-error' role='alert'><h2>Oops</h2></div><script>window.ran = 1</script>" });
    expect(html).toContain("<h2>Oops</h2>");
    expect(html).not.toContain("half a page");
    expect(window.ran).toBeUndefined();
  });

  test("anything else gets our own words", () => {
    [undefined, {}, { responseText: "" }, { responseText: "<h1>502 Bad Gateway</h1>" }].forEach((xhr) => {
      expect(load(xhr)).toContain(window.i18n.th("common.error.window"));
    });
  });

  test("a failed save gives the server's reason when there is one", () => {
    expect(reason({ responseJSON: { ok: 0, error: "Because." } })).toBe("Because.");
    expect(reason({ responseJSON: { error: 5 } })).toBe(window.i18n.t("common.network_error"));
    expect(reason({})).toBe(window.i18n.t("common.network_error"));
  });

  test("every window uses it, so none keeps its spinner", () => {
    expect(read("scripts/index.js")).toMatch(/status === "error"\) \{\s*toshow\.html\(loadErrorHtml\(xhr\)\);/);
  });
});
