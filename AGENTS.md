# AGENTS.md

Project instructions for coding agents. Claude Code loads this file through `CLAUDE.md` (`@AGENTS.md`).

Choosology is a legacy flat-file PHP web application (interactive "choose your own adventure" authoring site). Files are served directly (e.g. `index.php`, `home.php`, `view.php`); there is no build step, no framework, and no dependency manager for runtime code (JS libraries are vendored under `scripts/`; Composer/npm are only for tests). Stack: PHP 8.3 + `mysqli` + **GD** extensions, MariaDB 10.11 / MySQL 8.

### Where the notes are

This file holds what every change needs. Notes about one area are in `.claude/rules/`:

| Note | Covers |
| --- | --- |
| `accessibility.md` | keyboards and screen readers: buttons and links, the outline, windows over the page, page names, Lite's skip link and headings |
| `accounts.md` | sign-up, signing in, passwords, Remember me, My Information, public profiles, the visitor strip |
| `admin.md` | the Admin page, Adventure Review, the check before publishing |
| `browse.md` | Browse, experiment cards, From the Archives, length and shape labels |
| `clipboard.md` | the Clipboard, to-do lists, the Lab guide |
| `cloud-sessions.md` | how a Claude Code on the web session is set up |
| `database.md` | connecting, MySQL 8, character sets, changing tables, the schema file |
| `editor.md` | the graph editor, the screen editor, Experiment settings, structure templates |
| `experiments.md` | My Experiments, the bookshelf |
| `front-end.md` | what a visit downloads, color themes, window motion, short messages, hints, vendored libraries |
| `home.md` | Home (Classic and Lite), the Experiment of the Day |
| `labels.md` | content labels: what authors say is in a story, what readers choose to see, what is held |
| `lite.md` | Lite and how visitors are sent there, date formats |
| `messages.md` | CLIC messages, comments, follows, the Lab bulletin |
| `office.md` | My Office, Furnishings, trinkets, the Office Shop, Degrees, DataScrip |
| `pictures.md` | picture uploads and thumbnails |
| `reading.md` | choices, endings, ratings, author previews, sharing |
| `requests-and-content.md` | reading requests safely, author HTML, cross-site posts, redirects |
| `story-colors.md` | a story's own colours and "Automatic" text |
| `text.md` | the message catalogs in full, long documents, the copy review sheet |
| `write.md` | writing in Lite: the list of screens, one screen at a time, a visitor's draft |

Claude Code shows a note by itself when it reads or edits a file matching the `paths` at the top of that note. Searches, shell edits and other tools don't trigger that, so **open the area's note before planning or changing anything in it**. When a change makes a note wrong or incomplete, correct the note in the same change. Put something here only if every change needs it.

### Environments

| Environment | Web server | Database | Notes |
| --- | --- | --- | --- |
| **Local (Windows): dev** | PHP's built-in server (`php -S 127.0.0.1:8000` with `router.php`) from a portable PHP 8.3 | Portable MariaDB 10.11 on `127.0.0.1:3306`; credentials in git-ignored `connect.local.php` | The owner's main workspace. The runtime (PHP, MariaDB, HeidiSQL, logs) lives outside the repo in `%LOCALAPPDATA%\choosology-runtime` (override with `CHOOSOLOGY_RUNTIME`); start both services with `scripts\local-dev-start.cmd` (safe to rerun; from Git Bash: `cmd.exe //c scripts\\local-dev-start.cmd`). `php` is not on PATH: use the runtime's `php\php.exe`. Claude Code runs shell commands through Git Bash here: forward-slash paths, no `sudo`/`mariadb` service commands. Machine-specific notes belong in git-ignored `CLAUDE.local.md`. |
| **Cloud (Claude Code on the web)** | `php -S 0.0.0.0:8000 -t <repo> router.php`, started in the background at session start | MariaDB via `mysqld_safe` (no systemd), started at session start | Ubuntu 24.04 VM. See "Cloud sessions" below. |
| **Staging** | DreamHost `staging.choosology.com` (same server type and PHP version as production) | Its own DreamHost MySQL DB (`choosology_staging`), refreshed from production with `deploy/deploy.sh refresh-staging` | The pre-release check. `env` = `staging`: not indexed, gated by `staging_key`, email only to `mail_redirect_to`. |
| **Production** | DreamHost (Apache + `.htaccess`, PHP via FastCGI) | DreamHost MySQL 8 | Deployed only with `deploy/deploy.sh production`, which ships the exact commit already on staging. Never change production config or data from an agent session. |

