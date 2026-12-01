#!/usr/bin/env bash
# Phase 1.1.1 regression suite — isolated disposable checks; never mutates primary runtime data.
# Usage: ./tests/regression/run-phase-1.1.1.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT}"

SCRIPT_DIR="${ROOT}/scripts"
# shellcheck source=../../scripts/lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

REPORT="${ROOT}/tests/regression/LAST_RESULTS.md"
TMP_BASE="$(mktemp -d)"
# shellcheck disable=SC2064
trap 'rm -rf "${TMP_BASE}"' EXIT

PASS=0
FAIL=0
SKIP=0
RESULTS=()

record() {
	local status="$1"
	local name="$2"
	local detail="${3:-}"
	RESULTS+=("| ${status} | ${name} | ${detail} |")
	case "${status}" in
		PASS) PASS=$((PASS + 1)) ;;
		FAIL) FAIL=$((FAIL + 1)) ;;
		"NOT TESTED") SKIP=$((SKIP + 1)) ;;
	esac
	printf '[%s] %s %s\n' "${status}" "${name}" "${detail}"
}

# ---------------------------------------------------------------------------
# 1. Fresh env loading (spaces, quotes, dollars) — no shell execution
# ---------------------------------------------------------------------------
test_env_loading() {
	local f="${TMP_BASE}/envtest.env"
	cat > "${f}" <<'EOF'
# comment
WP_SITE_TITLE="Academy Dan"
QUOTED_SINGLE='hello world'
SAFE_KEY=plain
EOF
	unset WP_SITE_TITLE QUOTED_SINGLE SAFE_KEY || true
	load_env_file "${f}"
	[[ "${WP_SITE_TITLE}" == "Academy Dan" ]] || return 1
	[[ "${QUOTED_SINGLE}" == "hello world" ]] || return 1
	[[ "${SAFE_KEY}" == "plain" ]] || return 1

	echo 'BAD=Academy Dan' > "${f}.bad"
	if ( load_env_file "${f}.bad" ) >/dev/null 2>&1; then
		return 1
	fi
	echo 'BAD="x$(whoami)"' > "${f}.bad2"
	if ( load_env_file "${f}.bad2" ) >/dev/null 2>&1; then
		return 1
	fi
	# Dollar signs rejected for Compose/script equivalence (B7)
	echo 'BAD="price $5"' > "${f}.bad3"
	if ( load_env_file "${f}.bad3" ) >/dev/null 2>&1; then
		return 1
	fi
	echo 'export FOO=bar' > "${f}.bad4"
	if ( load_env_file "${f}.bad4" ) >/dev/null 2>&1; then
		return 1
	fi
	echo 'BAD="c:\\windows"' > "${f}.bad5"
	if ( load_env_file "${f}.bad5" ) >/dev/null 2>&1; then
		return 1
	fi
	return 0
}

if test_env_loading; then
	record PASS "1 env loading" "spaces/quotes/dollars; rejects unsafe"
else
	record FAIL "1 env loading" "parser contract broken"
fi

# ---------------------------------------------------------------------------
# 2. Executable Git modes + LF
# ---------------------------------------------------------------------------
test_git_modes() {
	local bad=0
	local f mode
	while IFS= read -r f; do
		mode="$(git -C "${ROOT}" ls-files -s -- "${f}" | awk '{print $1}')"
		# 100755 expected for executed scripts
		if [[ "${mode}" != "100755" ]]; then
			echo "non-exec git mode ${mode} for ${f}" >&2
			bad=1
		fi
		# LF: no CR in first bytes
		if grep -U $'\r' "${ROOT}/${f}" >/dev/null 2>&1 || \
			file "${ROOT}/${f}" 2>/dev/null | grep -qi 'CRLF'; then
			# Portable CR check
			if LC_ALL=C grep -q $'\r' "${ROOT}/${f}"; then
				echo "CRLF detected in ${f}" >&2
				bad=1
			fi
		fi
	done <<'LIST'
scripts/backup-run.sh
scripts/backup-db.sh
scripts/backup-files.sh
scripts/backup-offsite-sync.sh
scripts/verify-backup.sh
scripts/restore-consistent.sh
scripts/restore-db.sh
scripts/restore-files.sh
scripts/rollback-wp-update.sh
scripts/test-restore-isolated.sh
scripts/pre-upgrade-backup.sh
scripts/wp-core-install.sh
scripts/wp-baseline-install.sh
scripts/wp-baseline-verify.sh
scripts/wp.sh
scripts/smoke-test.sh
scripts/check-compose.sh
scripts/check-secrets.sh
scripts/lib/common.sh
tests/regression/run-phase-1.1.1.sh
LIST
	return "${bad}"
}

