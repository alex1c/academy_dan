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
| Lost data | Documented backups outside web root and git |

## Secrets handling

- Create `.env` only on the machine that runs Compose.
- Generate passwords with `openssl rand -base64 32` (or equivalent).
- Never put real teacher/student datasets in the repository.
- Never commit Certbot private keys or `htpasswd` files with real hashes if avoidable; store under `/etc/apache2/` with root-only permissions.

## Proxy / HTTPS trust

`X-Forwarded-Proto` is honored inside WordPress because the container is loopback-only and Apache is the trusted edge. If the publish address ever changes to a non-loopback interface, revisit this before deploy.

## WordPress install policy

- No pre-created administrators and no default passwords in Compose or entrypoints.
- Operators set the first admin password in the official installer (or WP-CLI) interactively.
- Prefer unique admin usernames (not `admin`).

## What Phase 1.0 does not claim

- Full WAF, IDS, or OS hardening beyond Compose/Apache templates.
- Automatic fail2ban/rate limits (may be added later at the host layer).
- Application-layer authorization for schedule editing (future phase).

## Incident notes

If `.env` or a dump is ever committed: rotate all DB passwords immediately, purge Git history or treat the secret as burned, and re-encrypt/restore from clean backups.
