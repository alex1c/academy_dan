#!/usr/bin/env bash
# Install WordPress core via WP-CLI without baking passwords into Git.
# Admin password is prompted interactively or read from a protected file —
# never logged and never left on the host process argv (P2-05).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

require_compose
load_env

SITE_TITLE="${WP_SITE_TITLE:-Academy Dan}"
ADMIN_USER="${WP_ADMIN_USER:-academy_admin}"
ADMIN_EMAIL="${WP_ADMIN_EMAIL:-admin@example.com}"
SITE_URL="${WP_HOME:-http://localhost:3030}"

CRED_FILE=""
cleanup_cred() {
	if [[ -n "${CRED_FILE}" && -f "${CRED_FILE}" ]]; then
		rm -f "${CRED_FILE}"
	fi
}
trap cleanup_cred EXIT

# Prefer explicit credential file path if provided (mode 600 expected).
if [[ -n "${WP_ADMIN_PASSWORD_FILE:-}" ]]; then
	[[ -f "${WP_ADMIN_PASSWORD_FILE}" ]] || die "WP_ADMIN_PASSWORD_FILE not found"
	CRED_FILE="$(mktemp)"
	chmod 600 "${CRED_FILE}"
	cp "${WP_ADMIN_PASSWORD_FILE}" "${CRED_FILE}"
elif [[ -n "${WP_ADMIN_PASSWORD:-}" ]]; then
	CRED_FILE="$(mktemp)"
	chmod 600 "${CRED_FILE}"
	# Write once; unset env so later shells/history helpers do not retain it.
	printf '%s' "${WP_ADMIN_PASSWORD}" > "${CRED_FILE}"
	unset WP_ADMIN_PASSWORD
else
	echo "Enter a strong WordPress administrator password (input hidden):"
	read -r -s WP_ADMIN_PASSWORD
	echo
	[[ -n "${WP_ADMIN_PASSWORD}" ]] || die "Empty password refused."
	CRED_FILE="$(mktemp)"
	chmod 600 "${CRED_FILE}"
	printf '%s' "${WP_ADMIN_PASSWORD}" > "${CRED_FILE}"
	unset WP_ADMIN_PASSWORD
fi

log "Ensuring stack is up..."
docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_DB_SERVICE}" "${ACADEMY_WP_SERVICE}"

log "Waiting for WordPress files..."
for _ in $(seq 1 60); do
	if docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
		-e HOME=/tmp wpcli core is-installed >/dev/null 2>&1; then
		log "WordPress is already installed; skipping core install."
		exit 0
	fi
	if docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
		-e HOME=/tmp wpcli core version >/dev/null 2>&1; then
		break
	fi
	sleep 3
done

log "Running wp core install for ${SITE_URL} (password via mounted secret file)..."
# Mount credential file into the CLI container — host `ps` will not show the password.
# WP-CLI still receives --admin_password inside the container only.
MSYS_NO_PATHCONV=1 docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
	-e HOME=/tmp \
	-v "$(docker_host_path "${CRED_FILE}"):/run/secrets/wp_admin_password:ro" \
	--entrypoint sh wpcli -c \
	"PASS=\$(cat /run/secrets/wp_admin_password) && wp --path=/var/www/html core install \
		--url='${SITE_URL}' \
		--title='${SITE_TITLE}' \
		--admin_user='${ADMIN_USER}' \
		--admin_email='${ADMIN_EMAIL}' \
		--admin_password=\"\$PASS\" \
		--skip-email"

cleanup_cred
CRED_FILE=""

log "Core install completed. Next: ./scripts/wp-baseline-install.sh"
