#!/usr/bin/env bash
# Backup WordPress files volume (uploads, themes, plugins, core) for Academy Dan.
# Usage: ./scripts/backup-files.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env
ensure_backup_dirs

STAMP="$(date +%Y%m%d_%H%M%S)"
OUT="${BACKUP_ROOT}/files/academy_dan_wp_${STAMP}.tar.gz"

log "Archiving WordPress files from volume academy_dan_wp_data ..."
# Copy via a disposable alpine container bound to the named volume.
docker run --rm \
	-v academy_dan_wp_data:/var/www/html:ro \
	-v "${BACKUP_ROOT}/files:/backup" \
	alpine:3.20 \
	sh -c "tar -czf /backup/academy_dan_wp_${STAMP}.tar.gz -C /var/www/html ."

sha256sum "${OUT}" > "${OUT}.sha256"

log "Files backup written: ${OUT}"
log "Checksum: ${OUT}.sha256"