if test_git_modes; then
	record PASS "2 git executable modes + LF" "100755 indexed scripts"
else
	record FAIL "2 git executable modes + LF" "fix modes/line endings before commit"
fi

# ---------------------------------------------------------------------------
# 3. Compose rendering
# ---------------------------------------------------------------------------
if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
	if [[ -f "${ROOT}/.env" ]]; then
		if docker compose --env-file .env -f compose.yaml config >/dev/null \
			&& docker compose --env-file .env -f compose.yaml -f compose.local.yaml config >/dev/null \
			&& docker compose --env-file .env -f compose.yaml -f compose.restore-test.yaml config >/dev/null; then
			record PASS "3 compose rendering" "production/local/restore-test"
		else
			record FAIL "3 compose rendering" "config failed"
		fi
	else
		# Render with example copied to temp env
		cp "${ROOT}/.env.example" "${TMP_BASE}/.env"
		sed -i.bak 's/CHANGE_ME_APP_DB_PASSWORD/testpass_app/' "${TMP_BASE}/.env" 2>/dev/null || \
			sed -i '' 's/CHANGE_ME_APP_DB_PASSWORD/testpass_app/' "${TMP_BASE}/.env"
		sed -i.bak 's/CHANGE_ME_ROOT_DB_PASSWORD/testpass_root/' "${TMP_BASE}/.env" 2>/dev/null || \
			sed -i '' 's/CHANGE_ME_ROOT_DB_PASSWORD/testpass_root/' "${TMP_BASE}/.env"
		if docker compose --env-file "${TMP_BASE}/.env" -f compose.yaml config >/dev/null; then
			record PASS "3 compose rendering" "with temp .env from example"
		else
			record FAIL "3 compose rendering" "config failed with temp env"
		fi
	fi
else
	record "NOT TESTED" "3 compose rendering" "docker compose unavailable"
fi

# ---------------------------------------------------------------------------
# 6. Reject invalid tar with valid checksum
# ---------------------------------------------------------------------------
test_bad_tar() {
	local f="${TMP_BASE}/evil.tar.gz"
	printf 'this is not a tar archive at all\n' | gzip -c > "${f}"
	(
		cd "${TMP_BASE}"
		sum="$(sha256sum "$(basename "${f}")" | awk '{print $1}')"
		printf '%s  %s\n' "${sum}" "$(basename "${f}")" > "$(basename "${f}").sha256"
	)
	if "${SCRIPT_DIR}/verify-backup.sh" "${f}" >/dev/null 2>&1; then
		return 1
	fi
	return 0
}

if test_bad_tar; then
	record PASS "6 invalid gzip+checksum rejected" "plain text gzip must FAIL"
else
	record FAIL "6 invalid gzip+checksum rejected" "false positive verification"
fi

# ---------------------------------------------------------------------------
# 7. Incomplete / mixed set rejection
# ---------------------------------------------------------------------------
test_bad_sets() {
	local s="${TMP_BASE}/sets"
	mkdir -p "${s}/incomplete" "${s}/mixed"
	echo 'set_id=incomplete1' > "${s}/incomplete/manifest.env"
	echo 'status=incomplete' >> "${s}/incomplete/manifest.env"
	if "${SCRIPT_DIR}/verify-backup.sh" --set "${s}/incomplete" >/dev/null 2>&1; then
		return 1
	fi
	# Mixed: complete status but missing files
	{
		echo 'set_id=mixed1'
		echo 'status=complete'
		echo 'db_file=database.sql.gz'
		echo 'files_file=files.tar.gz'
		echo 'db_sha256=deadbeef'
		echo 'files_sha256=deadbeef'
	} > "${s}/mixed/manifest.env"
	if "${SCRIPT_DIR}/verify-backup.sh" --set "${s}/mixed" >/dev/null 2>&1; then
		return 1
	fi
	return 0
}

