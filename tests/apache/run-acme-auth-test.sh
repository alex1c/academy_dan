#!/usr/bin/env bash
# A5: Isolated Apache runtime test — installer protected; ACME public; missing Include fails closed.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORKDIR="$(mktemp -d)"
cleanup() {
	docker rm -f academy_dan_apache_test >/dev/null 2>&1 || true
	rm -rf "${WORKDIR}"
}
trap cleanup EXIT

docker_path() {
	if command -v cygpath >/dev/null 2>&1; then cygpath -w "$1"; else echo "$1"; fi
}

mkdir -p "${WORKDIR}/certbot/.well-known/acme-challenge" \
	"${WORKDIR}/conf" \
	"${WORKDIR}/logs"
echo 'acme-probe-token-academy-dan' > "${WORKDIR}/certbot/.well-known/acme-challenge/probe"

HASH="$(openssl passwd -apr1 'testpass')"
echo "editor:${HASH}" > "${WORKDIR}/conf/htpasswd-academy-dan"

# Access restriction (from repo example, paths adapted).
cat > "${WORKDIR}/conf/academy-dan-access-restriction.inc" <<'EOF'
<Location />
	AuthType Basic
	AuthName "Academy Dan protected portal"
	AuthUserFile /usr/local/apache2/conf/htpasswd-academy-dan
	Require valid-user
</Location>
<Location /.well-known/acme-challenge>
	AuthType None
	Require all granted
</Location>
EOF

# Vhost adapted from deploy template (Listen/Proxy targets for the test).
cat > "${WORKDIR}/conf/vhost.conf" <<'EOF'
Listen 8080
<VirtualHost *:8080>
	ServerName node.forest-music.ru
	Alias /.well-known/acme-challenge/ /var/www/certbot/.well-known/acme-challenge/
	<Directory /var/www/certbot/.well-known/acme-challenge/>
		Options None
		AllowOverride None
		Require all granted
	</Directory>
	Include /usr/local/apache2/conf/academy-dan-access-restriction.inc
	ProxyPreserveHost On
	ProxyPass /.well-known/acme-challenge/ !
	ProxyPass / http://127.0.0.1:9/
	ProxyPassReverse / http://127.0.0.1:9/
	ErrorLog /usr/local/apache2/logs/error.log
	CustomLog /usr/local/apache2/logs/access.log common
</VirtualHost>
EOF

# Minimal httpd.conf enabling required modules (official httpd image).
cat > "${WORKDIR}/conf/httpd.conf" <<'EOF'
ServerRoot "/usr/local/apache2"
LoadModule mpm_event_module modules/mod_mpm_event.so
LoadModule authn_file_module modules/mod_authn_file.so
LoadModule authn_core_module modules/mod_authn_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule authz_user_module modules/mod_authz_user.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule auth_basic_module modules/mod_auth_basic.so
LoadModule access_compat_module modules/mod_access_compat.so
LoadModule alias_module modules/mod_alias.so
LoadModule proxy_module modules/mod_proxy.so
LoadModule proxy_http_module modules/mod_proxy_http.so
LoadModule headers_module modules/mod_headers.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule unixd_module modules/mod_unixd.so
User daemon
Group daemon
ServerName localhost
ErrorLog /usr/local/apache2/logs/error.log
LogLevel warn
Include /usr/local/apache2/conf/vhost.conf
EOF

echo "==> Starting Apache test container"
docker rm -f academy_dan_apache_test >/dev/null 2>&1 || true
MSYS_NO_PATHCONV=1 docker run -d --name academy_dan_apache_test \
	-p 127.0.0.1:18080:8080 \
	-v "$(docker_path "${WORKDIR}/conf/httpd.conf"):/usr/local/apache2/conf/httpd.conf:ro" \
	-v "$(docker_path "${WORKDIR}/conf/vhost.conf"):/usr/local/apache2/conf/vhost.conf:ro" \
	-v "$(docker_path "${WORKDIR}/conf/academy-dan-access-restriction.inc"):/usr/local/apache2/conf/academy-dan-access-restriction.inc:ro" \
	-v "$(docker_path "${WORKDIR}/conf/htpasswd-academy-dan"):/usr/local/apache2/conf/htpasswd-academy-dan:ro" \
	-v "$(docker_path "${WORKDIR}/certbot"):/var/www/certbot:ro" \
	httpd:2.4.62

for i in 1 2 3 4 5 6 7 8 9 10; do
	if curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:18080/.well-known/acme-challenge/probe 2>/dev/null | grep -qE '200|401'; then
		break
	fi
	sleep 1
done
if ! docker ps --format '{{.Names}}' | grep -qx academy_dan_apache_test; then
	docker logs academy_dan_apache_test || true
	echo "ERROR: apache test container not running"
	exit 1
fi

echo "==> ACME probe must be 200 without auth"
CODE="$(curl -s -o "${WORKDIR}/acme.out" -w '%{http_code}' http://127.0.0.1:18080/.well-known/acme-challenge/probe || true)"
BODY="$(cat "${WORKDIR}/acme.out" | tr -d '\r')"
if [[ "${CODE}" != "200" ]]; then
	echo "FAIL ACME code=${CODE}"; docker logs academy_dan_apache_test; exit 1
fi
if [[ "${BODY}" != "acme-probe-token-academy-dan" ]]; then
	echo "FAIL ACME body='${BODY}'"; exit 1
fi
echo "PASS: ACME 200 + probe content"

echo "==> /wp-admin/install.php must be 401 without credentials"
CODE="$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:18080/wp-admin/install.php || true)"
if [[ "${CODE}" != "401" ]]; then
	echo "FAIL install.php code=${CODE} (expected 401)"; docker logs academy_dan_apache_test; exit 1
fi
echo "PASS: install.php 401 without credentials"

echo "==> Fail-closed missing Include"
docker rm -f academy_dan_apache_test >/dev/null 2>&1 || true
# Point Include at a missing file
sed 's|academy-dan-access-restriction.inc|MISSING-access-restriction.inc|' \
	"${WORKDIR}/conf/vhost.conf" > "${WORKDIR}/conf/vhost-broken.conf"
if MSYS_NO_PATHCONV=1 docker run --rm \
	-v "$(docker_path "${WORKDIR}/conf/httpd.conf"):/usr/local/apache2/conf/httpd.conf:ro" \
	-v "$(docker_path "${WORKDIR}/conf/vhost-broken.conf"):/usr/local/apache2/conf/vhost.conf:ro" \
	httpd:2.4.62 httpd -t >/dev/null 2>&1; then
	echo "FAIL: configtest succeeded without access restriction include"
	exit 1
fi
echo "PASS: missing Include fails closed (httpd -t)"

echo "APACHE-ACME-AUTH-TEST PASS"
