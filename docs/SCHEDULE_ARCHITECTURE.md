# Schedule engine — architecture (Phase 2)

**Branch:** `feature/schedule-engine`  
**Date:** 2026-12-01  
**Status:** READY FOR CODEX ARCHITECTURE REVIEW (implementation not started)  
**Decision:** custom WordPress plugin `academy-dan-schedule` (GPL-compatible), theme-independent

---

## 1. Plugin evaluation (compact)

| Solution | Fit | Verdict |
|----------|-----|---------|
| **Ulcine Timetable** | Studio/term class grids (dance/yoga), booking links; not academic groups/week drafts/replacements/conflicts | Reject — wrong domain |
| **Papex University Schedule** | Groups/teachers/rooms + dated lessons, monthly calendar, XLSX; little evidence of draft→publish, atomic versions, operational replacements, group×period day matrix for dispatchers | Reject as core — would require fork/rebuild of integrity model |
| **WPSchoolPress** | Full school SIS (students, fees, exams…); timetable is a side feature; heavy surface vs our ops portal | Reject — excess scope / coupling |
| **FET** | Strong auto-generator (desktop, AGPL); not a WP runtime; auto-gen is deferred | Defer — optional offline import later, not MVP runtime |

**Chosen approach:** own compact plugin. Ready-made options do not shorten time to *our* MVP (conflicts, publish atomicity, versions, replacements, dispatcher day matrix) without architectural lock-in. Custom keeps the already-accepted public UI and WP roles.

---

## 2. Confirmed scale (from owner)

~27 groups, ~50 teachers, ~70 rooms, one building now, weekly schedule, replacements several times/week, Sep/May 5-day / other academic months 6-day, summer TBD, some subjects tied to rooms, no subgroups/joint classes now, public read without login, admin/dispatcher via WP, real Excel not yet received.

---

## 3. Plugin boundary

- Path: `plugins/academy-dan-schedule/` (Git) → WP plugins dir on install.
- **No** dependency on Kadence or child-theme PHP.
- Public page keeps portal chrome; plugin exposes REST/shortcode/block + replaces demo fixtures when published data exists.
- Tables prefixed `{wpdb->prefix}ads_` (academy-dan-schedule).

---

## 4. Data model

### 4.1 Tables (MariaDB / InnoDB / utf8mb4)

| Table | Purpose |
|-------|---------|
| `ads_buildings` | id, code, name, is_active, sort |
| `ads_rooms` | id, building_id, code, name, room_type (nullable), capacity (nullable), is_active |
| `ads_teachers` | id, code, full_name, is_active |
| `ads_groups` | id, code, name, headcount (nullable), is_active |
| `ads_subjects` | id, code, name, is_active |
| `ads_subject_rooms` | subject_id, room_id, constraint_type ENUM('required','preferred') |
| `ads_period_sets` | id, name, is_default |
| `ads_periods` | id, period_set_id, pair_no, start_time, end_time |
| `ads_calendars` | id, name, timezone default Europe/Moscow |
| `ads_calendar_weeks` | id, calendar_id, week_start DATE (Mon), days_count TINYINT (5|6), week_kind ENUM('normal','odd','even') default normal, note |
| `ads_calendar_exceptions` | id, calendar_id, day DATE, kind ENUM('holiday','transfer','no_lessons'), note |
| `ads_schedule_versions` | id, calendar_id, week_start DATE, building_id (nullable=all/single), status ENUM('draft','published','archived'), title, based_on_version_id, published_at, published_by, created_at, updated_at |
| `ads_lessons` | id, version_id, day_index TINYINT (0=Mon…), period_id, group_id, subject_id, teacher_id, room_id, status ENUM('planned','cancelled','practice'), note |
| `ads_replacements` | id, published_version_id, lesson_id (nullable), effective_date DATE, pair_no, group_id, change_type ENUM('teacher','room','cancel','other'), old_teacher_id, new_teacher_id, old_room_id, new_room_id, subject_id, note, created_by, created_at, is_published |
| `ads_audit_log` | id, actor_id, action, entity_type, entity_id, payload JSON, created_at |

### 4.2 Indexes & integrity

- Unique: `rooms(building_id, code)`, `groups(code)`, `teachers(code)`, `subjects(code)`, `periods(period_set_id, pair_no)`, `schedule_versions(calendar_id, week_start, building_id, status)` **only for at most one published** via partial uniqueness strategy: unique `(calendar_id, week_start, building_id)` WHERE status='published' — if MariaDB version lacks filtered unique, enforce in transaction + unique on `(calendar_id, week_start, building_id, published_slot)` with published_slot=1 for published else NULL/version id.
- Practical MVP: unique key `uq_pub_week (calendar_id, week_start, building_id, is_published_flag)` where `is_published_flag` TINYINT NULL, set `1` only on published row.
- Lesson uniqueness draft: unique `(version_id, day_index, period_id, group_id)` (one lesson per group/slot).
- FKs ON DELETE RESTRICT for referenced dictionaries while lessons/replacements exist; soft-deactivate via `is_active=0`.
- Indexes for conflict scans: `(version_id, day_index, period_id, teacher_id)`, `(…, room_id)`, `(…, group_id)`.

