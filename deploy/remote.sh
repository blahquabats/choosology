#!/bin/bash
# Server half of deploy/deploy.sh. Runs ON DreamHost (piped over ssh); never run locally.
# Usage: bash -s -- <action> <env> <site_dir> <php_bin> [sha] [mode]
#   actions: preflight | diff | apply | status | rollback | refresh-staging
# Layout in the shell user's home:
#   ~/<site_dir>/                         live web root (e.g. choosology.com)
#   ~/choosology-config/<site_dir>.php    site config with secrets (outside web root)
#   ~/choosology-deploy/releases/         uploaded release tarballs (<env>-<sha>.tar.gz)
#   ~/choosology-deploy/snapshots/        live code snapshot taken before every apply
#   ~/choosology-deploy/<env>.current     deployed commit; <env>.log = history
set -uo pipefail
ACTION="$1"; ENVNAME="$2"; SITE_DIR="$3"; PHP_BIN="$4"; SHA="${5:-}"; MODE="${6:-}"; EXTRA="${7:-}"
LIVE="$HOME/$SITE_DIR"
CFG="$HOME/choosology-config/$SITE_DIR.php"
D="$HOME/choosology-deploy"
INC="$D/incoming/$ENVNAME"
mkdir -p "$D/releases" "$D/snapshots" "$D/incoming"

# Paths on the server that deploys never add, change or delete (uploads, local config, host files).
PROTECT=(pics/ storage/ .well-known/ .dh-diag stats/ connect.local.php)
# shellcheck disable=SC2206
[ -n "$EXTRA" ] && [ "$EXTRA" != "-" ] && PROTECT+=(${EXTRA//,/ })
die() { echo "ERROR: $*" >&2; exit 1; }
is_protected() {
	local p="$1" x
	for x in "${PROTECT[@]}"; do
		case "$x" in
			*/) [[ "$p" == "$x"* ]] && return 0 ;;
			*)  [[ "$p" == "$x" ]] && return 0 ;;
		esac
	done
	return 1
}
list_files() { # unprotected regular files + symlinks under $1, relative, sorted
	[ -d "$1" ] || return 0
	(cd "$1" && find . \( -type f -o -type l \) | sed 's|^\./||' | LC_ALL=C sort) | while IFS= read -r f; do
		is_protected "$f" || printf '%s\n' "$f"
	done
}
cfg_env() { # env declared in the site config file
	"$PHP_BIN" -r '$c = include $argv[1]; echo is_array($c) ? ($c["env"] ?? "") : "";' "$CFG" 2>/dev/null
}

preflight() {
	command -v "$PHP_BIN" >/dev/null 2>&1 || [ -x "$PHP_BIN" ] || die "PHP binary '$PHP_BIN' not found on the server (set PHP_BIN in deploy/deploy.local.conf)"
	[ -d "$LIVE" ] || die "web directory ~/$SITE_DIR does not exist (create the site in the DreamHost panel first)"
	[ -r "$CFG" ] || die "missing site config ~/choosology-config/$SITE_DIR.php: create it before deploying (deploy/README.md); this code has no database defaults"
	local e; e="$(cfg_env)"
	[ "$e" = "$ENVNAME" ] || die "~/choosology-config/$SITE_DIR.php has env '$e', expected '$ENVNAME'"
}

extract_and_lint() {
	local tarball="$D/releases/$ENVNAME-$SHA.tar.gz"
	[ -s "$tarball" ] || die "release $tarball was not uploaded"
	rm -rf "$INC" && mkdir -p "$INC"
	tar -xzf "$tarball" -C "$INC" || die "could not extract $tarball"
	local bad
	bad="$(cd "$INC" && find . -name '*.php' -print0 | xargs -0 -n 1 -P 4 "$PHP_BIN" -l 2>&1 | grep -v '^No syntax errors' || true)"
	[ -z "$bad" ] || { echo "$bad" >&2; die "PHP syntax check failed with $("$PHP_BIN" -r 'echo PHP_VERSION;') (nothing was changed)"; }
	echo "PHP syntax OK on $("$PHP_BIN" -r 'echo PHP_VERSION;')"
}

