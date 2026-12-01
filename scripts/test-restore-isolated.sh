#!/usr/bin/env bash
# Isolated restore drill — NEVER starts or modifies the primary Academy Dan stack.
#
# Usage:
#   ./scripts/test-restore-isolated.sh --set /path/to/sets/<set_id>
#
# Creates disposable project academy_dan_drill_<id> with its own network/volumes/port.
# Cleans up only resources created by this run.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

[[ "${1:-}" == "--set" && -n "${2:-}" ]] || die "Usage: $0 --set /path/to/sets/<set_id>  (primary stack is never started)"

SET_DIR="$2"
[[ -d "${SET_DIR}" && -f "${SET_DIR}/manifest.env" ]] || die "invalid set dir"

require_compose
# Load env for credentials/config only — do not touch primary compose project.
SCRIPT_DIR="${SCRIPT_DIR}"
load_env

"${SCRIPT_DIR}/verify-backup.sh" --set "${SET_DIR}"
parse_backup_manifest "${SET_DIR}/manifest.env"
DB_PATH="${SET_DIR}/${MANIFEST_db_file}"
FILES_PATH="${SET_DIR}/${MANIFEST_files_file}"

DRILL_ID="drill_$(date +%Y%m%d%H%M%S)_$$"
PROJECT="academy_dan_${DRILL_ID}"
WP_VOL="${PROJECT}_wp_data"
DB_VOL="${PROJECT}_db_data"
NET="${PROJECT}_net"
PORT="${RESTORE_TEST_HOST_PORT:-3031}"
# Pick free-ish high port if busy
if command -v ss >/dev/null 2>&1 && ss -ltn | grep -q ":${PORT} "; then
	PORT=$((3032 + RANDOM % 50))
fi

CREATED_MARKER="${BACKUP_ROOT}/logs/${PROJECT}.created"
mkdir -p "${BACKUP_ROOT}/logs"
{
	echo "project=${PROJECT}"
	echo "wp_vol=${WP_VOL}"
	echo "db_vol=${DB_VOL}"
	echo "net=${NET}"
	echo "port=${PORT}"
} > "${CREATED_MARKER}"

# Dedicated compose override file for this drill (no primary volume names).
OVERLAY="$(mktemp)"
cat > "${OVERLAY}" <<EOF
name: ${PROJECT}
services:
  db:
    container_name: ${PROJECT}_db
  wordpress:
    container_name: ${PROJECT}_wp
    ports: !override
      - "127.0.0.1:${PORT}:80"
    environment:
      WP_HOME: http://127.0.0.1:${PORT}
      WP_SITEURL: http://127.0.0.1:${PORT}
      WP_ENVIRONMENT_TYPE: local
      ACADEMY_FORCE_SSL_ADMIN: "0"
    volumes: !override
      - wp_data:/var/www/html
      - ./config/wordpress/mu-plugins:/var/www/html/wp-content/mu-plugins:ro
      - ./config/wordpress/php/uploads.ini:/usr/local/etc/php/conf.d/zz-academy-uploads.ini:ro
      - ./config/wordpress/academy-wp-config.local.php:/usr/local/etc/wordpress/academy-wp-config.php:ro
  wpcli:
    profiles: ["cli"]
    container_name: ${PROJECT}_wpcli
networks:
  academy_dan_net:
    name: ${NET}
volumes:
  wp_data:
    name: ${WP_VOL}
  db_data:
    name: ${DB_VOL}
EOF

# Use the Compose-safe env path load_env resolved (supports ACADEMY_ENV_FILE).
COMPOSE_DRILL=(--env-file "${ACADEMY_COMPOSE_ENV_FILE:-.env}" -f compose.yaml -f "${OVERLAY}" -p "${PROJECT}")

# Remove only volumes that belong to THIS drill (exact names). Never prune globally.
remove_drill_volume_if_ours() {
	local vol="$1"
	[[ "${vol}" == "${PROJECT}_wp_data" || "${vol}" == "${PROJECT}_db_data" ]] || return 0
	docker volume inspect "${vol}" >/dev/null 2>&1 || return 0
	log "Removing leftover drill volume ${vol}"
	docker volume rm "${vol}" >/dev/null 2>&1 || \
		backup_log WARN "Could not remove drill volume ${vol} (may still be in use)"
}

