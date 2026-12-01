#!/usr/bin/env bash
# Stage C — Mandatory seeded disposable E2E using repository scripts only.
# Creates academy_dan_e2e_* project/volumes; never mutates primary academy_dan_* data.
# NEVER writes, renames, replaces, or deletes the repository primary .env.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT}"

SCRIPT_DIR="${ROOT}/scripts"
# shellcheck source=../../scripts/lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

E2E_ID="e2e_$(date +%Y%m%d%H%M%S)_$$"
PROJECT="academy_dan_${E2E_ID}"
WP_VOL="${PROJECT}_wp_data"
DB_VOL="${PROJECT}_db_data"
NET="${PROJECT}_net"
PORT=$((3100 + RANDOM % 80))
BACKUP_ROOT_E2E="${ROOT}/.e2e-artifacts/${PROJECT}"
EVIDENCE="${BACKUP_ROOT_E2E}/EVIDENCE.md"
# Relative overlay path — Docker Compose on Windows cannot consume /d/... Git Bash paths.
OVERLAY_REL=".e2e-artifacts/${PROJECT}/compose.e2e.yaml"
OVERLAY="${ROOT}/${OVERLAY_REL}"
# Relative env path for Docker Compose on Windows (avoid /d/... Git Bash paths).
ENV_FILE_REL=".e2e-artifacts/${PROJECT}/.env"
ENV_FILE="${ROOT}/${ENV_FILE_REL}"
PASS_TS="$(date +%s)"
PRIMARY_ENV="${ROOT}/.env"

mkdir -p "${BACKUP_ROOT_E2E}/backups"
umask 077

PRIMARY_ENV_SHA_BEFORE=""
if [[ -f "${PRIMARY_ENV}" ]]; then
	PRIMARY_ENV_SHA_BEFORE="$(sha256_file "${PRIMARY_ENV}")"
	echo "PRIMARY_ENV_SHA_BEFORE=${PRIMARY_ENV_SHA_BEFORE}" > "${BACKUP_ROOT_E2E}/primary.env.sha"
fi

assert_primary_env_unchanged() {
	local when="$1"
	if [[ ! -f "${PRIMARY_ENV}" ]]; then
		[[ -z "${PRIMARY_ENV_SHA_BEFORE}" ]] && return 0
		die "primary .env disappeared during E2E (${when})"
	fi
	local now
	now="$(sha256_file "${PRIMARY_ENV}")"
	[[ "${now}" == "${PRIMARY_ENV_SHA_BEFORE}" ]] || \
		die "primary .env mutated during E2E (${when}): before=${PRIMARY_ENV_SHA_BEFORE} after=${now}"
}

cleanup() {
	local rc=$?
	echo "E2E cleanup rc=${rc} project=${PROJECT}" >> "${EVIDENCE}" 2>/dev/null || true
	if [[ "${E2E_KEEP:-0}" != "1" ]]; then
		docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" down -v >/dev/null 2>&1 || true
	fi
	# Never restore/replace primary .env — only verify byte-identity.
	if [[ -n "${PRIMARY_ENV_SHA_BEFORE}" ]]; then
		assert_primary_env_unchanged "cleanup" || true
		local after
		after="$(sha256_file "${PRIMARY_ENV}" 2>/dev/null || echo missing)"
		echo "PRIMARY_ENV_SHA_AFTER=${after}" >> "${BACKUP_ROOT_E2E}/primary.env.sha" 2>/dev/null || true
	fi
	return "${rc}"
}
trap cleanup EXIT

{
	echo "# Disposable E2E evidence — ${PROJECT}"
	echo
	echo "Started: $(date -Iseconds 2>/dev/null || date)"
	echo "Port: ${PORT}"
	echo "WP volume: ${WP_VOL}"
	echo "DB volume: ${DB_VOL}"
	echo "ACADEMY_ENV_FILE=${ENV_FILE}"
	echo "PRIMARY_ENV_SHA_BEFORE=${PRIMARY_ENV_SHA_BEFORE:-none}"
} > "${EVIDENCE}"