compute_changes() { # fills $CH/{new,changed,deleted}
	CH="$(mktemp -d)"
	list_files "$LIVE" > "$CH/live"
	list_files "$INC" > "$CH/inc"
	LC_ALL=C comm -13 "$CH/live" "$CH/inc" > "$CH/new"
	LC_ALL=C comm -23 "$CH/live" "$CH/inc" > "$CH/deleted"
	: > "$CH/changed"
	LC_ALL=C comm -12 "$CH/live" "$CH/inc" | while IFS= read -r f; do
		cmp -s "$LIVE/$f" "$INC/$f" || printf '%s\n' "$f"
	done > "$CH/changed"
}

show_changes() {
	local n c d
	n=$(wc -l < "$CH/new"); c=$(wc -l < "$CH/changed"); d=$(wc -l < "$CH/deleted")
	echo "Changes to ~/$SITE_DIR ($ENVNAME): $n new, $c changed, $d deleted (protected: ${PROTECT[*]})"
	[ "$n" -gt 0 ] && { echo "  New:"; head -40 "$CH/new" | sed 's/^/    + /'; [ "$n" -gt 40 ] && echo "    ... and $((n-40)) more"; }
	[ "$c" -gt 0 ] && { echo "  Changed:"; head -40 "$CH/changed" | sed 's/^/    ~ /'; [ "$c" -gt 40 ] && echo "    ... and $((c-40)) more"; }
	[ "$d" -gt 0 ] && { echo "  DELETED from the server (not in this release):"; sed 's/^/    - /' "$CH/deleted"; }
	true
}

snapshot_live() {
	local snap="$D/snapshots/$ENVNAME-$(date +%Y%m%d-%H%M%S).tar.gz"
	(cd "$LIVE" && list_files . > "$CH/snaplist" && tar -czf "$snap" -T "$CH/snaplist") || die "snapshot failed (nothing was changed)"
	echo "Snapshot of current live code: $snap"
	ls -1t "$D/snapshots/$ENVNAME-"*.tar.gz 2>/dev/null | tail -n +11 | xargs -r rm -f   # keep 10
}

apply_changes() {
	cat "$CH/new" "$CH/changed" > "$CH/copy"
	if [ -s "$CH/copy" ]; then
		(cd "$INC" && tar -cf - -T "$CH/copy") | (cd "$LIVE" && tar -xpf -) || die "copy failed; restore with: deploy.sh rollback $ENVNAME"
	fi
	while IFS= read -r f; do rm -f -- "$LIVE/$f"; done < "$CH/deleted"
	# remove directories left empty (never protected ones)
	(cd "$LIVE" && find . -mindepth 1 -type d -empty | sed 's|^\./||' | LC_ALL=C sort -r) | while IFS= read -r dd; do
		is_protected "$dd/" || rmdir -- "$LIVE/$dd" 2>/dev/null || true
	done
}

upgrade_database() { # upgrade_database <code dir> [--force]: that code's additions, in this site's database
	[ -f "$1/scripts/upgrade_database.php" ] || { echo "No database upgrade in this version."; return 0; }
	CHOOSOLOGY_CONFIG_FILE="$CFG" "$PHP_BIN" "$1/scripts/upgrade_database.php" "${@:2}"
}

