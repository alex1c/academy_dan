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

## Product layering

```
┌─────────────────────────────────────────────────────┐
│ Presentation (per organization)                     │
│  Kadence + optional child theme · Gutenberg         │
│  Branding settings (MVP)                            │
└──────────────────────────▲──────────────────────────┘
                           │ no hard dependency
┌──────────────────────────┴──────────────────────────┐
│ Schedule domain — MVP (post-infrastructure)         │
│  buildings · calendar+exceptions · periods/bells    │
│  odd/even weeks · rooms/types/capacity              │
│  groups · teacher availability · practice/absences  │
│  preferred rooms · free-room search                 │
│  copy day/week · conflicts · Excel I/O              │
│  archive · change history + restore                 │
│  org feature flags (hide unused UI)                 │
├─────────────────────────────────────────────────────┤
│ Extension seams (deferred — keep slim)              │
│  subgroups · joint classes · multi-teacher lessons  │
│  auto-scheduler · load/curriculum · integrations    │
│  notifications · mobile · (not SaaS multi-tenant)   │
└─────────────────────────────────────────────────────┘
┌─────────────────────────────────────────────────────┐
│ Platform (always on)                                │
│  WordPress + MariaDB · academy_dan_* isolation      │
│  AuthZ · backups · integrity · recovery             │
└─────────────────────────────────────────────────────┘
```

## MVP vs deferred (owner decision)

Full lists: `docs/PROJECT_REQUIREMENTS.md`.

| Always on (not feature-flagged off) | Org-toggleable MVP extras | Deferred |
|-------------------------------------|---------------------------|----------|
| Auth, roles, audit of access where applicable | Odd/even weeks, multi-building UI, capacity fields, Excel, free-room search, etc. | Subgroups, joint classes, auto-scheduler, load/curriculum, integrations, Telegram/push, mobile apps, SaaS multi-tenancy |
| Conflict checks as integrity mechanism | | |
| Change history + restore | | |
| Platform backup/restore | | |

**Extension rule:** prefer clear entities + organization settings + narrow interfaces later. Do **not** invent a premature plugin microkernel or microservice mesh “just in case.”

**Buildings:** first-class in the model; single-building organizations get a simplified UI (no unnecessary building pickers).

**Theme boundary:** schedule domain must not depend on Kadence templates/CSS.

## Design rules

- Disabled optional features → hidden from admin UI.
- One WordPress deployment per institution for replication (Phase 3); not a SaaS control plane.
- Evaluate existing timetable plugins before custom builds (Phase 2), without locking the domain model to a theme.

## Image pins

| Service | Image tag |
|---------|-----------|
| WordPress | `wordpress:7.1.5-php8.3-apache` |
| MariaDB | `mariadb:12.3.4` |
| WP-CLI | `wordpress:cli-2.12.0-php8.3` |

## Resource budget

Steady total **896 MiB** (WordPress 512 + MariaDB 384). WP-CLI up to 256 MiB only while running.

## Baseline packages

Kadence + UpdraftPlus + Wordfence + User Role Editor + Simple History (free).  
Branding: `docs/DESIGN_SYSTEM.md`. Child theme: `themes/academy-dan-child/`.

## Persistence & DR

- Volumes: `academy_dan_wp_data`, `academy_dan_db_data`
- Never `docker compose down -v` in routine ops
- Restore drills: `compose.restore-test.yaml` / `academy_dan_restore_test_*`
- Host scripts/systemd touch **Academy Dan only**

## Config mounts

`config/wordpress/academy-wp-config*.php`, `mu-plugins/`, `php/uploads.ini`, `baseline/`.
