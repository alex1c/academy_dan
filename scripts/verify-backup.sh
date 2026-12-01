#!/usr/bin/env bash
# Strict backup verification (P1-03 / P2-01).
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

verify_sql_gz() {
	local file="$1"
	log "Verifying SQL dump ${file}"
	verify_checksum "${file}"
	gunzip -t "${file}"
	# Require dump markers (reject plain-text gzip with valid sha).
	local heade
	header="$(gunzip -c "${file}" | head -n 20)"
	echo "${header}" | grep -qiE 'MariaDB dump|MySQL dump|-- MariaDB|-- MySQL' \
		|| die "SQL dump header invalid (not a MariaDB/MySQL dump)"
	# Must contain CREATE TABLE somewhere
	gunzip -c "${file}" | grep -qE '^CREATE TABLE' \
		|| die "SQL dump missing CREATE TABLE"
	log "SQL dump OK"
}

verify_tar_gz() {
	local file="$1"
	log "Verifying tar archive ${file}"
	verify_checksum "${file}"
	gunzip -t "${file}"

	# Full listing — do NOT suppress tar failures.
	local listing
	listing="$(tar -tzf "${file}")" || die "tar listing failed (corrupt or invalid archive)"

	# Reject unsafe paths.
	while IFS= read -r ent; do
		[[ -z "${ent}" ]] && continue
		case "${ent}" in
			/*|*\.\./*|*\.\.)
				die "unsafe archive path: ${ent}"
				;;
		esac
		# Reject device/special — tar -t doesn't always show type; block known bad prefixes.
		case "${ent}" in
			dev/*|proc/*|sys/*)
				die "dangerous archive entry: ${ent}"
				;;
		esac
	done <<< "${listing}"

	# Required WordPress contents.
	echo "${listing}" | grep -qE '(^|/)wp-includes/' \
		|| die "archive missing wp-includes/"
	echo "${listing}" | grep -qE '(^|/)wp-admin/' \
		|| die "archive missing wp-admin/"
	echo "${listing}" | grep -qE '(^|/)wp-content/' \
		|| die "archive missing wp-content/"
	# wp-config.php may live as wp-config.php or be generated; require either config or sample+index
	if ! echo "${listing}" | grep -qE '(^|/)wp-config\.php$'; then
		echo "${listing}" | grep -qE '(^|/)index\.php$' \
			|| die "archive missing index.php and wp-config.php"
	fi

	# Extract test into temp dir (non-destructive full structural check).
	local tmp
	tmp="$(mktemp -d)"
	# shellcheck disable=SC2064
	trap 'rm -rf "'"${tmp}"'"' RETURN
	tar -xzf "${file}" -C "${tmp}" || die "tar extract failed"
	[[ -d "${tmp}/wp-includes" || -d "${tmp}/./wp-includes" ]] || \
		{ [[ -d "${tmp}/wp-includes" ]] || find "${tmp}" -type d -name wp-includes | grep -q .; } \
		|| die "extracted tree missing wp-includes"
	log "Tar archive OK"
}

verify_set() {
	local set_dir="$1"
	local manifest="${set_dir}/manifest.env"
	[[ -d "${set_dir}" ]] || die "backup set not found: ${set_dir}"
	[[ -f "${manifest}" ]] || die "missing manifest.env in ${set_dir}"
	load_env_file "${manifest}"
	[[ "${status:-}" == "complete" ]] || die "backup set status is not complete (got '${status:-}')"
	[[ -n "${set_id:-}" ]] || die "manifest missing set_id"
	[[ -n "${db_file:-}" && -n "${files_file:-}" ]] || die "manifest missing db_file/files_file"
	[[ -f "${set_dir}/${db_file}" ]] || die "missing ${db_file}"
	[[ -f "${set_dir}/${files_file}" ]] || die "missing ${files_file}"
	verify_sql_gz "${set_dir}/${db_file}"
	verify_tar_gz "${set_dir}/${files_file}"
	# Pairing / identity
	local db_sum files_sum
	db_sum="$(sha256_file "${set_dir}/${db_file}")"
	files_sum="$(sha256_file "${set_dir}/${files_file}")"
	[[ "${db_sum}" == "${db_sha256:-}" ]] || die "db checksum mismatch vs manifest"
	[[ "${files_sum}" == "${files_sha256:-}" ]] || die "files checksum mismatch vs manifest"
	log "Backup set ${set_id} OK"
}

if [[ "${1:-}" == "--set" ]]; then
	[[ -n "${2:-}" ]] || die "Usage: $0 --set /path/to/sets/<set_id>"
	# load_env optional for logging paths
	if [[ -n "${SCRIPT_DIR:-}" ]]; then
		SCRIPT_DIR="${SCRIPT_DIR}"
	fi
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
