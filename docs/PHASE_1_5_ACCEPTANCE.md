# Phase 1.5 — Infrastructure closeout (server deployment evidence)

**Status:** COMPLETE FOR DEVELOPMENT / PRODUCTION CONDITIONS REMAIN  
**Recorded:** 2026-12-01  
**Accepted infrastructure baseline (Git):** `e8fd2dde08eb46e3baae45b99f306acc80637a67` (Phase 1.1 Codex APPROVE WITH CONDITIONS)  
**Evidence source:** Owner-reported real deployment on Timeweb (`188.225.26.192`, `/opt/academy_dan`, `https://node.forest-music.ru/`)

This document separates **owner-provided production evidence** from **repository/local automated tests**. Agents did not SSH to the server for these checks.

## 1. Owner-confirmed server results (2026-12-01)

### Runtime stack

| Check | Result |
|-------|--------|
| Docker Compose deploy | Success |
| WordPress + MariaDB containers | Healthy |
| Other six sites on shared host | Unaffected |
| Apache reverse proxy | Working |
| Let’s Encrypt certificate | Issued |
| Certbot renewal dry-run | Success |
| HTTP → HTTPS redirect | Working |
| Apache Basic Auth on test portal | Working (unauthorized → HTTP 401) |
| Search indexing | Blocked (noindex / demo posture) |
| WordPress locale | `ru_RU` |
| Timezone | Europe/Moscow |
| Kadence + child theme | Active |
| Baseline plugins (UpdraftPlus, Wordfence, URE, Simple History) | Installed |
| Wordfence Free + Extended Protection | Active |
| Wordfence WAF | Learning Mode until **2026-12-08** |
| First UpdraftPlus backup | Success |
| UpdraftPlus daily jobs | Scheduled |

### Host backup (`/var/backups/academy_dan/`)

| Check | Result |
|-------|--------|
| First full set | `academy_dan_full_20261201_170949_77b23043` |
| Duration | ~43 s |
| SQL + tar verify + SHA-256 | Pass |
| WordPress resumed after backup | Success |
| Backup tree size (at check) | ~88 MiB |
| systemd timers | All three installed and enabled |
| `academy-dan-backup-db.service` test | Result=success, ExecMainStatus=0 (~1 s) |

#### systemd schedule (server clock = UTC — do not change host timezone)

| Job | Schedule (UTC) | Retention |
|-----|----------------|-----------|
| DB | Every 4 hours at :15 | 42 |
| Files | Daily 02:30 | 14 |
| Full | Sunday 03:15 | 4 |
| Pre-upgrade | Before updates | 10 |

### Practical isolated restore (owner)

| Check | Result |
|-------|--------|
| Command | `scripts/test-restore-isolated.sh --set …` |
| Disposable project | `academy_dan_drill_20261201171453_2588853` |
| DB + files restore | Success |
| Drill HTTP | 200 |
| Script | `RESTORE-TEST PASS` |
| Production containers | Remained healthy |
| Production Basic Auth | Preserved |
| Drill containers/network | Removed |
| Free RAM after test | ~2.1 GiB; swap unused |

#### Known leftover (owner action)

After the successful drill, volume `academy_dan_drill_20261201171453_2588853_wp_data` remained.  
**Root cause (repo analysis):** file extract used `docker run -v ${WP_VOL}:…` before Compose owned the volume, so `docker compose down -v` did not remove it.  
**Repo fix:** see Phase 1.5 cleanup commit (`scripts/test-restore-isolated.sh`).  
**Server volume deletion** is an **owner** task — not confirmed deleted here.

## 2. Repository / local automation (not a substitute for server evidence)

Documented in Phase 1.1.x closure reports and `tests/`:

- Disposable E2E backup/restore
- Failure-injection suite
- Apache ACME vs installer auth container test
- Linux credential volume test
- P1.1.5 recovery / lock / env-isolation regressions

## 3. Non-blocking Codex P2 debt (still open)

| ID | Debt |
|----|------|
| P2-DEBT-01 | Prefer plain/base64-compatible dotenv values (no backslash escapes) |
| P2-DEBT-02 | Run `test-p1-115.sh` only from disposable repository copies |

## 4. Deferred production gates (before public launch)

Do **not** block portal design / schedule MVP development, but keep these mandatory before removing demo gates:

1. External/offsite backup storage
2. Practical restore from external storage
3. UpdraftPlus remote storage
4. Verification that scheduled UpdraftPlus jobs actually run
5. Verification that systemd timers fire on schedule (not only manual `systemctl start`)
6. Wordfence review after Learning Mode ends (2026-12-08+)
7. Correct client IP behind reverse proxy (Wordfence / logging)
8. Enforced administrator 2FA
9. Apache reload path after real certificate renewal
10. SMTP for WordPress mail
11. Security review before removing Basic Auth
12. Agreement on personal data handling and official academy symbols/branding

Also retain earlier capacity / WAF / 2FA “configured ≠ proven” distinctions from Phase 1.1 acceptance.

## 5. Verdict

| Layer | Status |
|-------|--------|
| Local/repo infrastructure for further development | **COMPLETE** |
| Real server smoke + backup + isolated restore (owner) | **ACCEPTED AS EVIDENCE** |
| Public production readiness | **CONDITIONS REMAIN** (section 4) |

Next product work: Phase 1.6 portal design (visual shell; no schedule engine).
