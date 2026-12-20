/**
 * Share buttons (scripts/share-story.js): never navigate away; when copying is
 * unavailable, show the link selected for copying by hand.
 */
const fs = require("fs");
const path = require("path");

const SRC = fs.readFileSync(path.join(__dirname, "../../scripts/share-story.js"), "utf8");
const I18N = fs.readFileSync(path.join(__dirname, "../../scripts/i18n.js"), "utf8");
const READER = JSON.parse(fs.readFileSync(path.join(__dirname, "../../lang/en/reader.json"), "utf8"));

describe("Share button", () => {
  beforeEach(() => {
    document.body.innerHTML =
      '<div><a href="https://x.test/lite/view.php?id=5" data-share-url="https://x.test/lite/view.php?id=5" data-share-title="Story">Share</a></div>';
    delete window.__choosologyShareInit;
    document.execCommand = () => false;
    window.CHOOSOLOGY_I18N = { locale: "en", messages: {} };
    Object.keys(READER).filter((k) => k[0] !== "_").forEach((k) => { window.CHOOSOLOGY_I18N.messages[k] = READER[k].message; });
    window.eval(I18N);
    window.eval(SRC);
  });

  test("falls back to a selected link box when copying is unavailable", () => {
    const link = document.querySelector("[data-share-url]");
    const evt = new MouseEvent("click", { bubbles: true, cancelable: true });
    link.dispatchEvent(evt);
    expect(evt.defaultPrevented).toBe(true);
    const box = link.nextElementSibling;
    expect(box && box.classList.contains("share-link-box")).toBe(true);
    expect(box.value).toBe("https://x.test/lite/view.php?id=5");
    expect(link.textContent).toBe("Copy this link");
  });
});
