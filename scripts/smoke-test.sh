#!/usr/bin/env bash
# Local smoke test: validate Compose config and optionally hit WordPress HTTP.
# Usage:
#   ./scripts/smoke-test.sh           # config + optional HTTP if stack is up
#   ./scripts/smoke-test.sh --up      # also start local stack (requires Docker)
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"

DO_UP=0
if [[ "${1:-}" == "--up" ]]; then
	DO_UP=1
fi

if [[ ! -f .env ]]; then
	echo "Creating ephemeral .env from .env.example for smoke test ..."
	cp .env.example .env
	# Replace placeholders with random local-only values (not for production).
	RAND1="$(openssl rand -hex 16 2>/dev/null || date +%s)"
	RAND2="$(openssl rand -hex 16 2>/dev/null || date +%s-root)"
	sed -i.bak \
		-e "s/CHANGE_ME_APP_DB_PASSWORD/${RAND1}/" \
		-e "s/CHANGE_ME_ROOT_DB_PASSWORD/${RAND2}/" \
		-e "s|WP_HOME=https://node.forest-music.ru|WP_HOME=http://localhost:3030|" \
		-e "s|WP_SITEURL=https://node.forest-music.ru|WP_SITEURL=http://localhost:3030|" \
		-e "s/WP_ENVIRONMENT_TYPE=staging/WP_ENVIRONMENT_TYPE=local/" \
		.env
	rm -f .env.bak
fi

echo "==> docker compose config"
docker compose --env-file .env -f compose.yaml -f compose.local.yaml config >/tmp/academy_dan_compose_config.yaml
echo "compose config OK ($(wc -c </tmp/academy_dan_compose_config.yaml) bytes)"

# Network / volume assertions from rendered config.
grep -q 'academy_dan_net' /tmp/academy_dan_compose_config.yaml
grep -q 'academy_dan_wp_data' /tmp/academy_dan_compose_config.yaml
grep -q 'academy_dan_db_data' /tmp/academy_dan_compose_config.yaml
grep -q '127.0.0.1' /tmp/academy_dan_compose_config.yaml
# MariaDB must not publish host ports.
if grep -A40 'container_name: academy_dan_db' /tmp/academy_dan_compose_config.yaml | grep -q 'published:'; then
	echo "FAIL: db service publishes a host port" >&2
	exit 1
fi
echo "network isolation + volume persistence assertions OK"

if [[ "${DO_UP}" -eq 1 ]]; then
	echo "==> docker compose up -d (local)"
	docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
	echo "Waiting for health ..."
	for i in $(seq 1 60); do
		WP_H="$(docker inspect --format='{{.State.Health.Status}}' academy_dan_wordpress 2>/dev/null || echo starting)"
		DB_H="$(docker inspect --format='{{.State.Health.Status}}' academy_dan_db 2>/dev/null || echo starting)"
		echo "  attempt ${i}: db=${DB_H} wordpress=${WP_H}"
		if [[ "${WP_H}" == "healthy" && "${DB_H}" == "healthy" ]]; then
			break
		fi
		sleep 5
	done
fi

if docker ps --format '{{.Names}}' | grep -qx academy_dan_wordpress; then
	echo "==> HTTP smoke against 127.0.0.1:3030"
	CODE="$(curl -s -o /tmp/academy_dan_smoke_body.txt -w '%{http_code}' http://127.0.0.1:3030/ || true)"
	echo "HTTP status: ${CODE}"
	if [[ "${CODE}" != "200" && "${CODE}" != "302" && "${CODE}" != "301" ]]; then
		echo "FAIL: unexpected HTTP status ${CODE}" >&2
		exit 1
	fi
	# Fresh install should show WordPress installer or site.
	if ! grep -qiE 'wordpress|wp-|install' /tmp/academy_dan_smoke_body.txt; then
		echo "WARNING: body did not clearly look like WordPress; dumping first 200 chars:"
		head -c 200 /tmp/academy_dan_smoke_body.txt || true
		echo
	fi
	echo "HTTP smoke OK"
else
	echo "NOTE: wordpress container not running; skipped HTTP smoke (config checks still ran)."
fi

echo "SMOKE PASS"
