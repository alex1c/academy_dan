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

## Product layering (future-facing)

```
┌─────────────────────────────────────────────────────┐
│ Presentation (per organization)                     │
│  Kadence (unmodified) + optional child theme        │
│  WP Site Identity / Customizer / Gutenberg          │
│  Branding: name, logo, colours, contacts, socials   │
└──────────────────────────▲──────────────────────────┘
                           │ no hard dependency
┌──────────────────────────┴──────────────────────────┐
│ Schedule domain (universal, configurable)           │
│  calendar · periods · rooms · teachers · groups     │
│  conflicts · copy · history/undo (required later)   │
│  optional modules: auto-scheduler, subgroups, …     │
└─────────────────────────────────────────────────────┘
┌─────────────────────────────────────────────────────┐
│ Platform                                            │
│  WordPress + MariaDB on Docker Compose              │
│  Host Apache TLS · academy_dan_* isolation · DR     │
└─────────────────────────────────────────────────────┘
```

### Design rules

- Universal schedule logic stays independent of theme templates and CSS.
- Cheap features → settings/data. Expensive features → interfaces/hooks until needed.
- Disabled features must not appear as noisy admin chrome (feature flags / capability gates).
- One deployable WordPress app per institution is enough; **no** SaaS multi-tenant control plane and **no** microservice mesh in Phase 1–2.
- Multiple buildings are a **data dimension**, not a reason to split services.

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

Branding guidance: `docs/DESIGN_SYSTEM.md`. Child-theme scaffold: `themes/academy-dan-child/`.

## Persistence

- `academy_dan_wp_data`, `academy_dan_db_data`
- Forbidden in routine ops: `docker compose down -v`
- Isolated drills: `academy_dan_restore_test_*` via `compose.restore-test.yaml`

## Config mounts

`config/wordpress/academy-wp-config*.php`, `mu-plugins/`, `php/uploads.ini`, `baseline/`.

## DR scope

Scripts and systemd units touch only Academy Dan paths/volumes. Other host projects stay untouched.