# Dedicated disposable env — never copied over repository .env.
cat > "${ENV_FILE}" <<EOF
MYSQL_DATABASE=academy_dan
MYSQL_USER=academy_wp
MYSQL_PASSWORD=e2e_app_pass_${PASS_TS}
MYSQL_ROOT_PASSWORD=e2e_root_pass_${PASS_TS}
WP_HOME=http://127.0.0.1:${PORT}
WP_SITEURL=http://127.0.0.1:${PORT}
WP_ENVIRONMENT_TYPE=local
WORDPRESS_TABLE_PREFIX=wp_
WORDPRESS_DEBUG=0
ACADEMY_FORCE_SSL_ADMIN=0
WP_HOST_BIND=127.0.0.1
WP_HOST_PORT=${PORT}
BACKUP_ROOT=${BACKUP_ROOT_E2E}/backups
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
RESTORE_TEST_HOST_PORT=$((PORT + 1))
ACADEMY_COMPOSE_PROJECT=${PROJECT}
ACADEMY_WP_VOLUME=${WP_VOL}
ACADEMY_DB_VOLUME=${DB_VOL}
ACADEMY_NETWORK=${NET}
ACADEMY_COMPOSE_FILES=${OVERLAY_REL}
EOF
chmod 600 "${ENV_FILE}"

assert_primary_env_unchanged "after writing disposable env"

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
      - ./config/wordpress/php/zzzz-academy-mpm.ini:/usr/local/etc/php/conf.d/zzzz-academy-mpm.ini:ro
      - ./config/wordpress/apache/zzzz-academy-mpm.conf:/etc/apache2/conf-enabled/zzzz-academy-mpm.conf:ro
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

export ACADEMY_ENV_FILE="${ENV_FILE_REL}"
export ACADEMY_COMPOSE_PROJECT="${PROJECT}"
export ACADEMY_WP_VOLUME="${WP_VOL}"
export ACADEMY_DB_VOLUME="${DB_VOL}"
export ACADEMY_NETWORK="${NET}"
export ACADEMY_COMPOSE_FILES="${OVERLAY_REL}"
export BACKUP_ROOT="${BACKUP_ROOT_E2E}/backups"
export BACKUP_MIN_FREE_MB=100
export WP_HOME="http://127.0.0.1:${PORT}"
export WP_SITEURL="http://127.0.0.1:${PORT}"
export WP_HOST_PORT="${PORT}"
export COMPOSE_PROJECT_DIR="${ROOT}"

run_ops() {
	# Child scripts load ACADEMY_ENV_FILE only — never the primary .env.
	ACADEMY_ENV_FILE="${ENV_FILE_REL}" \
	ACADEMY_COMPOSE_PROJECT="${PROJECT}" \
	ACADEMY_WP_VOLUME="${WP_VOL}" \
	ACADEMY_DB_VOLUME="${DB_VOL}" \
	ACADEMY_NETWORK="${NET}" \
	ACADEMY_COMPOSE_FILES="${OVERLAY_REL}" \
	BACKUP_ROOT="${BACKUP_ROOT}" \
	BACKUP_MIN_FREE_MB=100 \
	WP_HOME="${WP_HOME}" \
	WP_SITEURL="${WP_SITEURL}" \
	WP_HOST_PORT="${PORT}" \
	COMPOSE_PROJECT_DIR="${ROOT}" \
		"$@"
}

echo "==> 1) Start disposable stack"
docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" up -d db wordpress
assert_primary_env_unchanged "after compose up"
for i in $(seq 1 60); do
	st="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "${PROJECT}_db" 2>/dev/null || echo missing)"
	echo "  db=${st}"
	[[ "${st}" == "healthy" ]] && break
	sleep 3
done
[[ "${st}" == "healthy" ]] || die "db never healthy"

ADMIN_PASS_FILE="${BACKUP_ROOT_E2E}/admin.pass"
printf 'E2eAdminPass_%s' "${E2E_ID}" > "${ADMIN_PASS_FILE}"
chmod 600 "${ADMIN_PASS_FILE}"

echo "==> 1b) wp-core-install + baseline (twice for idempotency)"
run_ops env WP_ADMIN_PASSWORD_FILE="${ADMIN_PASS_FILE}" "${SCRIPT_DIR}/wp-core-install.sh"
assert_primary_env_unchanged "after core install"
run_ops "${SCRIPT_DIR}/wp-baseline-install.sh"
run_ops "${SCRIPT_DIR}/wp-baseline-install.sh"
assert_primary_env_unchanged "after baseline"

echo "==> 2) Verify dispatcher and theme"
run_ops "${SCRIPT_DIR}/wp-baseline-verify.sh" | tee -a "${EVIDENCE}"

wp_e2e() {
	# Public wp.sh always takes the ops lock (no ACADEMY_WP_LOCK=0 bypass).
	run_ops env MSYS_NO_PATHCONV=1 "${SCRIPT_DIR}/wp.sh" "$@"
}

