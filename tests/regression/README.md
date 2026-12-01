# Regression and failure injection

## Automated (safe, no primary runtime mutation)

```bash
./tests/regression/run-phase-1.1.1.sh
./tests/regression/run-failure-injection.sh
./tests/regression/test-verify-sql.sh
./tests/regression/test-linux-credentials.sh
./tests/apache/run-acme-auth-test.sh
```

Writes `LAST_RESULTS.md` and `FAILURE_INJECTION_RESULTS.md`.

## Mandatory disposable E2E (Phase 1.1.3)

```bash
# Git Bash on Windows:
./scripts/dev/run-e2e.sh
```

Creates `academy_dan_e2e_*` only. Evidence under `.e2e-artifacts/` (gitignored). Must print `DISPOSABLE-E2E PASS` before any READY claim.

Mark any unsafe/unavailable check as **NOT TESTED** with a concrete reason — never invent PASS.
