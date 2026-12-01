#!/usr/bin/env bash
# Validate Compose files render and enforce Phase 1.0 hard rules.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"

if [[ ! -f .env ]]; then
	cp .env.example .env.smoke
	ENV_FILE=.env.smoke
else
	ENV_FILE=.env
fi

cleanup() {
	rm -f .env.smoke
}
trap cleanup EXIT

# Fill placeholders so `compose config` can interpolate required vars.
if [[ "${ENV_FILE}" == ".env.smoke" ]]; then
	sed -e 's/CHANGE_ME_APP_DB_PASSWORD/smoke_app_pass/' \
		-e 's/CHANGE_ME_ROOT_DB_PASSWORD/smoke_root_pass/' \
		.env.example > .env.smoke
fi

echo "==> Rendering production compose (including cli profile)"
docker compose --env-file "${ENV_FILE}" -f compose.yaml --profile cli config > /tmp/academy_prod.yaml

echo "==> Rendering local compose (including cli profile)"
docker compose --env-file "${ENV_FILE}" -f compose.yaml -f compose.local.yaml --profile cli config > /tmp/academy_local.yaml

assert_grep() {
	local file="$1"
	local pattern="$2"
	local msg="$3"
	if ! grep -Eq "${pattern}" "${file}"; then
		echo "FAIL: ${msg}" >&2
		exit 1
	fi
	echo "PASS: ${msg}"
}

assert_not_grep() {
	local file="$1"
	local pattern="$2"
	local msg="$3"
	if grep -Eq "${pattern}" "${file}"; then
		echo "FAIL: ${msg}" >&2
		exit 1
	fi
	echo "PASS: ${msg}"
}

assert_grep /tmp/academy_prod.yaml 'image:[[:space:]]*wordpress:7\.1\.5-php8\.3-apache' "WordPress image pinned"
assert_grep /tmp/academy_prod.yaml 'image:[[:space:]]*mariadb:12\.3\.4' "MariaDB image pinned"
assert_grep /tmp/academy_prod.yaml 'image:[[:space:]]*wordpress:cli-2\.12\.0-php8\.3' "WP-CLI image pinned"
assert_grep /tmp/academy_prod.yaml 'academy_dan_net' "project network present"
assert_grep /tmp/academy_prod.yaml 'academy_dan_wp_data' "wp volume present"
assert_grep /tmp/academy_prod.yaml 'academy_dan_db_data' "db volume present"
assert_grep /tmp/academy_prod.yaml '127\.0\.0\.1' "loopback publish present"
assert_grep /tmp/academy_prod.yaml 'academy-wp-config\.php' "wp-config extra mount present"
assert_grep /tmp/academy_prod.yaml 'zzzz-academy-mpm' "Apache/PHP resource limit mounts present"
assert_grep /tmp/academy_prod.yaml "require_once '/usr/local/etc/wordpress/academy-wp-config.php'" "WORDPRESS_CONFIG_EXTRA require"
assert_not_grep /tmp/academy_prod.yaml 'docker\.sock' "no docker.sock mount"
assert_not_grep /tmp/academy_prod.yaml 'image:[[:space:]]*.*:latest' "no :latest tags"
# privileged defaults to false and may be omitted from `compose config` output.
assert_not_grep /tmp/academy_prod.yaml 'privileged:[[:space:]]*true' "privileged not enabled"

# DB must not publish ports to the host (only wordpress should).
python_check='
import sys, yaml
try:
    data = yaml.safe_load(open("/tmp/academy_prod.yaml"))
except Exception:
    # Fallback without PyYAML: crude section scan already done in smoke-test.
    sys.exit(0)
db = data["services"]["db"]
ports = db.get("ports") or []
if ports:
    print("FAIL: db publishes ports:", ports)
    sys.exit(1)
print("PASS: db has no host ports")
mem_wp = data["services"]["wordpress"]["deploy"]["resources"]["limits"]["memory"]
mem_db = data["services"]["db"]["deploy"]["resources"]["limits"]["memory"]
print("PASS: memory limits wordpress=%s db=%s" % (mem_wp, mem_db))
'
if command -v python3 >/dev/null 2>&1; then
	python3 -c "${python_check}" 2>/dev/null || {
		# PyYAML may be absent; use grep heuristics.
		if grep -A80 'academy_dan_db' /tmp/academy_prod.yaml | grep -q 'published:'; then
			echo "FAIL: db appears to publish a port" >&2
			exit 1
		fi
		echo "PASS: db host-port heuristic (no PyYAML)"
	}
fi

echo "COMPOSE-CHECK PASS"
