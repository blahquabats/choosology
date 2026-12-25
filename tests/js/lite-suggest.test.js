/**
 * Classic -> Lite suggestion banner: shows on phones even though Classic has no
 * viewport tag (phones lay Classic out at ~980px, so the 720px media query alone misses them).
 */
const fs = require("fs");
const path = require("path");

const SRC = fs.readFileSync(path.join(__dirname, "../../scripts/lite-suggest.js"), "utf8");

require("./helpers/i18n")(["common"]);

function boot({ narrowQuery = false, coarse = false, screenWidth = 1920, screenHeight = 1080 }) {
  document.body.innerHTML = '<div class="contentcontainer"></div>';
  document.cookie = "choosology_ui=; Max-Age=0; path=/";
  document.cookie = "choosology_ui_suggest_dismiss=; Max-Age=0; path=/";
  sessionStorage.clear();
  delete window.__choosologyLiteSuggestInit;
  window.matchMedia = (q) => ({
    matches: q.includes("max-width: 720px") ? narrowQuery : q.includes("pointer: coarse") ? coarse : false,
  });
  Object.defineProperty(window, "screen", { configurable: true, value: { width: screenWidth, height: screenHeight } });
  // eslint-disable-next-line no-eval
  window.eval(SRC);
  return document.getElementById("lite_suggest_banner");
}

describe("Lite suggestion banner", () => {
  test("shows on a touch phone laid out at desktop width", () => {
    const banner = boot({ coarse: true, screenWidth: 390, screenHeight: 844 });
    expect(banner).not.toBeNull();
    expect(banner.classList.contains("lite-suggest--phone")).toBe(true);
    expect(banner.parentNode).toBe(document.body);
    expect(banner.textContent).toContain("Switch to Choosology 3.1");
  });

  test("shows when the viewport itself is narrow", () => {
    expect(boot({ narrowQuery: true })).not.toBeNull();
  });

  test("does not show on a desktop or a large touch screen without a narrow viewport", () => {
    expect(boot({ coarse: false, screenWidth: 390 })).toBeNull();
    expect(boot({ coarse: true, screenWidth: 1024, screenHeight: 1366 })).toBeNull();
  });
});
