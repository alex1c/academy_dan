# Schedule engine — architecture (Phase 2+)

**Branch:** `feature/schedule-engine`  
**Status:** APPROVED WITH P1 CORRECTIONS (Codex) — contracts below are binding for implementation  
**Decision:** custom WordPress plugin `academy-dan-schedule` (GPL-compatible), theme-independent

---

## 1. Plugin evaluation (compact)

| Solution | Fit | Verdict |
|----------|-----|---------|
| **Ulcine Timetable** | Studio/term class grids; not academic groups/week drafts/replacements/conflicts | Reject — wrong domain |
| **Papex University Schedule** | Groups/teachers/rooms + dated lessons; weak draft→publish / versions / dispatcher matrix | Reject as core |
| **WPSchoolPress** | Full SIS; timetable is a side feature | Reject — excess scope |
| **FET** | Offline auto-generator (AGPL); auto-gen deferred | Defer — not MVP runtime |

**Chosen approach:** own compact plugin. Ready-mades do not shorten time to our MVP without lock-in.

---

## 2. Confirmed scale (from owner)

~27 groups, ~50 teachers, ~70 rooms, one building now, weekly schedule, replacements several times/week, Sep/May 5-day / other academic months 6-day, summer TBD, some subjects tied to rooms, no subgroups/joint classes now, public read without login, admin/dispatcher via WP, real Excel not yet received.

---

## 3. Plugin boundary

- Path: `plugins/academy-dan-schedule/` → WP plugins dir (local Compose bind-mount).
- **No** dependency on Kadence or child-theme PHP.
- Public UI: plugin shortcode/renderer + DTO; theme may style only.
- Tables: `{wpdb->prefix}ads_*`, InnoDB, utf8mb4.
- Deactivation does **not** drop tables/data.

---

## 4. Data model (P1-corrected)

### 4.1 Week as unique publication unit (P1-2)

`ads_weeks` — one row per `(calendar_id, week_start)`:

| Column | Notes |
|--------|--------|
| id | PK |
| calendar_id | FK |
| week_start | DATE, **always Monday** |
| period_set_id | One time grid for the week |
| published_version_id | Pointer to current published version (nullable) |
| draft_version_id | Current editable draft (nullable) |
| created_at / updated_at | |

- **Unique:** `(calendar_id, week_start)`.
- Building is a property of **rooms**, not of the week key. One academy-wide publication per calendar week.
- Week row exists **before** first publish and is locked (`SELECT … FOR UPDATE`) for concurrent ops.

### 4.2 Versions (P1-1, P1-3, P1-4)

`ads_schedule_versions`:

| Column | Notes |
|--------|--------|
| id | PK |
| week_id | FK → ads_weeks |
| status | `draft` \| `published` \| `archived` |
| revision | Optimistic concurrency counter (drafts); bumped on every mutating write |
| based_on_version_id | Parent version (copy/restore/replacement lineage) |
| source_published_version_id | Published version this draft was forked from; must match `weeks.published_version_id` at publish time or reject |
| operation_type | `create` \| `edit` \| `publish` \| `replacement` \| `restore` \| `copy` |
| operation_note | Free text (e.g. replacement reason) |
| snapshot_json | **Required** when status=`published`: immutable display + integrity payload |
| published_at / published_by | Set on publish/replacement |
| created_at / updated_at / created_by | |

**Immutable snapshot (P1-1)** must include for every lesson and applied calendar context:

- Directory **IDs** (group, subject, teacher, room, building, period).
- Display names: group, subject, teacher, room code/name, building name (if any).
- Lesson date, day_index, pair_no, start_time, end_time.
- Lesson status; replacement/operation metadata applied in that version.
- Calendar parameters used (days_count / working days / exceptions affecting the week).

Public pages and history **read only from `snapshot_json`**, never by re-joining live directories. Renaming a room/teacher must not change past publications. No per-directory versioning.

### 4.3 Lessons (mutable only on drafts)

`ads_lessons` — rows for draft (and copied into new versions on publish/replacement):

| Column | Notes |
|--------|--------|
| id | PK |
| version_id | FK |
| day_index | 0=Mon … |
| period_id | Must belong to week’s `period_set_id` |
| group_id / subject_id / teacher_id / room_id | FKs |
| status | `planned` \| `cancelled` |
| note | |

Unique: `(version_id, day_index, period_id, group_id)`.

Published versions keep lesson rows as a structured copy for conflict checks on the next replacement; **display** still comes from snapshot.

### 4.4 Directories & calendar

| Table | Purpose |
|-------|---------|
| `ads_buildings` | code, name, is_active, sort |
| `ads_rooms` | building_id, code, name, is_active |
| `ads_teachers` | code, full_name, is_active |
| `ads_groups` | code, name, is_active |
| `ads_subjects` | code, name, is_active |
| `ads_subject_rooms` | subject_id, room_id, constraint_type `required`\|`preferred` |
| `ads_period_sets` | name, is_default |
| `ads_periods` | period_set_id, pair_no, start_time, end_time — start < end; no overlap within set |
| `ads_calendars` | name, timezone (WP timezone by default; not hard-coded academy rules in core) |
| `ads_calendar_rules` | month (1–12) or range → default `days_count` (demo: Sep/May=5, other academic months=6) |
| `ads_calendar_exceptions` | day, kind `holiday`\|`no_lessons`\|`transfer`, note |
| `ads_availability` | entity_type `teacher`\|`room`, entity_id, date (or weekday), start_time, end_time, kind `unavailable` |
| `ads_change_log` | version_id, actor_id, operation_type, lesson_key, before_json, after_json, reason, created_at |
| `ads_audit_log` | actor_id, action, entity_type, entity_id, payload JSON, created_at |

