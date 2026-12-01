# Backup and restore

## Principles

- Store backups **outside** the git tree and **outside** any web root (recommended: `/var/backups/academy_dan`).
- Keep SHA-256 sidecars next to artifacts.
- Never use `docker compose down -v` during routine updates or “cleanup”.
- Test restore on a non-production copy when possible.

## Scripts

| Script | Purpose |
|--------|---------|
| `scripts/backup-db.sh` | `mariadb-dump` → `BACKUP_ROOT/db/*.sql.gz` |
| `scripts/backup-files.sh` | Tar WordPress volume → `BACKUP_ROOT/files/*.tar.gz` |
| `scripts/restore-db.sh` | Gunzip SQL into MariaDB |
| `scripts/restore-files.sh` | Extract tar into `academy_dan_wp_data` |
| `scripts/verify-backup.sh` | Checksum + gzip/tar/SQL smoke checks |

All scripts expect a working `.env` and Docker Compose on the host.

## Backup (server)

```bash
cd /opt/academy_dan
export BACKUP_ROOT=/var/backups/academy_dan
./scripts/backup-db.sh
./scripts/backup-files.sh
./scripts/verify-backup.sh /var/backups/academy_dan/db/academy_dan_YYYYMMDD_HHMMSS.sql.gz
./scripts/verify-backup.sh /var/backups/academy_dan/files/academy_dan_wp_YYYYMMDD_HHMMSS.tar.gz
```

## Restore database

```bash
cd /opt/academy_dan
./scripts/restore-db.sh /var/backups/academy_dan/db/academy_dan_YYYYMMDD_HHMMSS.sql.gz
```

## Restore files

```bash
cd /opt/academy_dan
docker compose --env-file .env -f compose.yaml stop wordpress
./scripts/restore-files.sh /var/backups/academy_dan/files/academy_dan_wp_YYYYMMDD_HHMMSS.tar.gz
docker compose --env-file .env -f compose.yaml start wordpress
```

## Integrity checks

`verify-backup.sh` will:

1. Validate `.sha256` when present.
2. `gunzip -t` / `gzip -t` the artifact.
3. For SQL: peek at dump header for MariaDB/MySQL markers.
4. For tar: list the first entries.

## Retention (suggested)

| Class | Retention |
|-------|-----------|
| Daily | 7 days |
| Weekly | 4 weeks |
| Pre-upgrade | until next successful upgrade + 7 days |

Automate with host cron in a later phase; Phase 1.0 documents manual commands only.

## Local Windows note

Bash scripts target the Ubuntu server (and Git Bash/WSL). On pure PowerShell, use equivalent `docker compose exec` / `docker run` commands from the script bodies, or run via WSL.
