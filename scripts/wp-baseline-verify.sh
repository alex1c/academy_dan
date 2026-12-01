#!/usr/bin/env bash
# Verify Phase 1.0 baseline packages are installed and activated.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

MANIFEST="${COMPOSE_PROJECT_DIR}/config/wordpress/baseline/manifest.env"
# shellcheck disable=SC1090
source "${MANIFEST}"

wp() {
	docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli "$@"
}

FAIL=0
fail() {
	echo "BASELINE-VERIFY FAIL: $*" >&2
	FAIL=1
}

if ! wp core is-installed >/dev/null 2>&1; then
	fail "WordPress core is not installed"
	exit 1
fi

ACTIVE_THEME="$(wp theme list --status=active --field=name | tr -d '\r')"
if [[ "${ACTIVE_THEME}" != "${BASELINE_THEME_SLUG}" ]]; then
	fail "active theme is '${ACTIVE_THEME}', expected '${BASELINE_THEME_SLUG}'"
else
	echo "PASS: theme ${BASELINE_THEME_SLUG} active"
fi

for plugin in ${BASELINE_PLUGINS}; do
	STATUS="$(wp plugin get "${plugin}" --field=status 2>/dev/null | tr -d '\r' || true)"
	if [[ "${STATUS}" != "active" ]]; then
		fail "plugin ${plugin} status='${STATUS}' (expected active)"
	else
		echo "PASS: plugin ${plugin} active"
	fi
done

# Deferred packages must remain absent.
for banned in elementor wordpress-seo wp-super-cache wp-mail-smtp; do
	if wp plugin is-installed "${banned}" >/dev/null 2>&1; then
		fail "forbidden/deferred plugin installed: ${banned}"
	else
		echo "PASS: ${banned} not installed"
	fi
done

if ! wp role exists "${BASELINE_DISPATCHER_ROLE}" >/dev/null 2>&1; then
	fail "role ${BASELINE_DISPATCHER_ROLE} missing"
else
	echo "PASS: role ${BASELINE_DISPATCHER_ROLE} exists"
fi

if [[ "${FAIL}" -ne 0 ]]; then
	exit 1
fi
echo "BASELINE-VERIFY PASS"
