#!/bin/bash
# SessionStart hook for Claude Code (wired up in .claude/settings.json).
#
# Cloud sessions only: exits immediately on your own machine, where Apache and
# your local database serve the site. In a cloud session it is idempotent and
# safe to rerun by hand (bash scripts/claude-session-start.sh) if a service died:
#   1. MariaDB (mysqld_safe; no systemd in the VM)
#   2. `choosology` DB + choosology/choosology user, schema + seeds when empty
#   3. connect.local.php + storage/pics
#   4. composer install / npm install when their lockfiles changed
#   5. php -S 0.0.0.0:8000 with router.php
# Logs: /tmp/choosology-mysqld.log, /tmp/choosology-php.log, /tmp/choosology-deps.log

[ "${CLAUDE_CODE_REMOTE:-}" = "true" ] || exit 0

ROOT="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/.." && pwd)}"
cd "$ROOT" || exit 0
export COMPOSER_ALLOW_SUPERUSER=1
SUDO=""
if [ "$(id -u)" -ne 0 ] && command -v sudo >/dev/null 2>&1; then SUDO="sudo"; fi
log() { echo "[session-start] $*" >&2; }

# 0. Safety net when the environment has no setup script (slower: not cached).
if ! command -v php >/dev/null 2>&1 || ! php -m 2>/dev/null | grep -qi '^gd$' \
	|| ! command -v mysqld_safe >/dev/null 2>&1; then
	log "PHP/GD/MariaDB missing; installing now. Add scripts/claude-cloud-setup.sh as the environment's setup script to cache this."
	bash scripts/claude-cloud-setup.sh >&2
fi

# 1. MariaDB
db_up() { $SUDO mysqladmin ping --silent >/dev/null 2>&1; }
if ! db_up; then
	$SUDO mkdir -p /var/run/mysqld
	$SUDO chown mysql:mysql /var/run/mysqld 2>/dev/null || true
	setsid nohup $SUDO mysqld_safe --datadir=/var/lib/mysql >/tmp/choosology-mysqld.log 2>&1 < /dev/null &
	for _ in $(seq 1 60); do db_up && break; sleep 1; done
fi
DB_STATUS="down"
if db_up; then
	DB_STATUS="up"
	# 2. Database, user, schema, seeds
	$SUDO mariadb <<'SQL' >/dev/null 2>&1
CREATE DATABASE IF NOT EXISTS choosology CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'choosology'@'127.0.0.1' IDENTIFIED BY 'choosology';
CREATE USER IF NOT EXISTS 'choosology'@'localhost' IDENTIFIED BY 'choosology';
GRANT ALL PRIVILEGES ON choosology.* TO 'choosology'@'127.0.0.1';
GRANT ALL PRIVILEGES ON choosology.* TO 'choosology'@'localhost';
FLUSH PRIVILEGES;
SQL
	TABLES="$($SUDO mariadb -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='choosology';" 2>/dev/null || echo 0)"
	if [ "${TABLES:-0}" -lt 5 ] && [ -f choosology-schema.sql ]; then
		log "importing choosology-schema.sql (UTF-16LE -> UTF-8) and seeds"
		iconv -f UTF-16LE -t UTF-8 choosology-schema.sql | $SUDO mariadb choosology
		for seed in news_setup updates_setup lite_ui_setup datascrip_setup date_format_setup clipboard_setup ending_finds_setup; do
			[ -f "sql/$seed.sql" ] && $SUDO mariadb choosology < "sql/$seed.sql" >/dev/null 2>&1 || true
		done
	fi
else
	log "MariaDB did not start; see /tmp/choosology-mysqld.log"
fi

# 3. Local config (git-ignored) + upload dirs
if [ ! -f connect.local.php ]; then
	cat > connect.local.php <<PHP
<?php
return [
	'env' => 'dev',
	'host' => '127.0.0.1',
	'user' => 'choosology',
	'password' => 'choosology',
	'pics_root' => '$ROOT/storage/pics',
];
PHP
fi
mkdir -p storage/pics/universal storage/pics/thumbs

# 4. Test dependencies, only when lockfiles changed
mkdir -p .claude
STAMP=.claude/.deps.sha256
if ! sha256sum --check --status "$STAMP" 2>/dev/null; then
	rm -f "$STAMP"
	ok=1
	if command -v composer >/dev/null 2>&1; then
		timeout 300 composer install --no-interaction --prefer-dist >>/tmp/choosology-deps.log 2>&1 || ok=0
	else
		ok=0
	fi
	if command -v npm >/dev/null 2>&1; then
		timeout 300 npm install --no-fund --no-audit >>/tmp/choosology-deps.log 2>&1 || ok=0
	else
		ok=0
	fi
	if [ "$ok" = 1 ]; then
		sha256sum composer.json composer.lock package.json package-lock.json > "$STAMP" 2>/dev/null || rm -f "$STAMP"
	else
		log "composer/npm install had problems; see /tmp/choosology-deps.log"
	fi
fi

# 5. PHP built-in server on :8000
web_code() { curl -s -o /dev/null -w '%{http_code}' --max-time 3 "http://127.0.0.1:8000/index.php?stay=1" 2>/dev/null; }
if [ "$(web_code)" = "000" ] || [ -z "$(web_code)" ]; then
	setsid nohup php -S 0.0.0.0:8000 -t "$ROOT" "$ROOT/router.php" >/tmp/choosology-php.log 2>&1 < /dev/null &
	for _ in $(seq 1 20); do [ "$(web_code)" != "000" ] && break; sleep 0.5; done
fi

# Short summary on stdout (Claude sees this at session start)
echo "Choosology dev services: MariaDB ${DB_STATUS}; http://127.0.0.1:8000/index.php -> HTTP $(web_code). Logs in /tmp/choosology-*.log; rerun: bash scripts/claude-session-start.sh"
exit 0
