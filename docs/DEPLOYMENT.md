# Deployment guide

Phase 1.1 infrastructure is **accepted** at `e8fd2dde08eb46e3baae45b99f306acc80637a67` (Codex: APPROVE WITH CONDITIONS). See `docs/PHASE_1_1_ACCEPTANCE.md`.

Local disposable backup/restore is proven. **Server deployment** still requires an explicit go-ahead and completion of production-stage gates (Apache protect+ACME, Certbot, systemd timers, offsite backup, Wordfence WAF, admin 2FA, Updraft remotes, shared-host capacity measurements).

## Server facts (reference)

| Item | Value |
|------|-------|
| Domain | `https://node.forest-music.ru` |
| Host | `188.225.26.192` (`spb-3-vm-tm5d`) |
| OS | Ubuntu 24.04 LTS |
| Project dir | `/opt/academy_dan` |
| App bind | `127.0.0.1:3030` |
| Reverse proxy | System Apache2 |
| TLS | Let’s Encrypt / Certbot (**webroot**, not exposing WP installer) |
| Compose | v5.x |
| Backups | `/var/backups/academy_dan` (mode `700`) |

**Constraint:** six other projects share this VM (~3.8 GiB RAM). Never modify their Compose files, networks, containers, or data. Use only `academy_dan_*` names. Preserve unrelated Apache vhosts.

## Environment contract

Copy `.env.example` → `.env`. Quote values with spaces (`WP_SITE_TITLE="Academy Dan"`). Scripts use `load_env_file()` — never `source .env`. **Dollar signs are rejected** so script parsing matches Compose (no shell expansion). See P1-01 / B7 notes in `.env.example`.

Local disposable proof (Git Bash):

```bash
./scripts/dev/run-e2e.sh
./tests/regression/run-failure-injection.sh
./tests/apache/run-acme-auth-test.sh
./tests/regression/test-linux-credentials.sh
```

## Local development (Windows)

```powershell
cd D:\petProject\academy_dan
copy .env.example .env
```

Edit `.env`: replace `CHANGE_ME_*`; set `WP_HOME`/`WP_SITEURL` to `http://localhost:3030`; `WP_ENVIRONMENT_TYPE=local`; `ACADEMY_FORCE_SSL_ADMIN=0`.

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
```

WP-CLI install (Git Bash / WSL):

```bash
./scripts/wp-core-install.sh
./scripts/wp-baseline-install.sh
./scripts/wp-baseline-verify.sh
```

## Planned server deployment order (secure)

### A. Place code and secrets

1. Clone into `/opt/academy_dan` (ensure scripts are executable: `git ls-files -s scripts` → `100755`).
2. `cp .env.example .env` → unique `MYSQL_*` (`openssl rand -base64 32`); `chmod 600 .env`.
3. `WP_HOME`/`WP_SITEURL=https://node.forest-music.ru`; `WP_ENVIRONMENT_TYPE=staging`.
4. `COMPOSE_PROJECT_DIR=/opt/academy_dan`; `BACKUP_ROOT=/var/backups/academy_dan`.
5. `sudo mkdir -p /var/backups/academy_dan /var/www/certbot && sudo chmod 700 /var/backups/academy_dan`.

### B. Apache: ACME on HTTP, WordPress only on HTTPS (P1-07)

Access restriction must gate **HTTPS** before the first public request can reach WordPress. HTTP serves ACME and redirects everything else to HTTPS — it does **not** proxy to WordPress. Noindex is **not** access protection.

Confirmed production scheme (2026-12-01): see `deploy/apache/README.md` and `docs/PHASE_1_5_ACCEPTANCE.md`.

1. Modules: `proxy proxy_http headers rewrite ssl auth_basic authz_core alias`.
2. Install `deploy/apache/academy-dan-access-restriction.inc.example` → `/etc/apache2/sites-available/academy-dan-access-restriction.inc`.
3. `sudo htpasswd -c /etc/apache2/htpasswd-academy-dan editor && sudo chmod 640 /etc/apache2/htpasswd-academy-dan`.
4. Install `deploy/apache/node.forest-music.ru.conf` (ACME Alias + HTTPS redirect only; **no** ProxyPass on `:80`).
5. `a2ensite node.forest-music.ru`; `apache2ctl configtest`; `systemctl reload apache2`.
6. **Do not** enable an unprotected proxy to `:3030` on either port.

### C. Start application stack (loopback only until HTTPS is gated)

```bash
cd /opt/academy_dan
docker compose --env-file .env -f compose.yaml config
docker compose --env-file .env -f compose.yaml up -d
curl -I http://127.0.0.1:3030/
```

### D. Certificate via webroot (ACME independent of WP)

```bash
sudo certbot certonly --webroot -w /var/www/certbot -d node.forest-music.ru
```

Enable SSL vhost from `deploy/apache/node.forest-music.ru-le-ssl.conf.example` (Include restriction + ProxyPass + `X-Forwarded-Proto`). Reload Apache.

```bash
# Unauthenticated HTTPS must return 401 (Basic Auth)
curl -I https://node.forest-music.ru/
# ACME path on HTTP must remain reachable without auth (for renewals)
```

### E. WordPress install (operators only, over protected HTTPS)

```bash
./scripts/wp-core-install.sh
./scripts/wp-baseline-install.sh
./scripts/wp-baseline-verify.sh
```

Then configure Wordfence 2FA (operator UI). First full backup: `./scripts/backup-run.sh full`.

### F. systemd backups

See `deploy/systemd/README.md`. Offsite stays disabled until rclone/rsync is configured under `/etc/academy_dan/`.

### G. Routine updates

```bash
./scripts/pre-upgrade-backup.sh   # mandatory — do not bypass
docker compose --env-file .env -f compose.yaml pull
docker compose --env-file .env -f compose.yaml up -d
# NEVER: docker compose down -v
```

**Plugin / child-theme code updates on the server** are **not** applied by `git pull` alone: WordPress files live in named volume `academy_dan_wp_data`. Copy runtime trees into the volume (exclude plugin `bin/`), then graceful-reload Apache. Full procedure: `docs/DEPLOY_PHASE_2.md`.

## Rollback

See `docs/ROLLBACK.md`. MariaDB: never downgrade by switching image tag over an upgraded datadir.
