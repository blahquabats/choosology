---
paths:
  - "lite/**"
  - "lib/{lite,date-format}-helpers.php"
  - "scripts/lite-*.js"
---

# Lite (Choosology 3.1)

- **Lite / Choosology 3.1** (`/lite/`, future `lite.choosology.com`): Instrument Panel (Win3.1-adjacent) multi-page UI — Home, News, Browse, View/play, writing (`write.md`), Ledger, Sign in. Almost no JS. Branding uses **CHOOSOLOGY 3.1** / “Proprietary narrative application © 1986”. Preference in `users.ui_mode` + cookie `choosology_ui`; Classic header **Lite** link and `scripts/lite-suggest.js` (phone/latency banner). **Routing:** `scripts/lite-route.js` runs first in Classic's `<head>` and sends visitors to the matching Lite page (`#/view/123` → `lite/view.php?id=123`, etc.) when they prefer Lite, or are on a phone without an explicit Classic choice (cookie `choosology_ui=classic`, set by Lite's **Switch to Classic View** button or by changing the Interface setting). Lite story pages load it too, for shared links (`reading.md`). The Classic **Lite** button opens the page the visitor is on (`scripts/lite-suggest.js`). `?stay=1` always stays; Classic-only routes (My Office, admin) stay. Classic has no viewport tag: its fixed full-window layout would be cut off at phone width. Lite's **Switch to Classic View** button (top right of every Lite page, under the "You are on Choosology 3.1" note) opens the matching Classic page (`choosology_lite_classic_equivalent()`). Above it, at the top right, is the account: **Sign in** for visitors, "Signed in as …", My Account and Sign out for members (`.lite-userbox`); the menu under it is only for places. Local entry: `http://127.0.0.1:8000/lite/`. Style mockups under `lite/mockups/` (dev-only: `export-ignore`, never deployed). Remaining My Office surfaces stay Classic for now.
- **The current page** is marked by `active` in `choosology_lite_header()`: a menu item, or `account` for My Account at the top right and the pages that belong to it (the content label settings, the bulletin's stop page). A visitor has no account, so those mark nothing.
- **Date format**: users pick `mm/dd/yyyy` (default) or `dd/mm/yyyy` in Classic My Information and Lite My Account, and nowhere else. Stored in `users.date_format` (`mdy`|`dmy`) + cookie `choosology_date_fmt`; `nicedatetime` / feed / news stamps honor it.
- **Hints on a phone** open along the bottom of the screen (`lite/style.css`). A hint hanging off the edge, even hidden, makes the whole page slide sideways.
