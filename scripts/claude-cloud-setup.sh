#!/bin/bash
# Claude Code cloud environment SETUP SCRIPT for Choosology.
#
# Paste this file's contents into: claude.ai/code -> environment settings ->
# Setup script (or "Choose file"). It runs as root on Ubuntu 24.04 before
# Claude starts, and the result is cached for ~2 days, so keep it to
# VM-level packages only. Project setup and services (database, Composer/npm
# deps, php -S on :8000) happen per session in scripts/claude-session-start.sh.
#
# Must exit 0 and finish in well under 5 minutes, or the cache is skipped.

export DEBIAN_FRONTEND=noninteractive
SUDO=""
if [ "$(id -u)" -ne 0 ] && command -v sudo >/dev/null 2>&1; then SUDO="sudo"; fi

$SUDO apt-get update -qq >/tmp/choosology-apt.log 2>&1 || true
$SUDO apt-get install -y -qq \
	php8.3-cli php8.3-mysql php8.3-gd php8.3-xml php8.3-mbstring php8.3-curl \
	mariadb-server mariadb-client unzip \
	>>/tmp/choosology-apt.log 2>&1 || {
	echo "[claude-cloud-setup] apt install failed; last log lines:" >&2
	tail -30 /tmp/choosology-apt.log >&2
}

if ! command -v composer >/dev/null 2>&1; then
	curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php \
		&& $SUDO php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet \
		|| echo "[claude-cloud-setup] composer install failed (non-fatal)" >&2
	rm -f /tmp/composer-setup.php
fi

php -v 2>/dev/null | head -1 || true
exit 0
