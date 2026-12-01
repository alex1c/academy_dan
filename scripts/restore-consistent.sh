#!/usr/bin/env bash
# Restore a verified backup SET into the configured Academy Dan target.
#
# Usage:
#   ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /path/to/sets/<set_id>
#
# After a failed restore (RECOVERY_IN_PROGRESS present), continue WITHOUT taking a
# new safety backup from the damaged database:
#   ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /path/to/sets/<set_id> --continue-recovery
#
# Destination ALWAYS comes from current environment (never from manifest).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

SET_DIR=""
CONTINUE_RECOVERY=0
while [[ $# -gt 0 ]]; do
	case "$1" in
		--set)
			SET_DIR="${2:-}"
			shift 2
			;;
		--continue-recovery)
			CONTINUE_RECOVERY=1
			shift
			;;
		*)
			if [[ -z "${SET_DIR}" && -n "${1}" && -d "${1}" && -f "${1}/manifest.env" ]]; then
				SET_DIR="$1"
				shift
			else
				die "Usage: ACADEMY_CONFIRM=YES $0 --set /path/to/sets/<set_id> [--continue-recovery]"
			fi
			;;
	esac
done

[[ -n "${SET_DIR}" && -d "${SET_DIR}" ]] || \
	die "Usage: ACADEMY_CONFIRM=YES $0 --set /path/to/sets/<set_id> [--continue-recovery]"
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

write_recovery_marker() {
	local safety="$1"
	local intended="$2"
	{
		echo "schema_version=1"
		echo "compose_project=${ACADEMY_COMPOSE_PROJECT}"
		echo "wp_volume=${ACADEMY_WP_VOLUME}"
		echo "db_volume=${ACADEMY_DB_VOLUME}"
		echo "safety_set=${safety}"
		echo "intended_set=${intended}"
		echo "created_at=$(date -Iseconds)"
	} > "${RECOVERY_FLAG}"
	chmod 600 "${RECOVERY_FLAG}"
}

# Parse recovery marker into RECOVERY_* globals (untrusted file → whitelist).
parse_recovery_marker() {
	local file="$1"
	local line key val lineno=0
	local -A seen=()
	RECOVERY_schema_version=""
	RECOVERY_compose_project=""
	RECOVERY_wp_volume=""
	RECOVERY_db_volume=""
	RECOVERY_safety_set=""
	RECOVERY_intended_set=""
	RECOVERY_created_at=""
	[[ -f "${file}" ]] || die "recovery marker not found: ${file}"
	while IFS= read -r line || [[ -n "${line}" ]]; do
		lineno=$((lineno + 1))
		line="${line%$'\r'}"
		[[ -z "${line}" || "${line}" =~ ^[[:space:]]*# ]] && continue
		if [[ ! "${line}" =~ ^([a-z0-9_]+)=(.*)$ ]]; then
			die "recovery marker ${file}:${lineno}: invalid syntax"
		fi
		key="${BASH_REMATCH[1]}"
		val="${BASH_REMATCH[2]}"
		[[ -z "${seen[$key]+x}" ]] || die "recovery marker duplicate field '${key}'"
		seen[$key]=1
		case "${key}" in
			schema_version|compose_project|wp_volume|db_volume|safety_set|intended_set|created_at)
				printf -v "RECOVERY_${key}" '%s' "${val}"
				;;
			*)
				die "recovery marker unknown field '${key}'"
				;;
		esac
	done < "${file}"
	RECOVERY_schema_version="${RECOVERY_schema_version:-1}"
	[[ "${RECOVERY_schema_version}" == "1" ]] || die "unsupported recovery marker schema"
	[[ -n "${RECOVERY_compose_project}" && -n "${RECOVERY_wp_volume}" ]] || \
		die "recovery marker missing identity fields"
	[[ -n "${RECOVERY_safety_set}" && -d "${RECOVERY_safety_set}" ]] || \
		die "recovery marker safety_set missing or not a directory: ${RECOVERY_safety_set:-}"
}

