# Phase 1.1.1 regression tests

## Automated (safe, no primary runtime mutation)

```bash
./tests/regression/run-phase-1.1.1.sh
```

Writes `tests/regression/LAST_RESULTS.md`. Covers env loading, git modes, compose config (if Docker present), invalid archive rejection, incomplete sets, flock race, retention last-good, offsite failure, restore confirmation, Apache protect/ACME static checks, secret scan.

## Manual disposable E2E (operator)

Use a **throwaway** Compose project / volumes — never primary `academy_dan_*` data:

```bash
# Seed disposable stack, create content, then:
./scripts/backup-run.sh full
ACADEMY_CONFIRM=YES ./scripts/restore-consistent.sh --set "$BACKUP_ROOT/sets/<id>"
./scripts/test-restore-isolated.sh --set "$BACKUP_ROOT/sets/<id>"
./scripts/wp-baseline-verify.sh
```

Mark any unsafe/unavailable check as **NOT TESTED** with a concrete reason — never invent PASS.
