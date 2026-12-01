#!/usr/bin/env bash
# Backup MariaDB for Academy Dan into BACKUP_ROOT (outside web root / git).
# Usage (on server): ./scripts/backup-db.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env
ensure_backup_dirs

STAMP="$(date +%Y%m%d_%H%M%S)"
OUT="${BACKUP_ROOT}/db/academy_dan_${STAMP}.sql.gz"
TMP="$(mktemp)"

cleanup() {
	rm -f "${TMP}"
}
trap cleanup EXIT

log "Dumping database '${MYSQL_DATABASE}' from container academy_dan_db ..."
# Use root for consistent full dump; password from env (never echo it).
docker compose "${COMPOSE_ARGS[@]}" exec -T db \
	mariadb-dump \
	--single-transaction \
	--routines \
	--triggers \
	--events \
	-u root \
	-p"${MYSQL_ROOT_PASSWORD}" \
	"${MYSQL_DATABASE}" > "${TMP}"

gzip -c "${TMP}" > "${OUT}"
sha256sum "${OUT}" > "${OUT}.sha256"

log "Database backup written: ${OUT}"
log "Checksum: ${OUT}.sha256"
