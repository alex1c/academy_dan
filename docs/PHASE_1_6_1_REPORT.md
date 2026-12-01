# Phase 1.6.1 — Portal visual refinement report

**Branch:** `feature/phase-1-6-portal-design`  
**Baseline:** `8bd6350`  
**Status:** READY FOR OWNER VISUAL RE-REVIEW  
**Date:** 2026-12-01

## Summary

Refined the accepted Phase 1.6 structure into a clearer educational-portal UI: fixed navy hero title contrast, rebuilt home finder and replacements, interactive schedule demo with equal day columns, correct calendar dates, 5/6-day fixtures, and mobile day switcher. No schedule engine and no DB schema.

## Fixes vs owner review

| Issue | Resolution |
|-------|------------|
| Dark H1 on navy hero | Forced white `#ad-hero-title` against Kadence inheritance; Playwright asserts `rgb(255,255,255)` |
| Quick access cards | Replaced with finder: mode tabs + select + CTA |
| Technical public copy | Removed Phase/Gutenberg/overflow test strings from UI |
| Uneven schedule columns | `table-layout: fixed` + timed first column; day columns share remainder |
| Wrong weekday/date mapping | Fixtures use real calendar: Tue 01.12.2026 in week 30.11–05.12 |
| 5/6-day weeks | Separate configurable fixtures (Sept 5-day, Dec 6-day) |
| Mobile schedule | Day tabs + vertical lesson cards; page overflow checks pass |
| Hello world | Seed deletes only `hello-world` sample |

## Evidence

Directory: `docs/evidence/phase-1-6-1/`

- `home-desktop-1366.png`
- `home-mobile-390.png`
- `schedule-desktop-6day.png`
- `schedule-desktop-5day.png`
- `schedule-mobile-390.png`
- `schedule-mobile-replace.png`
- `schedule-unpublished.png`
- `visual-report.json`

Automated check: `tests/visual/phase-1-6-1-screenshots.mjs` → **VISUAL-1.6.1 PASS**

## Local preview (left running)

```powershell
# already up
http://localhost:3030/
http://localhost:3030/raspisanie/
```

## Remaining limitations

- Demo fixtures only — not official bells, groups, or timetable
- Stress-long titles only via `?ad_stress=1`
- Empty replacements teaser via `?ad_empty_replacements=1`
- Production gates from Phase 1.5 unchanged
- No merge/push/SSH performed
