/**
 * What a first visit downloads: big libraries, admin tools and other windows' backgrounds wait
 * until a window needs them, and every file of ours carries a version that follows its content.
 */
const fs = require("fs");
const path = require("path");
const root = path.join(__dirname, "../..");
const read = (f) => fs.readFileSync(path.join(root, f), "utf8").replace(/\r\n/g, "\n");
const index = read("index.php");
const shell = read("scripts/index.js");
const fn = (name) => shell.slice(shell.indexOf("function " + name + "("), shell.indexOf("\n}\n", shell.indexOf("function " + name + "(")) + 3);

describe("a first visit", () => {
  test("doesn't fetch the graph library, colour picker or admin tools", () => {
    const tags = index.match(/<(script|link)[^>]*(src|href)=[^\n]*/g).join("\n");
    ["konva", "minicolors", "editor-panels", "restricted", "office-admin", "degree-admin"].forEach((name) => expect(tags).not.toContain(name));
    expect(shell.match(/needs: "editor"/g)).toHaveLength(2);
    expect(shell.match(/needs: "admin"/g)).toHaveLength(1);
    expect(index).toMatch(/usertype'\] >= 1\) \{\s*\$choosology_parts\['admin'\]/);
  });

  test("sends visitors the words their scripts use", () => {
    const sent = index.match(/: array\(('common'[^)]*)\)\)/)[1].match(/\w+/g);
    const from = index.indexOf("<?php if ($choosology_member) { /* Signing in reloads");
    const visitorScripts = [...index.slice(0, from).matchAll(/<script src=['"]<\?php echo choosology_asset\('([^']+)'\)/g)].map((m) => m[1]);
    expect(visitorScripts.length).toBeGreaterThan(8);
    visitorScripts.concat("scripts/view.js").forEach((file) => {
      const used = [...read(file).matchAll(/i18n\.th?\(\s*["'](\w+)\./g)].map((m) => m[1]);
      // Creating an experiment (editor.*) needs an account.
      used.filter((ns) => !(file === "scripts/choosology.js" && ns === "editor")).forEach((ns) => expect([file, sent]).toEqual([file, expect.arrayContaining([ns])]));
    });
    expect(read("vised.php")).toMatch(/empty\(\$_SESSION\['user'\]\)\) \{\s*echo choosology_i18n_script_html\(array\('editor', 'resources'\)\)/);
  });

  test("no version is typed by hand", () => {
    const files = ["index.php", "view.php", "vised.php", "resetpass.php", "lite/_bootstrap.php", "lite/view.php", "mystuff/messages.php"];
    files.forEach((f) => expect([f, read(f).match(/\.(js|css)\?v=/)]).toEqual([f, null]));
    expect(read(".htaccess")).toContain("max-age=31536000, immutable");
  });
});

describe("parts and backgrounds", () => {
  let api;
  beforeAll(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    window.choosologyUrl = (p) => "/" + p;
    api = new Function("$", "window", "choosologyUrl", "var partsLoading = {};" + fn("needPart") + fn("showBackground") + "return { needPart, showBackground };")(window.$, window, window.choosologyUrl);
  });

  test("a part is fetched once, in order, and again after a failure", async () => {
    window.CHOOSOLOGY_PARTS = { editor: ["style/a.css?v=1", "scripts/b.js?v=1", "scripts/c.js"] };
    const added = () => [...document.head.querySelectorAll("link, script")].map((e) => e.getAttribute("href") || e.getAttribute("src"));
    let state = "";
    const first = api.needPart("editor").fail(() => { state = "failed"; });
    expect(added()).toEqual(["/style/a.css?v=1", "/scripts/b.js?v=1", "/scripts/c.js"]);
    expect(document.head.querySelector("script").async).toBe(false);
    expect(api.needPart("editor")).toBe(first);
    document.head.querySelectorAll("script")[1].onerror();
    expect(state).toBe("failed");
    document.head.innerHTML = "";
    const again = api.needPart("editor").done(() => { state = "ready"; });
    expect(again).not.toBe(first);
    document.head.querySelectorAll("link, script").forEach((e) => e.onload());
    expect(state).toBe("ready");
    expect(api.needPart(undefined).state()).toBe("resolved");
  });

  test("a background is fetched when first wanted and only then laid over the old one", () => {
    document.body.innerHTML = "<div id='fakebackground'><img src='a.jpg' class='is-shown'><img data-src='b.jpg'><img data-src='c.jpg'></div>";
    const [a, b, c] = document.querySelectorAll("#fakebackground img");
    let arrived = false;
    [b, c].forEach((img) => Object.defineProperty(img, "complete", { get: () => arrived }));
    api.showBackground(1);
    api.showBackground(2);
    expect([b.getAttribute("src"), c.getAttribute("src"), a.className]).toEqual(["b.jpg", "c.jpg", "is-shown"]);
    arrived = true;
    window.$(b).trigger("load"); // no longer wanted
    expect(b.className).toBe("");
    window.$(c).trigger("load");
    expect([a.className, b.className, c.className]).toEqual(["is-under", "", "is-shown"]);
  });
});
