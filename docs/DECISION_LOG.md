# Decision log — Academy Dan

Short journal of product / architecture / ops decisions. Newest first.

---

## 2026-12-02 — Phase 2 public demo accepted; `main` not merged yet

- **Context:** Owner confirmed Phase 2.4 on https://node.forest-music.ru/ at SHA `fd0bf9e` (plugin 0.2.6 / theme 0.3.5).  
- **Decision:** Close Phase 2 for **development + public demo** with owner PASS on BUG-01/BUG-02. Keep `feature/schedule-engine` unmerged until owner opens a merge gate.  
- **Why:** Demo portal works; production security gates from Phase 1.5 remain.  
- **Refs:** `docs/PHASE_2_CLOSEOUT.md`, `docs/DEPLOY_PHASE_2.md`.

## 2026-12-02 — BUG-01 = Adblock Plus false positive on `ad-*`

- **Context:** Owner reproduced Chrome content loss only with Adblock Plus enabled.  
- **Decision:** Rename public DOM/CSS/JS prefixes to `academy-*` (Phase 2.4). Do **not** implement adblock circumvention.  
- **Why:** EasyList rules such as `###ad-main` and `##.ad-hero` matched portal chrome.  
- **Refs:** `docs/HOTFIX_PHASE_2_4.md`.

## 2026-12-02 — Prefer SSR public schedule over fragile client rebuild

- **Context:** Phase 2.2 client hotfix insufficient for owner manual tests.  
- **Decision:** Server-render schedule HTML; day/view/week via GET (`ads_day`, not WP-reserved `day`); minimal progressive JS (Phase 2.3).  
- **Why:** Reliability over animation; content must survive JS/REST failure.  
- **Refs:** `docs/HOTFIX_PHASE_2_3.md`.

## 2026-12-02 — Server updates copy into Docker volume (not git pull alone)

- **Context:** Production Compose uses named volume `academy_dan_wp_data` for `/var/www/html`; plugin/theme are **not** bind-mounted from the git checkout (unlike local `compose.local.yaml`).  
- **Decision:** Documented deploy path = pre-upgrade backup → explicit feature fetch → copy **runtime** plugin/theme files into the volume → graceful Apache reload. Never ship `bin/` test scripts to the public runtime tree.  
- **Why:** `git pull` + `apachectl graceful` alone leave the live WordPress tree stale.  
- **Refs:** `docs/DEPLOY_PHASE_2.md`.

## 2026-12-02 — Demo seed must not force-overwrite without confirm

- **Context:** Phase 2.3 temporarily forced admin seed rebuild.  
- **Decision:** Restore safe default; require explicit force checkbox / `--force` / `ADS_CONFIRM_FORCE_SEED=YES`.  
- **Why:** Protect existing published demo/work weeks from accidental wipe.  
- **Refs:** Phase 2.4 seed/admin service page.

## 2026-12-01 — Phase 1 complete for development; production conditions remain

- **Decision:** Merge portal design to `main`; keep Phase 1.5 production gates open.  
- **Refs:** `docs/PHASE_1_CLOSEOUT.md`, `docs/PHASE_1_5_ACCEPTANCE.md`.

## Earlier — Schedule domain stays in plugin, not child theme

- **Decision:** `academy-dan-schedule` owns schedule business logic; child theme is presentation.  
- **Refs:** `docs/SCHEDULE_ARCHITECTURE.md`, `AGENTS.md`.
