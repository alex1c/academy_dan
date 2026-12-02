# Deploy Phase 2 — schedule plugin / theme to the test server

**Audience:** technical operator with owner authorization.  
**Do not** SSH, push, merge, or disable test protection until the owner explicitly opens that phase.  
**Do not** treat deferred security items or an independent audit as done.

**Accepted public-demo baseline (owner, 2026-12-02):**  
`fd0bf9ee894a9b3a7643f4a4aac660f5ff5ede11` — plugin **0.2.6**, theme **0.3.5**.  
Closeout: `docs/PHASE_2_CLOSEOUT.md`.

---

## Critical server fact (read first)

On the **server**, WordPress document root lives in the **persistent Docker named volume**  
`academy_dan_wp_data` → `/var/www/html` inside the `wordpress` container  
(see `compose.yaml` `volumes: wp_data`).

That is **different from local Windows**, where `compose.local.yaml` bind-mounts
`plugins/academy-dan-schedule` and `themes/academy-dan-child` from the git tree.

Therefore on the server:

| Action | Sufficient? |
|--------|-------------|
| `git pull` in `/opt/academy_dan` | **No** — updates the host checkout only |
| `docker compose exec … apachectl -k graceful` alone | **No** — reloads PHP/Apache but not files in the volume |
| Copy runtime plugin/theme into the volume, then graceful reload | **Yes** |

**Never** copy plugin `bin/` (regression/repro/seed helper scripts) into the public runtime tree.

---

## 0. Preconditions

- [ ] Owner approved deploy window  
- [ ] Access to `scripts/pre-upgrade-backup.sh` / host backup root  
- [ ] Agreed git SHA (or tag) on `feature/schedule-engine`  
- [ ] Secrets stay out of Git (`.env`, dumps, keys)  
- [ ] Residual production gates reviewed (`docs/PHASE_1_5_ACCEPTANCE.md` §4) — listed as residual risk, not “closed”

---

## 1. Pre-upgrade backup (mandatory)

```bash
cd /opt/academy_dan
./scripts/pre-upgrade-backup.sh
```

Record the backup set id / timestamp. Without a verified backup, **stop**.

Optional: UpdraftPlus manual run in addition to the host set.

---

## 2. Fetch the feature branch (explicit refspec)

Do **not** assume a tracking branch already exists on the server.

```bash
cd /opt/academy_dan
git fetch origin 'refs/heads/feature/schedule-engine:refs/remotes/origin/feature/schedule-engine'
git checkout -B feature/schedule-engine origin/feature/schedule-engine
# Verify tip
git rev-parse HEAD
# Expect (or later agreed SHA): fd0bf9ee894a9b3a7643f4a4aac660f5ff5ede11
```

If the checkout already tracks the branch:

```bash
git fetch origin feature/schedule-engine
git merge --ff-only origin/feature/schedule-engine
git rev-parse HEAD
```

---

## 3. Copy runtime files into the WordPress volume

Copy **only** runtime plugin/theme trees. Exclude tests and helper bins.

Suggested approach (from host, with Compose project up):

```bash
cd /opt/academy_dan

# Plugin runtime (exclude bin/ and local evidence)
docker compose --env-file .env -f compose.yaml exec -T wordpress \
  bash -lc 'rm -rf /tmp/ads_in && mkdir -p /tmp/ads_in'
docker compose --env-file .env -f compose.yaml cp \
  plugins/academy-dan-schedule/. wordpress:/tmp/ads_in/academy-dan-schedule
docker compose --env-file .env -f compose.yaml exec -T wordpress \
  bash -lc 'rm -rf /tmp/ads_in/academy-dan-schedule/bin \
    && rm -rf /var/www/html/wp-content/plugins/academy-dan-schedule \
    && mv /tmp/ads_in/academy-dan-schedule /var/www/html/wp-content/plugins/academy-dan-schedule \
    && chown -R www-data:www-data /var/www/html/wp-content/plugins/academy-dan-schedule'

# Child theme runtime
docker compose --env-file .env -f compose.yaml exec -T wordpress \
  bash -lc 'rm -rf /tmp/theme_in && mkdir -p /tmp/theme_in'
docker compose --env-file .env -f compose.yaml cp \
  themes/academy-dan-child/. wordpress:/tmp/theme_in/academy-dan-child
docker compose --env-file .env -f compose.yaml exec -T wordpress \
  bash -lc 'rm -rf /var/www/html/wp-content/themes/academy-dan-child \
    && mv /tmp/theme_in/academy-dan-child /var/www/html/wp-content/themes/academy-dan-child \
    && chown -R www-data:www-data /var/www/html/wp-content/themes/academy-dan-child'
```

