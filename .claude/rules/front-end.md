---
paths:
  - "index.php"
  - "paths-config.php"
  - ".htaccess"
  - "scripts/{index,routes,effects,toasts,choosology}.js"
  - "scripts/vendor/**"
  - "style/choosology.css"
  - "lib/hints.php"
---

# What a visit downloads, motion, libraries and small shared pieces

- **Name scripts and stylesheets with `choosology_asset('scripts/x.js')`** (`paths-config.php`): it adds a version that follows the file, and `.htaccess` lets browsers keep versioned files for a year. Never type a `?v=` (a Jest test checks). Libraries under `scripts/vendor/` have theirs in the folder name. Pictures and fonts are rechecked daily, so a changed picture can take a day to reach everyone; give it a new name if that matters.
- Classic's `index.php` sends visitors only what they need; signed-in members also get messages, Clipboard, office, bookshelf and award scripts (signing in reloads the page). What a few windows need (the graph editor's Konva and MiniColors, the Admin tools) is listed in `$choosology_parts` there and fetched when a window whose `configmenu` entry says `needs: "editor"` first opens (`needPart()`, `scripts/index.js`). Background pictures likewise: `showBackground()` fetches one when a window with its `bgcol` opens.
- A visitor script may only use the message namespaces `index.php` sends to visitors (a Jest test checks); `vised.php` sends the editor's to people trying it out.
- **Motion:** Classic's windows and story screens come and go with `windowEffect()` (`scripts/effects.js`: `blind` and `slide`, drawn by the browser, finished by the clock, none under reduced motion); small things use jQuery's own `fadeIn` / `slideUp` / `slideDown`. jQuery UI is gone, so its effects, easing names and widgets don't exist (a unit test checks).
- `artwork/` holds brand pictures the site doesn't use (logo versions, Facebook images); it is never deployed.
- **Short messages (Classic):** `showAlert(text, type, options)` (`scripts/toasts.js`, styles `.slip`) is the one way to say something briefly: a slip at the top centre in the Degree toast's look, `success` / `info` / `warning` / `error`, plain text only (never HTML). `options.action = { label, title, run }` adds a button (the graph's "Deleted…" uses it for Undo); the returned `close()` withdraws a slip that no longer applies. Don't use `window.alert()`. Only Degrees and gifts get the titled toast (`scripts/awards.js`, bottom right); status lines beside a form's buttons and yes/no confirmations stay as they are.
- **Hints:** a small "?" beside a lab term (experiments, Choosologists, lab access, DataScrip, END NODE, the story length/shape label) shows one plain sentence on hover or tap/focus, **for signed-out visitors only** (`choosology_hints_enabled()`; signed-in members see the plain term). Classic draws a small circled "?", Lite a superscript one. Use `choosology_hint()` / `choosology_hint_html()` (`lib/hints.php`); styles `.hint` in `style/choosology.css` and `lite/style.css`. Keep hints rare: only where a newcomer would be lost.
- **Vendored libraries:** jQuery 3.8.0 + jQuery Migrate 3.6.0 (production build; keeps Sammy working), Sammy 0.7.5, jquery-dateFormat 1.0.3, Konva 10.3.0, MiniColors 2.1.12 and a slim TinyMCE 7.6.1 are stored, minified, under `scripts/vendor/<name>-<version>/`; our own scripts must not use APIs jQuery 3 removed or deprecated (`.success/.error` on ajax, `$.parseJSON`, `$.trim`, `.live`, `.size()`, `$.browser`, …; `tests/Unit/JqueryCompatTest.php` checks); `scripts/vendor/README.md` records each file's source and SHA-256. Git keeps them byte-for-byte (`-text` in `.gitattributes`). Nothing loads from a CDN. TinyMCE holds only what the editors load (core, silver theme, dom model, default icons, oxide skin, default content CSS, and the plugins lists, link, image, table, code, wordcount, autoresize); its base URL is `window.CHOOSOLOGY_TINYMCE_BASE` (set in `index.php`). **Adding a TinyMCE plugin means copying its `plugins/<name>/plugin.min.js` from the same version into the vendor folder** (the unit test checks every plugin named in the editor configs exists). To upgrade a library, add a new versioned folder, update the README and the references, then remove the old folder.
