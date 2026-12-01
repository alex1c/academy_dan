#!/usr/bin/env bash
# Run WP-CLI against the Academy Dan WordPress volume (ops-locked for mutations).
# Usage: ./scripts/wp.sh <wp-cli-args...>
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

# Mutating WP-CLI verbs share the backup/restore lock (B4).
MUTATING=0
case "${1:-}" in
	plugin|theme|core|language|db|eval|eval-file|media|option|user|role|cap|rewrite|search-replace|package|scaffold|cron|widget|menu|post|comment|site|super-admin)
		case "${2:-}" in
			list|get|status|is-installed|is-active|check|verify-checksums|version|"")
				MUTATING=0
				;;
			*)
				MUTATING=1
				;;
		esac
		;;
esac
# Conservative: unknown commands that write take the lock when ACADEMY_WP_LOCK=1 (default).
if [[ "${ACADEMY_WP_LOCK:-1}" == "1" && "${MUTATING}" -eq 1 ]]; then
	acquire_backup_lock
fi

if ! docker compose "${COMPOSE_ARGS[@]}" ps --status running --services 2>/dev/null | grep -qx "${ACADEMY_DB_SERVICE}"; then
	log "Starting db dependency..."
	docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_DB_SERVICE}"
fi

# Prevent Git Bash/MSYS from rewriting absolute container paths like /var/www/html/...
export MSYS_NO_PATHCONV=1
exec docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps -e HOME=/tmp wpcli "$@"
