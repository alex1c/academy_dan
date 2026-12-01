#!/usr/bin/env bash
# Shared helpers for Academy Dan maintenance scripts.
# shellcheck shell=bash

# Sensitive-data umask: owner-only files by default in ops scripts.
umask 077

log() {
	printf '[academy_dan] %s\n' "$*"
}

ts() {
	date +%Y%m%d_%H%M%S
}

die() {
	echo "ERROR: $*" >&2
	exit 1
}

require_compose() {
	command -v docker >/dev/null 2>&1 || die "docker is required"
	docker compose version >/dev/null 2>&1 || die "docker compose is required"
}

# ---------------------------------------------------------------------------
# P1-01: Safe dotenv loader (Compose-compatible KEY=VALUE, no shell execution)
# ---------------------------------------------------------------------------
# Contract:
# - Lines: KEY=VALUE, optional double/single quotes around VALUE
# - Comments (#) and blank lines allowed
# - No export/, no $(...), no backticks evaluated
# - Spaces inside quoted values are preserved
# - Unquoted VALUE must not contain spaces
# - Dollar signs are literal (not expanded)
load_env_file() {
	local file="$1"
	local line key val
	local lineno=0

	[[ -f "${file}" ]] || die "env file not found: ${file}"

	while IFS= read -r line || [[ -n "${line}" ]]; do
		lineno=$((lineno + 1))
		# Trim CR from Windows checkouts
		line="${line%$'\r'}"
		[[ -z "${line}" ]] && continue
		[[ "${line}" =~ ^[[:space:]]*# ]] && continue
		[[ "${line}" =~ ^[[:space:]]*$ ]] && continue

		if [[ ! "${line}" =~ ^([A-Za-z_][A-Za-z0-9_]*)=(.*)$ ]]; then
			die "invalid env syntax at ${file}:${lineno} (expected KEY=VALUE)"
		fi
		key="${BASH_REMATCH[1]}"
		val="${BASH_REMATCH[2]}"

		# Strip one matching quote pair (Compose-style).
		if [[ "${val}" =~ ^\"(.*)\"$ ]]; then
			val="${BASH_REMATCH[1]}"
		elif [[ "${val}" =~ ^\'(.*)\'$ ]]; then
			val="${BASH_REMATCH[1]}"
		elif [[ "${val}" =~ [[:space:]] ]]; then
			die "unquoted value with spaces at ${file}:${lineno}; use KEY=\"value with spaces\""
		fi

		# Reject active command substitution markers in values.
		if [[ "${val}" == *'$('* || "${val}" == *'`'* ]]; then
			die "refusing shell-like value at ${file}:${lineno}"
		fi

		printf -v "${key}" '%s' "${val}"
		export "${key?}"
	done < "${file}"
}

load_env() {
	local repo_root
	repo_root="$(cd "${SCRIPT_DIR}/.." && pwd)"

	if [[ -f "${repo_root}/.env" ]]; then
		load_env_file "${repo_root}/.env"
	fi

	if [[ -n "${COMPOSE_PROJECT_DIR:-}" && -d "${COMPOSE_PROJECT_DIR}" && -f "${COMPOSE_PROJECT_DIR}/compose.yaml" ]]; then
		cd "${COMPOSE_PROJECT_DIR}"
	else
		COMPOSE_PROJECT_DIR="${repo_root}"
		cd "${COMPOSE_PROJECT_DIR}"
	fi

	[[ -f .env ]] || die "Missing .env in ${COMPOSE_PROJECT_DIR}"
	load_env_file .env

	BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/academy_dan}"
	if [[ "${BACKUP_ROOT}" != /* && "${BACKUP_ROOT}" != [A-Za-z]:* ]]; then
		BACKUP_ROOT="${COMPOSE_PROJECT_DIR}/${BACKUP_ROOT}"
	fi
	BACKUP_STAGING="${BACKUP_STAGING:-${BACKUP_ROOT}/staging}"
	BACKUP_SETS="${BACKUP_SETS:-${BACKUP_ROOT}/sets}"
	BACKUP_LOG_DIR="${BACKUP_LOG_DIR:-${BACKUP_ROOT}/logs}"
	BACKUP_LOCK_FILE="${BACKUP_LOCK_FILE:-${BACKUP_ROOT}/.academy_dan_backup.lock}"
	BACKUP_MIN_FREE_MB="${BACKUP_MIN_FREE_MB:-2048}"
	BACKUP_KEEP_DB="${BACKUP_KEEP_DB:-42}"
	BACKUP_KEEP_FILES="${BACKUP_KEEP_FILES:-14}"
	BACKUP_KEEP_FULL="${BACKUP_KEEP_FULL:-4}"
	BACKUP_KEEP_PREUPDATE="${BACKUP_KEEP_PREUPDATE:-10}"
	BACKUP_KEEP_SETS="${BACKUP_KEEP_SETS:-${BACKUP_KEEP_FULL}}"

	# Named resources — never hardcode only primary names in callers.
	ACADEMY_COMPOSE_PROJECT="${ACADEMY_COMPOSE_PROJECT:-academy_dan}"
	ACADEMY_WP_VOLUME="${ACADEMY_WP_VOLUME:-academy_dan_wp_data}"
	ACADEMY_DB_VOLUME="${ACADEMY_DB_VOLUME:-academy_dan_db_data}"
	ACADEMY_WP_SERVICE="${ACADEMY_WP_SERVICE:-wordpress}"
	ACADEMY_DB_SERVICE="${ACADEMY_DB_SERVICE:-db}"
	ACADEMY_NETWORK="${ACADEMY_NETWORK:-academy_dan_net}"

	COMPOSE_ARGS=(--env-file .env -f compose.yaml -p "${ACADEMY_COMPOSE_PROJECT}")

	# Reject unsafe retention zeros (P2-02).
	for v in BACKUP_KEEP_DB BACKUP_KEEP_FILES BACKUP_KEEP_FULL BACKUP_KEEP_PREUPDATE BACKUP_KEEP_SETS; do
		if [[ "${!v}" -lt 1 ]]; then
			die "${v}=${!v} is unsafe; must be >= 1"
		fi
	done

	: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
	: "${MYSQL_USER:?MYSQL_USER is required}"
	: "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD is required}"
}

ensure_backup_dirs() {
	mkdir -p \
		"${BACKUP_ROOT}/db" \
		"${BACKUP_ROOT}/files" \
		"${BACKUP_ROOT}/full" \
		"${BACKUP_ROOT}/pre-upgrade" \
		"${BACKUP_SETS}" \
		"${BACKUP_STAGING}" \
		"${BACKUP_LOG_DIR}"
	chmod 700 "${BACKUP_ROOT}" 2>/dev/null || true
	chmod 700 "${BACKUP_SETS}" "${BACKUP_STAGING}" "${BACKUP_LOG_DIR}" 2>/dev/null || true
}

backup_log() {
	local level="$1"
	shift
	mkdir -p "${BACKUP_LOG_DIR}"
	local line
	line="$(date -Iseconds) [${level}] $*"
	printf '%s\n' "${line}" | tee -a "${BACKUP_LOG_DIR}/backup-$(date +%Y%m%d).log" >&2
}

# P2-09: check free space on staging AND final storage.
require_free_space() {
	local min_mb="${BACKUP_MIN_FREE_MB}"
	local path avail
	for path in "$@"; do
		mkdir -p "${path}"
		avail="$(df -Pm "${path}" 2>/dev/null | awk 'NR==2 {print $4}')" || {
			backup_log WARN "Could not determine free space for ${path}"
			continue
		}
		if [[ -n "${avail}" ]] && (( avail < min_mb )); then
			backup_log ERROR "Insufficient free space on ${path}: ${avail}MB < ${min_mb}MB"
			exit 2
		fi
		backup_log INFO "Free space OK on ${path}: ${avail:-unknown}MB (min ${min_mb}MB)"
	done
}

docker_host_path() {
	local p="$1"
	if command -v cygpath >/dev/null 2>&1; then
		cygpath -w "$p"
		return 0
	fi
	case "$(uname -s 2>/dev/null || true)" in
		MINGW*|MSYS*|CYGWIN*)
			if [[ "$p" =~ ^/([a-zA-Z])/(.*)$ ]]; then
				echo "${BASH_REMATCH[1],,}:/${BASH_REMATCH[2]}"
				return 0
			fi
			;;
	esac
	echo "$p"
}

# P2-03: flock without unlinking the lock file (inode race fix).
acquire_backup_lock() {
	if [[ "${BACKUP_SKIP_LOCK:-0}" == "1" ]]; then
		backup_log INFO "Skipping backup lock (BACKUP_SKIP_LOCK=1)"
		return 0
	fi
	mkdir -p "$(dirname "${BACKUP_LOCK_FILE}")"
	ACADEMY_LOCK_KIND=""
	ACADEMY_LOCKDIR=""
	if command -v flock >/dev/null 2>&1; then
		# Open/create lock file; never unlink it on exit.
		exec 9>"${BACKUP_LOCK_FILE}"
		if ! flock -n 9; then
			backup_log ERROR "Another Academy Dan ops process holds ${BACKUP_LOCK_FILE}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="flock"
		trap 'if [[ "${ACADEMY_LOCK_KIND:-}" == "flock" ]]; then flock -u 9 || true; fi' EXIT
	else
		ACADEMY_LOCKDIR="${BACKUP_LOCK_FILE}.d"
		if ! mkdir "${ACADEMY_LOCKDIR}" 2>/dev/null; then
			backup_log ERROR "Another Academy Dan ops process holds ${ACADEMY_LOCKDIR}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="mkdir"
		trap 'if [[ "${ACADEMY_LOCK_KIND:-}" == "mkdir" && -n "${ACADEMY_LOCKDIR:-}" ]]; then rmdir "${ACADEMY_LOCKDIR}" 2>/dev/null || true; fi' EXIT
	fi
	backup_log INFO "Acquired backup lock ${BACKUP_LOCK_FILE}"
}

confirm_destructive() {
	local action="$1"
	if [[ "${ACADEMY_CONFIRM:-}" == "YES" ]]; then
		backup_log WARN "Destructive action confirmed via ACADEMY_CONFIRM=YES: ${action}"
		return 0
	fi
	echo "REFUSING destructive action: ${action}" >&2
	echo "Re-run with ACADEMY_CONFIRM=YES to proceed (Academy Dan only)." >&2
	exit 4
}

# Ensure we only touch volumes we own / expect.
assert_volume_target() {
	local vol="$1"
	local expected_prefix="${2:-academy_dan}"
	case "${vol}" in
		"${expected_prefix}"*|academy_dan_restore_*|academy_dan_drill_*)
			docker volume inspect "${vol}" >/dev/null 2>&1 || die "volume not found: ${vol}"
			;;
		*)
			die "refusing volume outside Academy Dan naming: ${vol}"
			;;
	esac
}

sha256_file() {
	local file="$1"
	if command -v sha256sum >/dev/null 2>&1; then
		sha256sum "${file}" | awk '{print $1}'
	else
		shasum -a 256 "${file}" | awk '{print $1}'
	fi
}

sha256_sidecar() {
	local file="$1"
	local sum
	sum="$(sha256_file "${file}")"
	# Format compatible with sha256sum -c (basename path).
	(
		cd "$(dirname "${file}")"
		printf '%s  %s\n' "${sum}" "$(basename "${file}")" > "$(basename "${file}").sha256"
	)
	chmod 600 "${file}" "${file}.sha256" 2>/dev/null || true
}

# Run mariadb client tools inside db container without putting password on host argv.
db_exec() {
	# Usage: db_exec mariadb-dump|mariadb [args...]
	docker compose "${COMPOSE_ARGS[@]}" exec -T "${ACADEMY_DB_SERVICE}" \
		sh -c 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"; exec "$@"' sh "$@"
}

wp_was_running=0

quiesce_wordpress() {
	# P1-04: stop WP to freeze filesystem writes for paired backups.
	wp_was_running=0
	if docker compose "${COMPOSE_ARGS[@]}" ps --status running --services 2>/dev/null | grep -qx "${ACADEMY_WP_SERVICE}"; then
		wp_was_running=1
		backup_log WARN "Quiescing WordPress (expected short downtime for paired backup)..."
		docker compose "${COMPOSE_ARGS[@]}" stop "${ACADEMY_WP_SERVICE}"
	else
		backup_log INFO "WordPress was not running; no quiesce needed"
	fi
}

resume_wordpress() {
	if [[ "${wp_was_running}" -eq 1 ]]; then
		backup_log INFO "Resuming WordPress after backup/restore..."
		docker compose "${COMPOSE_ARGS[@]}" start "${ACADEMY_WP_SERVICE}" || \
			backup_log ERROR "Failed to resume WordPress — manual check required"
	fi
}
