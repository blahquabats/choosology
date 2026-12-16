/**
 * Classic My Information: a balanced personnel file (Lab ID | Bio, then Reading &
 * display + Help & reminders | Lab bulletin, then a password strip), with every
 * control the save script reads still on the page.
 */
const fs = require("fs");
const path = require("path");

const page = fs.readFileSync(path.join(__dirname, "../../mystuff/account.php"), "utf8").replace(/\r\n/g, "\n");
const css = fs.readFileSync(path.join(__dirname, "../../style/choosology.css"), "utf8").replace(/\r\n/g, "\n");

describe("My Information layout", () => {
  test("cards sit in balanced rows, in reading order", () => {
    const order = ["ms-account-row--top", "ms-account-note--id", "ms-account-note--bio", "ms-account-row--mid",
      "ms-account-stack", "ms-account-note--display", "ms-account-note--help", "ms-account-note--bulletin",
      "ms-account-note--password"];
    let last = -1;
    order.forEach((cls) => {
      const at = page.indexOf(cls);
      expect(at).toBeGreaterThan(last);
      last = at;
    });
    expect(css).toContain("grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);");
    expect(css).toContain("@container ms-account (max-width: 700px)");
    expect(page).not.toContain("ms-account-note--settings");
  });

  test("every control the save script reads is still there", () => {
    ["acct_pic", "acct_pic_open", "acct_pic_clear", "acct_email", "acct_about", "acct_view_restricted",
      "acct_date_format_mdy", "acct_date_format_dmy", "acct_ui_mode_classic", "acct_ui_mode_lite",
      "acct_guide_enabled", "acct_clipboard_auto", "acct_newsletter", "acct_bulletin_options",
      "acct_current_password", "acct_new_password", "acct_confirm_password", "acct_save", "acct_status",
      "acct_remove_password", "acct_remove_confirm", "acct_remove"].forEach((id) => {
      expect(page).toContain('id="' + id + '"');
    });
  });

  test("removing the account stays folded away until opened", () => {
    expect(page).toContain('<details class="ms-account-remove">');
    expect(page).toContain("<summary id=\"ms-account-remove-heading\">Remove profile and submitted content&hellip;</summary>");
  });
});