`router.php` makes PHP's built-in server (local and cloud) behave like DreamHost's `.htaccess` rules (site root and unknown paths → `/index.php#/home`); Apache ignores it. PHP fatal errors/warnings from `php -S` go to its stderr/log, not a file in the repo.

HTTP-level tests start their own copy of the site on a free port with the test database (`tests/Support/ChoosologyTestServer.php`), so they never touch the copy on `http://127.0.0.1:8000`.

Line endings: the repo stores LF (`.gitattributes`); Windows checkouts may be CRLF. Keep `*.sh` files LF.

### Configuration and secrets

No credentials live in the repository. `lib/site-config.php` merges a per-site config file **outside the web root** (on DreamHost: `~/choosology-config/<site dir>.php`) and the git-ignored `connect.local.php` (local dev, cloud sessions); `CHOOSOLOGY_*` env vars override. Without a database host the site refuses to connect (it never falls back to production). The `env` key (`production` / `staging` / `dev`, default `dev`) controls behaviour: outside production, email goes only to `mail_redirect_to` (or is logged and skipped), and DB error details are shown; staging is `noindex` and gated by `staging_key`. Send email only through `choosology_send_mail()`.

### Deploying

`deploy/deploy.sh` (Git Bash): `staging [REF]` -> verify on https://staging.choosology.com -> `production`. Only committed files ship; paths marked `export-ignore` in `.gitattributes` (tests, docs, SQL dumps, dev tooling) never reach the server, so add new dev-only files there. The server checks PHP syntax with DreamHost's PHP, shows new/changed/deleted files for confirmation, snapshots the live code (`rollback`), and never touches `pics/`, `storage/` or `connect.local.php`. Setup and details: `deploy/README.md`. Agents may run `diff` and `status`, but must not run `staging`, `production`, `rollback` or `refresh-staging` without the owner's explicit go-ahead. CLI scripts in `scripts/*.php` must start with the `PHP_SAPI !== 'cli'` guard because they are deployed inside the web root.

### Cloud sessions (Claude Code on the web)

`scripts/claude-session-start.sh` starts the database and the site at every session start. If pages answer 503 or nothing, rerun it: `CLAUDE_CODE_REMOTE=true bash scripts/claude-session-start.sh`. Health check: `curl -s -o /dev/null -w '%{http_code}' 'http://127.0.0.1:8000/index.php?stay=1'` should print `200`.

### Database

- Production runs MySQL 8, which is stricter than the MariaDB used locally. The tests on GitHub run on both.
- Tables, columns, indexes and existing rows are changed only in `lib/schema-upgrade.php`; page code never creates, alters or inspects them. New tables say `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`. Read `database.md` first.
- Query with prepared statements: `choosology_db_one()` / `choosology_db_all()` / `choosology_db_value()` / `choosology_db_exec()` (`lib/db-helpers.php`), never a hand-built string with a value in it. A list costs a fixed number of queries, not some per row. The signed-in member's own row is `choosology_member_load()` (`lib/member-row.php`), read once per request.

### Rules for every change

- **Request input** arrives exactly as it was sent: read it with `choosology_get()` / `choosology_post()` (and `_int()`), query with prepared statements, and escape at output. A page under `ajax/` that answers in JSON uses `lib/json-answer.php`. See `requests-and-content.md`.
- **Author text** (titles, notes, screens, choices, bios) is cleaned on save and again on display, through the helpers in `lib/html-sanitizer.php`. Never print it raw.
- **Changes are POSTs, never links.** Redirects to a `next` value go through `choosology_safe_redirect_path()`. Admin-only means `choosology_restricted_is_admin()`, never a username.
- **Scripts and stylesheets** are named with `choosology_asset('scripts/x.js')`, never a hand-typed `?v=`. Nothing loads from a CDN, and there is no jQuery UI.
- **Everything works with a keyboard:** what you press is a `<button>`, what takes you somewhere is an `<a href>`, and a window over the page uses `dialogOpened()` / `dialogClosed()`. See `accessibility.md`.
- **In Classic**, no `href="#"` (the router treats it as Home) and no browser `alert`: short messages are `showAlert()`.
- **A route that…** changes screens calls `choosology_adv_touch_edited()` (word count, last edited); lists an experiment calls `choosology_follow_notify_published()`; signs someone in uses `choosology_signin_start_session()`; sends email uses `choosology_send_mail()`. Lists of stories for readers use `choosology_adventure_discovery_sql()` with `choosology_label_reader_sql()`, and counts leave out the author's own plays and ratings.

### When something fails

