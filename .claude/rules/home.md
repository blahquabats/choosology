---
paths:
  - "home.php"
  - "lite/index.php"
  - "ajax/homestory.php"
  - "scripts/{home,daily-admin}.js"
  - "lib/{home-helpers,daily-adventure}.php"
---

# Home and the Experiment of the Day

- **What Home is for:** visitors meet stories, not a description of the site; members are one click from writing. Classic (`home.php`) and Lite (`lite/index.php`) take everything from `lib/home-helpers.php`, so they show the same things. **It never scrolls** (above 900px wide): `.home` is exactly as tall as its window; the open page, the excerpt and the number of cards give way (`fit()` in `scripts/home.js`), headings, choices and buttons don't. Don't give anything in it a height worked out from `100vh`.
- **Visitors:** one line about the site, the Experiment of the Day with its first page open in its author's colours, seven cards beside it, then "Try writing one" (no account), About (in Lite, beside the line about the site) and the newest lab note. Its choices show at once, whatever the story's choice blind says: they are the point. Author, reading time and shape stand under the title (`choosology_home_facts_html()`), here and on the members' Experiment of the Day. A long first page is cut with a fade and "Keep reading" (`fit()` in `scripts/home.js`; Lite goes by length), never a scrollbar. A choice opens the story at the next screen (`#/view/<id>/<screen>`; Lite `view.php?id=&screen=&from=`): the reader's "previous screen" leads to the first page, and it counts as a play start.
- **Members:** the last edited binders that fit (`choosology_home_shelf()`, the bookshelf's look in `style/shelf.css`), each a link straight into the editor, with the latest one's facts, next to-do and "Open the editor"; "New binder" makes an experiment there. With nothing written: "Write your first experiment", a name box that opens the editor. Below: the Experiment of the Day, highlighted, and six cards.
- **The Experiment of the Day is always one an admin approved** (`lib/daily-adventure.php`; Admin → Experiment of the Day, `#/admin/daily`, also a button on the review queue and in an admin's story sidebar). Never fill it from anywhere else. `advs.featured` / `featured_at` / `featured_hash` hold the approval and a fingerprint of the words and pictures approved; if those change it leaves Home until approved again (moving cards or recolouring doesn't count). It must also be public and not held. One a day, the same for everyone, longest since its last turn first (`daily_adventures`); an admin can put another on today. Its author gets the Red-Letter Day Degree the first time. "Start with another" goes round the approved ones only.
- **Nothing approved:** visitors get a wall of nine cards, members nine without the highlight, and admins a line saying so.
- **The cards fill themselves** (`choosology_home_reading()`): three top rated for each one just published and each one unrated, different each time, leaving out stories with any content label or old flag.
- Lab news is a headline only while it is under `CHOOSOLOGY_HOME_NEWS_DAYS` (90) days old, then a plain link.
- **The Lab guide's first tour describes Home**, Classic and Lite, so check its wording when Home changes (`clipboard.md`, "Lab guide").
