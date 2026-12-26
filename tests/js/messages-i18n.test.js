/**
 * CLIC notifications dropdown and inbox list read their wording from lang/en/messages.json.
 */
const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "../..");
function load(rel) {
  window.eval(fs.readFileSync(path.join(root, rel), "utf8"));
}

describe("CLIC wording", () => {
  let replies;
  beforeAll(() => {
    load("scripts/vendor/jquery-3.8.0/jquery.min.js");
    require("./helpers/i18n")(["common", "messages"]);
    load("scripts/lib/choosology-utils.js");
    load("scripts/dialogs.js");
    load("scripts/messages.js");
    window.$.ajax = (opts) => {
      const payload = JSON.parse(opts.data);
      return window.$.Deferred().resolve(replies[payload.action]).promise();
    };
  });

  test("dropdown shows the count, untitled messages and the right links", () => {
    replies = {
      recent: {
        ok: 1,
        unread: 2,
        items: [
          { id: 1, from: "alice", title: "", preview: "hi", sent: "now", seen: false, type: "normal" },
          { id: 2, from: "Choosology", title: "Degree awarded", preview: "", sent: "now", seen: false, type: "system" },
        ],
      },
    };
    window.ChoosologyMessages.openModal();
    const modal = document.getElementById("msg_quick_modal");
    expect(document.getElementById("msg_quick_title").textContent).toBe("New (2)");
    expect(modal.querySelector("#msg_quick_mark_all").textContent).toBe("Mark all as read");
    expect(modal.querySelector("#msg_quick_inbox").textContent).toBe("Open full inbox");
    const items = modal.querySelectorAll(".msg-quick-item");
    expect(items[0].querySelector(".msg-quick-item-title").textContent).toBe("(no subject)");
    expect(items[0].querySelector(".msg-quick-link").textContent).toBe("Open / reply");
    expect(items[0].textContent).toContain("Report");
    expect(items[1].querySelector(".msg-quick-link").textContent).toBe("Open");
    expect(items[1].querySelector(".msg-quick-item-main").getAttribute("title")).toBe("Click to mark as read");
  });

  test("inbox list status and unread badge", () => {
    document.body.insertAdjacentHTML(
      "beforeend",
      "<button data-unread='0' class='msg-login-notify'><span id='msg_unread_badge' hidden></span></button><div id='msg_center'><button class='msg-folder' data-folder='inbox'></button>" +
        "<div id='msg_list_status'></div><ul id='msg_list'></ul><div id='msg_pager' hidden><span id='msg_page_label'></span>" +
        "<button id='msg_prev'></button><button id='msg_next'></button></div></div>"
    );
    replies = {
      list: { ok: 1, total: 30, unread: 3, items: [{ id: 5, from: "bob", title: "Hi", preview: "", sent: "", seen: false }] },
    };
    window.ChoosologyMessages.initCenter(document.getElementById("msg_center"));
    expect(document.getElementById("msg_list_status").textContent).toBe("30 messages · 3 unread");
    expect(document.getElementById("msg_page_label").textContent).toBe("Page 1 / 2");
    expect(document.getElementById("msg_unread_badge").textContent).toBe("3");
    expect(document.querySelector(".msg-login-notify").getAttribute("aria-label")).toBe("CLIC messages, 3 unread");
    const row = document.querySelector("#msg_list button.msg-list-title");
    expect(row.textContent).toBe("Hi");
    expect(row.getAttribute("aria-label")).toBe("Hi, unread");
  });
});