case "$ACTION" in
	preflight)
		preflight; echo "ok: ~/$SITE_DIR, config env '$ENVNAME', PHP $("$PHP_BIN" -r 'echo PHP_VERSION;')" ;;
	diff)
		preflight; extract_and_lint; compute_changes; show_changes ;;
	apply)
		preflight; extract_and_lint; compute_changes
		echo "Applying: $(wc -l < "$CH/new") new, $(wc -l < "$CH/changed") changed, $(wc -l < "$CH/deleted") deleted"
		snapshot_live
		# Before the code: the upgrade only adds, so the live version keeps working with it.
		upgrade_database "$INC" || die "database upgrade failed; the live code was not changed"
		apply_changes
		echo "$SHA" > "$D/$ENVNAME.current"
		echo "$(date '+%F %T') $SHA" >> "$D/$ENVNAME.log"
		rm -rf "$INC"
		ls -1t "$D/releases/$ENVNAME-"*.tar.gz 2>/dev/null | tail -n +11 | xargs -r rm -f
		echo "Deployed $SHA to $ENVNAME." ;;
	status)
		printf '%-11s %s\n' "$ENVNAME:" "$(cat "$D/$ENVNAME.current" 2>/dev/null || echo 'never deployed by script')"
		tail -3 "$D/$ENVNAME.log" 2>/dev/null | sed 's/^/    /' ;;
	rollback)
		preflight
		SNAP="$(ls -1t "$D/snapshots/$ENVNAME-"*.tar.gz 2>/dev/null | head -1)"
		[ -n "$SNAP" ] || die "no snapshot for $ENVNAME"
		rm -rf "$INC" && mkdir -p "$INC" && tar -xzf "$SNAP" -C "$INC" || die "could not extract $SNAP"
		compute_changes; show_changes
		if [ "$MODE" = "yes" ]; then
			apply_changes
			mv "$SNAP" "$SNAP.restored"
			echo "rollback-to-snapshot $(basename "$SNAP")" > "$D/$ENVNAME.current"
			echo "$(date '+%F %T') rollback $(basename "$SNAP")" >> "$D/$ENVNAME.log"
			rm -rf "$INC"; echo "Restored $(basename "$SNAP") to $ENVNAME."
		fi ;;
	refresh-staging)
		# Copy production database and pictures into staging. Production is only read.
		[ "$ENVNAME" = "staging" ] || die "refresh-staging only targets staging"
		PROD_DIR="$SHA"
		PCFG="$HOME/choosology-config/$PROD_DIR.php"
		preflight; [ -r "$PCFG" ] || die "missing $PCFG"
		umask 077; T="$(mktemp -d)"
		"$PHP_BIN" -r '$c = include $argv[1]; printf("[client]\nhost=%s\nuser=%s\npassword=\"%s\"\n", $c["host"], $c["user"], addcslashes($c["password"], "\"\\")); file_put_contents($argv[2], $c["database"] ?? "choosology"); file_put_contents($argv[3], $c["pics_root"] ?? "");' "$PCFG" "$T/pdb" "$T/ppics" > "$T/prod.cnf"
		"$PHP_BIN" -r '$c = include $argv[1]; printf("[client]\nhost=%s\nuser=%s\npassword=\"%s\"\n", $c["host"], $c["user"], addcslashes($c["password"], "\"\\")); file_put_contents($argv[2], $c["database"] ?? ""); file_put_contents($argv[3], $c["pics_root"] ?? "");' "$CFG" "$T/sdb" "$T/spics" > "$T/staging.cnf"
		PDB="$(cat "$T/pdb")"; SDB="$(cat "$T/sdb")"; PPICS="$(cat "$T/ppics")"; SPICS="$(cat "$T/spics")"
		[ -n "$SDB" ] && [ "$SDB" != "$PDB" ] || { rm -rf "$T"; die "staging config must set its own 'database' (different from production's '$PDB')"; }
		[ -z "$PPICS" ] && PPICS="$HOME/$PROD_DIR/pics"
		[ -n "$SPICS" ] && [ "$SPICS" != "$PPICS" ] || { rm -rf "$T"; die "staging config must set its own 'pics_root' (different from production's)"; }
		echo "Copying database $PDB -> $SDB ..."
		mysqldump --defaults-extra-file="$T/prod.cnf" --single-transaction --no-tablespaces --routines "$PDB" > "$T/dump.sql" \
			|| { rm -rf "$T"; die "mysqldump of production failed (staging unchanged)"; }
		mysql --defaults-extra-file="$T/staging.cnf" "$SDB" < "$T/dump.sql" || { rm -rf "$T"; die "import into staging failed"; }
		upgrade_database "$LIVE" --force || echo "WARNING: database upgrade failed on staging; the site tries again by itself" >&2
		echo "Copying pictures $PPICS -> $SPICS ..."
		mkdir -p "$SPICS" && (cd "$PPICS" && tar -cf - .) | (cd "$SPICS" && tar -xpf -)
		rm -rf "$T"; echo "Staging now has a copy of production data (staging email stays redirected/off)." ;;
	*) die "unknown action $ACTION" ;;
esac
