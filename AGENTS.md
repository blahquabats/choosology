# AGENTS.md

Project instructions for coding agents. Claude Code loads this file through `CLAUDE.md` (`@AGENTS.md`).

Choosology is a legacy flat-file PHP web application (interactive "choose your own adventure" authoring site). Files are served directly (e.g. `index.php`, `home.php`, `view.php`); there is no build step, no framework, and no dependency manager for runtime code (JS libraries are vendored under `scripts/`; Composer/npm are only for tests). Stack: PHP 8.3 + `mysqli` + **GD** extensions, MariaDB 10.11 / MySQL 8.

**PHP GD is required for image uploads.** Without it, `ajax/uploadresource.php` refuses uploads (older builds fell back to copying the full image into `thumbs/`, which made UI icons enormous). If thumbs were already created without GD, rebuild them with `php scripts/regenerate_thumbs.php` (optional `--user=SomeName`).

### Environments

| Environment | Web server | Database | Notes |
| --- | --- | --- | --- |
| **Local (Windows): dev** | PHP's built-in server (`php -S 127.0.0.1:8000` with `router.php`) from a portable PHP 8.3 | Portable MariaDB 10.11 on `127.0.0.1:3306`; credentials in git-ignored `connect.local.php` | The owner's main workspace. The runtime (PHP, MariaDB, HeidiSQL, logs) lives outside the repo in `%LOCALAPPDATA%\choosology-runtime` (override with `CHOOSOLOGY_RUNTIME`); start both services with `scripts\local-dev-start.cmd` (safe to rerun; from Git Bash: `cmd.exe //c scripts\\local-dev-start.cmd`). `php` is not on PATH: use the runtime's `php\php.exe`. Claude Code runs shell commands through Git Bash here: forward-slash paths, no `sudo`/`mariadb` service commands. Machine-specific notes belong in git-ignored `CLAUDE.local.md`. |
| **Cloud (Claude Code on the web)** | `php -S 0.0.0.0:8000 -t <repo> router.php`, started in the background at session start | MariaDB via `mysqld_safe` (no systemd), started at session start | Ubuntu 24.04 VM. See "Cloud sessions" below. |
| **Staging** | DreamHost `staging.choosology.com` (same server type and PHP version as production) | Its own DreamHost MySQL DB (`choosology_staging`), refreshed from production with `deploy/deploy.sh refresh-staging` | The pre-release check. `env` = `staging`: not indexed, gated by `staging_key`, email only to `mail_redirect_to`. |
| **Production** | DreamHost (Apache + `.htaccess`, PHP via FastCGI) | DreamHost MySQL 8 | Deployed only with `deploy/deploy.sh production`, which ships the exact commit already on staging. Never change production config or data from an agent session. |

`router.php` makes PHP's built-in server (local and cloud) behave like DreamHost's `.htaccess` rules (site root and unknown paths → `/index.php#/home`); Apache ignores it. PHP fatal errors/warnings from `php -S` go to its stderr/log, not a file in the repo.

HTTP-level tests (Integration smoke, Workflow) expect the app at `http://127.0.0.1:8000`, which is where both the local and cloud servers listen.

Line endings: the repo stores LF (`.gitattributes`); Windows checkouts may be CRLF. Keep `*.sh` files LF.

### Configuration and secrets

No credentials live in the repository. `lib/site-config.php` merges a per-site config file **outside the web root** (on DreamHost: `~/choosology-config/<site dir>.php`) and the git-ignored `connect.local.php` (local dev, cloud sessions); `CHOOSOLOGY_*` env vars override. Without a database host the site refuses to connect (it never falls back to production). The `env` key (`production` / `staging` / `dev`, default `dev`) controls behaviour: outside production, email goes only to `mail_redirect_to` (or is logged and skipped), and DB error details are shown; staging is `noindex` and gated by `staging_key`. Send email only through `choosology_send_mail()`.

### Deploying

