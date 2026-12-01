#!/usr/bin/env bash
# Restore MariaDB from a gzipped SQL dump.
# Usage: ./scripts/restore-db.sh /path/to/academy_dan_YYYYMMDD_HHMMSS.sql.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

if [[ "${1:-}" == "" ]]; then
	echo "Usage: $0 /path/to/dump.sql.gz" >&2
	exit 1
fi

DUMP="$1"
if [[ ! -f "${DUMP}" ]]; then
	echo "Dump not found: ${DUMP}" >&2
	exit 1
fi

require_compose
load_env

log "WARNING: This replaces data in database '${MYSQL_DATABASE}'."
log "Restoring from ${DUMP} ..."

gunzip -c "${DUMP}" | docker compose "${COMPOSE_ARGS[@]}" exec -T db \
	mariadb \
	-u root \
	-p"${MYSQL_ROOT_PASSWORD}" \
	"${MYSQL_DATABASE}"

log "Database restore completed."