# After heavy baseline installs, MariaDB can briefly refuse connections — wait it out.
wait_wp_db_ready() {
	local i st
	for i in $(seq 1 40); do
		st="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "${PROJECT}_db" 2>/dev/null || echo missing)"
		if [[ "${st}" == "healthy" ]] && wp_e2e core is-installed >/dev/null 2>&1; then
			echo "  wp/db ready (try=${i})"
			return 0
		fi
		echo "  waiting wp/db (db=${st}, try=${i})"
		sleep 3
	done
	die "WordPress/DB not ready for seeding"
}

echo "==> Seed fixtures"
wait_wp_db_ready
PAGE_ID="$(wp_e2e post create --post_type=page --post_title='E2E Seed Page' --post_status=publish --post_content='ACADEMY_DAN_E2E_PAGE_TOKEN_42' --porcelain | tr -d '\r' | tail -n 1)"
wp_e2e user create e2e_dispatcher dispatcher@example.com --role=dispatcher --user_pass=DispatcherPass123 --display_name='E2E Dispatcher' >/dev/null 2>&1 || true
wp_e2e option update academy_dan_e2e_setting 'ACADEMY_DAN_E2E_OPTION_99'
wp_e2e option update academy_dan_e2e_plugin_flag 'PLUGIN_FLAG_7'

# Use .txt — WordPress rejects arbitrary .bin uploads by default.
MEDIA_FILE="${BACKUP_ROOT_E2E}/seed-media.txt"
printf 'ACADEMY_DAN_E2E_MEDIA_BYTES_v1' > "${MEDIA_FILE}"
MEDIA_SHA="$(sha256_file "${MEDIA_FILE}")"
MSYS_NO_PATHCONV=1 docker run --rm \
	-v "${WP_VOL}:/var/www/html" \
	-v "$(docker_host_path "${MEDIA_FILE}"):/tmp/seed-media.txt:ro" \
	alpine:3.20 \
	sh -c 'mkdir -p /var/www/html/wp-content/uploads/e2e && cp /tmp/seed-media.txt /var/www/html/wp-content/uploads/e2e/seed-media.txt && chown -R 33:33 /var/www/html/wp-content/uploads/e2e'
MEDIA_ID="$(wp_e2e media import /var/www/html/wp-content/uploads/e2e/seed-media.txt --porcelain | tr -d '\r' | tail -n 1)"
echo "PAGE_ID=${PAGE_ID} MEDIA_ID=${MEDIA_ID} MEDIA_SHA=${MEDIA_SHA}" | tee -a "${EVIDENCE}"
[[ -n "${PAGE_ID}" && "${PAGE_ID}" =~ ^[0-9]+$ ]] || die "failed to create seed page"
[[ -n "${MEDIA_ID}" && "${MEDIA_ID}" =~ ^[0-9]+$ ]] || die "failed to import seed media"
assert_primary_env_unchanged "after seed"

echo "==> 3-4) Full backup + verify"
T0="$(date +%s)"
run_ops "${SCRIPT_DIR}/backup-run.sh" full | tee "${BACKUP_ROOT_E2E}/backup-full.log"
T1="$(date +%s)"
echo "BACKUP_DURATION_SEC=$((T1 - T0))" | tee -a "${EVIDENCE}"

SET_DIR="$(find "${BACKUP_ROOT}/sets" -mindepth 1 -maxdepth 1 -type d | sort | tail -n 1)"
[[ -n "${SET_DIR}" && -d "${SET_DIR}" ]] || die "no backup set published"
"${SCRIPT_DIR}/verify-backup.sh" --set "${SET_DIR}" | tee -a "${EVIDENCE}"
echo "SET_DIR=${SET_DIR}" | tee -a "${EVIDENCE}"

grep -E 'Quiescing|duration_sec|Resuming' "${BACKUP_ROOT_E2E}/backup-full.log" | tee -a "${EVIDENCE}" || true

echo "==> 5-6) Mutate fixtures + extra table"
wp_e2e post update "${PAGE_ID}" --post_content='MUTATED_CONTENT_SHOULD_DISAPPEAR' >/dev/null
wp_e2e post delete "${PAGE_ID}" --force >/dev/null
wp_e2e option update academy_dan_e2e_setting 'MUTATED_OPTION' >/dev/null
run_ops bash -c 'source scripts/lib/common.sh; SCRIPT_DIR=scripts; load_env; db_exec mariadb -u root "${MYSQL_DATABASE}" -e "CREATE TABLE e2e_post_backup_table (id INT PRIMARY KEY, note VARCHAR(64)); INSERT INTO e2e_post_backup_table VALUES (1,\"should_vanish\");"'

