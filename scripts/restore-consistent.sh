#!/usr/bin/env bash
# Restore a matched WordPress files + MariaDB pair for Academy Dan ONLY.
# Always creates a pre-restore safety backup first.
#
# Usage:
#   ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh \
#     /var/backups/academy_dan/full/academy_dan_full_YYYYMMDD_HHMMSS.sql.gz \
#     /var/backups/academy_dan/full/academy_dan_full_YYYYMMDD_HHMMSS.tar.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

DB_DUMP="${1:-}"
FILES_ARCHIVE="${2:-}"
if [[ -z "${DB_DUMP}" || -z "${FILES_ARCHIVE}" ]]; then
	echo "Usage: ACADEMY_CONFIRM=YES $0 <db.sql.gz> <files.tar.gz>" >&2
	exit 1
fi
if [[ ! -f "${DB_DUMP}" || ! -f "${FILES_ARCHIVE}" ]]; then
	echo "Missing dump and/or archive" >&2
	exit 1
fi

require_compose
load_env
ensure_backup_dirs
confirm_destructive "consistent restore into Academy Dan volumes"
acquire_backup_lock
require_free_space "${BACKUP_ROOT}"

backup_log WARN "Taking pre-restore safety backup..."
BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" pre-upgrade

backup_log INFO "Verifying artifacts..."
"${SCRIPT_DIR}/verify-backup.sh" "${DB_DUMP}"
"${SCRIPT_DIR}/verify-backup.sh" "${FILES_ARCHIVE}"

backup_log WARN "Stopping wordpress (Academy Dan only)..."
docker compose "${COMPOSE_ARGS[@]}" stop wordpress

backup_log WARN "Restoring database..."
gunzip -c "${DB_DUMP}" | docker compose "${COMPOSE_ARGS[@]}" exec -T db \
	mariadb -u root -p"${MYSQL_ROOT_PASSWORD}" "${MYSQL_DATABASE}"

ABS_ARCHIVE="$(cd "$(dirname "${FILES_ARCHIVE}")" && pwd)/$(basename "${FILES_ARCHIVE}")"
HOST_DIR="$(dirname "${ABS_ARCHIVE}")"
DOCKER_DIR="$(docker_host_path "${HOST_DIR}")"
BASE="$(basename "${ABS_ARCHIVE}")"

backup_log WARN "Restoring files into academy_dan_wp_data only..."
MSYS_NO_PATHCONV=1 docker run --rm \
	-v academy_dan_wp_data:/var/www/html \
	-v "${DOCKER_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/${BASE} -C /var/www/html"

backup_log WARN "Starting wordpress..."
docker compose "${COMPOSE_ARGS[@]}" start wordpress

backup_log INFO "Consistent restore completed (Academy Dan volumes only)"