### 4.5 Indexes & integrity

- Unique weeks `(calendar_id, week_start)`.
- Unique periods `(period_set_id, pair_no)`.
- Unique rooms `(building_id, code)`; groups/teachers/subjects `code`.
- Lesson uniqueness as above.
- Conflict scan indexes: `(version_id, day_index, teacher_id)`, `(…, room_id)`, `(…, group_id)`, plus period join for interval checks.
- FK ON DELETE RESTRICT; soft-deactivate directories (`is_active=0`).

### 4.6 Migrations

- Versioned migrator (`ADS_DB_VERSION` option); schema version updated **only after** successful migration.
- Check every SQL result; fail closed.

---

## 5. Concurrency protocol (P1-3)

All schedule mutations (edit lesson, save draft batch, publish, replacement, copy, restore→draft):

1. `START TRANSACTION`
2. `SELECT … FROM ads_weeks WHERE id=? FOR UPDATE` (multi-week: lock by ascending `week_id`)
3. Verify expected `revision` (and version status); mismatch → **HTTP 409**, rollback, Russian message to refresh
4. Server validation
5. Conflict checks
6. Write changes
7. Bump `revision` on the draft version (and any protocol fields)
8. `COMMIT` — on any error `ROLLBACK`; previous published pointer untouched

No long-lived user locks. Optimistic concurrency via draft `revision`.

---

## 6. Publish & replacements (P1-4)

**Publish draft:**

1. Lock week; verify draft `revision` and `source_published_version_id == weeks.published_version_id` (or both null).
2. If stale → 409: offer “create new draft from current publication” (no auto-merge in MVP).
3. Validate + conflicts (blocking).
4. Build immutable `snapshot_json`.
5. Archive previous published (`status=archived`); set new version `published`; update `weeks.published_version_id`; clear or detach draft pointer; write change/audit log.
6. Atomic — no mixed old/new public state.

**Operational replacement:** creates a **new immutable published version** from the current published effective lessons (inherit prior replacements). Supports teacher / room / subject / cancel. Conflicts checked on resulting set. Failures leave previous publication intact. History via `ads_change_log` + version `operation_type=replacement`.

**Restore:** always creates a **new draft** from historical snapshot; never mutates archived/published rows.

---

## 7. Conflicts (server authoritative)

Blocking:

1. Teacher two active lessons with overlapping `[start,end)` same calendar day.
2. Group two active lessons overlapping intervals.
3. Room two active lessons overlapping intervals.
4. Teacher/room availability violation.
5. Subject `required` room constraint violated.
6. Lesson on non-teaching day (calendar / exception).
7. Period not in week’s period set; invalid/overlapping period definitions on write.

Cancelled lessons do not occupy resources. Preferred room → warning only, not publish block.

Interval model: half-open `[start, end)`.

---

## 8. Capabilities

| Cap | dispatcher | administrator |
|-----|------------|---------------|
| `ads_manage_directories` | yes | yes |
| `ads_edit_schedule` | yes | yes |
| `ads_publish_schedule` | yes | yes |
| `ads_manage_replacements` | yes | yes |
| `ads_view_schedule_admin` | yes | yes |
| `ads_manage_settings` | no | yes |
| `ads_restore_versions` | no | yes |

Do **not** grant dispatcher `manage_options` / `install_plugins`. Nonce ≠ authorization; every admin GET/mutation checks caps. Public API is read-only from published snapshots.

---

## 9. Public API & UI

- REST `academy-dan/v1` public: published weeks DTO only (from snapshot).
- Admin REST: cap-gated + nonce.
- Shortcode/renderer with own assets; **never** call `academy_dan_demo_*`.
- Empty published state → honest empty UI (no fictional lessons).
- Theme keeps chrome/CSS; no business logic.

Editor: day matrix **rows = groups**, **columns = periods**; week/day switch; cell popover; Russian UI under WP Admin «Расписание».

---

## 10. Copy week

Copy published → new draft on target week. Validate target calendar days, period set, active directories, availability, conflicts. Do not overwrite existing draft without confirm. Do not silently drop Saturday lessons when copying into a 5-day week — surface problems for dispatcher decision.

---

## 11. MVP scope / non-goals

**In:** directories, calendar, editor, conflicts, draft/publish, public view, copy week, replacements, history/restore draft, demo seed.

**Later:** Excel, odd/even polish, practice windows, room types/capacity/free-room search, remember last view, extra reports.

**Never now:** auto-gen, subgroups, joint classes, multi-teacher, Telegram, 1C, mobile apps, SaaS, microservices, heavy SPA frameworks.

---

## 12. Open questions (architecture-affecting only)

1. Official bell times / pair count (demo times must not be shipped as official).
2. Summer week pattern (config only).
3. Excel layout once real file arrives.
