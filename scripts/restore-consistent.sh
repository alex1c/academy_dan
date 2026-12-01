#!/usr/bin/env bash
# Restore a verified backup SET into the configured Academy Dan target.
#
# Usage:
#   ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /path/to/sets/<set_id>
#
# Flow (P1-05 / P2-01):
# 1) verify set  2) pre-restore safety set  3) maintenance marke
# 4) stop WP  5) restore files to staging volume path  6) DROP+CREATE DB + import
# 7) start WP  8) clear maintenance
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

SET_DIR=""
if [[ "${1:-}" == "--set" ]]; then
	SET_DIR="${2:-}"
elif [[ -n "${1:-}" && -d "${1}" && -f "${1}/manifest.env" ]]; then
	SET_DIR="$1"
else
	die "Usage: ACADEMY_CONFIRM=YES $0 --set /path/to/sets/<set_id>"
fi

[[ -d "${SET_DIR}" ]] || die "set not found: ${SET_DIR}"

require_compose
load_env
ensure_backup_dirs
confirm_destructive "consistent restore of set into project=${ACADEMY_COMPOSE_PROJECT} volumes wp=${ACADEMY_WP_VOLUME}"
acquire_backup_lock
require_free_space "${BACKUP_ROOT}" "${BACKUP_STAGING}"

assert_volume_target "${ACADEMY_WP_VOLUME}"
RECOVERY_FLAG="${BACKUP_ROOT}/RECOVERY_IN_PROGRESS"
STATE_FILE="${BACKUP_ROOT}/logs/restore-state.log"

write_state() {
	echo "$(date -Iseconds) $*" | tee -a "${STATE_FILE}" >&2
}

"${SCRIPT_DIR}/verify-backup.sh" --set "${SET_DIR}"
load_env_file "${SET_DIR}/manifest.env"

# Pairing checks
[[ "${db_name:-}" == "${MYSQL_DATABASE}" ]] || \
	die "manifest db_name=${db_name:-} does not match MYSQL_DATABASE=${MYSQL_DATABASE}"

backup_log WARN "Creating pre-restore safety backup set..."
BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" pre-upgrade

touch "${RECOVERY_FLAG}"
chmod 600 "${RECOVERY_FLAG}"
write_state "BEGIN restore set_id=${set_id} target_wp=${ACADEMY_WP_VOLUME} project=${ACADEMY_COMPOSE_PROJECT}"

restore_ok=0
finish() {
	local rc=$?
	if [[ "${restore_ok}" -ne 1 ]]; then
		write_state "FAILED restore rc=${rc} — portal left stopped if possible; see ${RECOVERY_FLAG}"
		backup_log ERROR "Restore failed. Recovery flag remains at ${RECOVERY_FLAG}. Do not expose portal until fixed."
		# Keep WP stopped to avoid serving partial state.
		docker compose "${COMPOSE_ARGS[@]}" stop "${ACADEMY_WP_SERVICE}" 2>/dev/null || true
	else
		rm -f "${RECOVERY_FLAG}"
		write_state "OK restore set_id=${set_id}"
	fi
}
trap finish EXIT

quiesce_wordpress

# Files restore into configured volume only.
DOCKER_DIR="$(docker_host_path "${SET_DIR}")"
backup_log WARN "Restoring files into volume ${ACADEMY_WP_VOLUME}"
MSYS_NO_PATHCONV=1 docker run --rm --memory=256m --cpus=0.5 \
	-v "${ACADEMY_WP_VOLUME}:/var/www/html" \
	-v "${DOCKER_DIR}:/backup:ro" \
	alpine:3.20 \
	sh -c "rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; tar -xzf /backup/files.tar.gz -C /var/www/html"

# Exact DB restore: drop & recreate so post-backup tables disappear (P1-05).
backup_log WARN "Recreating database ${MYSQL_DATABASE} for exact restore"
db_exec mariadb -u root -e "DROP DATABASE IF EXISTS \`${MYSQL_DATABASE}\`; CREATE DATABASE \`${MYSQL_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"

backup_log WARN "Importing database dump"
gunzip -c "${SET_DIR}/database.sql.gz" | db_exec mariadb -u root "${MYSQL_DATABASE}"

resume_wordpress
wp_was_running=0

restore_ok=1
backup_log INFO "Consistent restore completed for set ${set_id}"
