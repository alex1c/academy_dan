# Tests

| Script | Purpose |
|--------|---------|
| `../scripts/check-compose.sh` | Pins, network, volumes, isolation |
| `../scripts/check-secrets.sh` | Secrets/dumps not tracked |
| `../scripts/smoke-test.sh` | Compose + optional HTTP smoke |
| `../scripts/wp-baseline-verify.sh` | Pinned theme/plugins/child/dispatcher |
| `../scripts/verify-backup.sh` | Strict artifact / set integrity |
| `../scripts/test-restore-isolated.sh --set <dir>` | Disposable drill project only |
| `e2e/run-disposable-e2e.sh` | Mandatory seeded backup/restore E2E (via `scripts/dev/run-e2e.sh`) |
| `apache/run-acme-auth-test.sh` | Installer 401 + ACME 200 + fail-closed Include |
| `regression/run-phase-1.1.1.sh` | Phase 1.1.1 corrective regression suite |
| `regression/run-failure-injection.sh` | Stage D failure injection |
| `regression/test-verify-sql.sh` | SQL gzip verify under pipefail |
| `regression/test-linux-credentials.sh` | uid 33 mode-400 secret volume |

See `regression/README.md` and `docs/PHASE_1_1_3_CLOSURE.md`.
