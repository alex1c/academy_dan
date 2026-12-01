#!/usr/bin/env bash
# Strict backup verification (A1 / B1 / B2).
# Usage:
#   ./scripts/verify-backup.sh /path/to/file.sql.gz
#   ./scripts/verify-backup.sh /path/to/files.tar.gz
#   ./scripts/verify-backup.sh --set /path/to/sets/<set_id>
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

umask 077

verify_checksum() {
	local file="$1"
	local sum="${file}.sha256"
	[[ -f "${sum}" ]] || die "missing required checksum sidecar: ${sum}"
	(
		cd "$(dirname "${file}")"
		sha256sum -c "$(basename "${sum}")"
	)
}

# A1: consume the FULL gunzip stream under pipefail (no SIGPIPE from head/grep -q).
verify_sql_gz() {
	local file="$1"
	log "Verifying SQL dump ${file}"
	verify_checksum "${file}"
	gunzip -t "${file}"

	local tmp
	tmp="$(mktemp)"
	# shellcheck disable=SC2064
	trap 'rm -f "'"${tmp}"'"' RETURN
	# Full decompress — validates complete gzip/SQL stream.
	gunzip -c "${file}" > "${tmp}" || die "gunzip full decompress failed"

	local nbytes
	nbytes="$(wc -c < "${tmp}" | tr -d ' ')"
	[[ "${nbytes}" -gt 100 ]] || die "SQL dump too small (${nbytes} bytes)"

	# Header markers in first 40 lines (read without closing upstream early).
	local heade
	header="$(head -n 40 "${tmp}")"
	echo "${header}" | grep -qiE 'MariaDB dump|MySQL dump|-- MariaDB|-- MySQL' \
		|| die "SQL dump header invalid (not a MariaDB/MySQL dump)"

	grep -qE '^CREATE TABLE' "${tmp}" || die "SQL dump missing CREATE TABLE"
	# Truncation heuristic: dumps normally end with a completion comment or semicolon block.
	local tailc
	tailc="$(tail -n 5 "${tmp}")"
	echo "${tailc}" | grep -qE 'Dump completed|COMPLETED|^--|^/\*|^SET |^COMMIT|^$' \
		|| log "WARN: SQL dump tail did not match typical completion markers (continuing if CREATE TABLE present)"

	rm -f "${tmp}"
	trap - RETURN
	log "SQL dump OK (${nbytes} bytes)"
}

verify_tar_gz() {
	local file="$1"
	log "Verifying tar archive ${file}"
	verify_checksum "${file}"
	gunzip -t "${file}"

	# Prefer Python tarfile parser for link/device/path safety (B1).
	local py="${SCRIPT_DIR}/lib/verify_tar.py"
	if command -v python3 >/dev/null 2>&1; then
		python3 "${py}" "${file}" || die "python tar verification failed"
	elif command -v docker >/dev/null 2>&1; then
		MSYS_NO_PATHCONV=1 docker run --rm --memory=256m \
			-v "$(docker_host_path "$(cd "$(dirname "${file}")" && pwd)"):/a:ro" \
			-v "$(docker_host_path "${py}"):/v.py:ro" \
			python:3.12-alpine \
			python /v.py "/a/$(basename "${file}")" || die "docker python tar verification failed"
	else
		die "python3 or docker required for strict tar verification"
	fi
	log "Tar archive OK"
}

verify_set() {
	local set_dir="$1"
	local manifest="${set_dir}/manifest.env"
	[[ -d "${set_dir}" ]] || die "backup set not found: ${set_dir}"
	[[ -f "${manifest}" ]] || die "missing manifest.env in ${set_dir}"

	# B2: strict schema — do NOT load_env_file into operational environment.
	parse_backup_manifest "${manifest}"

	local db_path="${set_dir}/${MANIFEST_db_file}"
	local files_path="${set_dir}/${MANIFEST_files_file}"
	[[ -f "${db_path}" ]] || die "missing ${MANIFEST_db_file}"
	[[ -f "${files_path}" ]] || die "missing ${MANIFEST_files_file}"

	verify_sql_gz "${db_path}"
	verify_tar_gz "${files_path}"

	local db_sum files_sum
	db_sum="$(sha256_file "${db_path}")"
	files_sum="$(sha256_file "${files_path}")"
	[[ "${db_sum}" == "${MANIFEST_db_sha256}" ]] || die "db checksum mismatch vs manifest"
	[[ "${files_sum}" == "${MANIFEST_files_sha256}" ]] || die "files checksum mismatch vs manifest"
	log "Backup set ${MANIFEST_set_id} OK"
}

if [[ "${1:-}" == "--set" ]]; then
	[[ -n "${2:-}" ]] || die "Usage: $0 --set /path/to/sets/<set_id>"
	verify_set "$2"
	exit 0
fi

[[ -n "${1:-}" ]] || die "Usage: $0 <file.sql.gz|file.tar.gz> | --set <set_dir>"

FILE="$1"
case "${FILE}" in
	*.sql.gz) verify_sql_gz "${FILE}" ;;
	*.tar.gz) verify_tar_gz "${FILE}" ;;
	*) die "unsupported artifact (need .sql.gz, .tar.gz, or --set)" ;;
esac

log "Backup verification finished OK."
