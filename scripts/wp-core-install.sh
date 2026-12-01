#!/usr/bin/env bash
# Install WordPress core via WP-CLI.
# A4: password is never on the *host* process argv/history. It is staged into a
# Docker volume owned by WP-CLI UID 33 (Linux perms), read inside the container,
# then the volume is destroyed. Residual container-local argv lifetime is the WP
# process only; prefer this over host-visible secrets.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

require_compose
load_env
acquire_backup_lock

SITE_TITLE="${WP_SITE_TITLE:-Academy Dan}"
ADMIN_USER="${WP_ADMIN_USER:-academy_admin}"
ADMIN_EMAIL="${WP_ADMIN_EMAIL:-admin@example.com}"
SITE_URL="${WP_HOME:-http://localhost:3030}"

HOST_CRED=""
SEC_VOL=""
cleanup_cred() {
	if [[ -n "${HOST_CRED}" && -f "${HOST_CRED}" ]]; then
		dd if=/dev/zero of="${HOST_CRED}" bs=1024 count=4 status=none 2>/dev/null || true
		rm -f "${HOST_CRED}"
	fi
	if [[ -n "${SEC_VOL}" ]]; then
		docker volume rm -f "${SEC_VOL}" >/dev/null 2>&1 || true
	fi
}
academy_push_exit_trap 'cleanup_cred'

if [[ -n "${WP_ADMIN_PASSWORD_FILE:-}" ]]; then
	[[ -f "${WP_ADMIN_PASSWORD_FILE}" ]] || die "WP_ADMIN_PASSWORD_FILE not found"
	HOST_CRED="$(mktemp)"
	chmod 600 "${HOST_CRED}"
	cp "${WP_ADMIN_PASSWORD_FILE}" "${HOST_CRED}"
elif [[ -n "${WP_ADMIN_PASSWORD:-}" ]]; then
	HOST_CRED="$(mktemp)"
	chmod 600 "${HOST_CRED}"
	printf '%s' "${WP_ADMIN_PASSWORD}" > "${HOST_CRED}"
	unset WP_ADMIN_PASSWORD
else
	echo "Enter a strong WordPress administrator password (input hidden):"
	read -r -s WP_ADMIN_PASSWORD
	echo
	[[ -n "${WP_ADMIN_PASSWORD}" ]] || die "Empty password refused."
	HOST_CRED="$(mktemp)"
	chmod 600 "${HOST_CRED}"
	printf '%s' "${WP_ADMIN_PASSWORD}" > "${HOST_CRED}"
	unset WP_ADMIN_PASSWORD
fi

SEC_VOL="academy_dan_cred_$$_${RANDOM}"
docker volume create "${SEC_VOL}" >/dev/null
# Populate on a Linux FS as root, then chown to WP-CLI uid 33 (mode 400).
MSYS_NO_PATHCONV=1 docker run --rm \
	-v "${SEC_VOL}:/s" \
	-v "$(docker_host_path "${HOST_CRED}"):/src/pass:ro" \
	alpine:3.20 \
	sh -c 'cp /src/pass /s/wp_admin_password && chown 33:33 /s/wp_admin_password && chmod 400 /s/wp_admin_password'
dd if=/dev/zero of="${HOST_CRED}" bs=1024 count=4 status=none 2>/dev/null || true
rm -f "${HOST_CRED}"
HOST_CRED=""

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

# Installer script runs as uid 33; reads secret from volume; invokes wp core install.
INSTALL_SH="$(mktemp)"
chmod 644 "${INSTALL_SH}"
cat > "${INSTALL_SH}" <<'EOS'
#!/bin/sh
set -eu
PASS="$(cat /run/secrets/wp_admin_password)"
# Intentionally no set -x; never echo PASS.
wp --path=/var/www/html core install \
	--url="$ACADEMY_SITE_URL" \
	--title="$ACADEMY_SITE_TITLE" \
	--admin_user="$ACADEMY_ADMIN_USER" \
	--admin_email="$ACADEMY_ADMIN_EMAIL" \
	--admin_password="$PASS" \
	--skip-email
EOS

cleanup_install_sh() { rm -f "${INSTALL_SH}"; }
academy_push_exit_trap 'cleanup_install_sh'

log "Running wp core install for ${SITE_URL} (secret volume uid 33; no host argv password)..."
MSYS_NO_PATHCONV=1 docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
	-e HOME=/tmp \
	-e "ACADEMY_SITE_TITLE=${SITE_TITLE}" \
	-e "ACADEMY_ADMIN_USER=${ADMIN_USER}" \
	-e "ACADEMY_ADMIN_EMAIL=${ADMIN_EMAIL}" \
	-e "ACADEMY_SITE_URL=${SITE_URL}" \
	-v "${SEC_VOL}:/run/secrets:ro" \
	-v "$(docker_host_path "${INSTALL_SH}"):/tmp/academy-install.sh:ro" \
	--entrypoint sh wpcli /tmp/academy-install.sh

cleanup_cred
SEC_VOL=""
rm -f "${INSTALL_SH}"
INSTALL_SH=""

log "Core install completed. Next: ./scripts/wp-baseline-install.sh"
