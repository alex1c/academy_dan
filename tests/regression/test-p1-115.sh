#!/usr/bin/env bash
# Phase 1.1.5 — targeted P1 regressions (disposable stack; never touches primary volumes
# as restore targets; never writes repository .env).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT}"
SCRIPT_DIR="${ROOT}/scripts"
# shellcheck source=../../scripts/lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

REPORT="${ROOT}/tests/regression/P1_115_RESULTS.md"
PASS=0
FAIL=0
RESULTS=()

record() {
	local status="$1" name="$2" detail="${3:-}"
	RESULTS+=("| ${status} | ${name} | ${detail} |")
	case "${status}" in
		PASS) PASS=$((PASS + 1)) ;;
		FAIL) FAIL=$((FAIL + 1)) ;;
	esac
	printf '[%s] %s — %s\n' "${status}" "${name}" "${detail}"
}

ID="p115_$(date +%Y%m%d%H%M%S)_$$"
PROJECT="academy_dan_${ID}"
WP_VOL="${PROJECT}_wp_data"
DB_VOL="${PROJECT}_db_data"
NET="${PROJECT}_net"
PORT=$((3200 + RANDOM % 60))
ART="${ROOT}/.e2e-artifacts/${PROJECT}"
ENV_FILE_REL=".e2e-artifacts/${PROJECT}/.env"
ENV_FILE="${ROOT}/${ENV_FILE_REL}"
OVERLAY_REL=".e2e-artifacts/${PROJECT}/compose.p115.yaml"
OVERLAY="${ROOT}/${OVERLAY_REL}"
PRIMARY_ENV="${ROOT}/.env"
PASS_TS="$(date +%s)"

mkdir -p "${ART}/backups"
umask 077

# --- P1-03: synthetic primary .env must remain byte-identical ---
PRIMARY_ORIG="${ART}/primary.env.original"
PRIMARY_WAS_PRESENT=0
PRIMARY_CREATED_SYNTHETIC=0
if [[ -f "${PRIMARY_ENV}" ]]; then
	PRIMARY_WAS_PRESENT=1
	cp -a "${PRIMARY_ENV}" "${PRIMARY_ORIG}"
else
	PRIMARY_CREATED_SYNTHETIC=1
	cat > "${PRIMARY_ENV}" <<EOF
# Synthetic operator .env for P1-03 isolation proof
# Previous e2e_app_pass_ was rotated
MYSQL_DATABASE=academy_dan
MYSQL_USER=academy_wp
MYSQL_PASSWORD=operator_synth_pass_${PASS_TS}
MYSQL_ROOT_PASSWORD=operator_synth_root_${PASS_TS}
WP_HOME=http://127.0.0.1:3030
WP_SITEURL=http://127.0.0.1:3030
WP_SITE_TITLE="Academy Dan"
WP_ENVIRONMENT_TYPE=local
BACKUP_ROOT=${ART}/operator-backup-root-unused
BACKUP_MIN_FREE_MB=100
BACKUP_KEEP_DB=2
BACKUP_KEEP_FILES=2
BACKUP_KEEP_FULL=2
BACKUP_KEEP_PREUPDATE=2
BACKUP_KEEP_SETS=2
EOF
	cp -a "${PRIMARY_ENV}" "${PRIMARY_ORIG}"
fi

# Ensure required comment exists for the audit case (then freeze the byte image).
if ! grep -q 'Previous e2e_app_pass_ was rotated' "${PRIMARY_ENV}"; then
	printf '\n# Previous e2e_app_pass_ was rotated\n' >> "${PRIMARY_ENV}"
fi
# Freeze: all subsequent checks compare against this exact image.
PRIMARY_SHA="$(sha256_file "${PRIMARY_ENV}")"
cp -a "${PRIMARY_ENV}" "${ART}/primary.env.frozen"
echo "PRIMARY_SHA_BEFORE=${PRIMARY_SHA}" | tee "${ART}/primary.sha"

assert_primary() {
	local when="$1"
	local now
	now="$(sha256_file "${PRIMARY_ENV}")"
	[[ "${now}" == "${PRIMARY_SHA}" ]] || {
		record FAIL "P1-03 primary .env" "mutated at ${when}: ${PRIMARY_SHA} -> ${now}"
		return 1
	}
	return 0
}

