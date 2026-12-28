#!/bin/bash
# Deploy Choosology to DreamHost: staging first, then the same commit to production.
#
#   deploy/deploy.sh staging [REF]         deploy a commit (default HEAD) to staging
#   deploy/deploy.sh production            deploy the commit that is on staging to production
#   deploy/deploy.sh diff staging|production [REF]   show what would change, change nothing
#   deploy/deploy.sh status                what is deployed where
#   deploy/deploy.sh rollback staging|production     restore the code from before the last deploy
#   deploy/deploy.sh refresh-staging       copy production DB + pictures into staging
#   deploy/deploy.sh check                 test SSH, PHP and both site configs
#
# Only committed files are deployed (git archive); files marked export-ignore in
# .gitattributes (tests, docs, dev tooling) never reach the server. Settings come from
# deploy/deploy.local.conf (git-ignored; copy deploy/deploy.conf.example).
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
CONF=deploy/deploy.local.conf
[ -f "$CONF" ] || { echo "Missing $CONF: copy deploy/deploy.conf.example and fill it in (see deploy/README.md)." >&2; exit 1; }
# shellcheck disable=SC1090
source "$CONF"
: "${DEPLOY_SSH:?set DEPLOY_SSH in $CONF}" "${PROD_DIR:?}" "${STAGING_DIR:?}" "${PHP_BIN:?}"
SSH_CMD="${DEPLOY_SSH_COMMAND:-ssh}"

# Each step is its own connection. Ask for the key's passphrase once: the first connection hands the
# unlocked key to an agent, which the others use. An agent started here ends with the script; one that
# is already running (SSH_AUTH_SOCK) is used instead and keeps the key. Not for another ssh program
# (DEPLOY_SSH_COMMAND), which may not speak to this agent.
unlock_once() {
	[ "$SSH_CMD" = ssh ] || return 0
	local state=0; ssh-add -l >/dev/null 2>&1 || state=$?   # 2: no agent to talk to
	if [ "$state" -eq 2 ]; then
		eval "$(ssh-agent -s)" >/dev/null 2>&1 || return 0
		[ -n "${SSH_AGENT_PID:-}" ] || return 0
		trap 'ssh-agent -k >/dev/null 2>&1 || true' EXIT
	fi
	SSH_CMD="ssh -o AddKeysToAgent=yes"
}

say() { printf '\n== %s\n' "$*"; }
die() { echo "ERROR: $*" >&2; exit 1; }
remote() { # remote <action> <env> <dir> <php> [sha] [mode]; PROTECT_EXTRA is passed last
	local a=("$@"); while [ ${#a[@]} -lt 6 ]; do a+=("-"); done
	$SSH_CMD "$DEPLOY_SSH" "bash -s -- ${a[*]} '${PROTECT_EXTRA:--}'" < deploy/remote.sh
}
site_dir() { case "$1" in production) echo "$PROD_DIR";; staging) echo "$STAGING_DIR";; *) die "environment must be staging or production";; esac; }
confirm() { # confirm "<prompt>" <word>
	local ans; read -r -p "$1 Type '$2' to continue: " ans
	[ "$ans" = "$2" ] || die "cancelled; nothing was changed"
}
resolve() { git rev-parse --verify --quiet "${1:-HEAD}^{commit}" || die "unknown commit '${1:-HEAD}'"; }
upload() { # upload <env> <sha>
	say "Uploading $(git log -1 --format='%h %s' "$2")"
	git archive --format=tar.gz "$2" | $SSH_CMD "$DEPLOY_SSH" "mkdir -p ~/choosology-deploy/releases && cat > ~/choosology-deploy/releases/$1-$2.tar.gz"
}
staging_sha() { $SSH_CMD "$DEPLOY_SSH" "cat ~/choosology-deploy/staging.current 2>/dev/null" || true; }

deploy_env() { # deploy_env <env> <sha>
	local env="$1" sha="$2" dir; dir="$(site_dir "$env")"
	remote preflight "$env" "$dir" "$PHP_BIN"
	upload "$env" "$sha"
	say "Checking on the server (DreamHost's PHP) and comparing with the live site"
	remote diff "$env" "$dir" "$PHP_BIN" "$sha"
	echo
	if [ "$env" = production ]; then
		confirm "Deploy $(git log -1 --format='%h' "$sha") to PRODUCTION ($PROD_DIR)?" production
	else
		confirm "Apply these changes to staging ($STAGING_DIR)?" yes
	fi
	remote apply "$env" "$dir" "$PHP_BIN" "$sha"
	if [ "$env" = production ]; then
		local tag="deploy-$(date +%Y%m%d-%H%M)"
		git tag -a "$tag" "$sha" -m "Deployed to production" && echo "Tagged $tag (push tags with: git push --tags)"
	fi
}

cmd="${1:-}"; shift || true
case "$cmd" in staging|production|diff|status|rollback|refresh-staging|check) unlock_once ;; esac
case "$cmd" in
	staging)
		sha="$(resolve "${1:-HEAD}")"
		[ -z "$(git status --porcelain --untracked-files=no)" ] || echo "Note: you have uncommitted changes; they are NOT deployed (only commit $(git rev-parse --short "$sha") is)."
		deploy_env staging "$sha" ;;
	production)
		[ $# -eq 0 ] || die "production always deploys the commit on staging; deploy it to staging first"
		sha="$(staging_sha)"
		[ -n "$sha" ] && git rev-parse --verify --quiet "$sha^{commit}" >/dev/null || die "staging has no script-deployed commit yet: run deploy/deploy.sh staging first"
		echo "Staging has: $(git log -1 --format='%h %s (%cr)' "$sha")"
		deploy_env production "$sha" ;;
	diff)
		env="${1:-}"; dir="$(site_dir "$env")"
		if [ "$env" = production ]; then sha="$(staging_sha)"; [ -n "$sha" ] || die "nothing on staging yet"; else sha="$(resolve "${2:-HEAD}")"; fi
		remote preflight "$env" "$dir" "$PHP_BIN"; upload "$env" "$sha"; remote diff "$env" "$dir" "$PHP_BIN" "$sha" ;;
	status)
		echo "local HEAD: $(git log -1 --format='%h %s')"
		remote status staging "$STAGING_DIR" "$PHP_BIN"
		remote status production "$PROD_DIR" "$PHP_BIN" ;;
	rollback)
		env="${1:-}"; dir="$(site_dir "$env")"
		remote rollback "$env" "$dir" "$PHP_BIN" - preview
		confirm "Restore this snapshot on $env?" "$env"
		remote rollback "$env" "$dir" "$PHP_BIN" - yes ;;
	refresh-staging)
		confirm "Overwrite the STAGING database and pictures with a copy of production? (production is only read)" overwrite
		remote refresh-staging staging "$STAGING_DIR" "$PHP_BIN" "$PROD_DIR" ;;
	check)
		remote preflight staging "$STAGING_DIR" "$PHP_BIN" || true
		remote preflight production "$PROD_DIR" "$PHP_BIN" || true ;;
	*) sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
