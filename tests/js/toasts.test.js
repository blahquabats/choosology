/**
 * Short messages at the top of the page (scripts/toasts.js, showAlert()).
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const slips = () => Array.from(document.querySelectorAll("#alertbox .slip:not(.is-leaving)"));

describe("showAlert", () => {
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML = "<div id='alertbox'></div>";
    require("./helpers/i18n")(["common"]);
    window.eval(read("scripts/toasts.js"));
  });
  afterEach(() => jest.useRealTimers());

  test("shows plain text, never markup, in the type's colour", () => {
    window.showAlert("No <b>way</b>", "error");
    window.showAlert("Hello");
    expect(slips()[0].querySelector(".slip-text").textContent).toBe("No <b>way</b>");
    expect(slips()[0].querySelector("b")).toBe(null);
    expect(slips()[0].getAttribute("role")).toBe("alert");
    expect(slips()[1].className).toBe("slip slip--info");
  });

  test("goes away by itself, problems later than good news", () => {
    window.showAlert("Sent.", "success");
    window.showAlert("Failed.", "error");
    jest.advanceTimersByTime(4100);
    expect(slips().length).toBe(1);
    jest.advanceTimersByTime(4100);
    expect(slips().length).toBe(0);
  });

  test("stacks three at most and doesn't repeat itself", () => {
    ["a", "a", "b", "c", "d"].forEach((s) => window.showAlert(s));
    expect(slips().map((s) => s.querySelector(".slip-text").textContent)).toEqual(["b", "c", "d"]);
  });

  test("an action runs once and closes; a caller can withdraw a slip", () => {
    const run = jest.fn();
    window.showAlert("Deleted", "info", { action: { label: "Undo", run } });
    slips()[0].querySelector(".slip-action").click();
    expect(run).toHaveBeenCalledTimes(1);
    expect(slips().length).toBe(0);
    window.showAlert("x").close();
    expect(slips().length).toBe(0);
  });

  test("My Office uses it instead of browser alerts", () => {
    expect(read("scripts/office.js")).not.toMatch(/window\.alert\(/);
  });

  test("the Undo slip is withdrawn when Undo would mean something else", () => {
    const vised = read("vised/vised.js");
    ["visedPushUndo(rec)", "visedUndo()"].forEach((f) => {
      const at = vised.indexOf("function " + f);
      expect(vised.slice(at, at + 260)).toContain("visedCloseUndoSlip()");
    });
  });
});
