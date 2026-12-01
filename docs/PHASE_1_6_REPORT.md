# Phase 1.6 — Portal design shell report

**Branch:** `feature/phase-1-6-portal-design`  
**Status:** COMPLETE FOR OWNER VISUAL REVIEW (no schedule engine)  
**Date:** 2026-12-01

## Goal

Ship a modern, maritime educational portal shell on Kadence Free + `academy-dan-child`, with a demo schedule UI that the owner can review in the browser before Phase 2.

## Visual architecture

| Layer | Location |
|-------|----------|
| Design tokens / fonts | `themes/academy-dan-child/assets/css/design-tokens.css`, `assets/fonts/` |
| Components | `assets/css/components.css` |
| Portal chrome / home | `assets/css/layout.css`, `header-portal.php`, `footer-portal.php`, `front-page.php` |
| Schedule demo UI | `assets/css/schedule-demo.css`, `template-parts/schedule-demo.php` |
| Branding defaults | `inc/branding.php` (`academy_dan_branding` filter) |
| Demo fixtures only | `inc/demo-schedule.php` (no DB schema) |

Parent Kadence remains unmodified. Routine branding uses Site Identity, menus, and Gutenberg.

## Pages delivered

- Home (`front-page.php`): hero, quick access, replacements teaser, news/announcements
- Schedule demo (`/raspisanie/`)
- Replacements, News, Announcements, Contacts (portal content template)
- 404 with portal chrome
- Seed script: `scripts/wp-portal-seed.sh` (pages, menu, permalinks, demo posts)

## Local browser verification

Playwright script: `tests/visual/phase-1-6-screenshots.mjs`  
Evidence: `docs/evidence/phase-1-6/`

| Check | Result |
|-------|--------|
| Viewports 360×800, 390×844, 768×1024, 1366×768, 1920×1080 | Captured for home, schedule, 404 |
| Horizontal page overflow | None (`overflowX=false`) |
| Console errors (portal JS) | None after matching `WP_HOME` host |
| Mobile day cards / desktop week table | Observed in browser |
| Drill cleanup regression | `DRILL-CLEANUP PASS` |
| Compose / secrets checks | PASS |

## Accessibility / performance notes

- Semantic landmarks, skip link, visible `:focus-visible`
- Local OFL fonts (no required CDN)
- Minimal JS (`portal.js`)
- `prefers-reduced-motion` respected for non-essential motion
- Target: WCAG 2.2 AA (contrast on navy/gold CTAs reviewed qualitatively; formal audit deferred)
- Basic Auth + `blog_public=0` remain for demo/staging posture

## Admin simplicity

Updated `docs/ADMIN_GUIDE_RU.md` and `docs/QUICK_START_RU.md`: edit news/pages/menus/logo without PHP/CSS.

## Known limitations

- Schedule data is fictional demo only
- No schedule engine / permanent timetable schema
- Temporary SVG mark — not official academy emblem
- WordPress “Hello world!” may remain until deleted by operator
- Production gates from Phase 1.5 still open (offsite backup, 2FA, SMTP, IP behind proxy, Wordfence after Learning Mode, etc.)

## How to preview locally

```powershell
cd D:\petProject\academy_dan
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
# Git Bash:
./scripts/wp-portal-seed.sh
```

Open http://localhost:3030/ and http://localhost:3030/raspisanie/

## Next (Phase 2)

Do **not** start the schedule engine until this shell is accepted. Then evaluate Ulcine/alternatives against the MVP checklist and design the domain model separately from the theme.
