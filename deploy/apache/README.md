# Apache templates for node.forest-music.ru

Templates for host Apache. Preserve all unrelated virtual hosts on the shared server.

| File | Purpose |
|------|---------|
| `node.forest-music.ru.conf` | HTTP vhost: **access restriction Include**, ACME Alias, ProxyPass to `127.0.0.1:3030` with ACME excluded |
| `node.forest-music.ru-le-ssl.conf.example` | HTTPS after webroot Certbot (same restriction) |
| `academy-dan-access-restriction.inc.example` | Basic Auth / IP allowlist — **required before public proxy** |

## Secure order (P1-07)

1. Install access-restriction include + htpasswd.
2. Install HTTP vhost (Include + ACME Alias + ProxyPass).
3. `apache2ctl configtest` → reload.
4. Start Compose (WordPress still protected at the edge).
5. `certbot certonly --webroot -w /var/www/certbot -d node.forest-music.ru`.
6. Enable SSL vhost with the same Include.
7. Only then complete WP install for allowed operators.

Noindex / `blog_public=0` is **not** access protection. The unconfigured installer must never be publicly reachable.
