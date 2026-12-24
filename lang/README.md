# User-facing text

One folder per language, one JSON file per area of the site:

```
lang/
  en/
    common.json   shared words and errors (Cancel, Close…), site chrome (menus, tabs, footer, Lite title bar), hints
    auth.json     signing in and out, applying for an account, password reset, and their emails
    account.json  the member's own account page (Classic My Information, Lite My Account)
    reader.json   play view, end screens, ratings, preview stamp, not-available notice, sharing
    editor.json   writing experiments: My Experiments, graph and screen editors, settings, Try it yourself
    write.json    writing in Lite, on a phone or in a small window
    office.json   My Office, Furnishings and trinkets, clipboard, Degrees, Results, DataScrip ledger
    browse.json   Home, Browse, experiment cards, News, author profiles, story length/shape labels
    messages.json CLIC inbox and notifications, notices and digests the site sends, comments
    resources.json the picture library (My Office → Resources) and its endpoints
    pages.json    the About page
    bulletin.json the Lab bulletin email and its stop page (its settings are in account.json)
    pages/        long documents, one Markdown file each: terms.md, privacy.md, faq.md (the About FAQ)
  es/             (a translation: same file names, same keys, only "message" needs changing)
```

Each entry is keyed `<area>.<group>.<name>` and gives the wording plus a note on where it shows:

```json
"reader.nav.start_over": {
	"message": "← Start over",
	"context": "Button: go back to the experiment's first screen"
}
```

Keys are listed in the order a visitor meets them, so reading a file top to bottom is a review of everything that area can say.

## Reviewing all the copy in a spreadsheet

`python tools/copy_sheet.py export` writes every message to one spreadsheet (`tools/copy_sheet_out/copy-review.xlsx`), one row each: area, screen, the text, a Review column (OK / Change / Question) and Notes for the reviewer, the context note, plural forms written out, the files that use it, and the key. Reword in the Text column, then:

    python tools/copy_sheet.py import copy-review.xlsx           # list the changes
    python tools/copy_sheet.py import copy-review.xlsx --apply   # write them into lang/en/

A downloaded .csv works too. Only Text and Context are read back. A row whose new text would break a page (a missing or renamed `{placeholder}`, unbalanced braces, HTML other than the five allowed tags, an empty text) is refused with the reason, and the other rows still apply.

## Long documents (pages/)

Terms, Privacy and the About FAQ are whole documents in `pages/<name>.md`, so they read top to bottom and can be translated or reviewed (by a lawyer, say) as one file. Each starts with notes in `<!-- … -->` for editors, then a `# Title` line.

- A blank line separates paragraphs. `1. ` starts a numbered item (Terms).
- In `faq.md`, each `## ` line is a question and the paragraphs under it are its answer. Add or remove questions freely.
- `**words**` makes bold; `[words](https://…)` makes a link. Nothing else is formatting: HTML is shown as typed.
- `{under13_policy}`, `{terms_url}` and similar are filled in by the site; keep them as they are.
- A language without one of these files shows the English one.

## Changing wording

- **Same meaning, better words:** edit the `message`. No code changes.
- **Different meaning:** a developer gives it a new key, so existing translations of the old wording aren't shown for the new one.
- A message that appears in several places shares one key only when it means exactly the same thing everywhere.

## Message syntax

- `{name}`: a value filled in by the site, e.g. `More by {author}`.
- `{count, plural, one {# screen} other {# screens}}`: picks the right form for the number; `#` is the number. Languages with more forms add `few`, `many` and so on; `=0 {…}` covers an exact number.
- `{kind, select, public {…} other {…}}`: picks a variant by a word.
- `{link_start}…{link_end}`: where a link goes around words; keep both and translate the words between them.
- `<strong>`, `<em>`, `<b>`, `<i>` and `<br>` are allowed in messages shown as HTML; nothing else.
- Apostrophes and quotes are ordinary characters.

## Adding a language

1. Copy `en/` to a folder named for the language (`es`, `fr`, `pt-BR`…).
2. Translate each `message`; leave keys, placeholders and `context` as they are (or delete `context` in the copy). In `pages/`, translate the text and keep the `#`, `##`, `1.`, `**`, `[…](…)` marks and `{placeholders}`.
3. Missing keys fall back to English, so a partial translation is safe to ship.

The site picks a language from the `choosology_lang` cookie, then the browser's languages, then English. `tests/Unit/I18nTest.php` checks every catalog (valid JSON, matching placeholders, allowed tags) and that every key used in the code exists.
