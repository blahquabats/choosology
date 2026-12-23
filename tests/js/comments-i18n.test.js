/**
 * Comments box: catalog wording, one-sentence range, empty comments refused in the browser.
 */
const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "../..");
function load(rel) {
  window.eval(fs.readFileSync(path.join(root, rel), "utf8"));
}

function xml(parts) {
  const body =
    "<response><insertion>" + (parts.insertion || 0) + "</insertion><deletion>0</deletion><page>" + parts.page +
    "</page><id>adv1</id>" + parts.comments.map((c) => "<comments>" + c + "</comments>").join("") +
    "<num>" + parts.num + "</num><pagesize>" + parts.pagesize + "</pagesize><error>" + (parts.error || "0") + "</error></response>";
  return new DOMParser().parseFromString(body, "text/xml");
}

describe("comments box", () => {
  beforeAll(() => {
    load("scripts/vendor/jquery-3.8.0/jquery.min.js");
    require("./helpers/i18n")(["common", "messages"]);
    load("scripts/choosology.js");
  });

  beforeEach(() => {
    document.body.innerHTML =
      "<div class='CAcomments' data-ca-board='adv1' data-screen='0'>" +
      
      "<span id='CAcommentscountbeginadv1'></span><span id='CAcommentscountendadv1'></span><span id='CAcommentscountfulladv1'></span>" +
      "<div id='CAcommentsnextpageadv1'></div><div id='CAcommentslastpageadv1'></div>" +
      "<div id='CAcommentsholderadv1'></div></div><textarea id='CAtextadv1'></textarea>";
    window.showAlert = jest.fn();
  });

  test("a single page reads '1 to 2'", () => {
    window.loadCommentsResponse(xml({ page: 1, num: 2, pagesize: 20, comments: ["a", "b"] }));
    expect(document.getElementById("CAcommentscountbeginadv1").textContent).toBe("1 to 2");
    expect(document.getElementById("CAcommentsnextpageadv1").textContent).toBe("");
  });

  test("a middle page reads as one sentence and links both ways", () => {
    window.loadCommentsResponse(xml({ page: 2, num: 45, pagesize: 20, comments: ["a"] }));
    expect(document.getElementById("CAcommentscountbeginadv1").textContent).toBe("21 to 40 of 45");
    expect(document.getElementById("CAcommentscountendadv1").textContent).toBe("");
    expect(document.getElementById("CAcommentsnextpageadv1").textContent).toBe("Older ->");
    expect(document.getElementById("CAcommentslastpageadv1").textContent).toBe("<- Newer");
  });

  test("a failed post keeps the text; a posted one clears it", () => {
    const area = document.getElementById("CAtextadv1");
    area.value = "draft";
    window.loadCommentsResponse(xml({ page: 1, num: 0, pagesize: 20, comments: [], insertion: -1, error: "Comment blocked: Too quick!" }));
    expect(window.showAlert).toHaveBeenCalledWith("Comment blocked: Too quick!", "error");
    expect(area.value).toBe("draft");
    window.loadCommentsResponse(xml({ page: 1, num: 1, pagesize: 20, comments: ["x"], insertion: 1 }));
    expect(window.showAlert).toHaveBeenCalledWith("Comment posted!", "success");
    expect(area.value).toBe("");
  });

  test("adding, deleting and rating are posts, so a link can't do them", () => {
    const sent = [];
    const ajax = jest.spyOn(window.$, "ajax").mockImplementation((o) => { sent.push(o); return window.$.Deferred().promise(); });
    window.confirm = () => true;
    document.body.insertAdjacentHTML("beforeend", "<div id='CAloaderadv1'></div>");
    document.getElementById("CAtextadv1").value = " one\ntwo ";
    window.submitCAComment("adv1", 7);
    window.deleteCAComment("5", "adv1");
    window.sendRating(4, 1, 7);
    ajax.mockRestore();
    expect(sent.map((o) => o.type.toUpperCase())).toEqual(["POST", "POST", "POST"]);
    expect(sent.map((o) => o.url)).toEqual(["ajax/fetchcomments.php", "ajax/fetchcomments.php", "ratjax.php"]);
    expect(sent[0].data).toEqual({ action: "add", name: "adv1", screen: 7, text: "one\ntwo" });
    expect(sent[1].data).toMatchObject({ action: "delete", name: "adv1", cid: "5" });
  });

  test("an empty comment isn't sent", () => {
    const ajax = jest.spyOn(window.$, "ajax");
    document.getElementById("CAtextadv1").value = "   ";
    window.submitCAComment("adv1", 0);
    expect(ajax).not.toHaveBeenCalled();
    expect(window.showAlert).toHaveBeenCalledWith("Nothing entered!", "error");
  });
});
