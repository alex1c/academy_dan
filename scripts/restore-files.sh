#!/usr/bin/env bash
# Restore WordPress files into the named volume academy_dan_wp_data.
# Usage: ./scripts/restore-files.sh /path/to/academy_dan_wp_YYYYMMDD_HHMMSS.tar.gz
#
# Stop WordPress before restore to avoid mid-write races:
#   docker compose stop wordpress
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

if [[ "${1:-}" == "" ]]; then
	echo "Usage: $0 /path/to/files.tar.gz" >&2
	exit 1
fi

ARCHIVE="$1"
if [[ ! -f "${ARCHIVE}" ]]; then
	echo "Archive not found: ${ARCHIVE}" >&2
	exit 1
fi

require_compose
load_env

ABS_ARCHIVE="$(cd "$(dirname "${ARCHIVE}")" && pwd)/$(basename "${ARCHIVE}")"
HOST_DIR="$(dirname "${ABS_ARCHIVE}")"
BASE="$(basename "${ABS_ARCHIVE}")"

log "WARNING: This overwrites files in volume academy_dan_wp_data."
log "Restoring from ${ABS_ARCHIVE} ..."

docker run --rm \
	-v academy_dan_wp_data:/var/www/html \
	-v "${HOST_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/${BASE} -C /var/www/html"

log "Files restore completed. Start WordPress: docker compose start wordpress"
