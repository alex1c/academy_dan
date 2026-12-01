#!/usr/bin/env bash
# Shared helpers for Academy Dan maintenance scripts.
# shellcheck shell=bash

log() {
	printf '[academy_dan] %s\n' "$*"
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
	# Prefer COMPOSE_PROJECT_DIR from env, else repo root (two levels up from lib/).
	local repo_root
	repo_root="$(cd "${SCRIPT_DIR}/.." && pwd)"
	COMPOSE_PROJECT_DIR="${COMPOSE_PROJECT_DIR:-${repo_root}}"
	cd "${COMPOSE_PROJECT_DIR}"

	if [[ -f .env ]]; then
		# Export KEY=VALUE pairs; ignore comments and blank lines.
		set -a
		# shellcheck disable=SC1091
		source .env
		set +a
	else
		echo "Missing .env in ${COMPOSE_PROJECT_DIR}" >&2
		exit 1
	fi

	BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/academy_dan}"
	COMPOSE_ARGS=(--env-file .env -f compose.yaml)

	: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
	: "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD is required}"
}

ensure_backup_dirs() {
	mkdir -p "${BACKUP_ROOT}/db" "${BACKUP_ROOT}/files"
	# Refuse to write backups into the public git tree by accident.
	case "${BACKUP_ROOT}" in
		*/academy_dan/backups|*/academy_dan/backups/)
			log "WARNING: BACKUP_ROOT is inside the repo (${BACKUP_ROOT}). Prefer /var/backups/academy_dan on servers."
			;;
	esac
}
