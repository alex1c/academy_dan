#!/usr/bin/env bash
# Academy Dan backups with quiesce (paired), staging, atomic publish, set retention.
#
# Usage: ./scripts/backup-run.sh {db|files|full|pre-upgrade}
#
# Expected downtime for full/pre-upgrade/files: WordPress stopped during dump+tar.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

MODE="${1:-}"
[[ -n "${MODE}" ]] || die "Usage: $0 {db|files|full|pre-upgrade}"

require_compose
load_env
ensure_backup_dirs
acquire_backup_lock
require_free_space "${BACKUP_ROOT}" "${BACKUP_STAGING}"

STAMP="$(ts)"
SET_ID="academy_dan_${MODE}_${STAMP}_$(openssl rand -hex 4 2>/dev/null || echo $$)"
STAGE="${BACKUP_STAGING}/${SET_ID}"
PUBLISH=""
FAILED=0
BACKUP_SUCCESS=0
BACKUP_STARTED_AT="$(date +%s)"

cleanup_on_fail() {
	# Use trap-captured status so failures.log matches the real process exit code.
	local rc="${ACADEMY_EXIT_STATUS:-$?}"
	# Always try to restore prior WP running state on failure paths.
	if [[ "${BACKUP_SUCCESS}" -ne 1 && "${wp_was_running:-0}" -eq 1 ]]; then
		docker compose "${COMPOSE_ARGS[@]}" start "${ACADEMY_WP_SERVICE}" 2>/dev/null || true
	fi
	if [[ "${BACKUP_SUCCESS}" -ne 1 ]]; then
		backup_log ERROR "Backup failed (rc=${rc}); removing incomplete staging ${STAGE:-}"
		if [[ -n "${STAGE:-}" && -d "${STAGE}" ]]; then
			rm -rf "${STAGE}" 2>/dev/null || true
		fi
		mkdir -p "${BACKUP_LOG_DIR}"
		echo "BACKUP_FAILED set=${SET_ID:-unknown} mode=${MODE} ts=$(date -Iseconds) rc=${rc}" \
			>> "${BACKUP_LOG_DIR}/failures.log"
		echo "NOTE: if process was kill -9, inspect ${BACKUP_STAGING:-} for abandoned dirs and delete after confirm" \
			>> "${BACKUP_LOG_DIR}/failures.log"
	fi
}
academy_push_exit_trap 'cleanup_on_fail'

# SIGTERM → fail path with cleanup (B6).
trap 'FAILED=1; backup_log ERROR "Received SIGTERM"; exit 143' TERM

mkdir -p "${STAGE}"
chmod 700 "${STAGE}"

backup_db_to() {
	local out="$1"
	local tmp
	tmp="$(mktemp)"
	backup_log INFO "Dumping database '${MYSQL_DATABASE}' -> ${out}"
	db_exec mariadb-dump \
		--single-transaction \
		--routines \
		--triggers \
		--events \
		-u root \
		"${MYSQL_DATABASE}" > "${tmp}"
	gzip -c "${tmp}" > "${out}"
	rm -f "${tmp}"
	chmod 600 "${out}"
	sha256_sidecar "${out}"
	"${SCRIPT_DIR}/verify-backup.sh" "${out}"
}

backup_files_to() {
	local out="$1"
	local base host_dir docker_dir
	base="$(basename "${out}")"
	host_dir="$(cd "$(dirname "${out}")" && pwd)"
	docker_dir="$(docker_host_path "${host_dir}")"
	assert_volume_target "${ACADEMY_WP_VOLUME}"
	backup_log INFO "Archiving WordPress files from volume ${ACADEMY_WP_VOLUME} -> ${out}"
	# Create tar with regular files only semantics via GNU/BusyBox tar of the tree;
	# validation uses Python tarfile (B1) before publish/restore.
	MSYS_NO_PATHCONV=1 docker run --rm \
		--memory=256m --cpus=0.5 \
		-v "${ACADEMY_WP_VOLUME}:/var/www/html:ro" \
		-v "${docker_dir}:/backup" \
		alpine:3.20 \
		sh -c "tar -czf /backup/${base} -C /var/www/html ."
	chmod 600 "${out}"
	sha256_sidecar "${out}"
	"${SCRIPT_DIR}/verify-backup.sh" "${out}"
}

write_manifest() {
	local dest="$1"
	local mode="$2"
	local db_path="$3"
	local files_path="$4"
	local status="$5"
	{
		echo "schema_version=1"
		echo "set_id=${SET_ID}"
		echo "status=${status}"
		echo "mode=${mode}"
		echo "created_at=$(date -Iseconds)"
		echo "db_file=database.sql.gz"
		echo "files_file=files.tar.gz"
		echo "db_sha256=$(sha256_file "${db_path}")"
		echo "files_sha256=$(sha256_file "${files_path}")"
		echo "wp_volume=${ACADEMY_WP_VOLUME}"
		echo "db_volume=${ACADEMY_DB_VOLUME}"
		echo "db_name=${MYSQL_DATABASE}"
		echo "compose_project=${ACADEMY_COMPOSE_PROJECT}"
		echo "git=$(git -C "${COMPOSE_PROJECT_DIR}" rev-parse HEAD 2>/dev/null || echo unknown)"
		echo "wp_image=wordpress:7.1.5-php8.3-apache"
		echo "db_image=mariadb:12.3.4"
		echo "quiesced=1"
		echo "compatible_mariadb_major=12"
	} > "${dest}"
	chmod 600 "${dest}"
}

