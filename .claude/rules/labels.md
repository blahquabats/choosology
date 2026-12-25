---
paths:
  - "lib/content-labels.php"
  - "lib/label-check*.php"
  - "lib/publish-check.php"
  - "lang/en/labels.json"
  - "labels.php"
  - "ajax/labels.php"
  - "lite/labels.php"
  - "scripts/labels.js"
  - "storyreview.php"
  - "lib/story-review.php"
  - "style/story-review.css"
  - "lib/label-reports.php"
  - "lite/suggest-label.php"
  - "lib/story-reports.php"
---

# Content labels

What is in a story that a reader may want to know about first. The owner's aim: **a missing label has to mean something.** So the list is closed and short, the author has to say whether they have finished, and nothing the site guesses is ever shown as an answer.

- **The author answers** (Experiment settings 04 "Themes and content"; Lite story settings; both from `choosology_labels_author_fields_html()`): any of the 16 labels in `CHOOSOLOGY_CONTENT_LABELS`, then "Is that everything?": "Yes, nothing else applies" or "I'd rather not say". Stored in `advs.content_labels` (CSV), `advs.labels_stated` (`all` / `unsaid` / `''` = never asked, every story from before this) and `advs.labels_at`. A public or restricted story can't be saved from a settings form without an answer; private and unpublished ones can. "Rather not say" never covers explicit content.
- **The reader chooses** (`#/labels`, `lite/labels.php`; visitors too): show, warn first or hide, per label. Kept in `users.label_prefs`, or the `choosology_labels` cookie for a visitor, as `suicide:hide,abuse:warn` plus `unsaid:show`. A visitor's choices go to an account that has never made any (`choosology_label_prefs_sign_in()`). Everything shows until they change something. Someone who hides anything isn't offered `unsaid` or unasked stories either, unless they say so.
- **Explicit is different:** members only, and only once turned on (`users.view_restricted`, the switch Restricted stories use). `choosology_adventure_discovery_sql()` and `choosology_adventure_can_view()` see to it, so a row passed to `can_view` needs `content_labels`.
- **Lists of stories for readers** use `choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a')`. Places that open or push a story unasked (Home's picks, the Adventure of the Day, the bulletin) pass `true` as well, which leaves out what the reader wants a warning about. Home's own picks have no labels at all. Counts for authors and admins use neither; Degrees count explicit stories (third argument), so labelling costs an author nothing.
- **Opening one by its link** (`view.php`, `lite/view.php`): `choosology_labels_heads_up()` puts a notice in place of the story, once a visit, before the play is counted. Authors never see it on their own.
- **On cards and story pages** labels are folded (`choosology_story_labels_html()`), because they can give a story away; the ones the reader asked about are said outright. "Not labelled yet" shows on cards on purpose: without it an unasked story looks like one with nothing in it.
- **The check only asks** (`lib/label-check.php`, words in `lib/label-check-words.php`; part of the publish check, `admin.md`). It runs when a story is published and whenever a listed story's labels change. It misses a great deal, so never show readers that it found nothing. A story is kept back for a person in two cases only, `choosology_label_check_hold()`: plenty of explicit words without the label, and explicit words together with somebody under 18, whatever the labels say. Labelling an explicit story lets it through; a moderator's decision stands unless the explicit label is taken off. Measured on the owner's 1,506 stories (189 listed) when written: no listed story would be held, 7 unlisted ones would. Measure again before widening what is held.
- **Old stories** (listed, `labels_stated = ''`) are in the Adventure Review queue without being marked: `choosology_story_review_queue()` finds them, after anything held or new, most played first. They stay listed while they wait, and leave when a moderator or their author labels them. A moderator reads one in `storyreview.php`: every screen in one plain document (the author's colours and sizes are overridden, so nothing is hidden), the words the check found marked and linked, labels and decision beside it, then on to the next. `choosology_adventure_review_moderate()` takes the labels, records who in `advs.labels_by`, and never changes an author's own answer; the author sees a note in their settings and can put it right.
- The old **Mature** and **Sensitive** flags are retired: nothing sets them, they hold nothing, and they leave a story when its author answers.
- **Readers suggest a missing label** (`lib/label-reports.php`, table `label_reports`, one row per story, label and member; the states are at the top of the file). Members only, never on their own story, 20 a day. The author comes first: one private CLIC notice for a label's first suggestion, never naming the reader; they add the label or press "It doesn't apply" in the story's settings (Lite's list of screens points there too). Two readers and a week without an answer, and the story's page says readers mention it. A moderator decides (`#/admin/review`, `storyreview.php`) once an author has said no and another reader suggests it, and always for the explicit label. That decision stands: a label they add is locked in the author's form (`choosology_label_reports_upheld()`), one they turn down can't be suggested again. An author who would rather not say is only ever asked about the explicit label.
- `advs.labels_suggested` holds what is waiting for an answer, so lists cost no extra query: `choosology_label_reader_sql()` keeps those stories from readers who avoid the label, and the heads-up says something may be unlabeled without naming it. Change `label_reports` only through that file, which keeps the column right.
- **Reporting a story** (`lib/story-reports.php`, table `story_reports`) sits under the labels in the same form, for what the Terms prohibit. It goes to admins only (one CLIC message per story, then Admin and `storyreview.php`, first in the queue, with the reporter's name because malicious reports matter); the author is never told. A report hides nothing by itself. An admin closes it, or hides the story while deciding, which holds it (`choosology_story_reports_holding()` keeps it held when its author saves settings) until it is accepted or rejected. Rows outlive the story, as a record.
- In what members read about labels and reports, the people deciding are "site administration" or "site administrators".
- Not built yet: suspending an account (the report form says it can happen; there is only probation), warnings on one screen, themes, asking again after an edit to a published story.
