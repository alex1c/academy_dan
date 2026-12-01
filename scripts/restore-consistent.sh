#!/usr/bin/env bash
# Restore a verified backup SET into the configured Academy Dan target.
#
# Usage:
#   ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /path/to/sets/<set_id>
#
# Destination ALWAYS comes from current environment (never from manifest).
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
SET_DIR="$(cd "${SET_DIR}" && pwd)"

require_compose
load_env
ensure_backup_dirs
confirm_destructive "consistent restore of set into project=${ACADEMY_COMPOSE_PROJECT} volumes wp=${ACADEMY_WP_VOLUME}"
acquire_backup_lock
require_free_space "${BACKUP_ROOT}" "${BACKUP_STAGING}"

assert_volume_target "${ACADEMY_WP_VOLUME}"
assert_wp_container_mounts_volume "${ACADEMY_WP_VOLUME}"

RECOVERY_FLAG="${BACKUP_ROOT}/RECOVERY_IN_PROGRESS"
STATE_FILE="${BACKUP_LOG_DIR}/restore-state.log"
SAFETY_SET_LINK=""

write_state() {
	mkdir -p "${BACKUP_LOG_DIR}"
	echo "$(date -Iseconds) $*" | tee -a "${STATE_FILE}" >&2
}

"${SCRIPT_DIR}/verify-backup.sh" --set "${SET_DIR}"
parse_backup_manifest "${SET_DIR}/manifest.env"
assert_manifest_does_not_retarget

# Pairing: DB name must match current target DB (not retarget via manifest).
[[ "${MANIFEST_db_name}" == "${MYSQL_DATABASE}" ]] || \
	die "manifest db_name=${MANIFEST_db_name} does not match MYSQL_DATABASE=${MYSQL_DATABASE}"

# Canonical artifact paths from validated schema (B2).
DB_PATH="${SET_DIR}/${MANIFEST_db_file}"
FILES_PATH="${SET_DIR}/${MANIFEST_files_file}"

backup_log WARN "Creating pre-restore safety backup set..."
BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" pre-upgrade
# Record newest pre-upgrade set as safety pointer.
SAFETY_SET_LINK="$(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d -name 'academy_dan_pre-upgrade_*' | sort | tail -n 1 || true)"
write_state "SAFETY_SET=${SAFETY_SET_LINK}"

touch "${RECOVERY_FLAG}"
chmod 600 "${RECOVERY_FLAG}"
write_state "BEGIN restore set_id=${MANIFEST_set_id} target_wp=${ACADEMY_WP_VOLUME} project=${ACADEMY_COMPOSE_PROJECT}"

restore_ok=0
finish() {
	local rc=$?
	if [[ "${restore_ok}" -ne 1 ]]; then
		write_state "FAILED restore rc=${rc} — keep RECOVERY_IN_PROGRESS; safety=${SAFETY_SET_LINK}"
		backup_log ERROR "Restore failed (rc=${rc})."
		backup_log ERROR "Recovery flag: ${RECOVERY_FLAG}"
		backup_log ERROR "Safety backup set: ${SAFETY_SET_LINK:-unknown}"
		backup_log ERROR "Do not expose portal. Re-run restore from a known-good --set or safety set."
		docker compose "${COMPOSE_ARGS[@]}" stop "${ACADEMY_WP_SERVICE}" 2>/dev/null || true
	else
		rm -f "${RECOVERY_FLAG}"
		write_state "OK restore set_id=${MANIFEST_set_id}"
	fi
}
academy_push_exit_trap 'finish'

# Force stop WP for restore (regardless of prior state).
wp_was_running=0
if docker compose "${COMPOSE_ARGS[@]}" ps --status running --services 2>/dev/null | grep -qx "${ACADEMY_WP_SERVICE}"; then
	wp_was_running=1
fi
docker compose "${COMPOSE_ARGS[@]}" stop "${ACADEMY_WP_SERVICE}" 2>/dev/null || true

# Extract validated archive to a staging dir, then replace volume contents (B1).
EXTRACT_STAGE="${BACKUP_STAGING}/restore_extract_$$"
mkdir -p "${EXTRACT_STAGE}"
chmod 700 "${EXTRACT_STAGE}"
backup_log WARN "Extracting validated files.tar.gz into staging"
if command -v python3 >/dev/null 2>&1; then
	python3 "${SCRIPT_DIR}/lib/extract_tar.py" "${FILES_PATH}" "${EXTRACT_STAGE}"
else
	MSYS_NO_PATHCONV=1 docker run --rm --memory=256m \
		-v "$(docker_host_path "$(dirname "${FILES_PATH}")"):/a:ro" \
		-v "$(docker_host_path "${EXTRACT_STAGE}"):/out" \
		-v "$(docker_host_path "${SCRIPT_DIR}/lib/extract_tar.py"):/e.py:ro" \
		python:3.12-alpine \
		python /e.py "/a/$(basename "${FILES_PATH}")" /out
fi

backup_log WARN "Replacing files in volume ${ACADEMY_WP_VOLUME}"
MSYS_NO_PATHCONV=1 docker run --rm --memory=256m --cpus=0.5 \
	-v "${ACADEMY_WP_VOLUME}:/var/www/html" \
	-v "$(docker_host_path "${EXTRACT_STAGE}"):/src:ro" \
	alpine:3.20 \
	sh -c 'rm -rf /var/www/html/* /var/www/html/.[!.]* /var/www/html/..?* 2>/dev/null || true; cp -a /src/. /var/www/html/; chown -R 33:33 /var/www/html'
rm -rf "${EXTRACT_STAGE}"

backup_log WARN "Recreating database ${MYSQL_DATABASE} for exact restore"
db_exec mariadb -u root -e "DROP DATABASE IF EXISTS \`${MYSQL_DATABASE}\`; CREATE DATABASE \`${MYSQL_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"

backup_log WARN "Importing database dump"
gunzip -c "${DB_PATH}" | db_exec mariadb -u root "${MYSQL_DATABASE}" \
	|| die "database import failed"

backup_log WARN "Starting WordPress and waiting for health"
docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_WP_SERVICE}"
wait_wordpress_healthy 40 "${WP_HOME:-http://127.0.0.1:${WP_HOST_PORT:-3030}}/"

restore_ok=1
backup_log INFO "Consistent restore completed for set ${MANIFEST_set_id}"
