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
| Backups | `/var/backups/academy_dan` (mode `700`) |

**Constraint:** six other projects share this VM. Never modify their Compose files, networks, containers, or data. Use only `academy_dan_*` names.

## Local development (Windows)

```powershell
cd D:\petProject\academy_dan
copy .env.example .env
```

Edit `.env`:

- Replace `CHANGE_ME_*` passwords.
- Set `WP_HOME` / `WP_SITEURL` to `http://localhost:3030`.
- Set `WP_ENVIRONMENT_TYPE=local` and `ACADEMY_FORCE_SSL_ADMIN=0`.
- Prefer leaving `COMPOSE_PROJECT_DIR` unset locally.

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
```

Open `http://localhost:3030` **or** install via WP-CLI (Git Bash / WSL):

```bash
export WP_ADMIN_PASSWORD='(choose locally; never commit)'
./scripts/wp-core-install.sh
./scripts/wp-baseline-install.sh
./scripts/wp-baseline-verify.sh
```

Baseline installs free **Kadence** + UpdraftPlus, Wordfence, User Role Editor, Simple History only.

Stop without destroying data:

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml down
```

**Never** add `-v` unless you intend to delete volumes.

Non-technical staff guides: `docs/QUICK_START_RU.md`, `docs/ADMIN_GUIDE_RU.md`, `docs/RECOVERY_GUIDE_RU.md`.

## Planned server deployment order (Phase 1.1)

### A. Place code and secrets

1. Clone/update repository into `/opt/academy_dan`.
2. `cp .env.example .env` and set unique `MYSQL_*` passwords (`openssl rand -base64 32`).
3. Set `WP_HOME` / `WP_SITEURL` to `https://node.forest-music.ru`.
4. Set `WP_ENVIRONMENT_TYPE=staging` until go-live.
5. Set `COMPOSE_PROJECT_DIR=/opt/academy_dan` and `BACKUP_ROOT=/var/backups/academy_dan`.
6. `sudo mkdir -p /var/backups/academy_dan && sudo chmod 700 /var/backups/academy_dan`.

### B. Start application stack

```bash
cd /opt/academy_dan
docker compose --env-file .env -f compose.yaml config
docker compose --env-file .env -f compose.yaml up -d
docker compose --env-file .env -f compose.yaml ps
curl -I http://127.0.0.1:3030/
```

### C. Apache HTTP virtual host

1. Enable modules: `proxy`, `proxy_http`, `headers`, `rewrite`, `ssl`.
2. Install `deploy/apache/node.forest-music.ru.conf` into `/etc/apache2/sites-available/`.
3. `a2ensite node.forest-music.ru`.
4. `sudo apache2ctl configtest`
5. `sudo systemctl reload apache2` (graceful).

### D. Certificate (new server)

The domain previously had a certificate on **another** server. Issue a **new** certificate on this host; do not copy private keys.

```bash
sudo certbot --apache -d node.forest-music.ru
```

Confirm HTTPS vhost retains ProxyPass to `127.0.0.1:3030` and `RequestHeader set X-Forwarded-Proto "https"`. See `deploy/apache/node.forest-music.ru-le-ssl.conf.example`.

### E. Verify redirect and renew

```bash
curl -I http://node.forest-music.ru/
curl -I https://node.forest-music.ru/
sudo certbot renew --dry-run
```

### F. Restrict unfinished portal

Include access restriction (IP allowlist and/or Basic Auth). Reload Apache after `configtest`.

### G. WordPress first-time install (safe order)

1. Confirm DB healthy and WP reachable via HTTPS through Apache.
2. Install via browser **or** `./scripts/wp-core-install.sh` (admin password chosen at that moment — never pre-seeded in Git).
3. `./scripts/wp-baseline-install.sh` then `./scripts/wp-baseline-verify.sh`.
4. Enable Wordfence 2FA for administrators (`docs/ADMIN_GUIDE_RU.md`).
5. Confirm Russian UI / `Europe/Moscow` / search engines discouraged on staging.
6. First full backup: `./scripts/backup-run.sh full`.

### H. Enable automated backups (Academy Dan only)

Follow `deploy/systemd/README.md`:

```bash
sudo cp /opt/academy_dan/deploy/systemd/academy-dan-backup-*.service \
        /opt/academy_dan/deploy/systemd/academy-dan-backup-*.timer \
        /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now academy-dan-backup-db.timer
sudo systemctl enable --now academy-dan-backup-files.timer
sudo systemctl enable --now academy-dan-backup-full.timer
systemctl list-timers 'academy-dan-backup-*'
```

Optional offsite sync: configure rclone/rsync credentials **only on the server**, then set `BACKUP_OFFSITE_ENABLED=1` in `.env`.

### I. Routine updates (never destroy volumes)

```bash
cd /opt/academy_dan
./scripts/pre-upgrade-backup.sh
docker compose --env-file .env -f compose.yaml pull
docker compose --env-file .env -f compose.yaml up -d
# NEVER: docker compose down -v
```

Failed WP/plugin update rollback: `docs/ROLLBACK.md`, `scripts/rollback-wp-update.sh`.

## Rollback sketch

1. Prefer paired restore: `ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh <db.sql.gz> <files.tar.gz>`.
2. Or stop wordpress → restore → start (Academy Dan volumes only).
3. `apache2ctl configtest` + reload if vhost changed.
4. See `docs/RECOVERY_GUIDE_RU.md` for non-expert wording.
