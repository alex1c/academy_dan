#!/usr/bin/env bash
# Shared helpers for Academy Dan maintenance scripts.
# shellcheck shell=bash

log() {
	printf '[academy_dan] %s\n' "$*"
}

ts() {
	date +%Y%m%d_%H%M%S
}

require_compose() {
	if ! command -v docker >/dev/null 2>&1; then
		echo "docker is required" >&2
		exit 1
	fi
	if ! docker compose version >/dev/null 2>&1; then
		echo "docker compose is required" >&2
		exit 1
	fi
}

load_env() {
	# Repo root is authoritative for local runs. Server .env may set
	# COMPOSE_PROJECT_DIR=/opt/academy_dan — honor it only when that tree exists.
	local repo_root
	repo_root="$(cd "${SCRIPT_DIR}/.." && pwd)"

	if [[ -f "${repo_root}/.env" ]]; then
		set -a
		# shellcheck disable=SC1091
		source "${repo_root}/.env"
		set +a
	fi

	if [[ -n "${COMPOSE_PROJECT_DIR:-}" && -d "${COMPOSE_PROJECT_DIR}" && -f "${COMPOSE_PROJECT_DIR}/compose.yaml" ]]; then
		cd "${COMPOSE_PROJECT_DIR}"
	else
		COMPOSE_PROJECT_DIR="${repo_root}"
		cd "${COMPOSE_PROJECT_DIR}"
	fi

	if [[ ! -f .env ]]; then
		echo "Missing .env in ${COMPOSE_PROJECT_DIR}" >&2
		exit 1
	fi

	# Re-source from the selected project dir (may differ on the server).
	set -a
	# shellcheck disable=SC1091
	source .env
	set +a

	BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/academy_dan}"
	# If BACKUP_ROOT is relative, resolve under the project directory.
	if [[ "${BACKUP_ROOT}" != /* && "${BACKUP_ROOT}" != [A-Za-z]:* ]]; then
		BACKUP_ROOT="${COMPOSE_PROJECT_DIR}/${BACKUP_ROOT}"
	fi
	BACKUP_LOG_DIR="${BACKUP_LOG_DIR:-${BACKUP_ROOT}/logs}"
	BACKUP_LOCK_FILE="${BACKUP_LOCK_FILE:-${BACKUP_ROOT}/.academy_dan_backup.lock}"
	BACKUP_MIN_FREE_MB="${BACKUP_MIN_FREE_MB:-2048}"
	BACKUP_KEEP_DB="${BACKUP_KEEP_DB:-42}"
	BACKUP_KEEP_FILES="${BACKUP_KEEP_FILES:-14}"
	BACKUP_KEEP_FULL="${BACKUP_KEEP_FULL:-4}"
	BACKUP_KEEP_PREUPDATE="${BACKUP_KEEP_PREUPDATE:-10}"
	COMPOSE_ARGS=(--env-file .env -f compose.yaml)

	: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
	: "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD is required}"
}

ensure_backup_dirs() {
	mkdir -p \
		"${BACKUP_ROOT}/db" \
		"${BACKUP_ROOT}/files" \
		"${BACKUP_ROOT}/full" \
		"${BACKUP_ROOT}/pre-upgrade" \
		"${BACKUP_LOG_DIR}"

	# Harden permissions: owner-only when running as root on the server.
	if [[ "$(id -u)" -eq 0 ]]; then
		chmod 700 "${BACKUP_ROOT}" || true
		chmod 700 "${BACKUP_ROOT}/db" "${BACKUP_ROOT}/files" \
			"${BACKUP_ROOT}/full" "${BACKUP_ROOT}/pre-upgrade" \
			"${BACKUP_LOG_DIR}" || true
	fi

	case "${BACKUP_ROOT}" in
		*/academy_dan/backups|*/academy_dan/backups/)
			log "WARNING: BACKUP_ROOT is inside the repo (${BACKUP_ROOT}). Prefer /var/backups/academy_dan on servers."
			;;
	esac
}