`deploy/deploy.sh` (Git Bash): `staging [REF]` -> verify on https://staging.choosology.com -> `production`. Only committed files ship; paths marked `export-ignore` in `.gitattributes` (tests, docs, SQL dumps, dev tooling) never reach the server, so add new dev-only files there. The server checks PHP syntax with DreamHost's PHP, shows new/changed/deleted files for confirmation, snapshots the live code (`rollback`), and never touches `pics/`, `storage/` or `connect.local.php`. Setup and details: `deploy/README.md`. Agents may run `diff` and `status`, but must not run `staging`, `production`, `rollback` or `refresh-staging` without the owner's explicit go-ahead. CLI scripts in `scripts/*.php` must start with the `PHP_SAPI !== 'cli'` guard because they are deployed inside the web root.

### Cloud sessions (Claude Code on the web)

- The environment's **Setup script** is `scripts/claude-cloud-setup.sh` (PHP 8.3 + extensions, MariaDB, Composer). It is cached with the environment snapshot, so new sessions don't reinstall packages. Network access should be **Full**: the editor loads jQuery UI / jQuery Cycle / Konva / minicolors from public CDNs, and Composer/npm need their registries.
- Every session start/resume runs `scripts/claude-session-start.sh` (via `.claude/settings.json`; it exits immediately outside the cloud). It starts MariaDB, creates the `choosology` DB + `choosology`/`choosology` user and imports schema + seeds when empty, writes `connect.local.php`, runs `composer install` / `npm install` when lockfiles changed, and starts `php -S` on :8000. It is idempotent: if a service died, rerun `bash scripts/claude-session-start.sh`. Logs: `/tmp/choosology-mysqld.log`, `/tmp/choosology-php.log`, `/tmp/choosology-deps.log`.
- Health check: `curl -s -o /dev/null -w '%{http_code}' 'http://127.0.0.1:8000/index.php?stay=1'` should print `200`.
- For browser-level checks, use the app at `http://127.0.0.1:8000/index.php` (Classic) and `/lite/` (Lite).

### Database

- Connection config resolves in `db-config.php` as: defaults → `connect.local.php` (git-ignored) → `CHOOSOLOGY_DB_*` env vars. Cloud sessions use `connect.local.php` pointing at `127.0.0.1` with user/password `choosology`/`choosology`. If `connect.local.php` is missing, recreate it from `connect.local.php.example` (host `127.0.0.1`, user/pass `choosology`).
- `connect.php` dies with HTTP 503 if the DB is unreachable — if pages 503, MariaDB is not running.
- Schema lives in `choosology-schema.sql` but it is **UTF-16 LE**; import it converted, e.g. `iconv -f UTF-16LE -t UTF-8 choosology-schema.sql | sudo mariadb choosology`. Optional seeds: `sql/news_setup.sql` (news articles) and `sql/updates_setup.sql` (one-line patch notes for the Home/News feeds).
- Uploaded pictures/resources are written to the filesystem under `storage/pics` (configured via `pics_root` in `connect.local.php`); this dir is git-ignored.

### App behavior gotchas