Equivalent `rsync`/`tar` pipelines are fine if they:

1. Write into the **volume** path used by the running container  
2. **Omit** `plugins/academy-dan-schedule/bin/`  
3. Preserve ownership suitable for Apache (`www-data`)

Confirm versions inside the container:

```bash
docker compose --env-file .env -f compose.yaml exec -T wordpress \
  bash -lc 'grep -E "Version:|ADS_VERSION" \
    /var/www/html/wp-content/plugins/academy-dan-schedule/academy-dan-schedule.php \
    /var/www/html/wp-content/themes/academy-dan-child/style.css | head'
```

Expect plugin **0.2.6** and theme **0.3.5** for the accepted baseline (or the release notes for a newer SHA).

---

## 4. Reload application (after copy)

```bash
docker compose --env-file .env -f compose.yaml exec -T wordpress apachectl -k graceful
# Confirm health
docker compose --env-file .env -f compose.yaml ps
```

Do **not** use `docker compose down -v`. Recreate the WordPress container only if required — **without** `-v`.

---

## 5. Database migrations

1. Load any admin schedule screen or WP bootstrap so `ADS_DB::maybe_upgrade()` runs.  
2. Confirm no PHP fatals.  
3. If migration fails: restore from §1; do not “fix” schema by hand.

---

## 6. Demo data (explicit confirm only)

- Default seed **must not** overwrite a dense demo week.  
- Admin: **Расписание → Сервис (демо)** with checkbox «Перезаписать» only when intentional.  
- CLI: `wp ads seed-demo --force` or `ADS_CONFIRM_FORCE_SEED=YES` for `bin/force-seed-demo.php` — **operator machine / WP-CLI**, not a public web path.  
- Prefer isolated demo weeks; never wipe owner production weeks casually.

---

## 7. Roles, public pages, leakage checks

Unchanged intent from earlier Phase 2 deploy notes:

- Dispatcher lacks `manage_options` / plugin install / user edit.  
- Public pages via `scripts/wp-portal-seed.sh` if missing (incl. `/pomoshch/`).  
- Internal replacement reasons never on public HTML/JSON.  
- Mobile schedule day switch shows **different lesson titles** when data differs by day.

---

## 8. Rollback

| Trigger | Action |
|---------|--------|
| Bad plugin/theme files | Restore previous trees into the volume from backup / prior copy; graceful reload |
| Bad migration / data | Restore DB (+ files if needed) with `ACADEMY_CONFIRM=YES` |
| Full site broken | `docs/ROLLBACK.md` / `docs/RECOVERY_GUIDE_RU.md` |

---

## 9. Conditions for opening broader public access

All must remain true / owner-authorized:

- [ ] Owner explicitly authorizes opening  
- [ ] Backup + rollback path verified  
- [ ] Demo / acceptance checks passed  
- [ ] No secrets on public pages  
- [ ] Test-site protection policy decided (**default: keep** Basic Auth / allowlist until owner says otherwise)  
- [ ] Deferred security backlog listed as residual risk — **not** marked complete  
- [ ] Independent audit **not** claimed passed by this deploy

---

## 10. Deploy log template

```
Date:
Operator:
SHA:
Backup set (pre-upgrade):
Fetch refspec used:
Plugin version in volume:
Theme version in volume:
bin/ excluded from copy (Y/N):
Graceful reload (Y/N):
Containers healthy (Y/N):
Checklist OK (Y/N):
Public protection still on (Y/N):
Rollback needed (Y/N):
Notes:
```