# Append to the daily operations log under BACKUP_LOG_DIR.
backup_log() {
	local level="$1"
	shift
	local line
	line="$(date -Iseconds) [${level}] $*"
	printf '%s\n' "${line}" | tee -a "${BACKUP_LOG_DIR}/backup-$(date +%Y%m%d).log" >&2
}

require_free_space() {
	local target="${1:-${BACKUP_ROOT}}"
	local min_mb="${BACKUP_MIN_FREE_MB}"
	local avail
	# Portable-ish: df -Pm prints megabytes (GNU/Linux). Fall back if unavailable.
	if ! avail="$(df -Pm "${target}" 2>/dev/null | awk 'NR==2 {print $4}')"; then
		backup_log WARN "Could not determine free space for ${target}; continuing"
		return 0
	fi
	if [[ -z "${avail}" ]]; then
		backup_log WARN "Empty free-space reading for ${target}; continuing"
		return 0
	fi
	if (( avail < min_mb )); then
		backup_log ERROR "Insufficient free space: ${avail}MB available, need ${min_mb}MB at ${target}"
		exit 2
	fi
	backup_log INFO "Free space OK: ${avail}MB available at ${target} (min ${min_mb}MB)"
}

# Convert a host path for `docker -v` under Git Bash / MSYS on Windows.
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

# Exclusive lock so systemd timers / manual runs cannot overlap.
# Prefers flock(1) on Linux; falls back to mkdir atomic lock elsewhere.
# Set BACKUP_SKIP_LOCK=1 when a parent script already holds the lock.
acquire_backup_lock() {
	if [[ "${BACKUP_SKIP_LOCK:-0}" == "1" ]]; then
		backup_log INFO "Skipping backup lock (BACKUP_SKIP_LOCK=1)"
		return 0
	fi
	mkdir -p "$(dirname "${BACKUP_LOCK_FILE}")"
	ACADEMY_LOCK_KIND=""
	ACADEMY_LOCKDIR=""
	if command -v flock >/dev/null 2>&1; then
		exec 9>"${BACKUP_LOCK_FILE}"
		if ! flock -n 9; then
			backup_log ERROR "Another Academy Dan backup/restore process holds ${BACKUP_LOCK_FILE}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="flock"
		# shellcheck disable=SC2064
		trap 'if [[ "${ACADEMY_LOCK_KIND:-}" == "flock" ]]; then flock -u 9; rm -f "${BACKUP_LOCK_FILE}" 2>/dev/null || true; fi' EXIT
	else
		ACADEMY_LOCKDIR="${BACKUP_LOCK_FILE}.d"
		if ! mkdir "${ACADEMY_LOCKDIR}" 2>/dev/null; then
			backup_log ERROR "Another Academy Dan backup/restore process holds ${ACADEMY_LOCKDIR}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="mkdir"
		# shellcheck disable=SC2064
		trap 'if [[ "${ACADEMY_LOCK_KIND:-}" == "mkdir" && -n "${ACADEMY_LOCKDIR:-}" ]]; then rmdir "${ACADEMY_LOCKDIR}" 2>/dev/null || true; fi' EXIT
	fi
	backup_log INFO "Acquired backup lock ${BACKUP_LOCK_FILE}"
}

# Destructive operations require an explicit typed confirmation.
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

sha256_sidecar() {
	local file="$1"
	if command -v sha256sum >/dev/null 2>&1; then
		sha256sum "${file}" > "${file}.sha256"
	else
		shasum -a 256 "${file}" > "${file}.sha256"
	fi
}

rotate_dir_keep() {
	# Keep the newest N regular files (ignore .sha256 sidecars as primary keys).
	local dir="$1"
	local keep="$2"
	local pattern="$3"
	local count=0
	local f

	mkdir -p "${dir}"
	# Newest first.
	while IFS= read -r f; do
		count=$((count + 1))
		if (( count > keep )); then
			backup_log INFO "Rotation: removing ${f}"
			rm -f "${f}" "${f}.sha256"
		fi
	done < <(find "${dir}" -maxdepth 1 -type f -name "${pattern}" | sort -r)
}
