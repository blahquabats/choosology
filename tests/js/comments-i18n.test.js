/**
 * Comments box: what it sends, what it does with the answer, and its own words.
 */
const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "../..");
function load(rel) {
  window.eval(fs.readFileSync(path.join(root, rel), "utf8"));
}

describe("comments box", () => {
  const page = (words) => "<div class='comments-page'>" + words + "</div>";
  let sent, answer;

  beforeAll(() => {
    load("scripts/vendor/jquery-3.8.0/jquery.min.js");
    require("./helpers/i18n")(["common", "messages"]);
    load("scripts/choosology.js");
  });

  beforeEach(() => {
    document.body.innerHTML =
      "<section data-comments='adv1' data-screen='7'>" +
      "<form data-comments-form><input type='hidden' name='action' value='add'><input type='hidden' name='name' value='adv1'><input type='hidden' name='screen' value='7'>" +
      "<textarea name='text' maxlength='500'></textarea><span data-comments-left></span><button type='submit'>Submit</button></form>" +
      page("<form data-comment-undo><input type='hidden' name='action' value='delete'><input type='hidden' name='cid' value='5'><button type='submit'>Delete</button></form>" +
        "<button type='button' data-comments-to='2'>Older</button>") + "</section>";
    window.showAlert = jest.fn();
    window.Element.prototype.scrollIntoView = jest.fn();
    sent = [];
    answer = { ok: 1, html: page("new page"), said: "Comment posted!" };
    jest.spyOn(window.$, "ajax").mockImplementation((o) => {
      sent.push(o);
      return answer ? window.$.Deferred().resolve(answer).promise() : window.$.Deferred().reject({ responseJSON: { error: "The lab is closed" } }).promise();
    });
  });
  afterEach(() => window.$.ajax.mockRestore());

  const area = () => document.querySelector("textarea");
  const submit = (sel) => window.$(sel).trigger("submit");
  const fields = (o) => Object.fromEntries(o.data.map((f) => [f.name, f.value]));

  test("a posted comment goes by POST, shows the new page and clears the box", () => {
    area().value = "one\ntwo";
    submit("[data-comments-form]");
    expect(sent[0]).toMatchObject({ type: "POST", url: "ajax/fetchcomments.php" });
    expect(fields(sent[0])).toMatchObject({ action: "add", name: "adv1", screen: "7" });
    expect(fields(sent[0]).text.replace("\r", "")).toBe("one\ntwo");
    expect(document.querySelector(".comments-page").textContent).toBe("new page");
    expect(window.showAlert).toHaveBeenCalledWith("Comment posted!", "success");
    expect(area().value).toBe("");
  });

  test("a refused or lost one keeps the words and frees the button", () => {
    area().value = "draft";
    answer = { ok: 0, error: "Too quick!" };
    submit("[data-comments-form]");
    expect(window.showAlert).toHaveBeenCalledWith("Too quick!", "error");
    answer = null;
    submit("[data-comments-form]");
    expect(window.showAlert).toHaveBeenLastCalledWith("The lab is closed", "error");
    expect(area().value).toBe("draft");
    expect(document.querySelector("[data-comments-form] button").disabled).toBe(false);
  });

  test("an empty comment isn't sent", () => {
    area().value = "   ";
    submit("[data-comments-form]");
    expect(sent).toHaveLength(0);
    expect(window.showAlert).toHaveBeenCalledWith("Nothing entered!", "error");
  });

  test("deleting is a POST too, and turning the page is not", () => {
    submit("[data-comment-undo]");
    expect(sent[0].type).toBe("POST");
    expect(fields(sent[0])).toEqual({ action: "delete", cid: "5" });
    document.querySelector(".comments-page").innerHTML = "<button type='button' data-comments-to='2'>Older</button>";
    window.$("[data-comments-to]").trigger("click");
    expect(sent[1]).toMatchObject({ type: "GET", data: { name: "adv1", screen: "7", page: "2" } });
  });

  test("it counts what is left once you type", () => {
    area().value = "x".repeat(499);
    window.$(area()).trigger("input");
    expect(document.querySelector("[data-comments-left]").textContent).toBe("1 character left");
    area().value = "";
    window.$(area()).trigger("input");
    expect(document.querySelector("[data-comments-left]").textContent).toBe("(500 characters max)");
  });

  test("a rating is a POST", () => {
    window.$.ajax.mockImplementation((o) => { sent.push(o); return window.$.Deferred().promise(); });
    window.sendRating(4, 1, 7);
    expect(sent[0]).toMatchObject({ type: "POST", url: "ratjax.php" });
  });
});
