# Rollback procedures — Academy Dan

Destructive steps require `ACADEMY_CONFIRM=YES`. All restores target **Academy Dan volumes only** (`academy_dan_wp_data`, `academy_dan_db_data`).

## 1. Roll back application Git revision

On the server project directory (`/opt/academy_dan`):

```bash
git fetch --all
git log --oneline -n 20
# Inspect the target commit, then:
ACADEMY_CONFIRM=YES git switch --detach <commit_sha>   # or: git checkout <commit_sha>
# Prefer a new branch for hotfixes instead of rewriting history.
./scripts/pre-upgrade-backup.sh
docker compose --env-file .env -f compose.yaml up -d
```

Git rollback changes **scripts/templates/docs** only. WordPress content lives in Docker volumes — restore those separately if needed.

## 2. Roll back Docker image pins

1. Edit `compose.yaml` to the previously known-good tags (record them in weekly `.meta` files under `BACKUP_ROOT/full/`).
2. `./scripts/pre-upgrade-backup.sh`
3. `docker compose --env-file .env -f compose.yaml pull`
4. `docker compose --env-file .env -f compose.yaml up -d`
5. Never run `down -v`.

Current Phase 1.0 pins:

- `wordpress:7.1.5-php8.3-apache`
- `mariadb:12.3.4`
- `wordpress:cli-2.12.0-php8.3`

## 3. Restore matched files + database pair

```bash
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh \
  /var/backups/academy_dan/full/academy_dan_full_STAMP.sql.gz \
  /var/backups/academy_dan/full/academy_dan_full_STAMP.tar.gz
```

## 4. Failed WordPress / plugin / theme update

```bash
ACADEMY_CONFIRM=YES ./scripts/rollback-wp-update.sh \
  /var/backups/academy_dan/pre-upgrade/academy_dan_pre_STAMP.sql.gz \
  /var/backups/academy_dan/pre-upgrade/academy_dan_pre_STAMP.tar.gz
```

Always create `pre-upgrade` backups **before** updating:

```bash
./scripts/pre-upgrade-backup.sh
```

## 5. Confirmation gate

Scripts call `confirm_destructive` and refuse to proceed unless:

```bash
export ACADEMY_CONFIRM=YES
```

## 6. Future schedule system (not implemented in Phase 1.0)

When the timetable domain is built, it **must** include:

- change history for schedule edits;
- undo of individual operations;
- restore of a specific week version;

independent of WordPress core backups where practical.
