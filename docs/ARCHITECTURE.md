# Architecture — Phase 1.0

## Overview

```
Internet
   │
   ▼
Apache2 (host) :80/:443
  ProxyPreserveHost On
  ProxyPass → http://127.0.0.1:3030/
  RequestHeader X-Forwarded-Proto
   │
   ▼
Docker network: academy_dan_net
  wordpress (wordpress:7.1.5-php8.3-apache) — 127.0.0.1:3030 — volume academy_dan_wp_data
       │
       ▼
  db (mariadb:12.3.4) — no host ports — volume academy_dan_db_data

WP-CLI on demand (profile cli): wordpress:cli-2.12.0-php8.3
Host backups: /var/backups/academy_dan/{db,files,full,pre-upgrade,logs}
systemd timers → scripts/backup-run.sh → optional offsite sync
```

## Image pins

| Service | Image tag |
|---------|-----------|
| WordPress | `wordpress:7.1.5-php8.3-apache` |
| MariaDB | `mariadb:12.3.4` |
| WP-CLI | `wordpress:cli-2.12.0-php8.3` |

## Resource budget

Steady total **896 MiB** (WordPress 512 + MariaDB 384). WP-CLI up to 256 MiB only while running.

## Baseline packages

Kadence + UpdraftPlus + Wordfence + User Role Editor + Simple History (free). Details: `docs/WORDPRESS_BASELINE.md`.

## Persistence

- `academy_dan_wp_data`, `academy_dan_db_data`
- Forbidden in routine ops: `docker compose down -v`
- Isolated drills: `academy_dan_restore_test_*` via `compose.restore-test.yaml`

## Config mounts

`config/wordpress/academy-wp-config*.php`, `mu-plugins/`, `php/uploads.ini`, `baseline/`.

## DR scope

Scripts and systemd units touch only Academy Dan paths/volumes. Other host projects stay untouched.