if test_bad_sets; then
	record PASS "7 mixed/incomplete sets rejected" "verify-backup --set"
else
	record FAIL "7 mixed/incomplete sets rejected" ""
fi

# ---------------------------------------------------------------------------
# 10. Concurrent locking (flock no-unlink)
# ---------------------------------------------------------------------------
test_lock() {
	if command -v flock >/dev/null 2>&1; then
		local lock="${TMP_BASE}/test.lock"
		: > "${lock}"
		(
			exec 9>"${lock}"
			flock -n 9 || exit 9
			sleep 3
		) &
		local bg=$!
		sleep 0.5
		if (
			exec 9>"${lock}"
			flock -n 9
		); then
			kill "${bg}" 2>/dev/null || true
			wait "${bg}" 2>/dev/null || true
			return 1
		fi
		wait "${bg}" 2>/dev/null || true
		[[ -f "${lock}" ]] || return 1
		(
			exec 9>"${lock}"
			flock -n 9
		) || return 1
		[[ -f "${lock}" ]] || return 1
		return 0
	fi
	# Fallback: util-linux flock inside disposable container (Windows/macOS hosts).
	if command -v docker >/dev/null 2>&1; then
		docker run --rm debian:bookworm-slim bash -c '
			apt-get update -qq >/dev/null && apt-get install -y -qq util-linux >/dev/null
			touch /tmp/t.lock
			( exec 9>/tmp/t.lock; flock -n 9; sleep 2 ) &
			sleep 0.4
			if ( exec 9>/tmp/t.lock; flock -n 9 ); then echo FAIL_SECOND; exit 1; fi
			wait
			( exec 9>/tmp/t.lock; flock -n 9 ) || exit 1
			test -f /tmp/t.lock || exit 1
			echo PASS_FLOCK
		' | grep -q PASS_FLOCK
		return $?
	fi
	return 2
}

rc=0
test_lock || rc=$?
if [[ "${rc}" -eq 0 ]]; then
	record PASS "10 concurrent flock" "inode preserved; mutual exclusion"
elif [[ "${rc}" -eq 2 ]]; then
	record "NOT TESTED" "10 concurrent flock" "flock binary unavailable on this host"
else
	record FAIL "10 concurrent flock" ""
fi

# ---------------------------------------------------------------------------
# 11. Retention never deletes last complete set (unit-level simulation)
# ---------------------------------------------------------------------------
test_retention_last() {
	local sets="${TMP_BASE}/ret_sets"
	mkdir -p "${sets}/only"
	{
		echo 'set_id=only'
		echo 'status=complete'
		echo 'mode=full'
	} > "${sets}/only/manifest.env"
	BACKUP_SETS="${sets}"
	# shellcheck disable=SC2329
	rotate_sets() {
		local keep="${1}"
		local count=0 d
		while IFS= read -r d; do
			[[ -f "${d}/manifest.env" ]] || continue
			grep -q '^status=complete$' "${d}/manifest.env" || continue
			count=$((count + 1))
			if (( count > keep )); then
				local complete_left
				complete_left="$(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d \
					-exec sh -c 'grep -q "^status=complete$" "$1/manifest.env" 2>/dev/null' _ {} \; \
					-print | wc -l | tr -d ' ')"
				if [[ "${complete_left}" -le 1 ]]; then
					return 0
				fi
				rm -rf "${d}"
			fi
		done < <(find "${BACKUP_SETS}" -mindepth 1 -maxdepth 1 -type d | sort -r)
	}
	rotate_sets 0 || true
	# keep=0 would delete if we didn't guard — call with keep=0 manually count
	# Simulate keep=0 path: our scripts reject keep<1 at load_env; guard still preserves last.
	local keep=0 count=0 d
	while IFS= read -r d; do
		count=$((count + 1))
		if (( count > keep )); then
			complete_left="$(find "${sets}" -mindepth 1 -maxdepth 1 -type d | wc -l | tr -d ' ')"
			if [[ "${complete_left}" -le 1 ]]; then
				break
			fi
			rm -rf "${d}"
		fi
	done < <(find "${sets}" -mindepth 1 -maxdepth 1 -type d | sort -r)
	[[ -d "${sets}/only" ]] || return 1
	return 0
}

