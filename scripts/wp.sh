#!/usr/bin/env bash
# Run WP-CLI against the Academy Dan WordPress volume under the shared ops lock.
#
# Public entrypoint: ALWAYS acquires the operational lock (no command classification,
# no public lock bypass). Global flags like --skip-plugins are passed through to
# WP-CLI after the lock is held.
#
# Internal callers that already hold the lock must use wp_cli_locked() from
# scripts/lib/common.sh (not this script).
#
# Usage: ./scripts/wp.sh [wp-cli-global-flags...] <command> [args...]
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

# Refuse the former public bypass — mutations must participate in ops locking.
if [[ "${ACADEMY_WP_LOCK:-1}" == "0" ]]; then
	die "ACADEMY_WP_LOCK=0 is not supported on the public wp.sh entrypoint"
fi

# Hold the ops lock for the entire WP-CLI invocation (read or write).
acquire_backup_lock

if ! docker compose "${COMPOSE_ARGS[@]}" ps --status running --services 2>/dev/null | grep -qx "${ACADEMY_DB_SERVICE}"; then
	log "Starting db dependency..."
	docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_DB_SERVICE}"
fi

# Prevent Git Bash/MSYS from rewriting absolute container paths like /var/www/html/...
export MSYS_NO_PATHCONV=1

# Do NOT exec — replacing the shell would skip EXIT trap lock cleanup (mkdir fallback).
set +e
docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps -e HOME=/tmp wpcli "$@"
rc=$?
set -e
# Explicit release in addition to EXIT trap (reliable on Git Bash mkdir fallback).
release_backup_lock
exit "${rc}"
