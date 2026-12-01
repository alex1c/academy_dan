#!/usr/bin/env bash
# Verify integrity of a backup artifact via SHA-256 and archive/SQL smoke checks.
# Usage:
#   ./scripts/verify-backup.sh /path/to/file.sql.gz
#   ./scripts/verify-backup.sh /path/to/files.tar.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

if [[ "${1:-}" == "" ]]; then
	echo "Usage: $0 /path/to/backup.(sql.gz|tar.gz)" >&2
	exit 1
fi

FILE="$1"
SUM="${FILE}.sha256"

if [[ ! -f "${FILE}" ]]; then
	echo "Missing file: ${FILE}" >&2
	exit 1
fi

if [[ -f "${SUM}" ]]; then
	log "Checking SHA-256 against ${SUM} ..."
	# sha256sum -c expects paths relative to the checksum file location.
	(
		cd "$(dirname "${FILE}")"
		sha256sum -c "$(basename "${SUM}")"
	)
else
	log "WARNING: no ${SUM}; computing digest only."
	sha256sum "${FILE}"
fi

case "${FILE}" in
	*.sql.gz)
		log "Testing gzip stream and SQL header ..."
		gunzip -t "${FILE}"
		set +o pipefail
		HEADER="$(gunzip -c "${FILE}" | head -n 5 || true)"
		set -o pipefail
		echo "${HEADER}"
		echo "${HEADER}" | grep -qiE 'MariaDB|MySQL|dump' \
			|| { echo "Unexpected SQL dump header" >&2; exit 1; }
		;;
	*.tar.gz)
		log "Testing tar.gz listing (first entries) ..."
		gzip -t "${FILE}"
		# Avoid SIGPIPE/pipefail failure when head closes the pipe early.
		set +o pipefail
		tar -tzf "${FILE}" | head -n 20 || true
		set -o pipefail
		;;
	*)
		echo "Unsupported extension; only checksum verified." >&2
		;;
esac

log "Backup verification finished OK."
