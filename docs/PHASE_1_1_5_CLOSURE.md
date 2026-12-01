# Phase 1.1.5 closure report

**Verdict: READY FOR CODEX RECHECK**

Do not push or deploy until Codex accepts this revision.

## SHAs

| Item | Value |
|------|-------|
| Baseline (1.1.4 REJECT) | `465494dc198800d49dc8b05791245dbd5f2cf75e` |
| Final HEAD | run `git rev-parse HEAD` on `main` after this commit |
| Branch | `main` |

## Changed files (implementation)

- `scripts/lib/common.sh` — `ACADEMY_ENV_FILE`, Compose-relative env path, dotenv reject `export`/`+=`/`\`, exit-status capture, `wp_cli_locked`
- `scripts/restore-consistent.sh` — recovery marker + `--continue-recovery`
- `scripts/wp.sh` — lock all public WP-CLI; no `exec`; no public `ACADEMY_WP_LOCK=0`
- `scripts/backup-run.sh` — failures.log uses `ACADEMY_EXIT_STATUS`
- `scripts/test-restore-isolated.sh` — use Compose-safe env file
- `tests/e2e/run-disposable-e2e.sh` — never touches primary `.env`
- `tests/regression/test-p1-115.sh` — P1 regressions
- `tests/regression/run-failure-injection.sh` — D6/D8/D10/D11/D13 fixes
- `tests/regression/run-phase-1.1.1.sh` — dotenv reject cases
- `docs/BACKUP_RESTORE.md`, `docs/RECOVERY_GUIDE_RU.md`

## P1 closure (with reproduction evidence)

### P1-01 — Recovery after failed DB import

Evidence: `tests/regression/P1_115_RESULTS.md` / terminal run `academy_dan_p115_20261201184413_1907`

1. Full backup created and verified.
2. `ACADEMY_RESTORE_FAIL_AFTER_DB_RESET=1` after DROP/CREATE → failure.
3. Confirmed: 0 tables, WP stopped, `RECOVERY_IN_PROGRESS` present, safety set verifies.
4. Normal restore without `--continue-recovery` refused (exit 1).
5. `--continue-recovery` restored `P115_TOKEN_ORIGINAL`; marker cleared only after success.

**PASS**

### P1-02 — WP-CLI lock bypass

Evidence: same P1 harness.

- `option update` / `--skip-plugins option update` / multi-flag updates → **exit 3** while ops lock held.
- `ACADEMY_WP_LOCK=0` on public `wp.sh` → refused.
- Lock released after success and failure (no leftover mkdir mutex).
- Concurrent held lock vs `wp.sh` → exit 3.
- `wp.sh` no longer uses `exec` (EXIT / explicit `release_backup_lock`).

**PASS**

### P1-03 — Disposable E2E env isolation

Evidence: P1 harness + full E2E `academy_dan_e2e_20261201184936_1919`

- Harness uses `ACADEMY_ENV_FILE` / dedicated `.e2e-artifacts/.../.env` only.
- Never copies/replaces/deletes repository `.env`.
- Primary SHA during P1 frozen test with comment `Previous e2e_app_pass_ was rotated`: `7a4f56011d9e29980d27a3087105b2e1250f6ef83ef5388bc6e87ccd6ecc432a` (unchanged through harness).
- Full E2E primary `.env` SHA before/after: `a56a63878de22efefd554412f48ef88aaabbcd10dabbb075c026e1f776b3a69c` / same — **byte-identical**.

**PASS**

## P2/P3 corrections

| Item | Result |
|------|--------|
| Dotenv reject unsupported (`$`, `export`, `+=`, `\`) | PASS (unit + phase regression) |
| D6 offsite via effective `ACADEMY_ENV_FILE` + rclone invoked | PASS (exit 42) |
| D8/D10/D11 labeled static/simulated + runtime where practical | PASS |
| Failure log exit codes via `ACADEMY_EXIT_STATUS` | PASS (code fix) |
| Fallback mkdir lock EXIT cleanup | PASS (D13) |

## Full E2E

`DISPOSABLE-E2E PASS` — project `academy_dan_e2e_20261201184936_1919`  
`PRIMARY_ENV_SHA_BEFORE=AFTER=a56a63878de22efefd554412f48ef88aaabbcd10dabbb075c026e1f776b3a69c`  
`PASS: primary .env byte-identical throughout`

## Failure injection

`tests/regression/FAILURE_INJECTION_RESULTS.md` — **PASS=23 FAIL=0**

## Checks

- `check-secrets.sh` PASS
- `check-compose.sh` PASS

## Remaining limitations

- Two fully concurrent full E2E stacks not executed (host RAM); isolation proven via `ACADEMY_ENV_FILE` + SHA monitors.
- Dedicated SIGTERM kill of a mid-flight full E2E not separately timed; cleanup path never writes primary `.env`.
- Production deploy / push still gated.

## Git

Local commits only; **no push**.