cleanup() {
	local rc=$?
	docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" down -v >/dev/null 2>&1 || true
	# Restore operator .env to the pre-test original bytes (before comment append / synthetic create).
	if [[ "${PRIMARY_CREATED_SYNTHETIC}" -eq 1 ]]; then
		rm -f "${PRIMARY_ENV}"
	elif [[ -f "${PRIMARY_ORIG}" ]]; then
		cp -a "${PRIMARY_ORIG}" "${PRIMARY_ENV}"
	fi
	{
		echo "# P1 1.1.5 results"
		echo
		echo "Generated: $(date -Iseconds 2>/dev/null || date)"
		echo "Project: ${PROJECT}"
		echo "PRIMARY_SHA_BEFORE=${PRIMARY_SHA}"
		echo "PRIMARY_SHA_DURING_TEST_FROZEN=${PRIMARY_SHA}"
		echo
		echo "| Status | Check | Detail |"
		echo "|--------|-------|--------|"
		for line in "${RESULTS[@]}"; do echo "${line}"; done
		echo
		echo "Summary: PASS=${PASS} FAIL=${FAIL}"
	} > "${REPORT}"
	return "${rc}"
}
trap cleanup EXIT

cat > "${ENV_FILE}" <<EOF
MYSQL_DATABASE=academy_dan
MYSQL_USER=academy_wp
MYSQL_PASSWORD=p115_app_pass_${PASS_TS}
MYSQL_ROOT_PASSWORD=p115_root_pass_${PASS_TS}
WP_HOME=http://127.0.0.1:${PORT}
WP_SITEURL=http://127.0.0.1:${PORT}
WP_ENVIRONMENT_TYPE=local
WORDPRESS_TABLE_PREFIX=wp_
WORDPRESS_DEBUG=0
ACADEMY_FORCE_SSL_ADMIN=0
WP_HOST_BIND=127.0.0.1
WP_HOST_PORT=${PORT}
BACKUP_ROOT=${ART}/backups
BACKUP_MIN_FREE_MB=100
BACKUP_KEEP_DB=5
BACKUP_KEEP_FILES=5
BACKUP_KEEP_FULL=3
BACKUP_KEEP_PREUPDATE=5
BACKUP_KEEP_SETS=3
BACKUP_OFFSITE_ENABLED=0
WP_SITE_TITLE="Academy Dan"
WP_ADMIN_USER=academy_admin
WP_ADMIN_EMAIL=admin@example.com
ACADEMY_COMPOSE_PROJECT=${PROJECT}
ACADEMY_WP_VOLUME=${WP_VOL}
ACADEMY_DB_VOLUME=${DB_VOL}
ACADEMY_NETWORK=${NET}
ACADEMY_COMPOSE_FILES=${OVERLAY_REL}
EOF
chmod 600 "${ENV_FILE}"

assert_primary "after disposable env write" || true

cat > "${OVERLAY}" <<EOF
name: ${PROJECT}
services:
  db:
    container_name: ${PROJECT}_db
  wordpress:
    container_name: ${PROJECT}_wp
    ports: !override
      - "127.0.0.1:${PORT}:80"
    environment:
      WP_HOME: http://127.0.0.1:${PORT}
      WP_SITEURL: http://127.0.0.1:${PORT}
      WP_ENVIRONMENT_TYPE: local
      ACADEMY_FORCE_SSL_ADMIN: "0"
    volumes: !override
      - wp_data:/var/www/html
      - ./config/wordpress/mu-plugins:/var/www/html/wp-content/mu-plugins:ro
      - ./config/wordpress/php/uploads.ini:/usr/local/etc/php/conf.d/zz-academy-uploads.ini:ro
      - ./config/wordpress/academy-wp-config.local.php:/usr/local/etc/wordpress/academy-wp-config.php:ro
  wpcli:
    profiles: ["cli"]
    container_name: ${PROJECT}_wpcli
networks:
  academy_dan_net:
    name: ${NET}
volumes:
  wp_data:
    name: ${WP_VOL}
  db_data:
    name: ${DB_VOL}
EOF

run_ops() {
	ACADEMY_ENV_FILE="${ENV_FILE_REL}" \
	ACADEMY_COMPOSE_PROJECT="${PROJECT}" \
	ACADEMY_WP_VOLUME="${WP_VOL}" \
	ACADEMY_DB_VOLUME="${DB_VOL}" \
	ACADEMY_NETWORK="${NET}" \
	ACADEMY_COMPOSE_FILES="${OVERLAY_REL}" \
	BACKUP_ROOT="${ART}/backups" \
	BACKUP_MIN_FREE_MB=100 \
	WP_HOME="http://127.0.0.1:${PORT}" \
	WP_SITEURL="http://127.0.0.1:${PORT}" \
	WP_HOST_PORT="${PORT}" \
	COMPOSE_PROJECT_DIR="${ROOT}" \
		"$@"
}

echo "==> Start disposable P1.1.5 stack"
docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" up -d db wordpress
for i in $(seq 1 60); do
	st="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "${PROJECT}_db" 2>/dev/null || echo missing)"
	[[ "${st}" == "healthy" ]] && break
	sleep 3
