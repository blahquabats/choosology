---
paths:
  - "connect.php"
  - "ajax/*.php"
  - "ratjax.php"
  - "vised/save*.php"
  - "lib/{request-helpers,html-sanitizer,choosology-core}.php"
  - "scripts/clean_author_content.php"
  - "lite/{login,prefs,switch,account,rate,structure}.php"
---

# Request input, author content and links between pages

- **Request input** (being moved off global escaping, page by page): `connect.php` still rewrites every `$_POST`/`$_GET` string with SQL + HTML escaping for older pages, but keeps the request as sent. **New pages, and any page you change substantially,** opt out: `define('CHOOSOLOGY_RAW_REQUEST', true);` before the first `require` of `connect.php` / `auxfuncs.php` / `lite/_bootstrap.php`; read input with `choosology_get()` / `choosology_post()` / `choosology_get_int()` / `choosology_post_int()` (`lib/request-helpers.php`; these also work on older pages); query with prepared statements via `choosology_db_one()` / `choosology_db_all()` / `choosology_db_value()` / `choosology_db_exec()` (`lib/db-helpers.php`); escape at output. A unit test checks opted-in pages (declared before connect.php, no `choosology_undo_connect_string_mutation()`, no `$_GET`/`$_POST` inside SQL) and that the list of them only grows. JSON endpoints read `php://input` and were never escaped.
- **Author content** (`lib/html-sanitizer.php`): authors style text only through TinyMCE (its source-code view included) and by pasting; nothing they save can run script or break the page. Rich fields go through `choosology_html_sanitize($html, $profile)` (an allowlist: profiles `block` screen text, `inline` choice labels, `bio` profile notes, `title`) **on save and again on display**: `choosology_screen_body_html()` / `choosology_choice_label_html()` / `choosology_title_html()` / `choosology_description_html()`. For a title as plain text (small cards, lists) use `choosology_title_text()` and escape it; older titles are stored entity-encoded, so `choosology_plain_text_html()` would show their markup. Plain fields (titles, notes, tags, screen labels) are stored with tags stripped and shown with `choosology_plain_text_html()`; colours with `choosology_css_color_or()`; stored CSS with `choosology_css_decl_safe()`. The editors take their element/style lists from `choosology_html_editor_config()`, so the editor keeps what the server keeps. New places that save or show author text must use these. `php scripts/clean_author_content.php` (report; `--apply`) cleans rows saved before; run it once on staging, then production. A unit test holds attack and page-breaking cases.
- **Cross-site posts:** `connect.php` refuses any POST/PUT/DELETE whose `Origin` header names another site, or `null` (`choosology_enforce_same_origin()`; allowed: the request's Host and the `public_url` host). Requests with no `Origin` (scripts, mail providers' one-click unsubscribe) pass. Session cookies are also `SameSite=Lax`.
- **Redirects** to a `next` parameter go through `choosology_safe_redirect_path()` (`lib/choosology-core.php`), which refuses other hosts, schemes and backslashes; a return to a Lite page uses `choosology_safe_lite_page()` (built on it) and then `choosology_lite_url()`.
