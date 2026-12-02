# Phase 2 acceptance — schedule engine + documentation

**Branch:** `feature/schedule-engine`  
**Documentation baseline (Phase 2.1 start):** `e8280054de636cb67d08c6e54e2545fb028e2ece`  
**Owner-accepted public demo tip (Phase 2 closeout):** `fd0bf9ee894a9b3a7643f4a4aac660f5ff5ede11`  
**Scope of this document:** criteria to accept Phase 2 work for **test-server / public demo** handoff.  
Deferred security hardening items from earlier phases are **not** auto-accepted by this checklist.  
Independent security audit is **not** declared passed by this sign-off.

---

## 1. Functional acceptance (engine)

| # | Criterion | Evidence |
|---|-----------|----------|
| F1 | Directories: groups, teachers, subjects, rooms, buildings CRUD + deactivate | Admin UI + REST |
| F2 | Periods grid without overlapping pairs | Admin «Время занятий» |
| F3 | Academic calendar exceptions | Admin «Учебный календарь» |
| F4 | Teacher/room unavailability blocks publish | Conflicts report |
| F5 | Draft create / edit / delete lessons | Editor matrix |
| F6 | Copy previous week into draft | Copy action |
| F7 | Conflict check separates blocking vs warnings | Validate button |
| F8 | Publish creates immutable snapshot | History versions |
| F9 | Operational replacements publish immediately | Replacements desk |
| F10 | Replacement history + undo path | Replacements UI |
| F11 | `internal_note` / internal reason never on public DTO | Public REST + pages |
| F12 | Public filter by stable group/teacher/room id | `bin/public-filter-regression.php` |
| F13 | Home «today» + compact live replacements | Public UI |
| F14 | Required/preferred rooms enforced as designed | Publish conflicts |

## 2. Documentation acceptance (Phase 2.1)

| # | Criterion | Path |
|---|-----------|------|
| D1 | User guide (RU) | `docs/manuals/USER_GUIDE_RU.md` |
| D2 | Dispatcher guide (RU) | `docs/manuals/DISPATCHER_GUIDE_RU.md` |
| D3 | Admin guide (RU) | `docs/manuals/ADMIN_GUIDE_RU.md` |
| D4 | Quick start print memo (RU) | `docs/manuals/QUICK_START_RU.md` |
| D5 | Real UI screenshots (desktop + mobile) | `docs/manuals/images/` |
| D6 | Public Help page + shortcode | `/pomoshch/`, `[academy_dan_help]` |
| D7 | Admin «Инструкция» (dispatcher) | `ads-help` |
| D8 | Admin guide menu gated by `manage_options` | `ads-help-admin` |
| D9 | Deploy + demo checklists | `docs/DEPLOY_PHASE_2.md`, `docs/DEMO_TEST_CHECKLIST_RU.md` |

## 3. Non-goals (explicitly out of this acceptance)

- Excel import/export  
- Further schedule-engine feature expansion beyond docs/help wiring  
- Automatic completion of deferred security backlog  
- Production DNS cutover / disabling test-site protection without owner approval  
- Push/merge to `main` without owner gate  

## 4. Public UI defects (Phase 2.2–2.4)

| ID | Result | Notes |
|----|--------|-------|
| BUG-01 | **PASS** (owner) | Adblock Plus / EasyList false positive on `ad-*` / `#ad-main`; fixed in 2.4 (`academy-*`) |
| BUG-02 | **PASS** (owner) | Real-phone day switch after Phase 2.3 SSR + distinct demo lessons |
| SSR | Retained | Server HTML + `?ads_day=` progressive enhancement |

## 5. Sign-off

| Role | Name | Date | Result |
|------|------|------|--------|
| Owner visual review of manuals | Owner | 2026-12-02 | Accepted with demo |
| Demo checklist / public portal | Owner | 2026-12-02 | PASS on live site |
| Deploy to test server | Owner | 2026-12-02 | Phase 2.4 deployed (`fd0bf9e`) |
| Merge `feature/schedule-engine` → `main` | | | ☐ Not yet |
| Production gates / independent audit | | | ☐ Still open — see Phase 1.5 §4 |

**Closeout record:** `docs/PHASE_2_CLOSEOUT.md`.  
**Do not** treat this as production-launch approval or audit completion.
