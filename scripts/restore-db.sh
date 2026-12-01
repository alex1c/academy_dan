#!/usr/bin/env bash
# Restore MariaDB only. Prefer restore-consistent.sh for paired restores.
# Usage: ACADEMY_CONFIRM=YES ./scripts/restore-db.sh /path/to/dump.sql.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

DUMP="${1:-}"
if [[ -z "${DUMP}" || ! -f "${DUMP}" ]]; then
	echo "Usage: ACADEMY_CONFIRM=YES $0 /path/to/dump.sql.gz" >&2
	exit 1
fi

require_compose
load_env
ensure_backup_dirs
confirm_destructive "database-only restore into Academy Dan"
acquire_backup_lock

backup_log WARN "Pre-restore DB backup..."
BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" db

backup_log WARN "Restoring ${DUMP} ..."
gunzip -c "${DUMP}" | docker compose "${COMPOSE_ARGS[@]}" exec -T db \
	mariadb -u root -p"${MYSQL_ROOT_PASSWORD}" "${MYSQL_DATABASE}"

backup_log INFO "Database restore completed."