cleanup() {
	# Tear down Compose-owned resources for this project only.
	docker compose "${COMPOSE_DRILL[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
	# File extract used to create WP_VOL via plain `docker run -v` before Compose
	# owned it; `down -v` then skipped that volume. Always re-check exact names.
	remove_drill_volume_if_ours "${WP_VOL}"
	remove_drill_volume_if_ours "${DB_VOL}"
	rm -f "${OVERLAY}"
	rm -f "${CREATED_MARKER}"
}
trap cleanup EXIT

log "Starting isolated drill project=${PROJECT} port=${PORT} (primary untouched)"
docker compose "${COMPOSE_DRILL[@]}" up -d db

for i in $(seq 1 40); do
	st="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "${PROJECT}_db" 2>/dev/null || echo missing)"
	log "  db=${st}"
	[[ "${st}" == "healthy" ]] && break
	sleep 3
done

# Restore using parameterized targets (not primary names).
export ACADEMY_COMPOSE_PROJECT="${PROJECT}"
export ACADEMY_WP_VOLUME="${WP_VOL}"
export ACADEMY_DB_VOLUME="${DB_VOL}"
export ACADEMY_WP_SERVICE=wordpress
export ACADEMY_DB_SERVICE=db
# Re-load compose args for nested restore
COMPOSE_ARGS=(--env-file "${ACADEMY_COMPOSE_ENV_FILE:-.env}" -f compose.yaml -f "${OVERLAY}" -p "${PROJECT}")

[[ "${MANIFEST_db_name}" == "${MYSQL_DATABASE}" ]] || die "set db_name mismatch"

log "Restoring DB into drill volume only"
db_exec mariadb -u root -e "DROP DATABASE IF EXISTS \`${MYSQL_DATABASE}\`; CREATE DATABASE \`${MYSQL_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"
gunzip -c "${DB_PATH}" | db_exec mariadb -u root "${MYSQL_DATABASE}"

# Create WP volume under Compose ownership BEFORE any external `docker run -v`
# (avoids orphan volumes that `compose down -v` will not delete).
log "Ensuring Compose-owned WordPress volume ${WP_VOL}"
docker compose "${COMPOSE_DRILL[@]}" create wordpress >/dev/null

log "Restoring files into ${WP_VOL} via validated in-container extract"
# Extract straight into the volume (no /tmp/out + cp) to cut peak disk/RAM use.
# Run inside Docker so Windows/Git-Bash host binds cannot hang the extract path.
MSYS_NO_PATHCONV=1 docker run --rm --memory=768m --cpus=0.75 \
	-v "${WP_VOL}:/var/www/html" \
	-v "$(docker_host_path "$(cd "$(dirname "${FILES_PATH}")" && pwd)"):/backup:ro" \
	-v "$(docker_host_path "${SCRIPT_DIR}/lib/extract_tar.py"):/e.py:ro" \
	python:3.12-alpine \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; python /e.py /backup/$(basename "${FILES_PATH}") /var/www/html && chown -R 33:33 /var/www/html" \
	|| die "validated file extract into drill volume failed"

log "Starting drill WordPress"
docker compose "${COMPOSE_DRILL[@]}" up -d wordpress \
	|| die "failed to start drill WordPress"
CODE=000
for i in $(seq 1 60); do
	CODE="$(curl -s -o /tmp/academy_drill_body.txt -w '%{http_code}' --max-time 5 "http://127.0.0.1:${PORT}/" || true)"
	log "  HTTP ${CODE}"
	# Local/drill stacks may answer 200 or redirect; 401 means Apache is up with a gate.
	case "${CODE}" in
		200|301|302|303|401) break ;;
	esac
	sleep 3
done
case "${CODE}" in
	200|301|302|303|401) ;;
	*)
		docker compose "${COMPOSE_DRILL[@]}" ps || true
		docker compose "${COMPOSE_DRILL[@]}" logs --tail=80 wordpress || true
		die "drill HTTP failed: ${CODE}"
		;;
esac

# Ensure we did not require primary volumes.
if docker volume inspect academy_dan_wp_data >/dev/null 2>&1; then
	log "NOTE: primary volume academy_dan_wp_data exists but was not used by this drill"
fi

log "RESTORE-TEST PASS (disposable project ${PROJECT})"