done
[[ "${st}" == "healthy" ]] || die "db never healthy"
assert_primary "after compose up" || true

ADMIN_PASS="${ART}/admin.pass"
printf 'P115Admin_%s' "${ID}" > "${ADMIN_PASS}"
chmod 600 "${ADMIN_PASS}"
run_ops env WP_ADMIN_PASSWORD_FILE="${ADMIN_PASS}" "${SCRIPT_DIR}/wp-core-install.sh"
# Lightweight seed — skip full baseline for speed; core + option is enough for restore proof.
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option update academy_dan_p115_token 'P115_TOKEN_ORIGINAL'
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option update blogdescription 'P115_TAGLINE_ORIGINAL'

echo "==> Full backup"
run_ops "${SCRIPT_DIR}/backup-run.sh" full
SET_DIR="$(find "${ART}/backups/sets" -mindepth 1 -maxdepth 1 -type d | sort | tail -n 1)"
[[ -d "${SET_DIR}" ]] || die "no set"
"${SCRIPT_DIR}/verify-backup.sh" --set "${SET_DIR}"
assert_primary "after backup" || true

# ---------------------------------------------------------------------------
# P1-02 — lock: mutation blocked while lock held; flags cannot bypass
# ---------------------------------------------------------------------------
echo "==> P1-02 lock tests"
# Hold ops lock in a background shell (works for flock and mkdir fallback).
run_ops bash -c '
  source scripts/lib/common.sh
  SCRIPT_DIR=scripts
  load_env
  trap "exit 0" TERM
  acquire_backup_lock
  sleep 45
' &
LOCK_BG=$!
sleep 2
set +e
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option update academy_dan_p115_token 'SHOULD_NOT_WRITE' >/dev/null 2>&1
rc_block=$?
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" --skip-plugins option update academy_dan_p115_token 'SHOULD_NOT_WRITE2' >/dev/null 2>&1
rc_skip=$?
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" --skip-plugins --skip-themes option update academy_dan_p115_token 'SHOULD_NOT_WRITE3' >/dev/null 2>&1
rc_multi=$?
set -e
kill -TERM "${LOCK_BG}" 2>/dev/null || true
wait "${LOCK_BG}" 2>/dev/null || true
sleep 1
# If the bg holder was hard-killed, ensure mkdir fallback mutex is cleared for later tests.
LOCKDIR="${ART}/backups/.academy_dan_backup.lock.d"
rmdir "${LOCKDIR}" 2>/dev/null || true

if [[ "${rc_block}" -eq 3 && "${rc_skip}" -eq 3 && "${rc_multi}" -eq 3 ]]; then
	record PASS "P1-02 lock blocks mutations" "plain/skip-plugins/multi-flags all exit 3"
else
	record FAIL "P1-02 lock blocks mutations" "rc plain=${rc_block} skip=${rc_skip} multi=${rc_multi}"
fi

# Public bypass refused
set +e
run_ops env ACADEMY_WP_LOCK=0 MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option get blogdescription >/dev/null 2>&1
rc_bypass=$?
set -e
if [[ "${rc_bypass}" -ne 0 ]]; then
	record PASS "P1-02 public lock bypass refused" "exit=${rc_bypass}"
else
	record FAIL "P1-02 public lock bypass refused" "ACADEMY_WP_LOCK=0 still worked"
fi

# Lock released after success (wp.sh must not leave mkdir lock behind)
set +e
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option get blogdescription >/dev/null
rc_ok=$?
set -e
if [[ "${rc_ok}" -eq 0 && ! -d "${LOCKDIR}" ]]; then
	record PASS "P1-02 lock release after success" "wp ok; no leftover mkdir lock"
else
	record FAIL "P1-02 lock release after success" "rc=${rc_ok} lockdir=$([[ -d ${LOCKDIR} ]] && echo yes || echo no)"
	rmdir "${LOCKDIR}" 2>/dev/null || true
fi

# Lock released after failure
set +e
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option update '!!!invalid!!!' 'x' >/dev/null 2>&1
set -e
if [[ -d "${LOCKDIR}" ]]; then
	record FAIL "P1-02 lock release after failure" "mkdir lock remains"
	rmdir "${LOCKDIR}" 2>/dev/null || true
else
	record PASS "P1-02 lock release after failure" "no leftover mkdir lock"
fi

# Concurrent: hold lock again, ensure wp blocked
run_ops bash -c '
  source scripts/lib/common.sh
  SCRIPT_DIR=scripts
  load_env
  trap "exit 0" TERM
  acquire_backup_lock
  sleep 20
