# Deployment guide

Phase 1.0 prepares artifacts only. **Do not run these steps on the remote server until after independent audit and an explicit Phase 1.1 go-ahead.**

## Server facts (reference)

| Item | Value |
|------|-------|
| Domain | `https://node.forest-music.ru` |
| Host | `188.225.26.192` (`spb-3-vm-tm5d`) |
| OS | Ubuntu 24.04 LTS |
| Project dir | `/opt/academy_dan` |
| App bind | `127.0.0.1:3030` |
| Reverse proxy | System Apache2 |
| TLS | Let’s Encrypt / Certbot |
| Compose | v5.x |

**Constraint:** six other projects share this VM. Never modify their Compose files, networks, containers, or data.

## Local development (Windows)

```powershell
cd D:\petProject\academy_dan
copy .env.example .env
# Edit .env: replace CHANGE_ME_*, set WP_HOME/WP_SITEURL to http://localhost:3030
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
```

Open `http://localhost:3030` and complete the WordPress installation wizard.

- Choose a strong admin password at install time (nothing is pre-seeded).
- Language: Русский.
- Do not install schedule plugins in Phase 1.

Stop:

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml down
```

Volumes are kept. **Do not** add `-v` unless you intend to destroy data.

## Planned server deployment order (Phase 1.1)

### A. Place code and secrets

1. Clone/update repository into `/opt/academy_dan` (deploy key or HTTPS).
2. `cp .env.example .env` and set unique `MYSQL_*` passwords (`openssl rand -base64 32`).
3. Set `WP_HOME` / `WP_SITEURL` to `https://node.forest-music.ru`.
4. Set `WP_ENVIRONMENT_TYPE=staging` until go-live.
5. Set `BACKUP_ROOT=/var/backups/academy_dan` and create that directory with restricted permissions.

### B. Start application stack

```bash
cd /opt/academy_dan
docker compose --env-file .env -f compose.yaml config
docker compose --env-file .env -f compose.yaml up -d
docker compose --env-file .env -f compose.yaml ps
curl -I http://127.0.0.1:3030/
```

### C. Apache HTTP virtual host

1. Ensure modules: `proxy`, `proxy_http`, `headers`, `rewrite`, `ssl`.
2. Install `deploy/apache/node.forest-music.ru.conf` into `/etc/apache2/sites-available/`.
3. `a2ensite node.forest-music.ru`.
4. `sudo apache2ctl configtest`
5. `sudo systemctl reload apache2` (graceful).

### D. Certificate (new server)

The domain previously had a certificate on **another** server. Issue a **new** certificate on this host; do not copy private keys.

```bash
sudo certbot --apache -d node.forest-music.ru
```

Confirm HTTPS vhost retains:

- `ProxyPreserveHost On`
- `ProxyPass / http://127.0.0.1:3030/`
- `ProxyPassReverse / http://127.0.0.1:3030/`
- `RequestHeader set X-Forwarded-Proto "https"`

See `deploy/apache/node.forest-music.ru-le-ssl.conf.example`.

### E. Verify redirect and renew

```bash
curl -I http://node.forest-music.ru/
curl -I https://node.forest-music.ru/
sudo certbot renew --dry-run
```

### F. Restrict unfinished portal

Include `academy-dan-access-restriction.inc` (from example) with IP allowlist and/or Basic Auth. Reload Apache after `configtest`.

### G. WordPress first-time install (safe order)

1. Confirm DB healthy and WP reachable via HTTPS through Apache.
2. Open the site; complete install form (site title, admin user, **new** password).
3. Install/update Russian language pack; set timezone `Europe/Moscow`.
4. Settings → Reading: discourage search engines (also enforced by mu-plugin on non-production).
5. Take first DB + files backup (`scripts/backup-db.sh`, `scripts/backup-files.sh`).

### H. Routine updates (never destroy volumes)

```bash
cd /opt/academy_dan
docker compose --env-file .env -f compose.yaml pull
docker compose --env-file .env -f compose.yaml up -d
# NEVER: docker compose down -v
```

## Rollback sketch

1. `docker compose stop wordpress`
2. Restore DB + files from last known-good backup (see `docs/BACKUP_RESTORE.md`).
3. Start services; `apache2ctl configtest` + reload if vhost changed.
