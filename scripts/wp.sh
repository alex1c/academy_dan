#!/usr/bin/env bash
# Run WP-CLI against the Academy Dan WordPress volume.
# Usage: ./scripts/wp.sh <wp-cli-args...>
# Example: ./scripts/wp.sh plugin list
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

# Ensure DB is reachable; wpcli profile does not start the whole stack.
if ! docker compose "${COMPOSE_ARGS[@]}" ps --status running --services 2>/dev/null | grep -qx db; then
	log "Starting db dependency..."
	docker compose "${COMPOSE_ARGS[@]}" up -d db
fi

exec docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli "$@"
