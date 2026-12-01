# Stage D — Failure injection results

Generated: 2026-12-01T18:40:48+03:00

| Status | Check | Detail |
|--------|-------|--------|
| PASS | D1 invalid archives + checksum | abs/trav/symlink/dirs-only rejected |
| PASS | D2 manifest schema/injection | unknown/dup/schema/noncanon rejected; env wins |
| PASS | D3 incomplete set | exit=1 |
| PASS | D3 mixed/missing artifacts | exit=1 |
| PASS | D4 unrelated volume name | refused |
| PASS | D4 unlabeled volume | refused without ACADEMY_ALLOW_UNLABELED_VOLUME |
| PASS | D4 conflicting project label | refused |
| PASS | D5 insufficient disk space | exit=2 |
| PASS | D6 offsite transfer failure | rclone invoked; exit=42 |
| PASS | D7 concurrent lock exclusion | mkdir lock exclusive |
| PASS | D8 interrupted backup recovery docs (static) | staging/recovery documented |
| PASS | D8 abandoned/incomplete set rejected (runtime) | verify-backup exit=1 |
| PASS | D9 restore without confirm | exit=4 |
| PASS | D9 restore invalid set | exit=1 |
| PASS | D9 corrupt SQL pre-import | exit=1 |
| PASS | D9 unsafe extract blocked | exit=1 |
| PASS | D9 WP startup health failure | wait_wordpress_healthy exits non-zero |
| PASS | D10 last known-good retention (simulated) | complete preserved; incomplete ignored |
| PASS | D11 concurrent drill ids (static) | unique drill_ timestamp+pid pattern |
| PASS | D11 concurrent markers (runtime) | distinct lock/marker dirs coexist |
| PASS | D13 mkdir lock cleanup | release_backup_lock removed mkdir mutex |
| PASS | D13 mkdir lock EXIT cleanup | trap released mutex (child rc=7) |
| PASS | D12 SQL verify regression | small/large/corrupt/truncated |

Summary: PASS=23 FAIL=0

## Covered by Stage C disposable E2E (evidence under .e2e-artifacts/)

- Full backup + verify + exact restore + media SHA + dispatcher caps
- Post-backup table removal
- Isolated restore drill (test-restore-isolated.sh) against genuine set
- Primary runtime volumes untouched