echo "==> 7) Restore using restore-consistent.sh"
T2="$(date +%s)"
run_ops env ACADEMY_CONFIRM=YES "${SCRIPT_DIR}/restore-consistent.sh" --set "${SET_DIR}" | tee "${BACKUP_ROOT_E2E}/restore.log"
T3="$(date +%s)"
echo "RESTORE_DURATION_SEC=$((T3 - T2))" | tee -a "${EVIDENCE}"
assert_primary_env_unchanged "after restore"

echo "==> 8-13) Verify restored state"
CONTENT="$(wp_e2e post get "${PAGE_ID}" --field=post_content | tr -d '\r')"
echo "restored content: ${CONTENT}" | tee -a "${EVIDENCE}"
[[ "${CONTENT}" == *"ACADEMY_DAN_E2E_PAGE_TOKEN_42"* ]] || die "page content not restored"
OPT="$(wp_e2e option get academy_dan_e2e_setting | tr -d '\r')"
[[ "${OPT}" == "ACADEMY_DAN_E2E_OPTION_99" ]] || die "option not restored: ${OPT}"
FLAG="$(wp_e2e option get academy_dan_e2e_plugin_flag | tr -d '\r')"
[[ "${FLAG}" == "PLUGIN_FLAG_7" ]] || die "plugin flag not restored: ${FLAG}"

if run_ops bash -c 'source scripts/lib/common.sh; SCRIPT_DIR=scripts; load_env; db_exec mariadb -u root "${MYSQL_DATABASE}" -N -e "SHOW TABLES LIKE '\''e2e_post_backup_table'\'';"' | grep -q e2e_post_backup_table; then
	die "post-backup table still present"
fi
echo "PASS: post-backup table removed" | tee -a "${EVIDENCE}"

MSYS_NO_PATHCONV=1 docker run --rm -v "${WP_VOL}:/var/www/html:ro" alpine:3.20 \
	sh -c 'sha256sum /var/www/html/wp-content/uploads/e2e/seed-media.txt' | tee "${BACKUP_ROOT_E2E}/media.sha"
grep -q "${MEDIA_SHA}" "${BACKUP_ROOT_E2E}/media.sha" || die "media sha mismatch"
echo "PASS: media sha ${MEDIA_SHA}" | tee -a "${EVIDENCE}"

run_ops "${SCRIPT_DIR}/wp-baseline-verify.sh" | tee -a "${EVIDENCE}"

HTTP_BODY="$(curl -s "http://127.0.0.1:${PORT}/?page_id=${PAGE_ID}" || true)"
echo "${HTTP_BODY}" | grep -q 'ACADEMY_DAN_E2E_PAGE_TOKEN_42' || die "frontend missing seed token"
echo "PASS: frontend content" | tee -a "${EVIDENCE}"

DISP="$(wp_e2e user list --role=dispatcher --field=user_login | tr -d '\r')"
echo "dispatcher users: ${DISP}" | tee -a "${EVIDENCE}"
echo "${DISP}" | grep -q e2e_dispatcher || die "dispatcher user missing after restore"

echo "==> 14) Isolated restore drill"
docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" stop wordpress >/dev/null 2>&1 || true
run_ops env RESTORE_TEST_HOST_PORT=$((PORT + 1)) "${SCRIPT_DIR}/test-restore-isolated.sh" --set "${SET_DIR}" | tee -a "${EVIDENCE}"
docker compose --env-file "${ENV_FILE_REL}" -f compose.yaml -f "${OVERLAY_REL}" -p "${PROJECT}" start wordpress >/dev/null 2>&1 || true
wait_wp_db_ready
assert_primary_env_unchanged "after drill"

echo "==> 15) Confirm disposable isolation"
docker volume inspect "${WP_VOL}" >/dev/null
echo "PASS: used disposable volume ${WP_VOL}" | tee -a "${EVIDENCE}"
assert_primary_env_unchanged "final"
echo "PRIMARY_ENV_SHA_BEFORE=${PRIMARY_ENV_SHA_BEFORE}" | tee -a "${EVIDENCE}"
echo "PRIMARY_ENV_SHA_AFTER=$(sha256_file "${PRIMARY_ENV}")" | tee -a "${EVIDENCE}"
echo "PASS: primary .env byte-identical throughout" | tee -a "${EVIDENCE}"
echo "E2E_PASS ${PROJECT}" | tee -a "${EVIDENCE}"
echo "DISPOSABLE-E2E PASS"
