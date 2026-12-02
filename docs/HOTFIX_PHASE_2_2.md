# Hotfix Phase 2.2 — public schedule UI (Chrome)

**Branch:** `feature/schedule-engine`  
**Do not merge to main until public re-test passes.**  
**This document is the minimal server update guide (no DB migration).**

## Root causes

### BUG-01 — content flashes then collapses (Chrome, not Yandex)

1. **`overflow-x: clip`** on `body.academy-dan-portal` combined with `scrollbar-gutter: stable` and the wide week table could make Chromium visually collapse/clip the main column after paint. Replaced with `overflow-x: hidden`.
2. **Select rebuild → synthetic `change` in Chrome:** `fillSelect()` destroyed `<option>` nodes on every `render()`. Chrome may emit `change` while the selected option is removed; the handler called `render()` again (re-entrancy / empty intermediate state). Fixed with a suppress flag + render re-entrancy guard + safer option rebuild.

### BUG-02 — mobile day taps look like no-ops

1. Day full name was **`screen-reader-text` only** — when demo lessons are identical across days, only the tab highlight changed, so taps appeared broken.
2. Day handlers were rebound after every `innerHTML` rewrite inside an `overflow-x: auto` scroller (fragile with Chrome Android touch). Fixed with **event delegation** on the mobile mount + `touch-action: manipulation`.
3. Visible **`.ad-day-heading`** now updates on every day change (`data-ad-day-panel` for tests).

## Files changed

- `plugins/academy-dan-schedule/assets/js/public-schedule.js`
- `plugins/academy-dan-schedule/includes/class-ads-public.php` (filemtime asset versions)
- `plugins/academy-dan-schedule/academy-dan-schedule.php` (`0.2.4`)
- `plugins/academy-dan-schedule/bin/public-ui-regression.mjs`
- `themes/academy-dan-child/assets/js/portal.js`
- `themes/academy-dan-child/assets/css/layout.css`
- `themes/academy-dan-child/assets/css/schedule-demo.css`
- `themes/academy-dan-child/functions.php` (filemtime asset versions)
- `themes/academy-dan-child/style.css` (`0.3.3`)

## Update server (no data loss)

On the server host (after `git fetch` of this branch tip):

```bash
cd /opt/academy_dan
# Optional safety copy of previous plugin/theme trees if you deploy by copy.
git checkout feature/schedule-engine
git pull --ff-only

# If the running stack bind-mounts plugin+theme from this checkout, reload PHP/opcache only:
docker compose exec wordpress apachectl -k graceful
# Or recreate the wordpress container WITHOUT -v:
docker compose up -d --force-recreate wordpress
```

Verify asset query strings changed (`public-schedule.js?ver=0.2.4.<mtime>`, theme `0.3.3.<mtime>`).

Hard-refresh Chrome (Ctrl+F5). No DB migration. No demo data wipe.

## Local regression

```bash
ADS_PUBLIC_URL=http://localhost:3030 node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
# expect: PUBLIC_UI_REGRESSION_PASS
```

After server update, re-run the same script with `ADS_PUBLIC_URL=https://node.forest-music.ru`.