- `lib/errors.php` (first thing `connect.php` loads) catches what nothing else did, which since PHP 8.1 includes every failed query: a query never returns false, it throws, and `@` doesn't stop that. It logs one line under a six-character reference and answers in the form of the request: a page, a `.site-error` box in a Classic window, or JSON `{ok: 0, error}` with status 500. Members can quote the reference; find it in the error log. Details show only outside production. Catch an exception yourself only when the page can do something better than say so.
- In scripts, a page that didn't load shows `loadErrorHtml(xhr)`, and a save that failed says `requestErrorText(xhr)` (`scripts/choosology.js`). Every request needs a `.fail`: nothing may keep its spinner.

### User-facing text

**All new and changed user-facing text goes in a catalog, in every area, converted or not.** That covers page text, buttons, labels, placeholders, `title`/`aria-label`/`alt` attributes, JS alerts and confirms, status lines, JSON `error` strings a member can see, and email or CLIC text the site sends. When you touch a hard-coded string in an unconverted file, move that string (ideally its neighbours too) into the catalog rather than adding more hard-coded text beside it. The only exceptions: admin tools, the lab guide/mascot, date formatting, developer-facing setup or server errors, log lines, CLI script output, brand names (Choosology, CLIC, DataScrip) and stored data.

- PHP: `t('reader.x', ['name' => $v])` plain text, `th(...)` element content, `ta(...)` attribute values. Scripts: `i18n.t(key, params)` / `i18n.th(...)`.
- Whole sentences with named placeholders and `{n, plural, one {…} other {…}}`, never glued fragments. Every English entry has a `context` note saying where it shows.
- **The owner reviews new wording as it is added:** before finishing a change, list its new and reworded messages for them (where each shows, and the exact text) and ask. Don't leave them for the copy review sheet.
- **American spelling** in everything the site shows, admin and guide text included (color, gray, labeled, cataloged, center; "check" a box, not "tick"). A test looks for the usual British forms.
- Same meaning, new wording: edit the message. New meaning: a new key, and delete the old one. `tests/Unit/I18nTest.php` fails on unknown or unused keys.
- `text.md` has the rest: which catalog to use, text from stored data, long documents, the copy review sheet.

### Keeping Classic, Lite, and tests in sync

When adding or changing features, **update the following in the same change**:

1. **Classic UI** — existing SPA / My Office surfaces as today.
2. **Lite UI** (`lite/`) — multi-page equivalent at basic fidelity for reader/author flows (Home, News, Browse, View, writing, Ledger, prefs). **Admin / moderation tools are Classic-only** and do not need Lite mirrors; link to Classic `#/admin` instead of duplicating admin chrome in Lite.
3. **User-facing text** — every new or changed string in the catalogs (see "User-facing text"), with a `context` note, in both Classic and Lite.
4. **Automated tests** — extend or adjust PHPUnit (`tests/Unit`, `tests/Integration`) and Jest (`tests/js`) for new helpers, endpoints, and regressions. Prefer testing shared PHP helpers and Lite URL/preference logic in Unit tests; use Integration/HTTP smoke when request/response contracts change. Run the relevant suites before finishing.

Shared reader/author logic belongs in `lib/` so Classic and Lite do not diverge. Lite-specific presentation stays under `lite/` + `lib/lite-helpers.php`.

### Lint / test / build

- **PHPUnit** (PHP) and **Jest** (JS) are configured. See `tests/README.md`.
  - Install: `composer install` and `npm install` (needs `php8.3-xml` / `ext-dom` for PHPUnit).
  - Unit: `./vendor/bin/phpunit --testsuite Unit` and `npm test`.
  - Integration: `bash tests/bin/prepare-test-db.sh` then `./vendor/bin/phpunit --testsuite Integration` (uses DB `choosology_test`; `prepare-test-db.sh` uses `sudo mariadb`, so on Windows create/import `choosology_test` with your local MySQL client instead; or set `CHOOSOLOGY_TEST_DB_ADMIN` to another client command).
  - **Every push** runs everything on GitHub (`.github/workflows/tests.yml`), once on MariaDB 10.11 and once on MySQL 8.0.
  - Workflows (Classic + Lite multi-step, with click/time metrics): `./vendor/bin/phpunit --testsuite Workflow`, or against the running site `php tests/bin/run-workflows.php` (see `tests/README.md`).
- For a syntax "lint", run `php -l` over the PHP files, e.g. `git ls-files '*.php' | xargs -n 1 php -l`.
- To check the app end to end: log in (posts to `ajax/authentajax.php`) → My Office → Experiments → create a new experiment (posts JSON to `ajax/newadventure.php`, which inserts an `advs` row + first `advscreens` row) → graph editor opens at `#/edit/<id>`.