publish_set() {
	local final="${BACKUP_SETS}/${SET_ID}"
	[[ ! -e "${final}" ]] || die "publish target already exists: ${final}"
	mv "${STAGE}" "${final}"
	PUBLISH="${final}"
	STAGE=""
	backup_log INFO "Published backup set ${final}"
}

set_is_genuinely_recoverable() {
	local d="$1"
	[[ -f "${d}/manifest.env" ]] || return 1
	# Must pass full verify — do not trust status=complete alone (B6).
	"${SCRIPT_DIR}/verify-backup.sh" --set "${d}" >/dev/null 2>&1
}

rotate_sets() {
	local keep="${1}"
	local mode_filter="${2:-}"
	local count=0
	local d
	while IFS= read -r d; do
		[[ -f "${d}/manifest.env" ]] || continue
		grep -q '^status=complete$' "${d}/manifest.env" 2>/dev/null || continue
		if [[ -n "${mode_filter}" ]] && ! grep -q "^mode=${mode_filter}$" "${d}/manifest.env" 2>/dev/null; then
			continue
		fi
		# Only count genuinely verifiable sets toward retention.
		if ! set_is_genuinely_recoverable "${d}"; then
			backup_log WARN "Retention: skipping unverifiable set ${d}"
			continue
		fi
		count=$((count + 1))
		if (( count > keep )); then
			local recoverable_left=0
			local x
			while IFS= read -r x; do
				if set_is_genuinely_recoverable "${x}"; then
					recoverable_left=$((recoverable_left + 1))
				fi
			done < <(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d)
			if [[ "${recoverable_left}" -le 1 ]]; then
				backup_log WARN "Retention skipped — refusing to delete last verified recoverable set"
				return 0
			fi
			backup_log INFO "Retention: removing set ${d}"
			rm -rf "${d}"
		fi
	done < <(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d | sort -r)
}

rotate_dir_keep() {
	local dir="$1" keep="$2" pattern="$3" count=0 f
	while IFS= read -r f; do
		count=$((count + 1))
		if (( count > keep )); then
			if [[ "$(find "${dir}" -maxdepth 1 -type f -name "${pattern}" | wc -l | tr -d ' ')" -le 1 ]]; then
				backup_log WARN "Retention skipped — last matching artifact preserved"
				return 0
			fi
			backup_log INFO "Rotation: removing ${f}"
			rm -f "${f}" "${f}.sha256"
		fi
	done < <(find "${dir}" -maxdepth 1 -type f -name "${pattern}" | sort -r)
}

case "${MODE}" in
	db)
		OUT="${BACKUP_ROOT}/db/academy_dan_${STAMP}.sql.gz"
		backup_db_to "${OUT}"
		rotate_dir_keep "${BACKUP_ROOT}/db" "${BACKUP_KEEP_DB}" 'academy_dan_*.sql.gz'
		;;
	files)
		quiesce_wordpress
		OUT="${BACKUP_ROOT}/files/academy_dan_wp_${STAMP}.tar.gz"
		backup_files_to "${OUT}"
		resume_wordpress
		wp_was_running=0
		rotate_dir_keep "${BACKUP_ROOT}/files" "${BACKUP_KEEP_FILES}" 'academy_dan_wp_*.tar.gz'
		;;
	full|pre-upgrade)
		DB_OUT="${STAGE}/database.sql.gz"
		FILES_OUT="${STAGE}/files.tar.gz"
		{
			echo "schema_version=1"
			echo "set_id=${SET_ID}"
			echo "status=incomplete"
			echo "mode=${MODE}"
			echo "db_file=database.sql.gz"
			echo "files_file=files.tar.gz"
			echo "db_sha256=0000000000000000000000000000000000000000000000000000000000000000"
			echo "files_sha256=0000000000000000000000000000000000000000000000000000000000000000"
			echo "db_name=${MYSQL_DATABASE}"
		} > "${STAGE}/manifest.env"
		quiesce_wordpress
		backup_db_to "${DB_OUT}"
		backup_files_to "${FILES_OUT}"
		write_manifest "${STAGE}/manifest.env" "${MODE}" "${DB_OUT}" "${FILES_OUT}" "complete"
		"${SCRIPT_DIR}/verify-backup.sh" --set "${STAGE}"
		resume_wordpress
		wp_was_running=0
		publish_set
		LINK_DIR="${BACKUP_ROOT}/full"
		[[ "${MODE}" == "pre-upgrade" ]] && LINK_DIR="${BACKUP_ROOT}/pre-upgrade"
		ln -sfn "${PUBLISH}" "${LINK_DIR}/${SET_ID}"
		if [[ "${MODE}" == "pre-upgrade" ]]; then
			rotate_sets "${BACKUP_KEEP_PREUPDATE}" "pre-upgrade"
		else
			rotate_sets "${BACKUP_KEEP_FULL}" "full"
		fi
		;;
	*)
		FAILED=1
		die "Unknown mode: ${MODE}"
		;;
esac

if [[ "${BACKUP_OFFSITE_ENABLED:-0}" == "1" ]]; then
	backup_log INFO "Offsite sync enabled"
	if ! "${SCRIPT_DIR}/backup-offsite-sync.sh"; then
		FAILED=1
		backup_log ERROR "Offsite sync failed — backup set kept locally but job FAILS"
		exit 5
	fi
else
	backup_log INFO "Offsite sync disabled (BACKUP_OFFSITE_ENABLED!=1)"
fi

BACKUP_ENDED_AT="$(date +%s)"
backup_log INFO "Backup mode=${MODE} completed successfully duration_sec=$((BACKUP_ENDED_AT - BACKUP_STARTED_AT))"
BACKUP_SUCCESS=1
FAILED=0
resume_wordpress || true
