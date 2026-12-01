#!/usr/bin/env bash
# Isolated restore drill: restore into academy_dan_restore_test_* volumes only.
# Never touches academy_dan_wp_data / academy_dan_db_data.
#
# Usage (local or server lab):
#   ./scripts/test-restore-isolated.sh [db.sql.gz] [files.tar.gz]
#
# If dumps are omitted, the script creates a fresh main-stack backup first
# (requires the main stack to be running).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

PROJECT="academy_dan_restore_test"
# Do NOT include compose.local.yaml: Compose concatenates `ports`, which would
# also bind 3030 and collide with the main local stack.
COMPOSE_TEST=(
	--env-file .env
	-f compose.yaml
	-f compose.restore-test.yaml
	-p "${PROJECT}"
)

BACKUP_ROOT="${BACKUP_ROOT:-${COMPOSE_PROJECT_DIR}/.tmp-backups}"
export BACKUP_ROOT
ensure_backup_dirs

DB_DUMP="${1:-}"
FILES_ARCHIVE="${2:-}"

if [[ -z "${DB_DUMP}" || -z "${FILES_ARCHIVE}" ]]; then
	log "No artifacts provided; creating a source backup from the MAIN stack..."
	docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
	# Wait briefly for health.
	sleep 10
	# Bypass orchestrator lock naming by calling primitives via backup-run.
	BACKUP_ROOT="${BACKUP_ROOT}" "${SCRIPT_DIR}/backup-run.sh" full
	DB_DUMP="$(ls -1t "${BACKUP_ROOT}/full"/academy_dan_full_*.sql.gz | head -n1)"
	FILES_ARCHIVE="$(ls -1t "${BACKUP_ROOT}/full"/academy_dan_full_*.tar.gz | head -n1)"
fi

log "Using DB=${DB_DUMP}"
log "Using FILES=${FILES_ARCHIVE}"
"${SCRIPT_DIR}/verify-backup.sh" "${DB_DUMP}"
"${SCRIPT_DIR}/verify-backup.sh" "${FILES_ARCHIVE}"

log "Starting isolated restore-test DB only (keep wordpress stopped until files land)..."
docker compose "${COMPOSE_TEST[@]}" up -d db

log "Waiting for restore-test db health..."
for i in $(seq 1 40); do
	STATUS="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' academy_dan_restore_test_db 2>/dev/null || echo missing)"
	log "  db status=${STATUS}"
	[[ "${STATUS}" == "healthy" ]] && break
	sleep 5
done

log "Restoring DB into restore-test volume only..."
gunzip -c "${DB_DUMP}" | docker compose "${COMPOSE_TEST[@]}" exec -T db \
	mariadb -u root -p"${MYSQL_ROOT_PASSWORD}" "${MYSQL_DATABASE}"

ABS_ARCHIVE="$(cd "$(dirname "${FILES_ARCHIVE}")" && pwd)/$(basename "${FILES_ARCHIVE}")"
HOST_DIR="$(dirname "${ABS_ARCHIVE}")"
DOCKER_DIR="$(docker_host_path "${HOST_DIR}")"
BASE="$(basename "${ABS_ARCHIVE}")"

log "Restoring files into academy_dan_restore_test_wp_data only..."
MSYS_NO_PATHCONV=1 docker run --rm \
	-v academy_dan_restore_test_wp_data:/var/www/html \
	-v "${DOCKER_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/${BASE} -C /var/www/html"

log "Starting wordpress after files are present..."
docker compose "${COMPOSE_TEST[@]}" up -d wordpress

PORT="${RESTORE_TEST_HOST_PORT:-3031}"
CODE="000"
for i in $(seq 1 30); do
	CODE="$(curl -s -o /tmp/academy_restore_test_body.txt -w '%{http_code}' "http://127.0.0.1:${PORT}/" || true)"
	log "  HTTP attempt ${i}: ${CODE}"
	if [[ "${CODE}" == "200" || "${CODE}" == "301" || "${CODE}" == "302" ]]; then
		break
	fi
	sleep 3
done
log "HTTP ${CODE} from restore-test port ${PORT}"
if [[ "${CODE}" != "200" && "${CODE}" != "301" && "${CODE}" != "302" ]]; then
	echo "RESTORE-TEST FAIL: unexpected HTTP ${CODE}" >&2
	docker compose "${COMPOSE_TEST[@]}" logs --tail=50 wordpress || true
	exit 1
fi

# Safety assertion: production volume names still exist independently.
docker volume inspect academy_dan_wp_data >/dev/null
docker volume inspect academy_dan_restore_test_wp_data >/dev/null

log "Cleaning isolated restore-test stack AND its volumes only..."
docker compose "${COMPOSE_TEST[@]}" down -v

log "RESTORE-TEST PASS (isolated volumes destroyed; production volumes untouched)"
