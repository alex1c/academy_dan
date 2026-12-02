#!/usr/bin/env bash
# Seed Phase 1.6 portal pages, menu, reading settings, and demo content.
# Safe to re-run: updates by slug when possible. Does not touch secrets.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

require_compose
load_env

wp() {
	"${SCRIPT_DIR}/wp.sh" "$@"
}

log() { echo "[portal-seed] $*"; }

log "Syncing child theme into WordPress volume"
CHILD_SRC="${COMPOSE_PROJECT_DIR:-.}/themes/academy-dan-child"
[[ -d "${CHILD_SRC}" ]] || die "missing child theme at ${CHILD_SRC}"
MSYS_NO_PATHCONV=1 docker run --rm \
	-v "${ACADEMY_WP_VOLUME:-academy_dan_wp_data}:/var/www/html" \
	-v "$(docker_host_path "$(cd "${CHILD_SRC}" && pwd)"):/child:ro" \
	alpine:3.20 \
	sh -c 'mkdir -p /var/www/html/wp-content/themes/academy-dan-child && cp -a /child/. /var/www/html/wp-content/themes/academy-dan-child/ && chown -R 33:33 /var/www/html/wp-content/themes/academy-dan-child'

wp theme activate academy-dan-child >/dev/null
wp option update blogname "Портал расписания — СПб МТА (демо)" >/dev/null
wp option update blogdescription "Демонстрационная площадка оперативного портала" >/dev/null
wp option update show_on_front page >/dev/null
wp option update blog_public 0 >/dev/null
# Pretty permalinks are required for /raspisanie/ style URLs.
wp rewrite structure '/%postname%/' >/dev/null
wp rewrite flush --hard >/dev/null || wp rewrite flush >/dev/null

create_or_update_page() {
	local slug="$1" title="$2" content="$3" template="${4:-}"
	local id
	id="$(wp post list --post_type=page --name="${slug}" --field=ID 2>/dev/null | head -n1 | tr -d '\r')"
	if [[ -n "${id}" ]]; then
		wp post update "${id}" --post_title="${title}" --post_content="${content}" --post_status=publish >/dev/null
	else
		id="$(wp post create --post_type=page --post_name="${slug}" --post_title="${title}" --post_content="${content}" --post_status=publish --porcelain | tr -d '\r')"
	fi
	if [[ -n "${template}" ]]; then
		wp post meta update "${id}" _wp_page_template "${template}" >/dev/null
	fi
	echo "${id}"
}

HOME_ID="$(create_or_update_page home "Главная" "")"
SCHED_ID="$(create_or_update_page raspisanie "Расписание" "" "page-templates/schedule-demo.php")"
ZAM_ID="$(create_or_update_page zameny "Замены" "<p>Здесь публикуются актуальные замены в расписании.</p><p>Демонстрационные примеры на главной странице не являются официальными заменами академии.</p>" "page-templates/portal-content.php")"
NEWS_ID="$(create_or_update_page novosti "Новости" "<p>Лента новостей портала.</p>" "page-templates/portal-content.php")"
ANN_ID="$(create_or_update_page obyavleniya "Объявления" "<p>Важные объявления для студентов и преподавателей.</p>" "page-templates/portal-content.php")"
CON_ID="$(create_or_update_page kontakty "Контакты" "<p>Телефон приёмной: +7 (812) 620-87-08</p><p>E-mail: info.spbmta@obr.gov.spb.ru</p><p><a href=\"https://spbmta.com/\">Официальный сайт академии</a></p>" "page-templates/portal-content.php")"
HELP_ID="$(create_or_update_page pomoshch "Помощь" "<p>Краткая инструкция по просмотру расписания.</p>[academy_dan_help]" "page-templates/portal-content.php")"

wp option update page_on_front "${HOME_ID}" >/dev/null
wp option update page_for_posts "${NEWS_ID}" >/dev/null

# Mark announcements page for home teaser meta query.
wp post meta update "${ANN_ID}" _academy_dan_is_announcement 1 >/dev/null

# Remove only the default WordPress hello-world sample — never bulk-delete user posts.
HELLO_ID="$(wp post list --post_type=post --name=hello-world --field=ID 2>/dev/null | head -n1 | tr -d '\r')"
if [[ -n "${HELLO_ID}" ]]; then
	wp post delete "${HELLO_ID}" --force >/dev/null || true
	log "Removed default hello-world sample post (${HELLO_ID})"
fi

# Demo news posts (no technical roadmap wording).
for pair in \
	"Начало демонстрационного учебного модуля|Краткое сообщение для проверки блока новостей на главной странице." \
	"Обновление интерфейса портала|Уточнены разделы навигации и страница расписания. Материал демонстрационный."
do
	title="${pair%%|*}"
	body="${pair#*|}"
	exists="$(wp post list --post_type=post --s="${title}" --field=ID 2>/dev/null | head -n1 | tr -d '\r')"
	if [[ -z "${exists}" ]]; then
		wp post create --post_type=post --post_title="${title}" --post_content="<p>${body}</p>" --post_status=publish >/dev/null
	fi
done

# Soft-clean earlier demo titles that contained technical labels (search match).
for needle in "Демо: начало учебного модуля" "Демо: обновление интерфейса портала"; do
	old_id="$(wp post list --post_type=post --s="${needle}" --field=ID 2>/dev/null | head -n1 | tr -d '\r')"
	if [[ -n "${old_id}" ]]; then
		wp post delete "${old_id}" --force >/dev/null || true
	fi
done

# Primary menu
MENU_ID="$(wp menu list --fields=term_id,name --format=csv 2>/dev/null | awk -F, '$2 ~ /Academy Portal/ {print $1; exit}' | tr -d '\r')"
if [[ -z "${MENU_ID}" ]]; then
	MENU_ID="$(wp menu create "Academy Portal" --porcelain | tr -d '\r')"
fi
# Delete existing items without a pipe subshell (reliable on Git Bash/Windows).
EXISTING_ITEMS="$(wp menu item list "${MENU_ID}" --format=ids 2>/dev/null | tr -d '\r' || true)"
for mid in ${EXISTING_ITEMS}; do
	[[ -n "${mid}" ]] && wp menu item delete "${mid}" >/dev/null 2>&1 || true
done
wp menu item add-post "${MENU_ID}" "${HOME_ID}" --title="Главная" >/dev/null
wp menu item add-post "${MENU_ID}" "${SCHED_ID}" --title="Расписание" >/dev/null
wp menu item add-post "${MENU_ID}" "${ZAM_ID}" --title="Замены" >/dev/null
wp menu item add-post "${MENU_ID}" "${NEWS_ID}" --title="Новости" >/dev/null
wp menu item add-post "${MENU_ID}" "${ANN_ID}" --title="Объявления" >/dev/null
wp menu item add-post "${MENU_ID}" "${CON_ID}" --title="Контакты" >/dev/null
wp menu item add-post "${MENU_ID}" "${HELP_ID}" --title="Помощь" >/dev/null
wp menu location assign "${MENU_ID}" academy_primary >/dev/null || true
wp menu location assign "${MENU_ID}" academy_footer >/dev/null || true

log "Portal seed complete (home=${HOME_ID}, schedule=${SCHED_ID})"
