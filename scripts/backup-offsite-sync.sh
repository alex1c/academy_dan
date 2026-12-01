#!/usr/bin/env bash
# Push Academy Dan backups to an external store WITHOUT reading credentials from Git.
#
# Configure only via server-local .env / root-only files, for example:
#   BACKUP_OFFSITE_ENABLED=1
#   BACKUP_OFFSITE_METHOD=rclone   # or rsync
#   BACKUP_RCLONE_REMOTE=academy_dan_offsite:academy_dan
#   RCLONE_CONFIG=/root/.config/rclone/rclone.conf   # outside the repo
#   BACKUP_RSYNC_TARGET=backup@backup-host:/data/academy_dan
#
# Never commit rclone.conf, SSH private keys, or API tokens.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

load_env
ensure_backup_dirs

if [[ "${BACKUP_OFFSITE_ENABLED:-0}" != "1" ]]; then
	backup_log INFO "Offsite sync skipped (disabled)"
	exit 0
fi

METHOD="${BACKUP_OFFSITE_METHOD:-rclone}"
case "${METHOD}" in
	rclone)
		: "${BACKUP_RCLONE_REMOTE:?BACKUP_RCLONE_REMOTE is required when using rclone}"
		if [[ -n "${RCLONE_CONFIG:-}" && ! -f "${RCLONE_CONFIG}" ]]; then
			backup_log ERROR "RCLONE_CONFIG not found: ${RCLONE_CONFIG}"
			exit 1
		fi
		if ! command -v rclone >/dev/null 2>&1; then
			backup_log ERROR "rclone binary not found on host"
			exit 1
		fi
		backup_log INFO "rclone sync ${BACKUP_ROOT} -> ${BACKUP_RCLONE_REMOTE}"
		rclone sync "${BACKUP_ROOT}" "${BACKUP_RCLONE_REMOTE}" \
			--checksum \
			--exclude 'logs/**' \
			--exclude '*.lock' \
			--exclude '*.lock.d/**'
		;;
	rsync)
		: "${BACKUP_RSYNC_TARGET:?BACKUP_RSYNC_TARGET is required when using rsync}"
		if ! command -v rsync >/dev/null 2>&1; then
			backup_log ERROR "rsync binary not found on host"
			exit 1
		fi
		backup_log INFO "rsync ${BACKUP_ROOT}/ -> ${BACKUP_RSYNC_TARGET}"
		# Prefer SSH key auth configured in root's ~/.ssh (not in Git).
		rsync -aH --delete \
			--exclude 'logs/' \
			--exclude '*.lock' \
			--exclude '*.lock.d/' \
			"${BACKUP_ROOT}/" "${BACKUP_RSYNC_TARGET}/"
		;;
	*)
		backup_log ERROR "Unknown BACKUP_OFFSITE_METHOD=${METHOD}"
		exit 1
		;;
esac

backup_log INFO "Offsite sync completed"
