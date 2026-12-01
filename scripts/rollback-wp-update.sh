#!/usr/bin/env bash
# Roll back a failed WordPress core / plugin / theme update using a pre-upgrade pair.
#
# Usage:
#   ACADEMY_CONFIRM=YES ./scripts/rollback-wp-update.sh \
#     /var/backups/academy_dan/pre-upgrade/academy_dan_pre_STAMP.sql.gz \
#     /var/backups/academy_dan/pre-upgrade/academy_dan_pre_STAMP.tar.gz
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ "${1:-}" == "" || "${2:-}" == "" ]]; then
	echo "Usage: ACADEMY_CONFIRM=YES $0 <pre.sql.gz> <pre.tar.gz>" >&2
	exit 1
fi

echo "This restores Academy Dan files+DB from the given pre-upgrade pair."
exec "${SCRIPT_DIR}/restore-consistent.sh" "$1" "$2"
