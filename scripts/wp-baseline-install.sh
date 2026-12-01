#!/usr/bin/env bash
# Install and configure the Phase 1.0 free theme/plugin baseline via WP-CLI.
# Does not install Ulcine, Elementor, paid add-ons, or deferred plugins.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

MANIFEST="${COMPOSE_PROJECT_DIR}/config/wordpress/baseline/manifest.env"
if [[ ! -f "${MANIFEST}" ]]; then
	echo "Missing baseline manifest: ${MANIFEST}" >&2
	exit 1
fi
# shellcheck disable=SC1090
source "${MANIFEST}"

log "Ensuring stack is up..."
docker compose "${COMPOSE_ARGS[@]}" up -d db wordpress

wp() {
	docker compose "${COMPOSE_ARGS[@]}" --profile cli run --rm --no-deps wpcli "$@"
}

if ! wp core is-installed >/dev/null 2>&1; then
	echo "WordPress is not installed yet. Run scripts/wp-core-install.sh or the browser installer first." >&2
	exit 1
fi

log "Installing locale ${BASELINE_LOCALE}..."
wp language core install "${BASELINE_LOCALE}" || true
wp site switch-language "${BASELINE_LOCALE}" || wp option update WPLANG "${BASELINE_LOCALE}"
wp option update timezone_string "${BASELINE_TIMEZONE}"
wp option update blog_public 0

log "Installing theme ${BASELINE_THEME_SLUG} (free only)..."
if [[ "${BASELINE_THEME_ACTIVATE}" == "1" ]]; then
	wp theme install "${BASELINE_THEME_SLUG}" --activate
else
	wp theme install "${BASELINE_THEME_SLUG}"
fi

log "Installing baseline plugins: ${BASELINE_PLUGINS}"
# shellcheck disable=SC2086
wp plugin install ${BASELINE_PLUGINS} --activate

log "Creating/hardening dispatcher role (${BASELINE_DISPATCHER_ROLE})..."
if ! wp role exists "${BASELINE_DISPATCHER_ROLE}" >/dev/null 2>&1; then
	wp role create "${BASELINE_DISPATCHER_ROLE}" "${BASELINE_DISPATCHER_DISPLAY_NAME}" --clone=editor
fi

# Strip dangerous capabilities from dispatcher (least privilege).
for cap in \
	install_plugins update_plugins delete_plugins activate_plugins edit_plugins \
	install_themes update_themes delete_themes switch_themes edit_themes \
	install_languages update_core \
	create_users edit_users delete_users list_users promote_users \
	manage_options manage_network edit_files unfiltered_html; do
	wp cap remove "${BASELINE_DISPATCHER_ROLE}" "${cap}" >/dev/null 2>&1 || true
done

log "Baseline install finished. Verify with ./scripts/wp-baseline-verify.sh"
log "Enable Wordfence 2FA for administrators before inviting staff."