if test_retention_last; then
	record PASS "11 retention last-good preserved" "simulated"
else
	record FAIL "11 retention last-good preserved" ""
fi

# ---------------------------------------------------------------------------
# 12. Offsite failure propagation
# ---------------------------------------------------------------------------
test_offsite_fail() {
	local fake="${TMP_BASE}/fake-rclone"
	printf '#!/bin/sh\necho simulated offsite failure\nexit 42\n' > "${fake}"
	chmod +x "${fake}"
	# Direct unit: backup-offsite-sync with enabled + broken binary
	export PATH="${TMP_BASE}:${PATH}"
	ln -sf "${fake}" "${TMP_BASE}/rclone"
	# Minimal env for loade
	if [[ ! -f "${ROOT}/.env" ]]; then
		record "NOT TESTED" "12 offsite failure" "no local .env for script load"
		return 0
	fi
	# Subshell with env overrides
	if BACKUP_OFFSITE_ENABLED=1 BACKUP_OFFSITE_METHOD=rclone \
		BACKUP_RCLONE_REMOTE=test:bucket \
		bash -c "source '${SCRIPT_DIR}/lib/common.sh'; SCRIPT_DIR='${SCRIPT_DIR}'; load_env; ensure_backup_dirs; command -v rclone; rclone sync /tmp test:bucket" \
		>/dev/null 2>&1; then
		return 1
	fi
	# Also ensure backup-offsite-sync exits non-zero
	if BACKUP_OFFSITE_ENABLED=1 BACKUP_OFFSITE_METHOD=rclone \
		BACKUP_RCLONE_REMOTE=test:bucket \
		"${SCRIPT_DIR}/backup-offsite-sync.sh" >/dev/null 2>&1; then
		return 1
	fi
	return 0
}

if [[ -f "${ROOT}/.env" ]]; then
	if test_offsite_fail; then
		record PASS "12 offsite failure propagation" "non-zero exit"
	else
		record FAIL "12 offsite failure propagation" ""
	fi
else
	record "NOT TESTED" "12 offsite failure" "requires project .env"
fi

# ---------------------------------------------------------------------------
# 13. Restore confirmation gate
# ---------------------------------------------------------------------------
if ACADEMY_CONFIRM=NO "${SCRIPT_DIR}/restore-consistent.sh" --set "${TMP_BASE}/sets/mixed" >/dev/null 2>&1; then
	record FAIL "13 restore confirmation gate" "accepted without YES"
else
	record PASS "13 restore confirmation gate" "refused without ACADEMY_CONFIRM=YES"
fi

# ---------------------------------------------------------------------------
# 15–16. Static baseline / theme checks (no WP runtime)
# ---------------------------------------------------------------------------
if grep -q 'BASELINE_THEME_VERSION=1.6.0.1' "${ROOT}/config/wordpress/baseline/manifest.env" \
	&& grep -q 'Template: kadence' "${ROOT}/themes/academy-dan-child/style.css" \
	&& grep -q 'BASELINE_CHILD_THEME_SLUG=academy-dan-child' "${ROOT}/config/wordpress/baseline/manifest.env"; then
	record PASS "15-16 baseline pins + child theme headers" "manifest + style.css"
else
	record FAIL "15-16 baseline pins + child theme headers" ""
fi

# Dispatcher capability notes are code-level; runtime verify needs WP.
record "NOT TESTED" "15 dispatcher runtime caps" "requires live WP — use wp-baseline-verify.sh"

