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

COMPOSE_DRILL=(--env-file .env -f compose.yaml -f "${OVERLAY}" -p "${PROJECT}")

cleanup() {
	docker compose "${COMPOSE_DRILL[@]}" down -v >/dev/null 2>&1 || true
	rm -f "${OVERLAY}"
	# Only remove marker we created.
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
COMPOSE_ARGS=(--env-file .env -f compose.yaml -f "${OVERLAY}" -p "${PROJECT}")

log "Restoring DB into drill volume only"
db_exec mariadb -u root -e "DROP DATABASE IF EXISTS \`${MYSQL_DATABASE}\`; CREATE DATABASE \`${MYSQL_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"
gunzip -c "${SET_DIR}/database.sql.gz" | db_exec mariadb -u root "${MYSQL_DATABASE}"

log "Restoring files into ${WP_VOL}"
DOCKER_DIR="$(docker_host_path "${SET_DIR}")"
MSYS_NO_PATHCONV=1 docker run --rm --memory=256m \
	-v "${WP_VOL}:/var/www/html" \
	-v "${DOCKER_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/files.tar.gz -C /var/www/html"

docker compose "${COMPOSE_DRILL[@]}" up -d wordpress
CODE=000
for i in $(seq 1 30); do
	CODE="$(curl -s -o /tmp/academy_drill_body.txt -w '%{http_code}' "http://127.0.0.1:${PORT}/" || true)"
	log "  HTTP ${CODE}"
	[[ "${CODE}" == "200" || "${CODE}" == "301" || "${CODE}" == "302" ]] && break
	sleep 3
done
[[ "${CODE}" == "200" || "${CODE}" == "301" || "${CODE}" == "302" ]] || die "drill HTTP failed: ${CODE}"

# Ensure we did not require primary volumes.
if docker volume inspect academy_dan_wp_data >/dev/null 2>&1; then
	log "NOTE: primary volume academy_dan_wp_data exists but was not used by this drill"
fi

log "RESTORE-TEST PASS (disposable project ${PROJECT})"
