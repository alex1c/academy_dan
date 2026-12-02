# Phase 2 — Schedule MVP inventory

**Branch:** `feature/schedule-engine`  
**Accepted public-demo tip:** `fd0bf9ee894a9b3a7643f4a4aac660f5ff5ede11`  
**Plugin:** 0.2.6 · **Theme:** 0.3.5  
**Architecture baseline:** `docs/SCHEDULE_ARCHITECTURE.md`  
**Closeout:** `docs/PHASE_2_CLOSEOUT.md`

This inventory separates **delivered MVP** from **remaining / deferred** work.  
It does **not** claim production gates or an independent audit are complete.

---

## 1. Implemented (MVP delivered)

### Schedule engine (`plugins/academy-dan-schedule/`)

| Area | Status |
|------|--------|
| Directories CRUD (groups, teachers, subjects, rooms, buildings) + deactivate | Done |
| Period grid without overlapping pairs | Done |
| Academic calendar rules / exceptions (5/6-day weeks) | Done |
| Teacher/room unavailability model + publish blocking | Done (admin UX minimal) |
| Week draft editor (day × period matrix) | Done |
| Conflict check (blocking vs warnings) | Done |
| Draft save / validate / atomic publish + immutable `snapshot_json` | Done |
| Optimistic revision + week lock; HTTP 409 on stale | Done |
| Copy previous week into draft | Done |
| Operational replacements (teacher/room/subject/cancel) → new published version | Done |
| Replacement / version history; restore → new draft only | Done |
| Public DTO + shortcodes from **published** snapshots only | Done |
| Internal notes / private reasons never on public HTML/JSON | Done |
| Required/preferred room rules at publish | Done |
| Demo seed (directories + week); force gated | Done |
| Caps: administrator full `ads_*`; dispatcher without `manage_options` | Done |
| In-admin help + public `/pomoshch/` shortcode | Done |
| Service page for safe demo seed confirm | Done (Phase 2.4) |

### Public portal (child theme + plugin SSR)

| Area | Status |
|------|--------|
| Home finder + «today» SSR | Done |
| `/raspisanie/` SSR week table + mobile day panels | Done |
| GET navigation `view` / `entity` / `week` / `ads_day` | Done |
| Minimal progressive JS (no full-grid wipe) | Done |
| Live replacements teaser | Done |
| Adblock-safe `academy-*` selectors | Done (Phase 2.4) |
| Owner BUG-01 / BUG-02 acceptance on live site | Done |

### Ops / docs

| Area | Status |
|------|--------|
| RU manuals + screenshots under `docs/manuals/` | Done |
| Deploy procedure for **Docker volume** copy | Done (`docs/DEPLOY_PHASE_2.md`) |
| Decision log | Done (`docs/DECISION_LOG.md`) |

---

## 2. Remaining / deferred (not in accepted MVP)

Do **not** start without an explicit owner phase:

| Item | Notes |
|------|-------|
| Excel import/export | Deferred product |
| Free-room search | Deferred |
| Odd/even week polish | Deferred |
| Remember last group/teacher/room/view | Deferred UX (also noted under Phase 1.6) |
| Practice windows / richer practice UX | Deferred |
| Room types / capacity as first-class UX | Partial data; polish deferred |
| Rich availability admin CRUD | Model exists; UI thin |
| Preferred-room warning UX in matrix | Basic today |
| Merge `feature/schedule-engine` → `main` | Owner gate |
| Remove Basic Auth / open full public launch | Blocked on Phase 1.5 production gates |
| Offsite backup, 2FA, SMTP, WAF post-learning, IP behind proxy, branding/PD | Production gates — open |
| Independent Codex / external security audit for Phase 2 | **Not claimed** |
| Subgroups, joint classes, multi-teacher, auto-generation, load accounting, Telegram apps | Phase 2.x / 3.x product roadmap |

---

## 3. DB schema (prefix `wp_ads_`)

`buildings`, `rooms`, `teachers`, `groups`, `subjects`, `subject_rooms`, `period_sets`, `periods`, `calendars`, `calendar_rules`, `calendar_exceptions`, `availability`, `weeks`, `schedule_versions`, `lessons`, `change_log`, `audit_log`.

Migrations: option `ads_db_version` (plugin `ADS_DB_VERSION`).

---

## 4. Local verification (developers)

```bash
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
# Public UI regression (Chrome channel when available):
ADS_PUBLIC_URL=http://localhost:3030 ADS_USE_CHROME=1 \
  node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
```

Server deploy: **never** rely on host `git pull` alone — copy runtime trees into `academy_dan_wp_data` per `docs/DEPLOY_PHASE_2.md`.
