/** Signed out while the editor is open: the strip becomes the form, and the save goes ahead after it. */
const fs = require("fs");
const path = require("path");
const root = path.join(__dirname, "../..");

const answer = (member, sentAt) => ({ sentAt, getResponseHeader: () => member });

describe("Signing in again from the editor", () => {
  beforeAll(() => {
    window.eval(fs.readFileSync(path.join(root, "scripts/vendor/jquery-3.8.0/jquery.min.js"), "utf8"));
    require("./helpers/i18n")(["common"]);
    window.eval(fs.readFileSync(path.join(root, "scripts/sign-in-again.js"), "utf8"));
  });
  beforeEach(() => {
    document.body.innerHTML = `<div id="topbox"><b id="who">Logged in as Ann</b></div>
      <template id="signin_again"><button id="visitor_signin"></button><div id="loginbox-inner"><input id="loginuser"><input id="loginpass"></div></template>
      <div id="visedcontainer"></div><input id="label"><button id="save"></button>`;
    document.body.setAttribute("data-logged-in", "1");
    document.body.setAttribute("data-user", "Ann");
    window.choosologyOpenSignIn = jest.fn((focus) => focus && document.getElementById("loginpass").focus());
    window.showAlert = jest.fn();
    window.choosologyReload = jest.fn();
  });
  afterEach(() => window.choosologySignedInAgain("Ann"));

  test("puts the form in the strip, waits, and puts everything back", () => {
    document.getElementById("save").focus();
    const strip = document.getElementById("who");
    const went = jest.fn();
    window.choosologySignInAgain(answer("0"), true).done(went);
    window.choosologySignInAgain(answer("0"), true).done(went);
    expect(document.getElementById("loginuser").value).toBe("Ann");
    expect(document.activeElement.id).toBe("loginpass");
    expect(document.getElementById("who")).toBeNull();
    expect(went).not.toHaveBeenCalled();
    expect(window.choosologySignedInAgain("ann")).toBe(true);
    expect(went).toHaveBeenCalledTimes(2);
    expect(document.getElementById("who")).toBe(strip);
    expect(document.getElementById("loginuser")).toBeNull();
    expect(document.activeElement.id).toBe("save");
  });

  test("an autosave doesn't take the keyboard from someone typing", () => {
    document.getElementById("label").focus();
    window.choosologySignInAgain(answer("0"), false);
    expect(window.choosologyOpenSignIn).toHaveBeenCalledWith(false);
    expect(document.activeElement.id).toBe("label");
    window.choosologySignInAgain(answer("0"), false);
    expect(window.choosologyOpenSignIn).toHaveBeenCalledTimes(1);
  });

  test("not when they are signed in, a visitor, or outside the editor; someone else starts the page again", () => {
    expect(window.choosologySignInAgain(answer("1"), true)).toBeNull();
    expect(window.choosologySignInAgain(undefined, true)).toBeNull();
    document.body.removeAttribute("data-logged-in");
    expect(window.choosologySignInAgain(answer("0"), true)).toBeNull();
    document.body.setAttribute("data-logged-in", "1");
    document.getElementById("visedcontainer").remove();
    expect(window.choosologySignInAgain(answer("0"), true)).toBeNull();
    document.body.insertAdjacentHTML("beforeend", '<div id="visedcontainer"></div>');
    window.choosologySignInAgain(answer("0"), true);
    expect(window.choosologySignedInAgain("Bob")).toBe(false);
  });

  test("a request sent before they came back goes ahead at once", () => {
    window.choosologySignInAgain(answer("0"), true);
    window.choosologySignedInAgain("Ann");
    const went = jest.fn();
    window.choosologySignInAgain(answer("0", Date.now() - 1000), false).done(went);
    expect(went).toHaveBeenCalled();
    expect(document.getElementById("who")).not.toBeNull();
  });
});
