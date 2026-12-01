# Rollback procedures — Academy Dan

Destructive steps require `ACADEMY_CONFIRM=YES`. Restores target only configured Academy Dan volumes (`ACADEMY_WP_VOLUME` / `ACADEMY_DB_VOLUME`, default `academy_dan_*`).

## Distinguish two rollbacks

| Kind | What changes | What does **not** |
|------|----------------|-------------------|
| **Git rollback** | Scripts, Compose pins, Apache templates, docs in the working tree | WordPress DB/media/themes in Docker volumes |
| **Persistent-state rollback** | DB + files via a verified backup **set** | Git revision (unless you also switch commits) |

## 1. Roll back application Git revision

```bash
cd /opt/academy_dan
./scripts/pre-upgrade-backup.sh
git fetch --all
git log --oneline -n 20
git switch --detach <commit_sha>   # or hotfix branch
docker compose --env-file .env -f compose.yaml up -d
```

## 2. Roll back Docker image pins (WordPress / CLI)

1. `./scripts/pre-upgrade-backup.sh`
2. Edit `compose.yaml` to previously known-good **compatible** tags.
3. `docker compose --env-file .env -f compose.yaml pull && ... up -d`
4. Never run `down -v`.

### MariaDB — never “downgrade by tag”

**Do not** point Compose at an older `mariadb:` tag over an already-upgraded datadir. That can corrupt InnoDB.

Safe options:

1. Keep the newer MariaDB image and restore **logical** SQL from a backup set into a clean database (`restore-consistent.sh` DROP/CREATE + import).
2. Or create **new** empty volumes, start a compatible MariaDB major, and import the logical dump — then cut traffic after verification.

Record image tags in each set’s `manifest.env` (`db_image=`, `compatible_mariadb_major=`).

Current pins:

- `wordpress:7.1.5-php8.3-apache`
- `mariadb:12.3.4`
- `wordpress:cli-2.12.0-php8.3`

## 3. Restore matched backup set (persistent state)

```bash
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set /var/backups/academy_dan/sets/<set_id>
```

Creates a pre-restore safety set, sets `RECOVERY_IN_PROGRESS`, replaces files, recreates the database, then clears the flag on success.

## 4. Failed WordPress / plugin / theme update

```bash
./scripts/pre-upgrade-backup.sh   # mandatory before updates
# ... update fails ...
ACADEMY_CONFIRM=YES ./scripts/rollback-wp-update.sh --set /var/backups/academy_dan/sets/<pre-upgrade-set_id>
```

## 5. Interrupted restore

1. Check `/var/backups/academy_dan/RECOVERY_IN_PROGRESS` and `logs/restore-state.log`.
2. Keep Apache access restriction enabled — do not treat the portal as healthy.
3. Re-run `--set` restore from a known-good complete set (or the automatic pre-restore safety set).

## 6. Confirmation gate

Scripts refuse unless `ACADEMY_CONFIRM=YES`. Volume names must match Academy Dan prefixes.