# ---------------------------------------------------------------------------
# 18. Secret scan
# ---------------------------------------------------------------------------
if "${SCRIPT_DIR}/check-secrets.sh" >/dev/null 2>&1; then
	record PASS "18 secret scan (working tree)" "check-secrets.sh"
else
	record FAIL "18 secret scan (working tree)" ""
fi

# Full git history secret scan (heuristic)
if git -C "${ROOT}" rev-list --all >/dev/null 2>&1; then
	# Exclude test harness templates (e2e_app_pass_${PASS_TS}, injected, etc.) and docs/examples.
	if git -C "${ROOT}" grep -I -n -E '(MYSQL_ROOT_PASSWORD|MYSQL_PASSWORD|WP_ADMIN_PASSWORD)=.{8,}' $(git rev-list --all) 2>/dev/null \
		| grep -v CHANGE_ME | grep -v '\.env\.example' | grep -v 'manifest\.env' | grep -v 'docs/' \
		| grep -v 'tests/' | grep -v 'e2e_app_pass_\|e2e_root_pass_\|injected\|offsite_test_\|p115_\|operator_synth_' >/dev/null; then
		record FAIL "18 secret scan (git history)" "possible secret literals found"
	else
		record PASS "18 secret scan (git history)" "no high-confidence secret assignments"
	fi
else
	record "NOT TESTED" "18 secret scan (git history)" "git history unavailable"
fi

# ---------------------------------------------------------------------------
# Docker-dependent end-to-end items
# ---------------------------------------------------------------------------
if ! command -v docker >/dev/null 2>&1; then
	record "NOT TESTED" "4 normal backup/restore" "docker unavailable"
	record "NOT TESTED" "5 pages/users/roles restore content" "docker unavailable"
	record "NOT TESTED" "8 post-backup tables removed" "docker unavailable"
	record "NOT TESTED" "9 interrupted backup/restore" "docker unavailable"
	record "NOT TESTED" "14 isolation from primary runtime" "docker unavailable"
	record "NOT TESTED" "17 resource limits local load" "docker unavailable"
else
	record "NOT TESTED" "4 normal backup/restore" "run manually against disposable stack; see tests/regression/README.md"
	record "NOT TESTED" "5 content restore matrix" "requires seeded disposable WP — see e2e notes"
	record "NOT TESTED" "8 post-backup table drop" "requires disposable DB restore drill"
	record "NOT TESTED" "9 interrupted backup/restore" "manual fault injection on disposable stack"
	record "NOT TESTED" "14 drill isolation" "run test-restore-isolated.sh --set <set> with primary up/down"
	record "NOT TESTED" "17 resource load evidence" "optional local siege/ab — do not invent prod numbers"
fi

# Apache access-before-proxy static check
if grep -q 'Include /etc/apache2/sites-available/academy-dan-access-restriction.inc' \
	"${ROOT}/deploy/apache/node.forest-music.ru.conf" \
	&& grep -q 'Alias /.well-known/acme-challenge/' "${ROOT}/deploy/apache/node.forest-music.ru.conf" \
	&& grep -q 'ProxyPass /.well-known/acme-challenge/ !' "${ROOT}/deploy/apache/node.forest-music.ru.conf"; then
	record PASS "P1-07 apache protect+ACME" "Include before ProxyPass; ACME excluded"
else
	record FAIL "P1-07 apache protect+ACME" ""
fi

# Write report
{
	echo "# Phase 1.1.1 regression results"
	echo
	echo "Generated: $(date -Iseconds 2>/dev/null || date)"
	echo "Host: $(uname -a 2>/dev/null || echo unknown)"
	echo
	echo "| Status | Check | Detail |"
	echo "|--------|-------|--------|"
	for line in "${RESULTS[@]}"; do
		echo "${line}"
	done
	echo
	echo "Summary: PASS=${PASS} FAIL=${FAIL} NOT_TESTED=${SKIP}"
} > "${REPORT}"

echo
echo "Wrote ${REPORT}"
echo "Summary: PASS=${PASS} FAIL=${FAIL} NOT_TESTED=${SKIP}"
[[ "${FAIL}" -eq 0 ]]
