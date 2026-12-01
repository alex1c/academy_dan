# Phase 1.1.3 closure report

**Verdict: READY FOR CODEX RECHECK**

Do not push or deploy until Codex accepts this revision.

## SHAs

| Item | Value |
|------|-------|
| Baseline (second Codex REJECT) | `1c331ddb251b1c489d5203460c060a8bee1ab26d` |
| Implementation commit | `222cfd9b4b5e16319a2a628bd26529de24b5d636` |
| Final HEAD | run `git rev-parse HEAD` on `main` (docs tip commits may follow) |
| Branch | `main` |

## Mandatory local gates

| Gate | Result | Evidence |
|------|--------|----------|
| Disposable seeded E2E (`tests/e2e/run-disposable-e2e.sh`) | **PASS** | `.e2e-artifacts/academy_dan_e2e_20261201173104_1280/EVIDENCE.md` — `DISPOSABLE-E2E PASS` |
| Failure injection (`tests/regression/run-failure-injection.sh`) | **PASS** 20/0 | `tests/regression/FAILURE_INJECTION_RESULTS.md` |
| Apache installer/ACME | **PASS** | `tests/apache/run-acme-auth-test.sh` → `APACHE-ACME-AUTH-TEST PASS` |
| Linux credential volume uid 33 | **PASS** | `tests/regression/test-linux-credentials.sh` → `LINUX-CREDENTIAL-TEST PASS` |
| SQL verifier regression | **PASS** | `tests/regression/test-verify-sql.sh` |
| `check-secrets.sh` | **PASS** | working tree |
| `check-compose.sh` | **PASS** | pinned images / no sock / no privileged |

## Stage C E2E evidence (project `academy_dan_e2e_20261201173104_1280`)

- Port `3121`; disposable volumes only; primary `academy_dan_wp_data` / `academy_dan_db_data` not modified by restore/drill.
- `PAGE_ID=4`, `MEDIA_ID=5`, media SHA-256 `5d723ee303adc2b26f0de9cd9522332161f18c061df8b67baf2928659109321e`
- Full backup via `backup-run.sh`: **duration_sec=29** (log); harness `BACKUP_DURATION_SEC=30`
- Quiesce downtime: WordPress stopped for paired dump+tar (~22s wall inside backup), then resumed
- `verify-backup.sh --set` OK on published set `academy_dan_full_20261201_173453_55c37e2c`
- Mutate/delete fixtures + extra table → `restore-consistent.sh` → content/options/media/plugins/child theme/dispatcher restored; post-backup table gone
- Frontend contained `ACADEMY_DAN_E2E_PAGE_TOKEN_42`
- `test-restore-isolated.sh` → `RESTORE-TEST PASS` (drill HTTP 200)
- Harness `RESTORE_DURATION_SEC=88` (includes pre-restore safety backup)

## Stage D failure injection (summary)

Invalid archives+checksum, manifest injection / noncanonical names / unknown fields, mixed+incomplete sets, ownership rejection (unrelated / unlabeled / wrong label), disk-space gate exit 2, offsite rclone failure exit 42, lock exclusion, abandoned staging semantics, restore confirm+invalid-set fail-closed, corrupt SQL, unsafe extract, WP health wait fail-closed, last-known-good retention, concurrent drill id isolation, SQL regression.

## Closure matrix — prior 17 Phase 1.1.1 findings

| ID | Topic | Status |
|----|-------|--------|
| P1-01 | Safe dotenv / `$` contract | **CLOSED** — reject `$`; Compose equivalence |
| P1-02 | Git executable + LF | **CLOSED** — regression check |
| P1-03 | Compose rendering | **CLOSED** — `check-compose.sh` |
| P1-04 | Backup/restore correctness | **CLOSED** — disposable E2E |
| P1-05 | Content/roles restore matrix | **CLOSED** — seeded E2E |
| P1-06 | Invalid archive + checksum | **CLOSED** — verify_tar + injection |
| P1-07 | Apache protect + ACME | **CLOSED** — isolated Apache test PASS |
| P1-08 | Incomplete/mixed sets | **CLOSED** |
| P1-09 | Interrupted backup/restore | **CLOSED** — docs + fail-closed flags; staging incomplete |
| P1-10 | Concurrent flock | **CLOSED** — flock/mkdir tests |
| P1-11 | Retention last-good | **CLOSED** — ignores `status=complete` alone for incomplete; keeps last complete |
| P1-12 | Offsite failure | **CLOSED** — non-zero exit |
| P1-13 | Restore confirmation | **CLOSED** |
| P1-14 | Drill isolation | **CLOSED** — E2E step 14 |
| P1-15 | Baseline pins / dispatcher | **CLOSED** — install/verify + E2E |
| P1-16 | Child theme | **CLOSED** — stylesheet slug + parent version |
| P1-17 / P2 capacity | Resource limits | **CONFIGURED** — Compose caps present; production capacity **not** claimed |

## Closure matrix — Phase 1.1.2 / 1.1.3 audit themes

| Theme | Status |
|-------|--------|
| A1 SIGPIPE SQL verify | **CLOSED** — full stream verify + regression |
| A2 dispatcher `--clone=editor` | **CLOSED** — role clone + hardened caps; E2E verify |
| A3 child theme slug vs display name | **CLOSED** — `get_stylesheet()` |
| A4 Linux credential uid 33 | **CLOSED** — secret volume + credential test |
| A5 ACME vs installer Basic Auth | **CLOSED** — Apache container test |
| B1 strict archive validation | **CLOSED** — Python tarfile |
| B2 strict manifest schema | **CLOSED** — whitelist; injection tests |
| B3 target ownership | **CLOSED** — Compose project labels |
| B4 locking / mutating WP-CLI | **CLOSED** — `wp.sh` + backup lock |
| B5 restore success semantics | **CLOSED** — health wait; recovery flag on failure |
| B6 retention / interruption | **CLOSED** — docs + gates |
| B7 env `$` contract | **CLOSED** |
| B8 P2 leftovers (pins, pre-update backup, offsite, notify, limits, MariaDB logical rollback) | **MOSTLY CLOSED** — pins verified in E2E; pre-upgrade path used by restore; offsite fail tested; notify via `failures.log`; limits configured not load-proven; MariaDB logical rollback documented |

## Remaining risks

- Wordfence 2FA/WAF UI and Updraft remotes remain **operator-configured**, not auto-enforced.
- Production Apache/Certbot/systemd paths are templates until Phase 1.1 deploy.
- Shared-host production capacity and concurrency are **not** load-proven here.
- Git Bash/`sed` CRLF footguns remain an operator hazard; use `scripts/dev/run-e2e.sh` helpers.

## Production-only gates (not claimed)

- Live DNS / Certbot issuance on `node.forest-music.ru`
- systemd timer install and offsite rclone on the VM
- Real WAF learning→blocking cutover
- Administrator 2FA enrollment
- Production RAM headroom under multi-tenant load

## Git / secrets

- No push performed.
- `check-secrets.sh` PASS; `.env` / `.e2e-artifacts/` gitignored.
- Commit is local only on `main`.
