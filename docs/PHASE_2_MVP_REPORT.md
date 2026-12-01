# Phase 2–5 — Working schedule MVP report

**Branch:** `feature/schedule-engine`  
**Architecture baseline:** `fe78769` + P1 contracts `1324f22`  
**Local URL:** http://localhost:3030  
**Status:** Working MVP for owner browser verification (no merge/push/SSH)

---

## 1. Architecture P1/P2 corrections

Documented and implemented:

| ID | Contract |
|----|----------|
| P1-1 | Published versions store immutable `snapshot_json` (names + IDs + times + calendar context). History/public read from snapshot. |
| P1-2 | Unique `ads_weeks(calendar_id, week_start=Mon)` with `published_version_id` pointer; building is room property. |
| P1-3 | Optimistic `revision` + `SELECT … FOR UPDATE` week lock protocol on all mutations; HTTP 409 on stale revision. |
| P1-4 | Replacements create a new published version; drafts track `source_published_version_id`; stale draft cannot publish; restore → new draft only. |
| P2 | Period grid validation/overlaps; calendar 5/6 + exceptions; dispatcher caps without `manage_options`; public DTO from published only; InnoDB + soft deactivate. |

---

## 2. Implemented functionality

Plugin `plugins/academy-dan-schedule/`:

- Directories CRUD (groups, teachers, subjects, rooms, buildings) with search/deactivate
- Period grid + academic calendar rules/exceptions
- Week draft editor (day matrix: groups × periods)
- Server conflicts (group/teacher/room overlap, availability, required room, non-teaching day, bad period)
- Draft save, validate, atomic publish
- Copy week (with explicit handling of incompatible days)
- Operational replacements (teacher/room/subject/cancel)
- History + restore-to-draft
- Public shortcode/DTO wired into child theme `/raspisanie/` and home finder/replacements
- Demo seed: 27/50/70 + filled week + replacements

---

## 3. DB schema (prefix `wp_ads_`)

`buildings`, `rooms`, `teachers`, `groups`, `subjects`, `subject_rooms`, `period_sets`, `periods`, `calendars`, `calendar_rules`, `calendar_exceptions`, `availability`, `weeks`, `schedule_versions`, `lessons`, `change_log`, `audit_log`.

Migrations: option `ads_db_version` (currently `1`).

---

## 4. Admin sections (RU)

WP Admin → **Расписание**: Редактор, Группы, Преподаватели, Дисциплины, Кабинеты, Корпуса, Время занятий, Учебный календарь, Замены, История.

---

## 5. How to open the editor

1. Local stack: `docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d`
2. http://localhost:3030/wp-admin/
3. Local demo dispatcher (created for verification only): `dispatcher_demo` / `DispatcherDemo1!`
4. Menu **Расписание → Редактор расписания**

Administrator retains full caps including restore/settings.

---

## 6. Demo seed

```bash
docker compose --env-file .env -f compose.yaml -f compose.local.yaml --profile cli run --rm --no-deps -e HOME=/tmp wpcli plugin activate academy-dan-schedule
docker compose --env-file .env -f compose.yaml -f compose.local.yaml --profile cli run --rm --no-deps -e HOME=/tmp wpcli ads seed-demo
```

Idempotent on directory codes; does not wipe user data; not for production auto-run.

---

## 7. E2E results (local)

| Check | Result |
|-------|--------|
| Smoke P1 script `bin/e2e-smoke.php` | PASS (rename immutable, revision 409, replacement new version, stale draft blocked, public DTO) |
| Public `/raspisanie/` | 200; 27 groups; published notice; live lessons from snapshot |
| Admin matrix as dispatcher | Menu + matrix for 27×5; publish/copy/replace controls present |
| Caps | dispatcher has ads_* edit/publish/replace; no manage_options |
| Home finder/replacements | Uses plugin directories/replacements when active |

Evidence:

- `docs/evidence/phase-2-schedule/public-schedule-desktop.png`
- `docs/evidence/phase-2-schedule/admin-matrix-desktop.png`

---

## 8. Known limitations

- Availability UI is data-model ready; admin CRUD for availability rows is minimal (API/table exist; rich UI later).
- Preferred-room warnings shown in conflict payload; matrix UX for warnings is basic.
- Excel import/export, odd/even polish, free-room search, remember-last-view deferred.
- Demo bell times are fictional.
- Local user `dispatcher_demo` is for lab only — rotate/remove before production.

---

## 9. Codex audit SHA

Provide the tip commit of `feature/schedule-engine` after the MVP implementation commits in this branch (see git log). Do not merge/push until owner + Codex review.