### 4.3 Migrations

- `dbDelta` / versioned migrator on `plugins_loaded` (`ADS_DB_VERSION`).
- No destructive drops without explicit upgrade path.

### 4.4 Deleting reference data

- Hard delete blocked if referenced by any lesson or replacement.
- Dispatcher may deactivate (`is_active=0`); hidden from new picks, kept for history.

---

## 5. Conflicts (server-side only authoritative)

On save lesson / publish / publish replacement, reject (HTTP 409 + structured errors) if:

1. Same teacher, same day+period, two active lessons in version (or replacement making that true).
2. Same group, same day+period, two active lessons.
3. Same room, same day+period, two active lessons.
4. Teacher marked unavailable for that slot (when availability table added — stub interface in MVP, empty = all free).
5. Subject has `required` room set and chosen room not in that set.

Cancelled lessons do not occupy resources. Practice may optionally ignore room conflicts via flag later; MVP: practice still occupies group+teacher unless room null allowed.

Client JS may preview; **server always re-validates**.

---

## 6. Draft, publish, versions

- Editing only on `status=draft` versions (or clone-to-draft).
- **Publish** (single transaction):
  1. Lock week rows.
  2. Validate all lessons.
  3. Archive previous published for same week key (`status=archived`, clear published flag).
  4. Set draft → published, set `published_at`/`published_by`.
  5. Write audit + immutable snapshot optional: JSON blob column `snapshot` on version at publish time for fast restore.
- **Restore:** create new draft from archived/published snapshot or `based_on_version_id` copy of lessons.
- **Copy week:** new draft; shift `week_start`; copy lessons; re-run conflicts.

Replacements attach to **published** week and are themselves draft/published for public visibility (MVP: publish replacement immediately with capability check, still transactional).

---

## 7. Capabilities & admin security

| Cap | Who |
|-----|-----|
| `ads_manage_directories` | administrator |
| `ads_edit_schedule` | administrator, dispatcher |
| `ads_publish_schedule` | administrator, dispatcher (configurable; default both) |
| `ads_manage_replacements` | administrator, dispatcher |
| `ads_view_schedule_admin` | administrator, dispatcher |

- Register caps on activate; map to existing `dispatcher` role from baseline.
- All mutating admin/REST: `current_user_can` + nonce / REST permission callbacks.
- No public write endpoints.
- Rate-limit not required for MVP; rely on WP auth.

---

## 8. Public read API

- REST namespace `academy-dan/v1`:
  - `GET /weeks/{week_start}` → published lessons + replacements for group/teacher/room filters.
  - `GET /directories` → active groups/teachers/rooms (read-only codes/names).
- Shortcode / block feeds the existing `/raspisanie/` template; if no published data → keep empty/demo notice (no fake academy data as “real”).

---

## 9. Editor UX (dispatcher MVP)

**Primary view:** for selected **week + day**, matrix **rows = periods**, **columns = groups** (or filter subset). Cell = subject / teacher / room chips; click opens compact popover (not a full WP post screen).

Secondary: teacher-day and room-day views (read/edit same lessons).

Toolbar: week nav, day tabs (5/6 from calendar week), save draft, validate, publish, copy to next week, open replacements.

Must work for non-developers; Russian UI labels.

Admin pages: thin WP menu “Расписание” with Directories | Weeks | Replacements | Settings — matrix is a custom app page (wp-admin + REST), not dozens of CPT forms.

---

## 10. Integration with visual shell

- Child theme schedule page switches data source from demo JSON to REST when plugin active + published week exists.
- Keep CSS classes (`ad-schedule`, lesson cards, week table) stable; plugin returns DTO matching current public shape.
- Theme never owns writes.

---

## 11. MVP build plan (implementation order after architecture APPROVE)

1. Plugin skeleton, caps, DB migrator, empty admin menu.
2. CRUD directories (building, rooms, teachers, groups, subjects, subject_rooms, periods).
3. Calendar week rows (manual create weeks; 5/6 `days_count`).
4. Draft version + lesson write API + conflict service.
5. Admin day matrix editor (groups × periods).
6. Publish / archive / copy-week.
7. Public REST + wire `/raspisanie/`.
8. Replacements MVP (teacher/room/cancel) on published week.
9. Smoke tests (PHPUnit or wp-cli scripted) for conflicts + publish atomicity.

**Out of MVP implementation (hooks only):** multi-building UI polish, odd/even, practice windows, teacher availability grid, room types/capacity/free-room search, Excel, archive browser UX, remember last view.

---

## 12. Open questions that affect architecture

1. **Official bell times / pair count** for СПб МТА (demo times must not ship as official).
2. **Summer week pattern** (config value only).
3. Whether replacements may target a slot with **no base lesson** (ad-hoc) — MVP assumes yes for cancel/other.
4. Excel column layout once real file arrives (importer adapter later).

Non-blocking for schema: branding approval, SMTP, production gates (infra).

---

## 13. Explicit non-goals (now)

Auto-generation, subgroups, joint classes, multi-teacher lessons, Telegram, mobile apps, 1C, SaaS/multi-tenancy, microservices, React SPA requirement (vanilla/admin + existing portal CSS is enough).
