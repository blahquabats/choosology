---
paths:
  - "connect.php"
  - "db-config.php"
  - "connect.local.php.example"
  - "choosology-schema.sql"
  - "lib/schema*.php"
  - "lib/{db,charset}-helpers.php"
  - "sql/*"
  - "scripts/{upgrade_database,convert_utf8mb4}.php"
  - "tests/bin/*.sh"
---

# Database

- Connection config resolves in `db-config.php` as: defaults → `connect.local.php` (git-ignored) → `CHOOSOLOGY_DB_*` env vars. Cloud sessions use `connect.local.php` pointing at `127.0.0.1` with user/password `choosology`/`choosology`. If `connect.local.php` is missing, recreate it from `connect.local.php.example` (host `127.0.0.1`, user/pass `choosology`).
- `connect.php` answers HTTP 503 ("The lab is closed for a moment") if the DB is unreachable — if pages 503, MariaDB is not running.
- **MySQL 8 is stricter than MariaDB** and is what production runs. `choosology_db_setup_connection()` (`lib/db-helpers.php`) names the connection's collation, because text made in a query (`CONCAT`, `CAST(… AS CHAR)`) otherwise can't be compared with our columns there; every connection must go through it. The tests on GitHub run on both.
- **Character set:** every table is utf8mb4 with collation `utf8mb4_general_ci` (`CHOOSOLOGY_DB_COLLATION` in `lib/charset-helpers.php`). New `CREATE TABLE` statements must say `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci` explicitly (MySQL 8 would otherwise pick `utf8mb4_0900_ai_ci`, and mixed collations fail to compare); a unit test checks `lib/` and `sql/`. Older databases were latin1: `php scripts/convert_utf8mb4.php` reports, and with `--convert` converts every table, restoring old double-encoded text. Run it once on staging, then production, after a backup.
- **Changing the database** (a table, column, index, or existing rows) happens only in `lib/schema-upgrade.php`: add a line to `choosology_schema_tables()` (missing things are added, never removed; a new column needs a default or NULL, because the live code runs while the upgrade does), and put changes to existing columns or rows in `choosology_schema_changes()`, written to do nothing the second time. There is no version number to raise: `connect.php` calls `choosology_schema_check()` (`lib/schema.php`), which compares a fingerprint of that file (and of `lib/office-helpers.php` / `lib/guide-helpers.php`, whose built-in rows it writes) with `site_state` and runs the upgrade once, under a lock, when they differ. Deploys run it before the new code goes live (`scripts/upgrade_database.php`; `--force` after importing an older copy of the data). Page code never creates, alters or inspects tables; a unit test checks. If a check at run time is unavoidable, use `choosology_db_columns()` (`lib/db-helpers.php`), never `SHOW COLUMNS` / `information_schema`, which MariaDB answers through a slow temporary table on disk.
- `users.name` is unique (`users_name`), so saving a taken name throws error 1062: catch it. `users.lastlogin` is NULL until a first sign-in and changes only in `choosology_record_visit()` and sign-up.
- Schema lives in `choosology-schema.sql` (plain UTF-8, no BOM; import with e.g. `sudo mariadb choosology < choosology-schema.sql` or HeidiSQL). If you regenerate it with `mysqldump` on Windows, redirecting in PowerShell writes UTF-16: use `--result-file=choosology-schema.sql` instead; a unit test checks the encoding. Optional seeds: `sql/news_setup.sql` (news articles) and `sql/updates_setup.sql` (one-line patch notes for the Home/News feeds).
- `advscreens` columns other than the owner (`user`) and story (`advused`) have defaults, so a screen can be added by naming only what it needs.
