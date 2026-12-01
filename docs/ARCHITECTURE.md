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
  ┌─────────────────────────────┐
  │ wordpress                   │
  │ wordpress:7.1.5-php8.3-apache│
  │ publish 127.0.0.1:3030→80   │
  │ volume: academy_dan_wp_data │
  └──────────────┬──────────────┘
                 │ db:3306
  ┌──────────────▼──────────────┐
  │ db                          │
  │ mariadb:12.3.4              │
  │ no host ports               │
  │ volume: academy_dan_db_data │
  └─────────────────────────────┘
```

## Components

| Component | Role |
|-----------|------|
| Host Apache2 | TLS termination, vhost routing, optional access restriction |
| WordPress (Apache in container) | CMS for news/announcements; future schedule UI host |
| MariaDB | Persistent application database |
| Compose project network | Isolates Academy Dan from other stacks on the VM |
| Named volumes | Survive container recreation; never removed by routine updates |

## Image pins

| Service | Image tag | Rationale |
|---------|-----------|-----------|
| WordPress | `wordpress:7.1.5-php8.3-apache` | Official Apache variant; concrete patch version (not `latest`) |
| MariaDB | `mariadb:12.3.4` | Current stable LTS line; concrete patch version |

## Resource budget (shared 3.8 GiB host)

Target combined container limit ≈ **896 MiB** (under 1 GiB):

| Service | CPU limit | Memory limit | Notes |
|---------|-----------|--------------|-------|
| `db` | 0.50 | 384 MiB | InnoDB buffer pool 192M; low connection cap |
| `wordpress` | 0.75 | 512 MiB | Apache + PHP; `memory_limit=256M` in PHP ini |

Reservations are lower so co-located projects can still schedule CPU/RAM.

## Trust boundary for HTTPS headers

WordPress binds only to loopback. The only expected client is host Apache, which sets `X-Forwarded-Proto`. Therefore reading that header inside WordPress is acceptable for this topology. Do not publish WordPress on `0.0.0.0` without revisiting proxy trust.

## Local vs server

| Aspect | Server (`compose.yaml`) | Local (`compose.yaml` + `compose.local.yaml`) |
|--------|-------------------------|-----------------------------------------------|
| URLs | `https://node.forest-music.ru` | `http://localhost:3030` |
| `FORCE_SSL_ADMIN` | true | false |
| `WP_DEBUG_LOG` | false | true (display still off) |
| Access lock | Apache restriction snippet | usually open on localhost |

## Persistence

- `academy_dan_wp_data` → `/var/www/html`
- `academy_dan_db_data` → `/var/lib/mysql`

**Forbidden in routine ops:** `docker compose down -v` (destroys volumes).

## WordPress configuration mounts

| Host path | Container path | Purpose |
|-----------|----------------|---------|
| `config/wordpress/academy-wp-config.php` | `/usr/local/etc/wordpress/academy-wp-config.php` | Server wp-config extras (HTTPS trust, `DISALLOW_FILE_EDIT`, URLs) |
| `config/wordpress/academy-wp-config.local.php` | same path (overlay) | Local debug-friendly extras via `compose.local.yaml` |
| `config/wordpress/mu-plugins/` | `/var/www/html/wp-content/mu-plugins` | Locale/timezone/noindex bootstrap |
| `config/wordpress/php/uploads.ini` | PHP `conf.d` | Upload/memory/timezone PHP settings |

`WORDPRESS_CONFIG_EXTRA` only contains `require_once` of the mounted file so Docker Compose cannot interpolate PHP `$` variables.

## Future phases (not implemented here)

Schedule domain data, custom plugins/themes under `plugins/` and `themes/`, and staff auth workflows will attach to this foundation without redesigning the network/proxy model.
