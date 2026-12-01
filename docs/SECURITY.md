# Security — Academy Dan (Phase 1.1.3)

## Threat model (abbreviated)

| Risk | Mitigation |
|------|------------|
| Public GitHub leak of secrets | `.env` gitignored; only `.env.example` with placeholders |
| Accidental DB exposure | MariaDB has no host ports; only on project network |
| Direct internet hit on app port | WordPress bound to `127.0.0.1:3030` |
| Unconfigured WP installer public | Apache **access restriction Include before ProxyPass** (P1-07); ACME on webroot alias |
| Noindex mistaken for access control | `blog_public=0` is SEO only — **not** access protection |
| Container breakout convenience | `privileged: false`, `no-new-privileges`, no Docker socket |
| XSS via theme file editor | `DISALLOW_FILE_EDIT` |
| Debug info leakage | `WP_DEBUG*` off on server; `display_errors=Off` |
| Shared-host collateral damage | Dedicated network/volumes/name prefix `academy_dan_*` |
| Lost data | Host backup **sets** + optional offsite; encrypt offsite at rest |
| Overlapping backup corruption | `flock` without unlinking lock file |
| Accidental destructive restore | `ACADEMY_CONFIRM=YES` + volume ownership asserts |
| Backup theft via web | Backups outside web root; mode `700`/`600`; `umask 077` |
| Passwords in `ps`/history | DB via container `MYSQL_PWD`; WP admin via secret file mount |
| Weak staff accounts | Role separation + Wordfence 2FA (operator-configured) + Simple History |
| Privilege creep for dispatchers | Hardened `dispatcher` role (no install/update/manage_options) |

## Environment loading (P1-01 / B7)

Scripts use `load_env_file()` — Compose-compatible `KEY=VALUE`, quoted values for spaces, **no** `source .env`, **no** shell execution. Values containing `$` are **rejected** so scripts and Compose stay equivalent. See `.env.example`.

## Secrets handling

- Create `.env` only on the machine that runs Compose (`chmod 600`).
- Generate passwords with `openssl rand -base64 32`.
- WP admin: `WP_ADMIN_PASSWORD_FILE` preferred; installer copies the secret onto a Docker volume as uid `33` mode `400`, wipes the host temp file, and never puts the password on Compose argv.
- Offsite: `RCLONE_CONFIG=/etc/academy_dan/rclone.conf` preferred; never in Git.
- Never commit Certbot private keys or production `htpasswd`.
- Encrypt external backup storage (rclone crypt / LUKS / provider SSE).
- Backup manifests are parsed as untrusted data (whitelist schema); they cannot retarget volumes, projects, or credentials.

## Secure recovery of deployment metadata

Store encrypted offline copies of: `.env`, Apache access-restriction include + htpasswd, customized bind mounts, TLS material, rclone/SSH credentials. WordPress backup sets alone are not sufficient to rebuild the host edge.

## Identity and access

- No pre-created administrators in Compose.
- Enable Wordfence Login Security 2FA for administrators before go-live (**configured**, not auto-enforced by install scripts).
- Wordfence WAF learning mode → enabling is an operator step.
- Dispatchers: content only (`docs/WORDPRESS_BASELINE.md`).

## Resource budget (shared ~3.8 GiB host)

Compose limits (steady-state intent): MariaDB ≤384MiB, WordPress ≤512MiB, WP-CLI ≤256MiB; Apache `MaxRequestWorkers 16`; PHP `memory_limit=192M`; backup helper containers `--memory=256m`. Do not invent production capacity numbers — measure on the target host.

## What this phase does not claim

- Full WAF/IDS beyond Wordfence + host Apache (WAF enablement is operator UI).
- Guaranteed offsite replication until explicitly enabled and monitored.
- Production multi-tenant capacity numbers (Compose limits are configured; measure on host).
- Schedule-domain authorization (deferred).
