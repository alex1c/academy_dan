#!/usr/bin/env bash
# Verify pinned baseline packages, child theme, and dispatcher caps (P2-06 / P3).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

MANIFEST="${COMPOSE_PROJECT_DIR}/config/wordpress/baseline/manifest.env"
[[ -f "${MANIFEST}" ]] || die "Missing baseline manifest: ${MANIFEST}"
load_env_file "${MANIFEST}"

wp() {
	docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
		-e HOME=/tmp wpcli "$@"
}

FAIL=0
fail() {
	echo "BASELINE-VERIFY FAIL: $*" >&2
	FAIL=1
}

pass() {
	echo "PASS: $*"
}

if ! wp core is-installed >/dev/null 2>&1; then
	fail "WordPress core is not installed"
	exit 1
fi

ACTIVE_THEME="$(wp theme list --status=active --field=name | tr -d '\r')"
# Allow either Kadence parent alone or approved child theme (P3).
if [[ "${ACTIVE_THEME}" == "${BASELINE_CHILD_THEME_SLUG}" ]]; then
	pass "active theme is approved child ${BASELINE_CHILD_THEME_SLUG}"
	PARENT="$(wp theme get "${BASELINE_CHILD_THEME_SLUG}" --field=parent_theme 2>/dev/null | tr -d '\r' || true)"
	# WP-CLI may expose Template via get; fall back to stylesheet header check.
	if [[ -z "${PARENT}" || "${PARENT}" == "0" ]]; then
		PARENT="$(wp eval 'echo wp_get_theme()->get_template();' | tr -d '\r')"
	fi
	if [[ "${PARENT}" != "${BASELINE_CHILD_THEME_PARENT}" && "${PARENT}" != "${BASELINE_THEME_SLUG}" ]]; then
		fail "child theme parent is '${PARENT}', expected '${BASELINE_CHILD_THEME_PARENT}'"
	else
		pass "child parent template is ${PARENT}"
	fi
elif [[ "${ACTIVE_THEME}" == "${BASELINE_THEME_SLUG}" ]]; then
	pass "active theme is parent ${BASELINE_THEME_SLUG}"
else
	fail "active theme is '${ACTIVE_THEME}', expected '${BASELINE_CHILD_THEME_SLUG}' or '${BASELINE_THEME_SLUG}'"
fi

# Parent Kadence must be installed at pinned version (never modify upstream files).
KADENCE_VER="$(wp theme get kadence --field=version 2>/dev/null | tr -d '\r' || true)"
if [[ "${KADENCE_VER}" != "${BASELINE_THEME_VERSION}" ]]; then
	fail "Kadence version='${KADENCE_VER}' expected '${BASELINE_THEME_VERSION}'"
else
	pass "Kadence version ${KADENCE_VER} (pinned)"
fi

plugin_pinned_version() {
	local slug="$1"
	case "${slug}" in
		updraftplus) printf '%s' "${BASELINE_PLUGIN_updraftplus}" ;;
		wordfence) printf '%s' "${BASELINE_PLUGIN_wordfence}" ;;
		user-role-editor) printf '%s' "${BASELINE_PLUGIN_user_role_editor}" ;;
		simple-history) printf '%s' "${BASELINE_PLUGIN_simple_history}" ;;
		*) printf '' ;;
	esac
}

for plugin in ${BASELINE_PLUGINS}; do
	STATUS="$(wp plugin get "${plugin}" --field=status 2>/dev/null | tr -d '\r' || true)"
	VER="$(wp plugin get "${plugin}" --field=version 2>/dev/null | tr -d '\r' || true)"
	EXPECT="$(plugin_pinned_version "${plugin}")"
	if [[ "${STATUS}" != "active" ]]; then
		fail "plugin ${plugin} status='${STATUS}' (expected active)"
	elif [[ -n "${EXPECT}" && "${VER}" != "${EXPECT}" ]]; then
		fail "plugin ${plugin} version='${VER}' expected '${EXPECT}'"
	else
		pass "plugin ${plugin} active version ${VER}"
	fi
done

# Deferred packages must remain absent.
for banned in elementor wordpress-seo wp-super-cache wp-mail-smtp; do
	if wp plugin is-installed "${banned}" >/dev/null 2>&1; then
		fail "forbidden/deferred plugin installed: ${banned}"
	else
		pass "${banned} not installed"
	fi
done

if ! wp role exists "${BASELINE_DISPATCHER_ROLE}" >/dev/null 2>&1; then
	fail "role ${BASELINE_DISPATCHER_ROLE} missing"
else
	pass "role ${BASELINE_DISPATCHER_ROLE} exists"
	# Dispatcher must NOT retain install_plugins / manage_options.
	CAPS="$(wp cap list "${BASELINE_DISPATCHER_ROLE}" | tr -d '\r' || true)"
	for bad in install_plugins manage_options update_core; do
		if echo "${CAPS}" | grep -qx "${bad}"; then
			fail "dispatcher still has capability ${bad}"
		else
			pass "dispatcher lacks ${bad}"
		fi
	done
fi

echo "--- control plane distinction ---"
echo "installed: packages present at pinned versions (checked above)"
echo "configured: Wordfence 2FA/WAF and Updraft remotes require operator UI — NOT auto-enforced"
echo "enforced: Apache Basic Auth/IP gate, blog_public=0/noindex mu-plugin, pre-upgrade backup gate"

if [[ "${FAIL}" -ne 0 ]]; then
	exit 1
fi
echo "BASELINE-VERIFY PASS"
