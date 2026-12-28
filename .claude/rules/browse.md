---
paths:
  - "browse.php"
  - "searchadv.php"
  - "lib/browse-lists.php"
  - "buildadvflag.php"
  - "scripts/browse.js"
  - "lib/story-{cards,metrics}.php"
  - "lite/browse.php"
  - "lib/play-surface.php"
---

# Browse, experiment cards and their labels

- **Classic Browse** (`browse.php`, `scripts/browse.js`, `searchadv.php`; its lists are in `lib/browse-lists.php`): one title search sits directly above the results, beside the preset lists. Suggestions (three letters or more) link straight to experiments; Enter, Search or "See all matches" lists every match (`which=as`), and emptying the field returns to the General Survey. "see more...", previous and next are buttons with `data-which` / `data-page` (`browseSeeMoreButton()`), never `href="#"`: the router treats an empty hash as Home, everywhere in Classic. Browse's buttons share one style (`.columntitle .seemore`, `.browse-btn`, a card's Edit); your own cards offer Edit there, never Delete (that is only in My Experiments). From the Archives is shuffled by a `seed` the page picks once per visit, so columns and pages never repeat a story; any new list needs a stable order (end with `a.id`). Search titles with `choosology_title_search_sql()` (Classic and Lite): stored titles can carry encoded font markup, so `a.title LIKE` matches words nobody sees.
- **Experiment cards** (Browse's small ones, author profiles' full-size ones; `buildAdvFlag()` / `buildMiniFlag()` in `buildadvflag.php`) take a row, never an id, and run no queries (tests check): `lib/story-cards.php` fetches the stories, their ratings and their pictures for the whole list, so a page of cards costs about ten queries however many it shows. Something new on a card is a column in `choosology_story_card_rows()` or one lookup for the list in `choosology_story_cards_details()`; for known ids use `choosology_story_cards_by_id()`. Home's small cards are `choosology_home_card_html()`, from the same rows (`home.md`). Lists of ratings and pictures elsewhere can use `choosology_rating_summaries()` and `choosology_pics_usable()`.
- **From the Archives** (Classic Browse preset and General Survey column, Lite Browse) lists public stories no reader has rated: `choosology_archives_sql()` counts `ratings` rows (the author's own excluded) instead of trusting the stored `advs.rating`.
- **Length and shape labels** ("< 3 min · Branching"): `lib/story-metrics.php` measures the reachable graph (total words, median words of 500 seeded random playthroughs, endings) when a story is published or its settings are saved while listed (`ajax/saveadvmeta.php`), storing only the numbers in `advs.read_*`. Labels are derived on display, so the bands can change without re-measuring. Each shape has a small icon (`choosology_story_shape_icon_svg()`): line-and-dot glyphs in Classic, 12-pixel art in Lite. Shown on Classic browse cards, Lite browse, and both story headers. Stories published before this have no labels until measured: `php scripts/measure_stories.php` (or `--report` for the spread), or admins POST `{"op":"measure_all"}` to `ajax/storymetrics.php`. Run it once on production after deploying.
