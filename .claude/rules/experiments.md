---
paths:
  - "mystuff/experiments.php"
  - "scripts/shelf.js"
  - "style/shelf.css"
  - "lib/shelf-helpers.php"
  - "ajax/{shelf,deleteadventure}.php"
  - "lib/experiment-delete.php"
---

# My Experiments (the bookshelf)

- **My Experiments** (`mystuff/experiments.php`, `scripts/shelf.js`, `style/shelf.css`, data and rules in `lib/shelf-helpers.php`, saves through `ajax/shelf.php`): a bookshelf with one binder per experiment, unpublished on the top shelf and everything else below, with the open binder (last edited first) on the desk under it: state, notes, size, to-dos that can be ticked, the newest comment from someone else, Open editor, Preview / Read it, and Delete (asks inside the binder, no browser `confirm`). It fills the My Office panel and only the bookcase scrolls; each line of binders is exactly 170px (150 shelf + 20 plank), so binder heights stay under 142. **Thickness** comes from `advs.totalwordcount` (`choosology_shelf_width()`), which every save of an experiment recounts and stores (`choosology_story_words_update()`, called by `choosology_adv_touch_edited()`, `choosology_experiment_settings_save()` and the Try-it save); pages only read it. Any new route that changes screens must call one of those. Rows from before have `words_counted_at` NULL and are counted once, when their owner opens My Experiments or Results. **Colour** is distilled from the experiment's page, panel and border (`choosology_shelf_colors()`: spine = the most colourful, band = the author's colour that differs most), unless its author picks one with **Binder color** on the open binder (`advs.shelf_color`, NULL = match the experiment; `CHOOSOLOGY_SHELF_PALETTE` plus the browser's picker; used exactly as picked). **Organize** mode arranges by hand (drag or arrow keys, within a shelf), color, title or last edited: `users.shelf_sort` and `advs.shelf_pos` (NULL = not placed yet, shown first); every binder carries its place in each order (`data-rank-*`) so sorting never waits for the server. A sticky note on a spine marks a comment from the last `CHOOSOLOGY_SHELF_NOTE_DAYS` (14) days. It is put inside My Office, so it uses no ids. Handwriting is Patrick Hand (`style/webfonts/patrick-hand/`, SIL OFL).
