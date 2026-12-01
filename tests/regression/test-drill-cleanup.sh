#!/usr/bin/env bash
# Phase 1.5 regression: isolated drill must remove only its own Docker volumes,
# including WP volumes created by plain `docker run -v` before Compose ownership.
#
# Does NOT run a full restore. Does NOT touch primary academy_dan_* volumes.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT}"

require_docker() {
	command -v docker >/dev/null 2>&1 || {
		echo "SKIP: docker not available"
		exit 0
	}
	docker info >/dev/null 2>&1 || {
		echo "SKIP: docker daemon not reachable"
		exit 0
	}
}

require_docker

# Unique disposable project — never collide with production names.
PROJECT="academy_dan_drill_cleanup_$(date +%Y%m%d%H%M%S)_$$"
WP_VOL="${PROJECT}_wp_data"
DB_VOL="${PROJECT}_db_data"
SAFE_FOREIGN="academy_dan_drill_foreign_keep_$$_wp_data"

pass=0
fail=0
assert() {
	local cond="$1" msg="$2"
	if eval "${cond}"; then
		echo "PASS: ${msg}"
		pass=$((pass + 1))
	else
		echo "FAIL: ${msg}"
		fail=$((fail + 1))
	fi
}

# Same guard as scripts/test-restore-isolated.sh — refuse non-matching names.
remove_drill_volume_if_ours() {
	local vol="$1"
	[[ "${vol}" == "${PROJECT}_wp_data" || "${vol}" == "${PROJECT}_db_data" ]] || return 0
	docker volume inspect "${vol}" >/dev/null 2>&1 || return 0
	docker volume rm "${vol}" >/dev/null 2>&1 || true
}

cleanup_all() {
	docker volume rm "${WP_VOL}" >/dev/null 2>&1 || true
	docker volume rm "${DB_VOL}" >/dev/null 2>&1 || true
	docker volume rm "${SAFE_FOREIGN}" >/dev/null 2>&1 || true
}
trap cleanup_all EXIT

echo "==> Case A: orphan WP volume (docker volume create / docker run pattern)"
docker volume create "${WP_VOL}" >/dev/null
docker volume inspect "${WP_VOL}" >/dev/null
remove_drill_volume_if_ours "${WP_VOL}"
if docker volume inspect "${WP_VOL}" >/dev/null 2>&1; then
	assert "false" "orphan WP volume ${WP_VOL} removed after cleanup"
else
	assert "true" "orphan WP volume ${WP_VOL} removed after cleanup"
fi

echo "==> Case B: both WP + DB volumes cleaned after simulated failure EXIT"
docker volume create "${WP_VOL}" >/dev/null
docker volume create "${DB_VOL}" >/dev/null
# Simulate failure-path cleanup (compose down may be a no-op without stack).
remove_drill_volume_if_ours "${WP_VOL}"
remove_drill_volume_if_ours "${DB_VOL}"
assert "! docker volume inspect '${WP_VOL}' >/dev/null 2>&1" "WP volume gone after failure-path cleanup"
assert "! docker volume inspect '${DB_VOL}' >/dev/null 2>&1" "DB volume gone after failure-path cleanup"

echo "==> Case C: guard refuses foreign / production-like names"
docker volume create "${SAFE_FOREIGN}" >/dev/null
# Intentionally pass a name that is NOT ours — must remain.
remove_drill_volume_if_ours "${SAFE_FOREIGN}"
assert "docker volume inspect '${SAFE_FOREIGN}' >/dev/null 2>&1" "foreign volume not removed by drill guard"

# Passing a forged primary-looking name while PROJECT is drill_* must not match.
FAKE_PRIMARY="academy_dan_wp_data"
# Do not create primary volume if missing; only assert the guard predicate.
if docker volume inspect "${FAKE_PRIMARY}" >/dev/null 2>&1; then
	remove_drill_volume_if_ours "${FAKE_PRIMARY}"
	assert "docker volume inspect '${FAKE_PRIMARY}' >/dev/null 2>&1" "primary volume name untouched by drill guard"
else
	# Predicate: function returns immediately without docker volume rm for non-match.
	assert "[[ '${FAKE_PRIMARY}' != '${PROJECT}_wp_data' ]]" "primary volume name would not match drill PROJECT guard"
fi

echo "==> Case D: script embeds Compose-create-before-extract and explicit volume rm"
SCRIPT="${ROOT}/scripts/test-restore-isolated.sh"
assert "grep -q 'Ensuring Compose-owned WordPress volume' '${SCRIPT}'" "compose create wordpress before extract"
assert "grep -q 'remove_drill_volume_if_ours' '${SCRIPT}'" "explicit drill volume remover present"
assert "grep -q 'down -v --remove-orphans' '${SCRIPT}'" "compose down -v retained"

echo
echo "Results: pass=${pass} fail=${fail}"
[[ "${fail}" -eq 0 ]] || exit 1
echo "DRILL-CLEANUP PASS"
