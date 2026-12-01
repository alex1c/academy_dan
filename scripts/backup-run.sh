#!/usr/bin/env bash
# Orchestrated Academy Dan backups with lock, free-space check, verify, rotation.
#
# Usage:
#   ./scripts/backup-run.sh db
#   ./scripts/backup-run.sh files
#   ./scripts/backup-run.sh full
#   ./scripts/backup-run.sh pre-upgrade
#
# Schedules (server systemd):
#   db          every 4 hours
#   files       daily
#   full        weekly
#   pre-upgrade before WP/theme/plugin/DB migrations (manual or wrapper)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

MODE="${1:-}"
if [[ -z "${MODE}" ]]; then
	echo "Usage: $0 {db|files|full|pre-upgrade}" >&2
	exit 1
fi

require_compose
load_env
ensure_backup_dirs
acquire_backup_lock
require_free_space "${BACKUP_ROOT}"

STAMP="$(ts)"
OFFSITE_SYNC="${SCRIPT_DIR}/backup-offsite-sync.sh"

backup_db_to() {
	local out="$1"
	local tmp
	tmp="$(mktemp)"
	backup_log INFO "Dumping database '${MYSQL_DATABASE}' -> ${out}"
	docker compose "${COMPOSE_ARGS[@]}" exec -T db \
		mariadb-dump \
		--single-transaction \
		--routines \
		--triggers \
		--events \
		-u root \
		-p"${MYSQL_ROOT_PASSWORD}" \
		"${MYSQL_DATABASE}" > "${tmp}"
	gzip -c "${tmp}" > "${out}"
	rm -f "${tmp}"
	sha256_sidecar "${out}"
	"${SCRIPT_DIR}/verify-backup.sh" "${out}"
}

backup_files_to() {
	local out="$1"
	local base
	base="$(basename "${out}")"
	local host_dir docker_dir
	host_dir="$(cd "$(dirname "${out}")" && pwd)"
	docker_dir="$(docker_host_path "${host_dir}")"
	backup_log INFO "Archiving WordPress files -> ${out}"
	# MSYS_NO_PATHCONV avoids Git Bash rewriting the Windows volume path.
	MSYS_NO_PATHCONV=1 docker run --rm \
		-v academy_dan_wp_data:/var/www/html:ro \
		-v "${docker_dir}:/backup" \
		alpine:3.20 \
		sh -c "tar -czf /backup/${base} -C /var/www/html ."
	sha256_sidecar "${out}"
	"${SCRIPT_DIR}/verify-backup.sh" "${out}"
}

case "${MODE}" in
	db)
		OUT="${BACKUP_ROOT}/db/academy_dan_${STAMP}.sql.gz"
		backup_db_to "${OUT}"
		rotate_dir_keep "${BACKUP_ROOT}/db" "${BACKUP_KEEP_DB}" 'academy_dan_*.sql.gz'
		;;
	files)
		OUT="${BACKUP_ROOT}/files/academy_dan_wp_${STAMP}.tar.gz"
		backup_files_to "${OUT}"
		rotate_dir_keep "${BACKUP_ROOT}/files" "${BACKUP_KEEP_FILES}" 'academy_dan_wp_*.tar.gz'
		;;
	full)
		DB_OUT="${BACKUP_ROOT}/full/academy_dan_full_${STAMP}.sql.gz"
		FILES_OUT="${BACKUP_ROOT}/full/academy_dan_full_${STAMP}.tar.gz"
		META="${BACKUP_ROOT}/full/academy_dan_full_${STAMP}.meta"
		backup_db_to "${DB_OUT}"
		backup_files_to "${FILES_OUT}"
		{
			echo "stamp=${STAMP}"
			echo "db=$(basename "${DB_OUT}")"
			echo "files=$(basename "${FILES_OUT}")"
			echo "git=$(git -C "${COMPOSE_PROJECT_DIR}" rev-parse HEAD 2>/dev/null || echo unknown)"
			echo "wp_image=wordpress:7.1.5-php8.3-apache"
			echo "db_image=mariadb:12.3.4"
		} > "${META}"
		rotate_dir_keep "${BACKUP_ROOT}/full" "${BACKUP_KEEP_FULL}" 'academy_dan_full_*.sql.gz'
		rotate_dir_keep "${BACKUP_ROOT}/full" "${BACKUP_KEEP_FULL}" 'academy_dan_full_*.tar.gz'
		rotate_dir_keep "${BACKUP_ROOT}/full" "${BACKUP_KEEP_FULL}" 'academy_dan_full_*.meta'
		;;
	pre-upgrade)
		DB_OUT="${BACKUP_ROOT}/pre-upgrade/academy_dan_pre_${STAMP}.sql.gz"
		FILES_OUT="${BACKUP_ROOT}/pre-upgrade/academy_dan_pre_${STAMP}.tar.gz"
		backup_db_to "${DB_OUT}"
		backup_files_to "${FILES_OUT}"
		rotate_dir_keep "${BACKUP_ROOT}/pre-upgrade" "${BACKUP_KEEP_PREUPDATE}" 'academy_dan_pre_*.sql.gz'
		rotate_dir_keep "${BACKUP_ROOT}/pre-upgrade" "${BACKUP_KEEP_PREUPDATE}" 'academy_dan_pre_*.tar.gz'
		;;
	*)
		echo "Unknown mode: ${MODE}" >&2
		exit 1
		;;
esac

if [[ "${BACKUP_OFFSITE_ENABLED:-0}" == "1" ]]; then
	backup_log INFO "Offsite sync enabled"
	"${OFFSITE_SYNC}" || backup_log ERROR "Offsite sync failed"
else
	backup_log INFO "Offsite sync disabled (BACKUP_OFFSITE_ENABLED!=1)"
fi

backup_log INFO "Backup mode=${MODE} completed successfully"
