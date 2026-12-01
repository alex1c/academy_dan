# Security — Phase 1.0

## Threat model (abbreviated)

| Risk | Mitigation |
|------|------------|
| Public GitHub leak of secrets | `.env` gitignored; only `.env.example` with placeholders |
| Accidental DB exposure | MariaDB has no host ports; only on `academy_dan_net` |
| Direct internet hit on app port | WordPress bound to `127.0.0.1:3030` |
| Container breakout convenience | `privileged: false`, `no-new-privileges`, no Docker socket |
| XSS via theme file editor | `DISALLOW_FILE_EDIT` |
| Debug info leakage | `WP_DEBUG*` off on server; `display_errors=Off` |
| Search engines indexing staging | mu-plugin forces `blog_public=0` + robots Disallow when not production |
| Unfinished portal discovery | Apache IP allowlist / Basic Auth snippet |
| Shared-host collateral damage | Dedicated network/volumes/name prefix `academy_dan_*` |
| Lost data | Host backups in `/var/backups/academy_dan` + offsite hook |
| Overlapping backup corruption | Exclusive lock in `backup-run.sh` |
| Accidental destructive restore | `ACADEMY_CONFIRM=YES` gate |
| Backup theft via web | Backups outside web root; mode `700`; optional Apache deny snippet |
| Weak staff accounts | Role separation + Wordfence 2FA + Simple History audit |
| Privilege creep for dispatchers | User Role Editor + hardened `dispatcher` role |

## Secrets handling

- Create `.env` only on the machine that runs Compose.
- Generate passwords with `openssl rand -base64 32` (or equivalent).
- Never put real teacher/student datasets in the repository.
- Offsite backup credentials live only in root-only host paths (`RCLONE_CONFIG`, SSH keys) — never in Git.
- Never commit Certbot private keys or production `htpasswd` files.

## Identity and access

- No pre-created administrators and no default passwords in Compose/entrypoints.
- Prefer unique admin usernames (not `admin`).
- Enable Wordfence Login Security 2FA for administrators before go-live.
- Dispatchers get content capabilities only (see `docs/WORDPRESS_BASELINE.md`).
- Simple History remains active as the operational audit log.

## Proxy / HTTPS trust

`X-Forwarded-Proto` is honored inside WordPress because the container is loopback-only and Apache is the trusted edge.

## What Phase 1.0 does not claim

- Full WAF/IDS beyond Wordfence + host Apache.
- Guaranteed offsite replication until `BACKUP_OFFSITE_ENABLED=1` is configured on the server.
- Schedule-domain authorization (future phase).

## Incident notes

If `.env` or a dump is ever committed: rotate all DB passwords immediately, purge Git history or treat the secret as burned, and restore from clean backups.
