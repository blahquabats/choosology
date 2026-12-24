/**
 * The Lab guide and the Clipboard both open by themselves: the guide goes first
 * (scripts/guide.js, scripts/clipboard.js).
 */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");

describe("the Lab guide before the Clipboard", () => {
  let sent;
  beforeEach(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    document.body.innerHTML = "";
    window.CHOOSOLOGY_GUIDE = 1;
    window.CHOOSOLOGY_FIRST_LOGIN = 0;
    sent = [];
    window.jQuery.ajax = () => { const d = window.jQuery.Deferred(); sent.push(d); return d; };
    window.eval(read("scripts/guide.js"));
  });
  const tick = () => new Promise((r) => setTimeout(r, 20)); /* $.when() answers a moment later */
  const speaks = { ok: 1, offer: { html: "<div id='guide_panel' data-feature='first_login'></div>" } };

  test("nothing asked: decided at once, and quiet", () => {
    const decided = jest.fn();
    window.ChoosologyGuide.whenDecided(decided);
    expect(decided).toHaveBeenCalledWith(false);
  });

  test("waits for the answer, then says whether the guide is speaking", async () => {
    const decided = jest.fn();
    window.ChoosologyGuide.signal("first_login");
    window.ChoosologyGuide.whenDecided(decided);
    expect(decided).not.toHaveBeenCalled();
    sent[0].resolve(speaks);
    await tick();
    expect(decided).toHaveBeenCalledTimes(1);
    expect(decided).toHaveBeenCalledWith(true);
  });

  test("a second question asked meanwhile is waited for too; a failed one doesn't hold things up", async () => {
    const decided = jest.fn();
    window.ChoosologyGuide.signal("first_login");
    window.ChoosologyGuide.whenDecided(decided);
    window.ChoosologyGuide.signal("graph_editor");
    sent[0].resolve({ ok: 1, offer: null });
    await tick();
    expect(decided).not.toHaveBeenCalled();
    sent[1].reject();
    await tick();
    expect(decided).toHaveBeenCalledWith(false);
  });

  test("the Clipboard asks before opening by itself", () => {
    const js = read("scripts/clipboard.js");
    const auto = js.slice(js.indexOf("function maybeAutoOpen"), js.indexOf("window.ChoosologyClipboard ="));
    expect(auto).toMatch(/whenDecided\(function \(speaking\) \{\s*if \(!speaking && shouldAutoOpen\(\)\)/);
  });
});
