---
paths:
  - "scripts/{dialogs,index,view,choosology,office,messages,clipboard,browse}.js"
  - "index.php"
  - "view.php"
  - "vised.php"
  - "lite/_bootstrap.php"
  - "lite/style.css"
  - "buildadvflag.php"
---

# Keyboards, screen readers and what the page says about itself

Reading, playing, rating, commenting, messages, My Office and Experiment Settings all work with a keyboard alone, in Classic and in Lite. Keep it that way:

- **Something you press is a `<button type="button">`; something that takes you somewhere is an `<a href>`.** Never a `div`, `span`, `li` or `img` with a click handler. A card or a row may stay clickable as a whole for the mouse when it also holds a real link or button (`buildadvflag.php`, the CLIC list). A story's choices are buttons, and their reset in `style/view.css` is written with `:where()` so that the author's own colors win.
- **The outline** shows for the keyboard only: `scripts/choosology.js` puts `by-keyboard` on `<html>` at Tab or an arrow key and takes it off at a click, and one rule near the top of `style/choosology.css` draws it. Don't add `outline: 0` anywhere. Something focused by a script only so that it is read out has the class `focus-quiet` (`quietFocus()` in `scripts/view.js`) and shows none.
- **Classic is one page, so arriving is announced by moving the keyboard:** `windowArrived()` (`scripts/index.js`) names the window and the browser's tab and focuses the window (not on the first page, nor from under someone typing); a new story screen focuses its text; after the reveal it goes to the *group* of choices, never to the first one, so a second Enter can't choose for anyone.
- **Endings** are never given away early, to the ear either: see `reading.md`.
- **Windows over the page** (`role="dialog"`) call `dialogOpened(panel, close, first)` and `dialogClosed(panel)` (`scripts/dialogs.js`, tested in `tests/js/dialogs.test.js`): the keyboard goes in, Tab stays in, Escape closes the top one only, and the keyboard goes back to where it was. A panel that stands beside the page (Furnishings) says `aria-modal="false"`, and Tab may leave it. Don't add an Escape handler of your own; Experiment settings keeps its own because it asks about unsaved changes first.
- **The graph is a drawing** and has no keyboard version, on purpose: "Edit as a list" in its toolbar opens the same experiment on Lite's writing pages (`write.md`), which do.
- **Every Lite page** gets from `choosology_lite_header()` a "Skip the menu" link, one `<main id="main">` and one `<h1>` (heard, not seen, because the frames carry the visible names; a page with its own passes `own_h1`; the writing pages always have their own). `tests/Integration/LiteHeaderHttpTest.php` checks. Errors after a form are `role="alert"`, good news `role="status"`.
- **Pictures:** a story's own icon and other decoration has `alt=""`. A picture in a screen takes its name in Resources as its description, which the author can change in the editor's image window. Icons from the icon font are `aria-hidden`.
- **Text** is at least 4.5:1 against its background: on white or near it, nothing lighter than `#5f6f80`.
- **Zoom:** Classic has a fixed layout and is cut off at 200% on a small screen. Lite isn't; that is what it is for.
