# Apache templates for node.forest-music.ru

These files are **templates** for Phase 1.1+. Phase 1.0 does not apply them on the server.

| File | Purpose |
|------|---------|
| `node.forest-music.ru.conf` | Initial HTTP vhost with ProxyPass to `127.0.0.1:3030` |
| `node.forest-music.ru-le-ssl.conf.example` | Reference HTTPS layout after Certbot |
| `academy-dan-access-restriction.inc.example` | IP allowlist / Basic Auth for unfinished portal |

Documented order: HTTP vhost → `apache2ctl configtest` → graceful reload → Certbot → HTTPS verify → redirect check → access restriction → `certbot renew --dry-run`.

Do not modify other sites’ virtual hosts on the shared host.
