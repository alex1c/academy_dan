#!/usr/bin/env bash
# Restore WordPress files only. Prefer restore-consistent.sh for paired restores.
# Usage: ACADEMY_CONFIRM=YES ./scripts/restore-files.sh /path/to/files.tar.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

ARCHIVE="${1:-}"
if [[ -z "${ARCHIVE}" || ! -f "${ARCHIVE}" ]]; then
	echo "Usage: ACADEMY_CONFIRM=YES $0 /path/to/files.tar.gz" >&2
	exit 1
fi

require_compose
load_env
ensure_backup_dirs
confirm_destructive "files-only restore into academy_dan_wp_data"
acquire_backup_lock

backup_log WARN "Pre-restore files backup..."
BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" files

ABS_ARCHIVE="$(cd "$(dirname "${ARCHIVE}")" && pwd)/$(basename "${ARCHIVE}")"
HOST_DIR="$(dirname "${ABS_ARCHIVE}")"
DOCKER_DIR="$(docker_host_path "${HOST_DIR}")"
BASE="$(basename "${ABS_ARCHIVE}")"

backup_log WARN "Stopping wordpress..."
docker compose "${COMPOSE_ARGS[@]}" stop wordpress

MSYS_NO_PATHCONV=1 docker run --rm \
	-v academy_dan_wp_data:/var/www/html \
	-v "${DOCKER_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/${BASE} -C /var/www/html"

docker compose "${COMPOSE_ARGS[@]}" start wordpress
backup_log INFO "Files restore completed."