validate_recovery_continuation() {
	parse_recovery_marker "${RECOVERY_FLAG}"
	[[ "${RECOVERY_compose_project}" == "${ACADEMY_COMPOSE_PROJECT}" ]] || \
		die "recovery marker project=${RECOVERY_compose_project} != ${ACADEMY_COMPOSE_PROJECT}"
	[[ "${RECOVERY_wp_volume}" == "${ACADEMY_WP_VOLUME}" ]] || \
		die "recovery marker wp_volume=${RECOVERY_wp_volume} != ${ACADEMY_WP_VOLUME}"
	if [[ -n "${RECOVERY_db_volume}" && "${RECOVERY_db_volume}" != "${ACADEMY_DB_VOLUME}" ]]; then
		die "recovery marker db_volume=${RECOVERY_db_volume} != ${ACADEMY_DB_VOLUME}"
	fi
	# Preserve and re-verify the original safety set — never replace it.
	SAFETY_SET_LINK="${RECOVERY_safety_set}"
	"${SCRIPT_DIR}/verify-backup.sh" --set "${SAFETY_SET_LINK}"
	backup_log WARN "Continuing recovery; reusing verified safety set ${SAFETY_SET_LINK}"
	write_state "CONTINUE_RECOVERY safety=${SAFETY_SET_LINK} intended_marker=${RECOVERY_intended_set}"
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

if [[ "${CONTINUE_RECOVERY}" -eq 1 ]]; then
	[[ -f "${RECOVERY_FLAG}" ]] || \
		die "--continue-recovery requires ${RECOVERY_FLAG}; refuse without a valid marker"
	validate_recovery_continuation
elif [[ -f "${RECOVERY_FLAG}" ]]; then
	die "RECOVERY_IN_PROGRESS present at ${RECOVERY_FLAG}. Do not take a new safety backup from a damaged DB. Re-run with --continue-recovery --set <verified-set> (safety set recorded in the marker)."
else
	backup_log WARN "Creating pre-restore safety backup set..."
	BACKUP_SKIP_LOCK=1 "${SCRIPT_DIR}/backup-run.sh" pre-upgrade
	SAFETY_SET_LINK="$(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d -name 'academy_dan_pre-upgrade_*' | sort | tail -n 1 || true)"
	[[ -n "${SAFETY_SET_LINK}" && -d "${SAFETY_SET_LINK}" ]] || die "pre-restore safety backup set missing"
	"${SCRIPT_DIR}/verify-backup.sh" --set "${SAFETY_SET_LINK}"
	write_state "SAFETY_SET=${SAFETY_SET_LINK}"
	write_recovery_marker "${SAFETY_SET_LINK}" "${SET_DIR}"
fi

write_state "BEGIN restore set_id=${MANIFEST_set_id} target_wp=${ACADEMY_WP_VOLUME} project=${ACADEMY_COMPOSE_PROJECT} continue=${CONTINUE_RECOVERY}"

restore_ok=0
finish() {
	# Prefer trap-captured status so logged rc matches the real failure.
	local rc="${ACADEMY_EXIT_STATUS:-$?}"
	if [[ "${restore_ok}" -ne 1 ]]; then
		write_state "FAILED restore rc=${rc} — keep RECOVERY_IN_PROGRESS; safety=${SAFETY_SET_LINK}"
		backup_log ERROR "Restore failed (rc=${rc})."
		backup_log ERROR "Recovery flag: ${RECOVERY_FLAG}"
		backup_log ERROR "Safety backup set: ${SAFETY_SET_LINK:-unknown}"
		backup_log ERROR "Do not expose portal. Continue with:"
		backup_log ERROR "  ACADEMY_CONFIRM=YES $0 --set <verified-set> --continue-recovery"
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

# Optional fault injection for regression (never set in production).
if [[ -n "${ACADEMY_RESTORE_FAIL_AFTER_DB_RESET:-}" ]]; then
	die "injected failure after DROP/CREATE (ACADEMY_RESTORE_FAIL_AFTER_DB_RESET)"
fi

backup_log WARN "Importing database dump"
gunzip -c "${DB_PATH}" | db_exec mariadb -u root "${MYSQL_DATABASE}" \
	|| die "database import failed"

backup_log WARN "Starting WordPress and waiting for health"
docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_WP_SERVICE}"
wait_wordpress_healthy 40 "${WP_HOME:-http://127.0.0.1:${WP_HOST_PORT:-3030}}/"

restore_ok=1
backup_log INFO "Consistent restore completed for set ${MANIFEST_set_id}"
