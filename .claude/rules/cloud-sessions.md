---
paths:
  - "scripts/claude-*.sh"
  - ".claude/settings.json"
---

# Cloud sessions (Claude Code on the web)

- The environment's **Setup script** is `scripts/claude-cloud-setup.sh` (PHP 8.3 + extensions, MariaDB, Composer). It is cached with the environment snapshot, so new sessions don't reinstall packages. Network access must allow Composer/npm registries (the site itself loads nothing from CDNs).
- Every session start/resume runs `scripts/claude-session-start.sh` (via `.claude/settings.json`; it exits immediately outside the cloud). It starts MariaDB, creates the `choosology` DB + `choosology`/`choosology` user and imports schema + seeds when empty, writes `connect.local.php`, runs `composer install` / `npm install` when lockfiles changed, and starts `php -S` on :8000. It is idempotent: if a service died, rerun `bash scripts/claude-session-start.sh`. Logs: `/tmp/choosology-mysqld.log`, `/tmp/choosology-php.log`, `/tmp/choosology-deps.log`.
- Health check: `curl -s -o /dev/null -w '%{http_code}' 'http://127.0.0.1:8000/index.php?stay=1'` should print `200`.
- For browser-level checks, use the app at `http://127.0.0.1:8000/index.php` (Classic) and `/lite/` (Lite).
