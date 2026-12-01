# Phase 1.6.2 — Final visual fixes

**Branch:** `feature/phase-1-6-portal-design`  
**Baseline:** `33ca32d`  
**Date:** 2026-12-01

## 1. Why desktop schedule looked “old”

Live check of `http://localhost:3030/raspisanie/` (2026-12-01):

| Check | Result |
|-------|--------|
| Active theme | `academy-dan-child` **0.3.1** (was 0.3.0 at probe; assets version-bumped) |
| Page template | `page-templates/schedule-demo.php` |
| Bind-mount | `D:\petProject\academy_dan\themes\academy-dan-child` → container theme path |
| HTML | Contains `#ad-schedule-data`, button **Сегодня**, week `week-6day-2026-11-30` |
| December week | **6 days**, range `30.11.2026 – 05.12.2026`, Tue = `01.12.2026` |
| “Phase 2” in HTML | **Absent** |
| Equal day columns | Confirmed by Playwright at 1366×768 |

**Conclusion:** the server was already serving the Phase 1.6.1 interactive shell. The symptoms described by the owner match the **pre-1.6.1** UI (and/or screenshots under `docs/evidence/phase-1-6/`, not `phase-1-6-1`). Likely viewer-side causes:

1. Browser cache of old CSS/JS before the 1.6.1 reload (hard refresh needed).
2. Looking at older evidence screenshots (`docs/evidence/phase-1-6/`).
3. Viewport **below 1024px** width: week table is intentionally hidden; only the mobile day list is shown (can look like a different/incomplete desktop UI).

No routing/template/theme mismatch was found on the live local stack.

## 2. Fixes in 1.6.2

- Hide large hero mark on mobile; keep on desktop ≥768px.
- Compact mobile hero; finder section closer to first screen.
- Mobile header title **«СПб МТА»** (no ellipsis); desktop keeps full short name.
- Contextual labels: **Учебная группа / Преподаватель / Кабинет**.
- Roadmap note: remember last selected schedule view — **deferred, not implemented**.

## 3. Evidence

`docs/evidence/phase-1-6-2/` + `tests/visual/phase-1-6-2-screenshots.mjs` → **VISUAL-1.6.2 PASS**

## 4. Codex audit tip

**SHA for control audit:** branch tip after Phase 1.6.2 commits (see `git rev-parse HEAD` on `feature/phase-1-6-portal-design`).  
Primary fix commit: `28e85dd`. Follow-ups: `7ec8bf4`, then this report tip. No merge/push/deploy.
