# Tests (Phase 1.0)

Phase 1.0 focuses on infrastructure validation, not schedule business logic.

## Available checks

| Script | Purpose |
|--------|---------|
| `../scripts/check-compose.sh` | Render Compose files and assert pins, network, volumes, isolation |
| `../scripts/check-secrets.sh` | Ensure secrets/dumps are not tracked |
| `../scripts/smoke-test.sh` | Config assertions + optional HTTP smoke |
| `../scripts/verify-backup.sh` | Backup artifact integrity |

## Local run (Git Bash / WSL / Linux)

```bash
cp .env.example .env   # if needed; replace CHANGE_ME values
./scripts/check-compose.sh
./scripts/check-secrets.sh
./scripts/smoke-test.sh
# Optional full stack:
./scripts/smoke-test.sh --up
```

Do not treat skipped HTTP checks as PASS when containers were not running.