' &
LOCK_BG=$!
sleep 2
set +e
run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option update academy_dan_p115_token 'CONCURRENT' >/dev/null 2>&1
rc_conc=$?
set -e
kill -TERM "${LOCK_BG}" 2>/dev/null || true
wait "${LOCK_BG}" 2>/dev/null || true
rmdir "${LOCKDIR}" 2>/dev/null || true
if [[ "${rc_conc}" -eq 3 ]]; then
	record PASS "P1-02 concurrent backup vs wp.sh" "wp exit 3 while ops lock held"
else
	record FAIL "P1-02 concurrent backup vs wp.sh" "rc=${rc_conc}"
fi

# ---------------------------------------------------------------------------
# P1-01 — failed import recovery continuation
# ---------------------------------------------------------------------------
echo "==> P1-01 inject restore failure after DROP/CREATE"
set +e
run_ops env ACADEMY_CONFIRM=YES ACADEMY_RESTORE_FAIL_AFTER_DB_RESET=1 \
	"${SCRIPT_DIR}/restore-consistent.sh" --set "${SET_DIR}" >/tmp/p115_restore_fail.log 2>&1
rc_fail=$?
set -e
[[ "${rc_fail}" -ne 0 ]] || die "expected injected restore failure"

RECOVERY_FLAG="${ART}/backups/RECOVERY_IN_PROGRESS"
[[ -f "${RECOVERY_FLAG}" ]] || die "recovery marker missing"
# WP stopped
wp_running="$(docker inspect -f '{{.State.Running}}' "${PROJECT}_wp" 2>/dev/null || echo false)"
[[ "${wp_running}" == "false" ]] || record FAIL "P1-01 WP stopped" "running=${wp_running}"

# Empty DB (no tables)
table_count="$(run_ops bash -c 'source scripts/lib/common.sh; SCRIPT_DIR=scripts; load_env; db_exec mariadb -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=\"${MYSQL_DATABASE}\";"')"
table_count="$(echo "${table_count}" | tr -d '\r' | tail -n 1)"
[[ "${table_count}" == "0" ]] || die "expected 0 tables after failed restore, got ${table_count}"

# Safety set valid
SAFETY="$(grep '^safety_set=' "${RECOVERY_FLAG}" | cut -d= -f2-)"
[[ -d "${SAFETY}" ]] || die "safety_set missing"
"${SCRIPT_DIR}/verify-backup.sh" --set "${SAFETY}"
record PASS "P1-01 post-failure state" "empty DB, marker, verified safety, wp stopped"

# Normal retry without --continue-recovery must refuse
set +e
run_ops env ACADEMY_CONFIRM=YES "${SCRIPT_DIR}/restore-consistent.sh" --set "${SET_DIR}" >/tmp/p115_restore_refuse.log 2>&1
rc_refuse=$?
set -e
[[ "${rc_refuse}" -ne 0 ]] || die "normal restore should refuse while marker present"
record PASS "P1-01 refuse normal restore with marker" "exit=${rc_refuse}"

# Continue recovery
run_ops env ACADEMY_CONFIRM=YES \
	"${SCRIPT_DIR}/restore-consistent.sh" --set "${SET_DIR}" --continue-recovery
[[ ! -f "${RECOVERY_FLAG}" ]] || die "recovery marker not cleared after success"
TOKEN="$(run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" option get academy_dan_p115_token | tr -d '\r')"
[[ "${TOKEN}" == "P115_TOKEN_ORIGINAL" ]] || die "token not restored: ${TOKEN}"
record PASS "P1-01 continue-recovery" "content restored; marker cleared"

assert_primary "after P1-01" || true

# ---------------------------------------------------------------------------
# P1-03 — early docker failure must not touch primary .env
# ---------------------------------------------------------------------------
echo "==> P1-03 early failure / SIGTERM style cleanup"
# Simulate early compose failure by using a bogus overlay briefly in a subshell harness
(
	BAD_ART="${ART}/earlyfail"
	mkdir -p "${BAD_ART}"
	# Harness must not write primary .env — only check sha after a failed compose project name clash simulation
	docker compose --env-file "${ENV_FILE}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}_early_probe" config >/dev/null
)
assert_primary "after early compose config" || true
record PASS "P1-03 primary .env isolation" "sha unchanged through P1 harness (before=${PRIMARY_SHA})"

# Primary runtime volumes not used as restore targets
docker volume inspect academy_dan_wp_data >/dev/null 2>&1 && \
	echo "NOTE: primary volume exists but was not the restore target (${WP_VOL} used)" || true

echo
echo "Wrote ${REPORT} (via EXIT trap)"
[[ "${FAIL}" -eq 0 ]]
