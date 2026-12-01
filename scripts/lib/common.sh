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
# EXIT trap stack (avoid nested lock / cleanup overwriting each other)
# ---------------------------------------------------------------------------
ACADEMY_EXIT_TRAPS=()

academy_push_exit_trap() {
	ACADEMY_EXIT_TRAPS+=("$1")
	# shellcheck disable=SC2064
	trap 'academy_run_exit_traps' EXIT
}

academy_run_exit_traps() {
	# Capture status before any trap body runs (bodies must not clobber this).
	local rc=$?
	ACADEMY_EXIT_STATUS="${rc}"
	export ACADEMY_EXIT_STATUS
	local i
	# Run in reverse order (LIFO).
	for ((i = ${#ACADEMY_EXIT_TRAPS[@]} - 1; i >= 0; i--)); do
		eval "${ACADEMY_EXIT_TRAPS[i]}" || true
	done
	return "${rc}"
}

# ---------------------------------------------------------------------------
# P1-01 / B7: Safe dotenv loader — Compose-equivalent contract
# ---------------------------------------------------------------------------
# Contract (scripts AND compose.yaml interpolation):
# - KEY=VALUE; optional matching single/double quotes
# - Spaces require quotes
# - NO shell execution; NO $(...), NO backticks
# - Dollar signs are REJECTED (Compose interpolates $VAR / ${VAR}; scripts
#   previously treated $ as literal — that mismatch is unsafe). Use no $.
# - Comments (#) and blank lines allowed
load_env_file() {
	local file="$1"
	local line key val
	local lineno=0

	[[ -f "${file}" ]] || die "env file not found: ${file}"

	while IFS= read -r line || [[ -n "${line}" ]]; do
		lineno=$((lineno + 1))
		line="${line%$'\r'}"
		[[ -z "${line}" ]] && continue
		[[ "${line}" =~ ^[[:space:]]*# ]] && continue
		[[ "${line}" =~ ^[[:space:]]*$ ]] && continue

		# Reject unsupported Compose/script divergence (prefer fail-closed).
		if [[ "${line}" =~ ^[[:space:]]*export[[:space:]] ]]; then
			die "unsupported 'export' syntax at ${file}:${lineno}"
		fi
		if [[ "${line}" =~ ^[A-Za-z_][A-Za-z0-9_]*\+= ]]; then
			die "unsupported KEY+= syntax at ${file}:${lineno}"
		fi

		if [[ ! "${line}" =~ ^([A-Za-z_][A-Za-z0-9_]*)=(.*)$ ]]; then
			die "invalid env syntax at ${file}:${lineno} (expected KEY=VALUE)"
		fi
		key="${BASH_REMATCH[1]}"
		val="${BASH_REMATCH[2]}"

		if [[ "${val}" =~ ^\"(.*)\"$ ]]; then
			val="${BASH_REMATCH[1]}"
		elif [[ "${val}" =~ ^\'(.*)\'$ ]]; then
			val="${BASH_REMATCH[1]}"
		elif [[ "${val}" =~ [[:space:]] ]]; then
			die "unquoted value with spaces at ${file}:${lineno}; use KEY=\"value with spaces\""
		fi

		if [[ "${val}" == *'$('* || "${val}" == *'`'* ]]; then
			die "refusing shell-like value at ${file}:${lineno}"
		fi
		# Reject $ so Compose interpolation and script semantics stay identical.
		if [[ "${val}" == *'$'* ]]; then
			die "unsupported '\$' in value at ${file}:${lineno} (rejected for Compose/script equivalence)"
		fi
		# Reject backslash escapes — Compose and bash disagree; keep values plain.
		if [[ "${val}" == *'\\'* ]]; then
			die "unsupported backslash escape at ${file}:${lineno}"
		fi

		printf -v "${key}" '%s' "${val}"
		export "${key?}"
	done < "${file}"
}

load_env() {
	local repo_root
	repo_root="$(cd "${SCRIPT_DIR}/.." && pwd)"

	if [[ -n "${COMPOSE_PROJECT_DIR:-}" && -d "${COMPOSE_PROJECT_DIR}" && -f "${COMPOSE_PROJECT_DIR}/compose.yaml" ]]; then
		cd "${COMPOSE_PROJECT_DIR}"
	else
		COMPOSE_PROJECT_DIR="${repo_root}"
		cd "${COMPOSE_PROJECT_DIR}"
	fi

	# Disposable / alternate env: ACADEMY_ENV_FILE points at a dedicated file.
	# When set, never read or write the repository primary .env.
	local env_file env_file_compose
	if [[ -n "${ACADEMY_ENV_FILE:-}" ]]; then
		env_file="${ACADEMY_ENV_FILE}"
		# Resolve relative paths against the Compose project directory.
		if [[ "${env_file}" != /* && "${env_file}" != [A-Za-z]:* ]]; then
			env_file="${COMPOSE_PROJECT_DIR}/${env_file}"
		fi
		[[ -f "${env_file}" ]] || die "ACADEMY_ENV_FILE not found: ${ACADEMY_ENV_FILE}"
		load_env_file "${env_file}"
	else
		env_file="${COMPOSE_PROJECT_DIR}/.env"
		[[ -f "${env_file}" ]] || die "Missing .env in ${COMPOSE_PROJECT_DIR}"
		load_env_file "${env_file}"
	fi
	ACADEMY_EFFECTIVE_ENV_FILE="${env_file}"
	# Docker Compose on Windows rejects Git Bash absolute paths like /d/... — prefer
	# a path relative to COMPOSE_PROJECT_DIR for --env-file.
	case "${env_file}" in
		"${COMPOSE_PROJECT_DIR}"/*)
			env_file_compose="${env_file#"${COMPOSE_PROJECT_DIR}"/}"
			;;
		*)
			env_file_compose="$(docker_host_path "${env_file}")"
			;;
	esac
	ACADEMY_COMPOSE_ENV_FILE="${env_file_compose}"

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

	ACADEMY_COMPOSE_PROJECT="${ACADEMY_COMPOSE_PROJECT:-academy_dan}"
	ACADEMY_WP_VOLUME="${ACADEMY_WP_VOLUME:-academy_dan_wp_data}"
	ACADEMY_DB_VOLUME="${ACADEMY_DB_VOLUME:-academy_dan_db_data}"
	ACADEMY_WP_SERVICE="${ACADEMY_WP_SERVICE:-wordpress}"
	ACADEMY_DB_SERVICE="${ACADEMY_DB_SERVICE:-db}"
	ACADEMY_NETWORK="${ACADEMY_NETWORK:-academy_dan_net}"

	COMPOSE_ARGS=(--env-file "${ACADEMY_COMPOSE_ENV_FILE}" -f compose.yaml -p "${ACADEMY_COMPOSE_PROJECT}")
	if [[ -n "${ACADEMY_COMPOSE_FILES:-}" ]]; then
		# Extra compose files (e.g. local overlay) — space-separated paths.
		local f
		for f in ${ACADEMY_COMPOSE_FILES}; do
			COMPOSE_ARGS+=(-f "${f}")
		done
	fi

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

# ---------------------------------------------------------------------------
# B4: Operational lock shared by backup / restore / update / WP-CLI mutations
# ---------------------------------------------------------------------------
release_backup_lock() {
	if [[ "${ACADEMY_LOCK_KIND:-}" == "flock" ]]; then
		flock -u 9 2>/dev/null || true
		# Never unlink the flock file (inode race).
	elif [[ "${ACADEMY_LOCK_KIND:-}" == "mkdir" && -n "${ACADEMY_LOCKDIR:-}" ]]; then
		rmdir "${ACADEMY_LOCKDIR}" 2>/dev/null || true
	fi
	ACADEMY_LOCK_KIND=""
}

acquire_backup_lock() {
	if [[ "${BACKUP_SKIP_LOCK:-0}" == "1" ]]; then
		backup_log INFO "Skipping backup lock (BACKUP_SKIP_LOCK=1)"
		return 0
	fi
	# Nested acquire by same process (e.g. restore → safety backup) is a no-op.
	if [[ -n "${ACADEMY_LOCK_KIND:-}" ]]; then
		backup_log INFO "Lock already held (${ACADEMY_LOCK_KIND}); nested acquire skipped"
		return 0
	fi
	mkdir -p "$(dirname "${BACKUP_LOCK_FILE}")"
	ACADEMY_LOCKDIR=""
	if command -v flock >/dev/null 2>&1; then
		# Open fd 9 without replacing the shell process (keeps EXIT traps alive).
		exec 9>"${BACKUP_LOCK_FILE}"
		if ! flock -n 9; then
			backup_log ERROR "Another Academy Dan ops process holds ${BACKUP_LOCK_FILE}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="flock"
	else
		# Git Bash / environments without flock: mkdir mutex.
		ACADEMY_LOCKDIR="${BACKUP_LOCK_FILE}.d"
		if ! mkdir "${ACADEMY_LOCKDIR}" 2>/dev/null; then
			backup_log ERROR "Another Academy Dan ops process holds ${ACADEMY_LOCKDIR}"
			exit 3
		fi
		ACADEMY_LOCK_KIND="mkdir"
	fi
	academy_push_exit_trap 'release_backup_lock'
	backup_log INFO "Acquired backup lock ${BACKUP_LOCK_FILE} (${ACADEMY_LOCK_KIND})"
}

# Internal WP-CLI runner for scripts that already hold the ops lock.
# Not a public bypass — requires ACADEMY_LOCK_KIND set in this shell.
wp_cli_locked() {
	[[ -n "${ACADEMY_LOCK_KIND:-}" ]] || die "wp_cli_locked requires ops lock already held"
	export MSYS_NO_PATHCONV=1
	docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps -e HOME=/tmp wpcli "$@"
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

# B3: Prefix is insufficient — require Compose project label match.
assert_volume_owned_by_project() {
	local vol="$1"
	local project="${2:-${ACADEMY_COMPOSE_PROJECT}}"
	docker volume inspect "${vol}" >/dev/null 2>&1 || die "volume not found: ${vol}"
	local label
	label="$(docker volume inspect -f '{{index .Labels "com.docker.compose.project"}}' "${vol}" 2>/dev/null || true)"
	if [[ -z "${label}" ]]; then
		# Allow explicitly opted-in disposable names created outside compose labels
		# only when ACADEMY_ALLOW_UNLABELED_VOLUME=1 (tests).
		if [[ "${ACADEMY_ALLOW_UNLABELED_VOLUME:-0}" == "1" ]]; then
			backup_log WARN "volume ${vol} has no compose project label (allowed by override)"
			return 0
		fi
		die "volume ${vol} lacks com.docker.compose.project label; refusing"
	fi
	[[ "${label}" == "${project}" ]] || \
		die "volume ${vol} belongs to project='${label}', expected '${project}'"
}

assert_volume_target() {
	local vol="$1"
	local expected_prefix="${2:-academy_dan}"
	case "${vol}" in
		"${expected_prefix}"*|academy_dan_restore_*|academy_dan_drill_*|academy_dan_e2e_*)
			assert_volume_owned_by_project "${vol}" "${ACADEMY_COMPOSE_PROJECT}"
			;;
		*)
			die "refusing volume outside Academy Dan naming: ${vol}"
			;;
	esac
}

# Confirm running wordpress container actually mounts the expected volume.
assert_wp_container_mounts_volume() {
	local vol="$1"
	local cname
	cname="$(docker compose "${COMPOSE_ARGS[@]}" ps -q "${ACADEMY_WP_SERVICE}" 2>/dev/null || true)"
	if [[ -z "${cname}" ]]; then
		# Container may be stopped during restore — inspect via volume label only.
		assert_volume_owned_by_project "${vol}"
		return 0
	fi
	local mounts
	mounts="$(docker inspect -f '{{range .Mounts}}{{println .Name}}{{end}}' "${cname}")"
	echo "${mounts}" | grep -qx "${vol}" || \
		die "container ${cname} does not mount expected volume ${vol}"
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
	(
		cd "$(dirname "${file}")"
		printf '%s  %s\n' "${sum}" "$(basename "${file}")" > "$(basename "${file}").sha256"
	)
	chmod 600 "${file}" "${file}.sha256" 2>/dev/null || true
}

db_exec() {
	docker compose "${COMPOSE_ARGS[@]}" exec -T "${ACADEMY_DB_SERVICE}" \
		sh -c 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"; exec "$@"' sh "$@"
}

wp_was_running=0

quiesce_wordpress() {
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
			die "Failed to resume WordPress"
	fi
}

# Wait until WordPress HTTP answers on the published port (health).
wait_wordpress_healthy() {
	local tries="${1:-40}"
	local url="${2:-}"
	local i code
	if [[ -z "${url}" ]]; then
		url="${WP_HOME:-http://127.0.0.1:${WP_HOST_PORT:-3030}}/"
	fi
	# Prefer container health when available.
	for i in $(seq 1 "${tries}"); do
		local st
		st="$(docker compose "${COMPOSE_ARGS[@]}" ps --format '{{.Health}}' "${ACADEMY_WP_SERVICE}" 2>/dev/null | tr -d '\r' || true)"
		if [[ "${st}" == "healthy" ]]; then
			backup_log INFO "WordPress healthcheck healthy"
			return 0
		fi
		code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 "${url}" 2>/dev/null || true)"
		case "${code}" in
			200|301|302|303|401|403) backup_log INFO "WordPress HTTP ${code} at ${url}"; return 0 ;;
		esac
		sleep 3
	done
	die "WordPress failed health checks after restore/start (${url})"
}

# ---------------------------------------------------------------------------
# B2: Strict backup manifest parser (never load into operational env blindly)
# ---------------------------------------------------------------------------
# Sets globals: MANIFEST_* fields only. Does not export into PATH-affecting vars
# used for compose targeting (volumes/projects are informational only).
parse_backup_manifest() {
	local file="$1"
	local line key val lineno=0
	local -A seen=()
	# Reset known fields
	MANIFEST_schema_version=""
	MANIFEST_set_id=""
	MANIFEST_status=""
	MANIFEST_mode=""
	MANIFEST_created_at=""
	MANIFEST_db_file=""
	MANIFEST_files_file=""
	MANIFEST_db_sha256=""
	MANIFEST_files_sha256=""
	MANIFEST_db_name=""
	MANIFEST_wp_volume=""
	MANIFEST_db_volume=""
	MANIFEST_compose_project=""
	MANIFEST_git=""
	MANIFEST_wp_image=""
	MANIFEST_db_image=""
	MANIFEST_quiesced=""
	MANIFEST_compatible_mariadb_major=""

	[[ -f "${file}" ]] || die "manifest not found: ${file}"

	while IFS= read -r line || [[ -n "${line}" ]]; do
		lineno=$((lineno + 1))
		line="${line%$'\r'}"
		[[ -z "${line}" || "${line}" =~ ^[[:space:]]*# ]] && continue
		if [[ ! "${line}" =~ ^([a-z0-9_]+)=(.*)$ ]]; then
			die "manifest ${file}:${lineno}: invalid syntax"
		fi
		key="${BASH_REMATCH[1]}"
		val="${BASH_REMATCH[2]}"
		if [[ -n "${seen[$key]+x}" ]]; then
			die "manifest ${file}: duplicate field '${key}'"
		fi
		seen[$key]=1
		case "${key}" in
			schema_version|set_id|status|mode|created_at|db_file|files_file|db_sha256|files_sha256|db_name|wp_volume|db_volume|compose_project|git|wp_image|db_image|quiesced|compatible_mariadb_major)
				printf -v "MANIFEST_${key}" '%s' "${val}"
				;;
			*)
				die "manifest ${file}: unknown field '${key}'"
				;;
		esac
	done < "${file}"

	# Defaults for older sets written before schema_version existed.
	MANIFEST_schema_version="${MANIFEST_schema_version:-1}"
	[[ "${MANIFEST_schema_version}" == "1" ]] || die "unsupported manifest schema_version=${MANIFEST_schema_version}"

	[[ -n "${MANIFEST_set_id}" ]] || die "manifest missing set_id"
	[[ "${MANIFEST_status}" == "complete" ]] || die "manifest status is not complete"
	[[ "${MANIFEST_mode}" =~ ^(full|pre-upgrade)$ ]] || die "manifest mode invalid: ${MANIFEST_mode}"
	[[ "${MANIFEST_db_file}" == "database.sql.gz" ]] || die "noncanonical db_file='${MANIFEST_db_file}' (must be database.sql.gz)"
	[[ "${MANIFEST_files_file}" == "files.tar.gz" ]] || die "noncanonical files_file='${MANIFEST_files_file}' (must be files.tar.gz)"
	[[ "${MANIFEST_db_sha256}" =~ ^[a-fA-F0-9]{64}$ ]] || die "invalid db_sha256"
	[[ "${MANIFEST_files_sha256}" =~ ^[a-fA-F0-9]{64}$ ]] || die "invalid files_sha256"
	[[ -n "${MANIFEST_db_name}" ]] || die "manifest missing db_name"
}

# Informational fields must not redirect restore targets.
assert_manifest_does_not_retarget() {
	# Manifest may record source volumes; restore destination is ALWAYS current env.
	if [[ -n "${MANIFEST_wp_volume}" && "${MANIFEST_wp_volume}" != "${ACADEMY_WP_VOLUME}" ]]; then
		backup_log WARN "manifest wp_volume=${MANIFEST_wp_volume} differs from target ${ACADEMY_WP_VOLUME} (ignored — env wins)"
	fi
	if [[ -n "${MANIFEST_compose_project}" && "${MANIFEST_compose_project}" != "${ACADEMY_COMPOSE_PROJECT}" ]]; then
		backup_log WARN "manifest compose_project=${MANIFEST_compose_project} differs from target ${ACADEMY_COMPOSE_PROJECT} (ignored — env wins)"
	fi
}
