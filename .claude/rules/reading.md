---
paths:
  - "view.php"
  - "ratjax.php"
  - "lite/{view,rate}.php"
  - "scripts/{view,share-story}.js"
  - "ajax/screenajax.php"
  - "lib/{ending,rating,share}-helpers.php"
  - "lib/{choice-blind,story-preview,story-suggestions,story-unavailable}.php"
---

# Reading a story: choices, endings, ratings, previews, sharing

- **Sharing:** story links are shared as Lite's real URL (`lite/view.php?id=N`, `choosology_story_share_url()` in `lib/share-helpers.php`), because link previewers never see Classic's `#/view/N`. Classic (`view.php` sidebar) and Lite story pages show a **Share** button for public/restricted, non-held stories (`scripts/share-story.js`: share sheet on touch devices, else copy, else a selected link box; a plain link without JavaScript). Lite story pages emit Open Graph + description tags only for public, non-held stories (`choosology_story_preview_meta()`).
- **Choice blind:** choices (and end screens) sit behind "Click to reveal choices" unless the author unticks it in Experiment Settings (`advs.choice_blind`, default 1; `lib/choice-blind.php`). Classic marks `.choices[data-blind]` and `scripts/view.js` reveals each new screen when it is `0`; Lite renders the `<details>` open.
- **Author preview:** when the signed-in author opens their own experiment, Classic's story sidebar and Lite's story sheet show a **Preview** stamp with its state (Unpublished / Private / Public / Restricted, or held for review) and a way back to the editor (`choosology_story_preview_html()` in `lib/story-preview.php`; Lite links to the Classic editor). It replaced the old owner-only Map button. **Previews never count toward stats and skip the choice blind** (`choosology_story_is_author_preview()`): no play start or daily-play DataScrip, ending finds stay in the session only (no `ending_finds` row, DataScrip or trinket), and authors can't rate their own story (`choosology_rating_save()` refuses; Classic stars are read-only, Lite shows a note). Every count also leaves out authors' own rows from before (`choosology_not_author_sql()`, `choosology_rating_count_sql()`, `choosology_rating_summary()`). `php scripts/recompute_ratings.php` (`--report` to preview) rewrites stored `advs.rating` averages without self-ratings; run it once on production after deploying. Old `play_starts` can't be separated and stay as they are.
- End screens (no valid outgoing choices) render a lab-styled **ending panel** (`choosology_build_ending_panel_html`) with rating + comments (Lite: a 1–5 rating dropdown posting to `lite/rate.php`; both save through `choosology_rating_save()` in `lib/rating-helpers.php`; comments stay Classic; **signed-out readers can rate too** once they've reached an ending that visit: one rating per visit per story via a random key in the PHP session, `$_SESSION['anon_rater_key']` (no separate cookie; `ratings.who = ''`, `ratings.anon_key`), each weighing `CHOOSOLOGY_ANON_RATING_WEIGHT` (0.5) of a signed-in rating with all anonymous ratings capped at `CHOOSOLOGY_ANON_RATING_CAP` (10) ratings' worth (`choosology_rating_composite()` in `lib/choosology-core.php`); Top Rated's minimum counts signed-in ratings only), a count of end screens catalogued this visit/account, and a yes/no note on whether more endings exist (total count is never shown). Logged-in finds persist in `ending_finds`; anonymous finds use the PHP session.