- **Lite / Choosology 3.1** (`/lite/`, future `lite.choosology.com`): Instrument Panel (Win3.1-adjacent) multi-page UI — Home, News, Browse, View/play, Structure (ASCII), Ledger, Sign in. Almost no JS. Branding uses **CHOOSOLOGY 3.1** / “Proprietary narrative application © 1986”. Preference in `users.ui_mode` + cookie `choosology_ui`; Classic header **Lite** link and `scripts/lite-suggest.js` (viewport/latency banner). Local entry: `http://127.0.0.1:8000/lite/`. Style mockups under `lite/mockups/`. Remaining My Office surfaces stay Classic for now.
- **Date format**: users pick `mm/dd/yyyy` (default) or `dd/mm/yyyy` via Classic My Information and Lite Ledger/News prefs. Stored in `users.date_format` (`mdy`|`dmy`) + cookie `choosology_date_fmt`; `nicedatetime` / feed / news stamps honor it. Schema: `sql/date_format_setup.sql` / `choosology_date_format_ensure_schema`.
- **DataScrip** in-lab currency. UI glyph is `images/datascrip.png` (U+20C3 kept as plain-text/alt fallback). Schema `sql/datascrip_setup.sql` / `choosology_datascrip_ensure_schema`. Earn: daily login, Degrees/achievements, daily play, ending finds. Spend: Classic **My Office** décor shop (`office_shop` ledger reason). Balance under logged-in name; clipboard **Ledger** snippet; full history My Office → **Ledger** (`mystuff/ledger.php`, Classic hotspot) and Lite `lite/ledger.php`. Admins (`usertype >= 1`) award via CLIC → **Award DataScrip** (`ajax/messages.php` action `award_scrip`).
- **My Office (Classic hub):** `#/mystuff` opens a graphical room (`mystuff/office.php` + `scripts/office.js`) instead of the tab strip. Hotspots open Experiments / CLIC / Resources / Ledger / Degrees / Profile / Results overlays; Shop/Inventory spend DataScrip on décor; Trophy Room is a dense horizontally scrolling collection hall. Schema: `sql/office_setup.sql` / `lib/office-helpers.php`; API `ajax/office.php`. Placeholder art under `images/office/` (regenerate with `php scripts/generate_office_placeholders.php`). **Lite** keeps My Office as sub-pages/tabs; office customizer deferred.
- **Admin hub (Classic-only):** the one home for admin-only tools. Admins (`usertype >= 1`, checked by `choosology_restricted_is_admin()` in `lib/restricted-helpers.php`) get a top-level Classic **Admin** nav sibling (`#/admin`, beside Home / News / Browse / My Office) that loads `mystuff/restricted.php` (`scripts/restricted.js`, API `ajax/restricted.php`). Views: Mascot Packs, Dialog Beats, **News Desk**, **Degrees**, Award DataScrip, **Comment Review**, **Adventure Review**. New admin tooling does **not** need a Lite counterpart — keep Lite focused on reading/playing; link to Classic `#/admin` when needed. Do not gate anything on a username. `sql/admin_role_setup.sql` gives the legacy owner account the role.
- **Adventure review:** publishing stays frictionless, but every new public/restricted listing enters the Admin Adventure Review queue (`lib/adventure-review-helpers.php`, schema `sql/adventure_review_setup.sql`). Under **probation** (`users.probation`) or **content flags** (`mature` / `sensitive` / `force_hold` on `advs.content_flags`), the adventure is **held** (`review_hold=1`) and excluded from browse/home/search until reviewed. Outcomes: **Accept** → cleared + public; **Accept as Restricted** → `avail=restricted` (opt-in via `users.view_restricted`); **Reject** → adventure deleted and a CLIC system message is sent to the creator with the moderator’s note. Discovery SQL: `choosology_adventure_discovery_sql()`.
- **Request escaping:** `connect.php` rewrites every `$_POST`/`$_GET` string with SQL + HTML escaping. Pages that store typed text or markup from a form post read the original request via `choosology_raw_form_fields()` (`lib/choosology-core.php`) and escape at the query/output instead; JSON endpoints read `php://input` and are unaffected.
- Signup is available from the login box via **Apply for lab access** (modal → `ajax/signupchallenge.php` + `ajax/signup.php`). Successful signup logs the user in immediately. Optional columns `newsletter` / `welcome_pending` are added automatically (or via `sql/signup_setup.sql`). Welcome mail uses PHP `mail()` when available; otherwise `welcome_pending` stays set for a later send.
- **Forgot credentials?** under Apply for lab access opens a reset-request modal (`ajax/passwordreset.php` → email link → `resetpass.php`). Lite uses `lite/forgot.php` then the same `resetpass.php` landing page. Schema: `sql/password_reset_setup.sql` / `choosology_password_reset_ensure_schema` (`users.reset_token` / `reset_expires`). Responses stay generic so account existence is not leaked; when `mail()` fails and `CHOOSOLOGY_DEBUG=1`, the JSON/Lite form may include a `debug_url`. Classic wrong-password feedback shakes `#loginbox-inner` vertically (not `#topbox`) so the right-edge login chrome does not walk off-screen.
- End screens (no valid outgoing choices) render a lab-styled **ending panel** (`choosology_build_ending_panel_html`) with rating + comments, a count of end screens catalogued this visit/account, and a yes/no note on whether more endings exist (total count is never shown). Logged-in finds persist in `ending_finds` (`sql/ending_finds_setup.sql`); anonymous finds use the PHP session.
- Passwords are stored as `md5("cYo" . password)` — legacy/insecure, but that is the current scheme.
- Core end-to-end flow to sanity-check the app: log in (posts to `ajax/authentajax.php`) → My Office → Experiments → create a new experiment (posts JSON to `ajax/newadventure.php`, which inserts an `advs` row + first `advscreens` row) → graph editor opens at `#/edit/<id>`.
- **Messages** use the existing `messages` table. Inbox UI: My Office → Messages (`mystuff/messages.php` + `ajax/messages.php`). Header **Msg** badge opens a slim unread-notifications dropdown (`#msg_quick_modal`: clicking an event marks it read and removes it from the New list; **Mark all as read** clears all unread). Comment notifications fire for public adventures via `checkSendMessage()`. Optional per-adventure digests (`advs.digest_notify` = `off|daily|weekly`, migration `sql/messages_digest_setup.sql`) are sent opportunistically on inbox load and via `php scripts/run_digests.php`. Reports go to users with `usertype >= 1`.
- **Clipboard:** floating overlay (`scripts/clipboard.js`) opened via header **Clip**; auto-opens after login and when returning after ~8 hours without opening/dismissing. Contains checklist (Degrees), recent activity, notepad, to-dos, and high-level recent results. Full filterable Experiment Results live at Classic My Office → **Results** hotspot (`mystuff/results.php`). Schema: `sql/clipboard_setup.sql` / `choosology_clipboard_ensure_schema`. API: `ajax/clipboard.php`. Degrees (and Trophy Room plaques) list `user_achievements`.
- **Lab guide:** feature-agnostic first-visit help. Pages signal a feature key; a mascot pack (portrait, theme tokens, dialog) speaks only when an interaction matches. Schema `sql/guide_setup.sql` / `choosology_guide_ensure_schema` (also seeds the Lab Guide mascot and the graph-editor tour). Classic bubble: `scripts/guide.js` + `ajax/guide.php`. Lite panel: `lite/guide.php` form post. Opt out via `users.guide_enabled` + cookie `choosology_guide` (Classic My Information, Lite guide fieldset). Seen is recorded only when an interaction already targets that feature. Placeholder art: `php scripts/generate_mascot_placeholders.php`.
- The editor and some UI pull JS/CSS from public CDNs (jQuery UI, jQuery Cycle, Konva, minicolors) at runtime; the page shell works offline but the editor needs outbound internet.

