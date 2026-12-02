# Phase 2 closeout — schedule engine + public portal

**Status:** COMPLETE FOR DEVELOPMENT / PUBLIC DEMO ACCEPTED BY OWNER  
**Recorded:** 2026-12-02  
**Branch tip (accepted):** `fd0bf9ee894a9b3a7643f4a4aac660f5ff5ede11` (`feature/schedule-engine`)  
**Public URL:** https://node.forest-music.ru/  
**Plugin:** `academy-dan-schedule` **0.2.6**  
**Theme:** `academy-dan-child` **0.3.5**  

Agents did **not** SSH for this closeout. Server deploy and phone/PC checks are **owner-confirmed**.

---

## 1. Owner-confirmed outcomes

| Item | Result |
|------|--------|
| Phase 2.4 deployed on server | Success (baseline SHA above) |
| WordPress + MariaDB containers | Healthy |
| Public demo portal | Working |
| BUG-01 (Chrome content disappear) | **PASS** — Adblock Plus EasyList false positive on `ad-*` / `#ad-main` |
| BUG-02 (mobile day switch) | **PASS** — owner verified on a real phone after Phase 2.3 distinct-day data + SSR |
| SSR public schedule | Preserved (Phase 2.3 → 2.4) |
| Merge to `main` | **Not done** — owner gate remains |

---

## 2. Defect closure

### BUG-01 — PASS

- **Symptom:** central page content vanished in Chrome (not in Yandex).  
- **Root cause:** Adblock Plus / EasyList cosmetic filters (`###ad-main`, `##.ad-hero`, `##.ad-section`, …) hid portal chrome that used `ad-*` selectors.  
- **Fix:** Phase 2.4 rename to `academy-*` (`docs/HOTFIX_PHASE_2_4.md`).  
- **Not a pass for:** independent security audit, anti-adblock circumvention, or “all browsers forever”.

### BUG-02 — PASS

- **Symptom:** mobile weekday taps appeared to do nothing.  
- **Contributing causes:** identical demo lessons every day; fragile client rebuild (addressed by SSR + distinct seed).  
- **Owner acceptance:** real-phone day switch after Phase 2.3 changes.

---

## 3. Production gates (still open)

Unchanged mandatory backlog before removing demo / Basic Auth / declaring production launch. See `docs/PHASE_1_5_ACCEPTANCE.md` §4:

1. Offsite backup storage + restore from offsite  
2. Updraft remote + proof scheduled jobs run  
3. systemd timer fire proof (not only manual start)  
4. Wordfence post–Learning Mode review  
5. Client IP behind reverse proxy  
6. Enforced admin 2FA  
7. Certbot renewal → Apache reload path proven  
8. SMTP  
9. Security review before removing Basic Auth  
10. PD / official branding agreement  

**Independent Codex / external security audit is NOT declared passed** for Phase 2. Phase 1.1 remains APPROVE WITH CONDITIONS; residual P2 debt remains documented.

---

## 4. Security / ops constraints (retain)

- No SSH by agents unless owner opens a deployment phase.  
- No force-push to `main`; no merge without owner.  
- No `docker compose down -v` in routine ops.  
- No publishing MariaDB ports; no privileged containers / Docker socket mounts.  
- Secrets, dumps, keys stay out of Git.  
- Destructive restore keeps `ACADEMY_CONFIRM=YES`.  
- Server WordPress lives on a **named Docker volume** (`academy_dan_wp_data`) — see `docs/DEPLOY_PHASE_2.md` (git pull alone does **not** update runtime plugin/theme).

---

## 5. Documentation updated in this closeout

| Doc | Change |
|-----|--------|
| `docs/PHASE_2_CLOSEOUT.md` | This record |
| `docs/DECISION_LOG.md` | Phase 2 decisions journal |
| `docs/ROADMAP.md` | Phase 2.x closeout status |
| `docs/PHASE_2_ACCEPTANCE.md` | Owner sign-off filled |
| `docs/PHASE_2_MVP_REPORT.md` | Implemented vs remaining MVP |
| `docs/DEPLOY_PHASE_2.md` | Correct volume copy / fetch / backup procedure |
| `docs/HOTFIX_PHASE_2_3.md`, `docs/HOTFIX_PHASE_2_4.md` | Deploy notes aligned with volume copy |

---

## 6. Explicit non-actions

- No new feature development in this closeout  
- No SSH / DB mutation by agents  
- No merge of `feature/schedule-engine` into `main`  
- No claim that production gates or independent audit are complete  
