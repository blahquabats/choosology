---
paths:
  - "lite/{write,screen,story-settings,story-todos,try}.php"
  - "lite/write.js"
  - "lib/{ways-in,write-helpers,screen-save,experiment-save}.php"
---

# Writing in Lite (phones and small windows)

- **What it is:** the same experiments as Classic's graph editor, as a list of screens and one screen at a time. `lite/write.php` lists your experiments with a form for a new one, and with `?id=` one story's screens in reading order; `lite/screen.php` writes a screen, its choices (`&choice=new|1-8`) and says where to go next (`&saved=1`); `lite/story-settings.php` has title, description and who can read it; `lite/story-todos.php` is the story's to-do list (`clipboard.md`). All Screens is Lite's only map of a story. A visitor's draft uses the same pages (`lite/try.php`, `lite/screen.php?try=1`), kept in the session. Everything they share is in `lib/write-helpers.php`; a "story" there has `id` 0 for the draft.
- **Phones get it by themselves:** `#/edit/ID`, `#/mystuff/experiments` and `#/try` go to these pages (`lite.md`, routing). Links to the visual editor use `choosology_classic_url()`, which stays in Classic for that visit.
- **One way to save.** `choosology_screen_save()` (`lib/screen-save.php`), `choosology_experiment_create()` and `choosology_experiment_settings_save()` (`lib/experiment-save.php`) serve Classic's endpoints and Lite. Lite sends settings with `$partial`: only the fields on its page change, so colours, fonts, tags and pictures set in Classic stay. A new settings field that Lite should save goes in `CHOOSOLOGY_SETTINGS_PARTIAL`.
- **Formatting is shown and kept.** The box (`lite/write.js`) is the screen's own HTML in the story's colours, with only Bold and Italic to add. Its words are sent only if something in it was typed; otherwise the stored text isn't touched. A choice whose words are unchanged keeps its formatting too. Without scripts there's a plain box, only for screens that have no formatting to lose (`choosology_write_as_plain()`).
- **Nothing typed is lost:** every button on the writing form saves first, then goes on. The form carries the version it was opened with (`seen`); if the screen was saved elsewhere meanwhile, the page shows both and asks. Unsaved words are also kept in the tab (`sessionStorage`) because phones close pages that are out of sight; that is silent, on purpose (the owner doesn't want a message about it).
- **How readers get here** (`lib/ways-in.php`): the line over a screen opens to every way in; see `editor.md`. Its buttons belong to the writing form (`form="write_form"`), so they save first too.
- **Renaming from the list:** hold a name for about half a second (finger or mouse) and it turns into a box. Moving or scrolling cancels it.
- **Removing a screen** takes the choices to it along; the list then offers Undo (kept in the session). The starting screen can't be removed.
- **The list** (`choosology_write_outline()`): each screen once, under the shortest way to it; other choices to it read "returns to" or "goes to". Screens nothing leads to are listed apart. The indent stops after eight levels.
- These pages have their own short header (`compact` in `choosology_lite_header()`), so a phone's screen is for writing; from 800px wide the list stands beside the screen.
- **The Lab guide** speaks on the list of screens, on a screen, and once a first experiment gets somewhere: `choosology_write_guide()`, called after the page's header (`clipboard.md`, "Lab guide").
