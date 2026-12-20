/**
 * scripts/i18n.js: same formatting as lib/i18n.php (shared cases in tests/fixtures/i18n-cases.json).
 */
const fs = require("fs");
const path = require("path");

const SRC = fs.readFileSync(path.join(__dirname, "../../scripts/i18n.js"), "utf8");
const CASES = JSON.parse(fs.readFileSync(path.join(__dirname, "../fixtures/i18n-cases.json"), "utf8"));

function load(locale, messages) {
  window.CHOOSOLOGY_I18N = { locale, messages };
  window.eval(SRC);
  return window.i18n;
}

describe("i18n formatting", () => {
  test.each(CASES.plain)("plain: $msg ($locale)", (c) => {
    const i18n = load(c.locale, { "x.k": c.msg });
    expect(i18n.t("x.k", c.params)).toBe(c.out);
  });

  test.each(CASES.html)("html: $msg", (c) => {
    const i18n = load(c.locale, { "x.k": c.msg });
    expect(i18n.th("x.k", c.params, c.html)).toBe(c.out);
  });

  test("a missing key comes back as the key", () => {
    const warn = jest.spyOn(console, "warn").mockImplementation(() => {});
    const i18n = load("en", {});
    expect(i18n.t("reader.nope")).toBe("reader.nope");
    expect(warn).toHaveBeenCalledTimes(1);
    i18n.t("reader.nope");
    expect(warn).toHaveBeenCalledTimes(1);
    warn.mockRestore();
  });

  test("reads the English reader catalog", () => {
    const raw = JSON.parse(fs.readFileSync(path.join(__dirname, "../../lang/en/reader.json"), "utf8"));
    const messages = {};
    Object.keys(raw).filter((k) => k[0] !== "_").forEach((k) => { messages[k] = raw[k].message; });
    const i18n = load("en", messages);
    expect(i18n.t("reader.theater.exit")).toBe("Exit theater");
    expect(i18n.th("reader.rating.yours_stars", { rating: 4 })).toBe("Your rating: <b>4</b> stars");
  });
});
