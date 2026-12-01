# Backup and restore

## Principles

- Store backups in `/var/backups/academy_dan/` (outside git and web root).
- Directory mode `700` on the server; never publish via Apache.
- SHA-256 sidecars next to artifacts; verify before restore.
- Exclusive lock prevents overlapping backup jobs.
- Free-space gate (`BACKUP_MIN_FREE_MB`, default 2048).
- Logs under `/var/backups/academy_dan/logs/`.
- Never use `docker compose down -v` in routine updates.
- Restores require `ACADEMY_CONFIRM=YES` and affect **Academy Dan only**.

## Schedule

| Job | Script mode | systemd unit | Cadence |
|-----|-------------|--------------|---------|
| MariaDB | `db` | `academy-dan-backup-db.timer` | every 4 hours |
| WordPress files | `files` | `academy-dan-backup-files.timer` | daily |
| Full pair | `full` | `academy-dan-backup-full.timer` | weekly |
| Pre-upgrade | `pre-upgrade` | manual / `pre-upgrade-backup.sh` | before WP/theme/plugin/DB changes |

Install units from `deploy/systemd/` (see README there).

## Orchestrator

```bash
./scripts/backup-run.sh db
./scripts/backup-run.sh files
./scripts/backup-run.sh full
./scripts/backup-run.sh pre-upgrade
```

Features: lock, free-space check, dump/tar, `verify-backup.sh`, rotation, optional offsite sync.

## Retention defaults

| Class | Keep (newest) | Env override |
|-------|---------------|--------------|
| DB | 42 | `BACKUP_KEEP_DB` |
| Files | 14 | `BACKUP_KEEP_FILES` |
| Full | 4 | `BACKUP_KEEP_FULL` |
| Pre-upgrade | 10 | `BACKUP_KEEP_PREUPDATE` |

## Offsite storage (no credentials in Git)

```env
BACKUP_OFFSITE_ENABLED=1
BACKUP_OFFSITE_METHOD=rclone   # or rsync
BACKUP_RCLONE_REMOTE=academy_dan_offsite:academy_dan
RCLONE_CONFIG=/root/.config/rclone/rclone.conf
# or
BACKUP_RSYNC_TARGET=backup@host:/data/academy_dan
```

Configure rclone/SSH keys only on the server. `scripts/backup-offsite-sync.sh` never expects secrets inside the repository.

## Restore (paired)

```bash
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh \
  /var/backups/academy_dan/full/academy_dan_full_STAMP.sql.gz \
  /var/backups/academy_dan/full/academy_dan_full_STAMP.tar.gz
```

Creates a pre-restore safety backup automatically.

## Isolated restore drill

```bash
./scripts/test-restore-isolated.sh
```

Uses `compose.restore-test.yaml` and volumes `academy_dan_restore_test_*` only, then destroys **those** volumes. Production `academy_dan_*` volumes stay untouched.

## UpdraftPlus vs server backups

UpdraftPlus (free) is installed for convenience inside wp-admin. **Authoritative** disaster recovery is the host-level `/var/backups/academy_dan` pipeline.
