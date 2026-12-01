# WordPress baseline (Phase 1.0)

Reproducible install via WP-CLI. Free wordpress.org packages only.

## Compatibility matrix (checked 2026-12-01)

Stack: WordPress `7.1.5` + PHP `8.3` (image `wordpress:7.1.5-php8.3-apache`).

| Package | Slug | License | Requires WP | Requires PHP | Fits stack? | Notes |
|---------|------|---------|-------------|--------------|-------------|-------|
| Kadence (free theme) | `kadence` | GPL (free theme; paid Pro **not** installed) | ≥ 6.6 | ≥ 7.4 | Yes | Primary theme candidate |
| UpdraftPlus (free) | `updraftplus` | GPL-3.0-or-later | ≥ 3.9 | — | Yes | In-app backups; **server** backups remain authoritative |
| Wordfence Security (free) | `wordfence` | Free + optional paid | ≥ 4.7 | ≥ 7.0 | Yes | Firewall, login security, **2FA** |
| User Role Editor (free) | `user-role-editor` | GPL-2.0-or-later | ≥ 4.7 | ≥ **8.2** | Yes (PHP 8.3) | Role separation |
| Simple History (free) | `simple-history` | GPL-2.0-or-later | ≥ 6.3 | ≥ 7.4 | Yes | Action audit log |

## Deferred (later phases — do not install in 1.0)

- WP Mail SMTP
- WP Super Cache
- Yoast SEO (`wordpress-seo`)
- Elementor and page-builder stacks
- Ulcine Timetable / any schedule plugin (separate test phase)
- Any paid “Pro” / premium extensions

## WP-CLI image pin

`wordpress:cli-2.12.0-php8.3` (Compose profile `cli`).

## Install order (safe)

1. Start Compose stack; wait until healthy.
2. Complete core install (`scripts/wp-core-install.sh`) **or** browser installer — admin password chosen at that moment (never pre-seeded in Git).
3. Run `scripts/wp-baseline-install.sh`.
4. Run `scripts/wp-baseline-verify.sh`.
5. Enable Wordfence 2FA for administrators (see `docs/ADMIN_GUIDE_RU.md`).
6. Take a full server backup before any further changes.

## Roles model (baseline)

| Role | Purpose | Typical tools |
|------|---------|---------------|
| Administrator | Full technical control | plugins, users, Wordfence, UpdraftPlus |
| `dispatcher` (Диспетчер) | Day-to-day content / future schedule edits | posts/pages; **no** plugin/theme/install caps |
| Editor (optional) | Broader editorial | may be unused if dispatcher is enough |
| Subscriber | unused for staff | — |

Dispatchers must not install plugins, edit themes, or manage users.

## Helper scripts

| Script | Purpose |
|--------|---------|
| `scripts/wp.sh` | Run WP-CLI against the live volume |
| `scripts/wp-core-install.sh` | `wp core install` with prompted admin password |
| `scripts/wp-baseline-install.sh` | Theme + plugins + locale + dispatcher role |
| `scripts/wp-baseline-verify.sh` | Assert packages present/active |