### Keeping Classic, Lite, and tests in sync

When adding or changing features, **update the following in the same change**:

1. **Classic UI** — existing SPA / My Office surfaces as today.
2. **Lite UI** (`lite/`) — multi-page equivalent at basic fidelity for reader/author flows (Home, News, Browse, View, Ledger, prefs). **Admin / moderation tools are Classic-only** and do not need Lite mirrors; link to Classic `#/admin` instead of duplicating admin chrome in Lite.
3. **Automated tests** — extend or adjust PHPUnit (`tests/Unit`, `tests/Integration`) and Jest (`tests/js`) for new helpers, endpoints, and regressions. Prefer testing shared PHP helpers and Lite URL/preference logic in Unit tests; use Integration/HTTP smoke when request/response contracts change. Run the relevant suites before finishing.

Shared reader/author logic belongs in `lib/` so Classic and Lite do not diverge. Lite-specific presentation stays under `lite/` + `lib/lite-helpers.php`.

### Lint / test / build

- **PHPUnit** (PHP) and **Jest** (JS) are configured. See `tests/README.md`.
  - Install: `composer install` and `npm install` (needs `php8.3-xml` / `ext-dom` for PHPUnit).
  - Unit: `./vendor/bin/phpunit --testsuite Unit` and `npm test`.
  - Integration: `bash tests/bin/prepare-test-db.sh` then `./vendor/bin/phpunit --testsuite Integration` (uses DB `choosology_test`; `prepare-test-db.sh` uses `sudo mariadb`, so on Windows create/import `choosology_test` with your local MySQL client instead; HTTP smoke tests need the PHP server on `:8000`).
  - Workflows (Classic + Lite multi-step, with click/time metrics): server on `:8000` + seeded public adventure, then `./vendor/bin/phpunit --testsuite Workflow` or `php tests/bin/run-workflows.php` (see `tests/README.md`).
- For a syntax "lint", run `php -l` over the PHP files (all files outside `oldstuff/` currently pass), e.g. `find . -name '*.php' -not -path './oldstuff/*' -exec php -l {} \;`.
