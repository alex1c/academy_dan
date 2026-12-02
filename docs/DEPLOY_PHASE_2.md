# Deploy Phase 2 — schedule plugin to test server

**Audience:** technical operator with owner authorization.  
**Do not** SSH, push, merge, or disable test protection until the owner explicitly opens that phase.  
**Do not** treat deferred security items as done.

Baseline documentation commit for Phase 2.1 start: `e828005…` (see git history for tip SHA after docs land).

---

## 0. Preconditions

- [ ] Owner approved deploy window  
- [ ] Access to server backup scripts / UpdraftPlus as applicable  
- [ ] Release artifact: git tag or agreed SHA of `feature/schedule-engine`  
- [ ] Local acceptance: `docs/DEMO_TEST_CHECKLIST_RU.md` green on a clean check  
- [ ] Secrets stay out of Git (`.env`, dumps, keys)

---

## 1. Backup before install

1. Notify dispatchers of a short freeze on schedule edits.  
2. Server-side consistent backup (preferred): follow `docs/RECOVERY_GUIDE_RU.md` / pre-upgrade backup script.  
3. Optional WordPress-level: UpdraftPlus manual run.  
4. Record backup set id / timestamp in the deploy log.

Without a verified backup, **stop**.

---

## 2. Install / update plugin and theme assets

1. Deploy `plugins/academy-dan-schedule/` (and child theme if menus/help fallback changed).  
2. Ensure Compose/image pins unchanged unless this deploy intentionally includes infra (default: **no**).  
3. Activate plugin if first install: WP Admin → Plugins, or WP-CLI `plugin activate academy-dan-schedule`.  
4. Confirm `ADS_VERSION` / `ADS_DB_VERSION` match the release notes.

---

## 3. Safe database migrations

1. Load any admin screen or run a WP bootstrap so `ADS_DB::maybe_upgrade()` runs.  
2. Confirm no PHP fatals in logs.  
3. Spot-check tables used by the schedule plugin (directories, weeks, versions, change log).  
4. If migration fails: **do not** continue seeding — restore from §1 and escalate.

Migrations must be forward-only and idempotent as shipped; do not hand-edit production rows to “fix” schema.

---

## 4. Demo data (test server only)

1. Use the plugin/demo seed paths agreed for the test environment (never overwrite owner production weeks casually).  
2. Prefer dedicated demo weeks and demo users (`dispatcher` role).  
3. After demos, remove throwaway weeks if the environment is shared.  
4. Do **not** leave passwords in tickets or public docs.

On local Windows the owner draft week must remain untouched; mutating drills use isolated weeks (see prior ops notes / `bin/*isolated*`).

---

## 5. Roles and capabilities

1. Run capability ensure (plugin boot / activation): administrator has full `ads_*` set; dispatcher has `ADS_Caps::DISPATCHER` only.  
2. Confirm dispatcher **lacks** `manage_options`, plugin install, and user edit.  
3. Confirm «Инструкция админа» (`ads-help-admin`) is invisible/forbidden without `manage_options`.  
4. Confirm «Инструкция» (`ads-help`) works for dispatcher.  
5. Create or verify demo dispatcher login; force password change policy as required by academy.

---

## 6. Public pages

1. Run or re-run `scripts/wp-portal-seed.sh` if pages/menus missing (safe to re-run).  
   This is the **canonical** way to create `/pomoshch/` («Помощь») with `[academy_dan_help]` and the menu item — no manual SQL / DB edits.  
2. Verify: Главная, Расписание, Замены, Новости, Объявления, Контакты, **Помощь**.  
3. Shortcode `[academy_dan_help]` renders on `/pomoshch/`.  
4. Public schedule filters by group / teacher / room correctly.  
5. Mobile ~390 px layout usable.  
6. Fallback menu in the child theme also lists «Помощь» if a WP menu is not assigned yet.

---

## 7. No leakage of internal notes / replacement reasons

1. Create a test replacement with a distinctive internal reason string **on an isolated week**.  
2. Fetch public schedule/replacements JSON and HTML.  
3. Assert the distinctive string is **absent**.  
4. Clean up the isolated week.  
5. Spot-check that staff UI still shows the internal reason.

---

## 8. Rollback plan

| Trigger | Action |
|---------|--------|
| PHP fatal / white screen | Disable plugin via WP-CLI or rename plugin dir; restore previous plugin files |
| Bad migration / data | Restore DB (+ files if needed) from §1 backup with `ACADEMY_CONFIRM=YES` gates |
| Public content wrong | Unpublish week / undo replacement; fix and republish |
| Full site broken | Follow `docs/ROLLBACK.md` / `docs/RECOVERY_GUIDE_RU.md` |

Record rollback decision and time in the deploy log.

---

## 9. Conditions for opening public access

Public (or wider academy) access is allowed only when **all** are true:

- [ ] Owner explicitly authorizes opening  
- [ ] Backup + rollback path verified  
- [ ] Demo checklist passed  
- [ ] No secrets on public pages  
- [ ] Test-site protection policy decided (keep basic auth / IP allowlist **until** owner says otherwise — default: **keep protection**)  
- [ ] Deferred security backlog reviewed; remaining items listed as residual risk, not “done”

---

## 10. Deploy log template

```
Date:
Operator:
SHA:
Backup set:
Plugin version:
Migration OK (Y/N):
Checklist OK (Y/N):
Public protection still on (Y/N):
Rollback needed (Y/N):
Notes:
```
