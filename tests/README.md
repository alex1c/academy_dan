# Tests (Phase 1.0 + addendum)

Infrastructure and DR drills — not schedule business logic.

## Checks

| Script | Purpose |
|--------|---------|
| `../scripts/check-compose.sh` | Pins, network, volumes, isolation, WP-CLI image |
| `../scripts/check-secrets.sh` | Secrets/dumps not tracked |
| `../scripts/smoke-test.sh` | Compose + optional HTTP smoke |
| `../scripts/wp-baseline-verify.sh` | Baseline theme/plugins/roles |
| `../scripts/verify-backup.sh` | Artifact integrity |
| `../scripts/test-restore-isolated.sh` | Restore into `academy_dan_restore_test_*` only |

## Local run

```bash
./scripts/check-compose.sh
./scripts/check-secrets.sh
./scripts/smoke-test.sh --up
./scripts/wp-baseline-install.sh
./scripts/wp-baseline-verify.sh
./scripts/test-restore-isolated.sh
```

Do not mark skipped HTTP/restore checks as PASS.