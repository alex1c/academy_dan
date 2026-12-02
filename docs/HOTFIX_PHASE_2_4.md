# Phase 2.4 — Adblock Plus false-positive hotfix

**Branch:** `feature/schedule-engine`  
**Do not merge to main until owner accepts with Adblock Plus enabled.**  
**No SSH / no server DB changes by the agent.**

## Root cause (owner-proven + EasyList-confirmed)

Google Chrome **with Adblock Plus** hid the portal’s central column because public markup used `ad-` / `#ad-*` selectors that match **EasyList cosmetic filters**.

Concrete EasyList rules that matched Phase 2.3 markup (from `easylist_general_hide.txt`):

| Rule | Effect on portal |
|------|------------------|
| `###ad-main` | Hid `<main id="ad-main">` — **entire central content** |
| `##.ad-hero` | Hid home hero |
| `##.ad-section` | Hid content sections |
| `##.ad-btn` | Hid primary CTA buttons |
| `##.ad-icon` | Hid icons |
| `##.ad-cell` | Hid schedule cells |
| `##.ad-desktop-only` | Hid desktop schedule mount |
| `###ad-site-header` / `###ad-section` | Would hide matching IDs |

This is **not** anti-adblock circumvention — the portal is not advertising; selectors were renamed so filters stop false-positive matching.

## Fix

- Public DOM/CSS/JS/PHP templates: `ad-` → `academy-`, `data-ad-` → `data-academy-`, `#ad-main` → `#academy-main`, `--ad-*` → `--academy-*`.
- SSR from Phase 2.3 kept (`data-academy-ssr`, GET `ads_day`, server HTML).
- PHP class names `ADS_*`, REST routes, DB — unchanged.
- Demo seed: **safe by default** again. Admin form requires checkbox «Перезаписать» (`ads_seed_force`) for dense-week rebuild. CLI still needs `--force`. `force-seed-demo.php` requires `ADS_CONFIRM_FORCE_SEED=YES`.

Versions: plugin **0.2.6**, theme **0.3.5**.

## Owner deploy

**Server uses a persistent Docker volume for WordPress.** `git pull` + graceful reload alone do **not** update the live plugin/theme. Follow `docs/DEPLOY_PHASE_2.md`:

1. `./scripts/pre-upgrade-backup.sh`  
2. Explicit fetch of `feature/schedule-engine`  
3. Copy **runtime** plugin + theme into `academy_dan_wp_data` (**exclude** `plugins/.../bin/`)  
4. `apachectl -k graceful`  
5. Hard-refresh Chrome **with Adblock Plus still enabled**

No DB migration for this hotfix. Demo reseed only with explicit confirm (Service page / `--force`).

## Local regression

```bash
ADS_PUBLIC_URL=http://localhost:3030 ADS_USE_CHROME=1 \
  node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
```

Includes EasyList simulation (injects `#ad-main`/`.ad-hero` hide rules; asserts `#academy-main` stays visible).

## Manual acceptance

- Chrome + Adblock Plus ON → all portal pages show content
- Chrome without blocker → PASS
- Mobile day switching (real lesson titles) → PASS
- Admin schedule tools → no functional regression
- uBlock Origin (if available) → content visible
