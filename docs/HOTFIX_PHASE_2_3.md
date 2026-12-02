# Phase 2.3 — Public UI stability (SSR)

**Branch:** `feature/schedule-engine`  
**Do not merge to main until the owner accepts on a real PC + phone.**  
**Agent must not SSH / deploy / change the server DB.**

## Status of Phase 2.2

Phase 2.2 (`4a9e00c`) is **FAIL** after owner manual testing. Automated PASS was insufficient.

## Root causes (proven)

### BUG-01 — central content disappears in Chrome after navigation

**Automated Chrome soak (36 navigations) against production:** **NOT REPRODUCED** in this environment (see `docs/evidence/phase-2-3/bug01-nav-log.json`).

**Architectural cause still fixed:** the public schedule mounts started as «Загрузка…» and were filled only by a full client `innerHTML` rebuild (`public-schedule.js` + theme `portal.js`). Any mid-session JS failure, double-init, or Chrome-specific re-entrancy left the main column empty. Phase 2.3 removes that class of failure: **server HTML is the source of truth**; JS never wipes mounts.

### BUG-02 — mobile day taps appear to do nothing

**Proven on production baseline `4a9e00c`:** day tabs correctly changed `aria-selected`, heading, and `data-ad-day-panel`, but **lesson titles were identical on every weekday** (demo seed used `subject_ids[(gi+pi) % n]` with no day rotation). Owner requirement: verify **actual lesson composition**, not only the heading.

Evidence: `docs/evidence/phase-2-3/bug02-day-fingerprints.json` (`uniqueSignatures: 1/6`).

## Fixes

1. **SSR** public schedule template — full mobile panels + desktop table from PHP (`templates/public-schedule.php`, helpers in `ADS_Public`).
2. **GET navigation** for view / entity / week / day via `?view=&entity=&week=&ads_day=` (never WP-reserved `day`, which 404s the page). Works with JavaScript disabled.
3. **Minimal progressive JS** — toggles pre-rendered `[hidden]` day panels only; entity change submits the GET form. No full grid rebuild.
4. **Home finder SSR** — today’s lessons rendered in PHP; REST failure no longer blanks the block.
5. **Demo seed** — subjects/teachers/rooms rotate by weekday; admin seed and `wp ads seed-demo --force` / `bin/force-seed-demo.php` rebuild the demo week.

Versions: plugin **0.2.5**, theme **0.3.4**.

## Owner deploy (server)

**Superseded deploy truth:** see `docs/DEPLOY_PHASE_2.md`.  
Server WordPress is on named volume `academy_dan_wp_data` — host `git pull` does **not** refresh runtime files. Copy plugin/theme into the volume (**never** copy `bin/` test scripts), then graceful reload. Always run `./scripts/pre-upgrade-backup.sh` first.

**Required for BUG-02 visibility on demo data** (owner-run; changes demo lessons only; needs confirm):

```bash
# Prefer admin: Расписание → Сервис (демо) + checkbox «Перезаписать»
# or WP-CLI: wp ads seed-demo --force
# or:
ADS_CONFIRM_FORCE_SEED=YES docker compose exec -T wordpress \
  php wp-content/plugins/academy-dan-schedule/bin/force-seed-demo.php
```

Note: `bin/force-seed-demo.php` is a **developer/operator** helper — do not leave it as a public web endpoint; Phase 2.4 deploy excludes `bin/` from the runtime volume copy.

## Local regression

```bash
# after force-seed on local compose:
ADS_PUBLIC_URL=http://localhost:3030 ADS_USE_CHROME=1 \
  node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
# expect: PUBLIC_UI_REGRESSION_PASS
```

## Manual acceptance (owner)

- Chrome 1366 / 1920, ≥30 section navigations, 5+ minutes soak — main content must not vanish.
- Real phone: tap every weekday — **lesson titles must change**.
- Filters (groups/teachers/rooms), week arrows, revisit pages, slow network.
- With JS disabled (or uBlock/noscript): `?ads_day=2` still shows that day’s lessons (never use WP-reserved `?day=`).

Final accept = owner only. Do not treat agent automation alone as PASS.
