# Backup and restore

## Principles

- Store backups in `/var/backups/academy_dan/` (outside git and web root).
- Directory mode `700`; archive/sidecar mode `600`; ops scripts use `umask 077`.
- **Backup sets** under `BACKUP_SETS` (`…/sets/<set_id>/`) are the only restore unit.
- Each set contains `database.sql.gz`, `files.tar.gz`, `.sha256` sidecars, and `manifest.env`.
- Incomplete / failed staging under `…/staging/` is deleted and never eligible for restore or retention.
- SHA-256, gzip, **full SQL stream** verify (no `gunzip|head` under `pipefail`), Python `tarfile` path/link safety, and manifest pairing are mandatory (`verify-backup.sh` + `scripts/lib/verify_tar.py`).
- Exclusive lock (`flock` when available; mkdir fallback; lock inode/dir is **never unlinked** on success path) covers backup/restore/update and mutating `wp.sh` verbs.
- Free-space gate on staging **and** storage (`BACKUP_MIN_FREE_MB`, default 2048).
- Restores require `ACADEMY_CONFIRM=YES`, assert Academy Dan volume ownership, and refuse mixed sets.
- Never use `docker compose down -v` in routine updates.
- Encrypt external/offsite copies at rest (rclone crypt, LUKS volume, or provider SSE) — configure only on the server.

## Consistency (paired backups)

For `full` and `pre-upgrade`, WordPress is **quiesced** (compose stop) while DB dump + files tar run, then started again (success or failure).

| Claim | Status |
|-------|--------|
| MariaDB `--single-transaction` alone guarantees DB↔files consistency | **False — do not claim this** |
| Quiesced WP + dump/tar while WP stopped | **Used here** for this small portal |
| Expected downtime | Short stop of WordPress only (typically under a few minutes at this size) |

`db`-only jobs do **not** quiesce WP (point-in-time DB). Authoritative DR restore uses a **complete set** from `full` / `pre-upgrade`.

## Schedule

| Job | Script mode | systemd unit | Cadence |
|-----|-------------|--------------|---------|
| MariaDB | `db` | `academy-dan-backup-db.timer` | every 4 hours |
| WordPress files | `files` | `academy-dan-backup-files.timer` | daily (quiesced) |
| Full pair | `full` | `academy-dan-backup-full.timer` | weekly |
| Pre-upgrade | `pre-upgrade` | manual / `pre-upgrade-backup.sh` | before WP/theme/plugin/DB changes |

## Orchestrator

```bash
./scripts/backup-run.sh db
./scripts/backup-run.sh files
./scripts/backup-run.sh full
./scripts/backup-run.sh pre-upgrade
```

## Retention

| Class | Keep (newest) | Env |
|-------|---------------|-----|
| DB dumps | 42 | `BACKUP_KEEP_DB` |
| File tars | 14 | `BACKUP_KEEP_FILES` |
| Full sets | 4 | `BACKUP_KEEP_FULL` |
| Pre-upgrade sets | 10 | `BACKUP_KEEP_PREUPDATE` |

Values `< 1` are rejected. Rotation never deletes the **last** complete recoverable set.

## Offsite (optional)

```env
BACKUP_OFFSITE_ENABLED=1
BACKUP_OFFSITE_METHOD=rclone
BACKUP_RCLONE_REMOTE=academy_dan_offsite:academy_dan
RCLONE_CONFIG=/etc/academy_dan/rclone.conf
```

Keep `BACKUP_OFFSITE_ENABLED=0` until configured. Transfer failure → exit `5`, local set kept, failure logged to `logs/failures.log`. systemd uses `ProtectHome=read-only` and `ReadOnlyPaths=-/etc/academy_dan` (prefer config under `/etc/academy_dan`, not only `/root`).

## Restore (exact, set-based)

```bash
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /var/backups/academy_dan/sets/<set_id>
```

Flow: verify set → pre-restore safety backup → `RECOVERY_IN_PROGRESS` flag → stop WP → replace files → `DROP`/`CREATE` database → import → start WP → clear flag.

Failed restore leaves the flag and keeps WordPress stopped so a partial portal is not public.

`restore-db.sh` / `restore-files.sh` / `rollback-wp-update.sh` all require `--set` (no loose-dump bypass).

## Interrupted / failed restore (continue recovery)

1. Check `/var/backups/academy_dan/RECOVERY_IN_PROGRESS` and `logs/restore-state.log`.
2. Keep public proxy restricted; do not mark the portal healthy.
3. **Do not** run a normal restore (it would try to take a new safety backup from a damaged DB).
4. Continue with the documented recovery path (reuses the verified safety set recorded in the marker):

```bash
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh \
  --set /var/backups/academy_dan/sets/<known-good-or-intended-set> \
  --continue-recovery
```

The marker is cleared only after a successful restore and WordPress health checks.

## Abandoned staging (uncatchable kill)

If the host loses power or the process receives an uncatchable signal during backup:

1. Inspect `BACKUP_ROOT/staging/` — treat anything there as **untrusted / incomplete**.
2. Do **not** promote staging into `sets/` by hand.
3. Delete abandoned staging directories after confirming no backup job holds the lock.
4. Run a fresh `./scripts/backup-run.sh full` and `./scripts/verify-backup.sh --set …`.

## Isolated restore drill

```bash
./scripts/test-restore-isolated.sh --set /path/to/sets/<set_id>
```

Creates disposable `academy_dan_drill_*` project/network/volumes/loopback port. Never starts or clears the primary stack. Cleanup removes only drill-created resources (Compose `down -v` plus explicit removal of this drill’s `${PROJECT}_wp_data` / `${PROJECT}_db_data`). The WordPress volume is Compose-created before file extract so it is not left as an unlabeled orphan. Regression: `tests/regression/test-drill-cleanup.sh`.

## Recovering deployment secrets

Backups cover WordPress files + DB. Separately secure (encrypted offsite / offline):

- Server `.env`
- Apache htpasswd / access-restriction include
- Bind-mounted `config/wordpress/*` if customized outside git
- TLS private keys and rclone/SSH credentials

## UpdraftPlus vs host backups

UpdraftPlus (free, pinned) is optional in-wp convenience. **Authoritative** DR is the host `/var/backups/academy_dan` set pipeline. Updates must run `./scripts/pre-upgrade-backup.sh` first — do not bypass.
