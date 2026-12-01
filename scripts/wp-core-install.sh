#!/usr/bin/env bash
# Install WordPress core via WP-CLI without baking passwords into Git.
# Admin password is prompted interactively (or read from WP_ADMIN_PASSWORD env
# for automation in a private CI secret store — never commit it).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

SITE_TITLE="${WP_SITE_TITLE:-Academy Dan}"
ADMIN_USER="${WP_ADMIN_USER:-academy_admin}"
ADMIN_EMAIL="${WP_ADMIN_EMAIL:-admin@example.com}"
# Prefer public URL from env; fall back for local.
SITE_URL="${WP_HOME:-http://localhost:3030}"

if [[ -z "${WP_ADMIN_PASSWORD:-}" ]]; then
	echo "Enter a strong WordPress administrator password (input hidden):"
	# Do not echo the password.
	read -r -s WP_ADMIN_PASSWORD
	echo
	if [[ -z "${WP_ADMIN_PASSWORD}" ]]; then
		echo "Empty password refused." >&2
		exit 1
	fi
fi

log "Ensuring stack is up..."
docker compose "${COMPOSE_ARGS[@]}" up -d db wordpress

log "Waiting for WordPress files..."
for _ in $(seq 1 60); do
	if docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli core is-installed >/dev/null 2>&1; then
		log "WordPress is already installed; skipping core install."
		exit 0
	fi
	if docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli core version >/dev/null 2>&1; then
		break
	fi
	sleep 3
done

log "Running wp core install for ${SITE_URL} ..."
docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli \
	core install \
	--url="${SITE_URL}" \
	--title="${SITE_TITLE}" \
	--admin_user="${ADMIN_USER}" \
	--admin_password="${WP_ADMIN_PASSWORD}" \
	--admin_email="${ADMIN_EMAIL}" \
	--skip-email

# Drop password from environment of this process ASAP.
unset WP_ADMIN_PASSWORD

log "Core install completed. Next: ./scripts/wp-baseline-install.sh"
