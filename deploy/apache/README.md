# Apache templates for node.forest-music.ru

Templates for host Apache. Preserve all unrelated virtual hosts on the shared server.

| File | Purpose |
|------|---------|
| `node.forest-music.ru.conf` | HTTP `:80`: ACME Alias + redirect all else to HTTPS (**no** WordPress proxy) |
| `node.forest-music.ru-le-ssl.conf.example` | HTTPS `:443`: access-restriction Include + ProxyPass to `127.0.0.1:3030` |
| `academy-dan-access-restriction.inc.example` | Basic Auth / IP allowlist — **required on HTTPS before public exposure** |

## Production scheme (aligned with server, 2026-12-01)

```
Client --HTTP:80--> Apache
                      ├─ /.well-known/acme-challenge/  → /var/www/certbot/… (no auth)
                      └─ everything else               → 301 https://node.forest-music.ru/…

Client --HTTPS:443--> Apache
                      ├─ Basic Auth / allowlist (Include)
                      └─ ProxyPass → 127.0.0.1:3030 (WordPress)
                         X-Forwarded-Proto: https
```

Separate access/error logs for HTTP and HTTPS are configured in the templates.

## Secure order (P1-07 + Certbot webroot)

1. Install access-restriction include + htpasswd (`academy-dan-access-restriction.inc`).
2. Install HTTP vhost (ACME Alias + HTTPS redirect only).
3. `apache2ctl configtest` → reload.
4. Start Compose (WordPress listens on loopback `:3030` only).
5. `certbot certonly --webroot -w /var/www/certbot -d node.forest-music.ru`.
6. Install HTTPS vhost from `node.forest-music.ru-le-ssl.conf.example` (Include + ProxyPass).
7. `apache2ctl configtest` → reload.
8. Confirm: unauthenticated HTTPS → **401**; ACME path on HTTP remains reachable without auth.
9. Only then complete WP install for allowed operators.

Renewal: Certbot continues to use HTTP-01 on `:80`. After real renewals, confirm Apache reloads certificates (deferred production gate).

Noindex / `blog_public=0` is **not** access protection. The unconfigured installer must never be publicly reachable without the HTTPS gate.
