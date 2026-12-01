#!/usr/bin/env bash
# Install pinned free theme/plugins baseline (P2-06) + child theme (P3).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

MANIFEST="${COMPOSE_PROJECT_DIR}/config/wordpress/baseline/manifest.env"
[[ -f "${MANIFEST}" ]] || die "Missing baseline manifest: ${MANIFEST}"
# Safe parser — never source manifest.env as shell.
load_env_file "${MANIFEST}"

log "Ensuring stack is up..."
docker compose "${COMPOSE_ARGS[@]}" up -d "${ACADEMY_DB_SERVICE}" "${ACADEMY_WP_SERVICE}"

wp() {
	docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps \
		-e HOME=/tmp wpcli "$@"
}

wp core is-installed >/dev/null 2>&1 || die "WordPress not installed — run wp-core-install.sh first"

log "Locale ${BASELINE_LOCALE}..."
wp language core install "${BASELINE_LOCALE}" || true
wp site switch-language "${BASELINE_LOCALE}" || wp option update WPLANG "${BASELINE_LOCALE}"
wp option update timezone_string "${BASELINE_TIMEZONE}"
wp option update blog_public 0

log "Installing Kadence ${BASELINE_THEME_VERSION} (pinned)..."
wp theme install "kadence" --version="${BASELINE_THEME_VERSION}" --force
wp theme activate kadence

# Sync approved child theme from the repository into the volume (do not edit Kadence).
CHILD_SRC="${COMPOSE_PROJECT_DIR}/themes/academy-dan-child"
if [[ -d "${CHILD_SRC}" ]]; then
	log "Syncing child theme ${BASELINE_CHILD_THEME_SLUG} into volume..."
	assert_volume_target "${ACADEMY_WP_VOLUME}"
	MSYS_NO_PATHCONV=1 docker run --rm --memory=128m --cpus=0.25 \
		-v "${ACADEMY_WP_VOLUME}:/var/www/html" \
		-v "$(docker_host_path "${CHILD_SRC}"):/child:ro" \
		alpine:3.20 \
		sh -c 'mkdir -p /var/www/html/wp-content/themes/academy-dan-child && cp -a /child/. /var/www/html/wp-content/themes/academy-dan-child/ && chown -R 33:33 /var/www/html/wp-content/themes/academy-dan-child'
	wp theme activate "${BASELINE_CHILD_THEME_SLUG}"
else
	log "WARN: child theme source missing at ${CHILD_SRC}"
fi

# Map wordpress.org slug → manifest version variable (underscores, no hyphens).
plugin_pinned_version() {
	local slug="$1"
	case "${slug}" in
		updraftplus) printf '%s' "${BASELINE_PLUGIN_updraftplus}" ;;
		wordfence) printf '%s' "${BASELINE_PLUGIN_wordfence}" ;;
		user-role-editor) printf '%s' "${BASELINE_PLUGIN_user_role_editor}" ;;
		simple-history) printf '%s' "${BASELINE_PLUGIN_simple_history}" ;;
		*) die "no pinned version mapping for plugin slug: ${slug}" ;;
	esac
}

for plugin in ${BASELINE_PLUGINS}; do
	ver="$(plugin_pinned_version "${plugin}")"
	[[ -n "${ver}" ]] || die "empty pinned version for ${plugin}"
	log "Installing ${plugin} ${ver} (pinned)..."
	wp plugin install "${plugin}" --version="${ver}" --force --activate
done

log "Dispatcher role (${BASELINE_DISPATCHER_ROLE})..."
if ! wp role exists "${BASELINE_DISPATCHER_ROLE}" >/dev/null 2>&1; then
	wp role create "${BASELINE_DISPATCHER_ROLE}" "${BASELINE_DISPATCHER_DISPLAY_NAME}" --clone=edito
fi
# Strip elevated capabilities — dispatcher is editorial, not admin.
for cap in \
	install_plugins update_plugins delete_plugins activate_plugins edit_plugins \
	install_themes update_themes delete_themes switch_themes edit_themes \
	install_languages update_core \
	create_users edit_users delete_users list_users promote_users \
	manage_options manage_network edit_files unfiltered_html; do
	wp cap remove "${BASELINE_DISPATCHER_ROLE}" "${cap}" >/dev/null 2>&1 || true
done

log "Baseline packages installed (pinned)."
log "NOT auto-enforced: Wordfence 2FA/WAF UI configuration, Updraft remote storage."
log "Enforced separately: Apache access restriction, noindex, mandatory pre-upgrade backup."
log "Verify: ./scripts/wp-baseline-verify.sh"
