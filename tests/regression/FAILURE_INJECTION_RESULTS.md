# Stage D — Failure injection results

Generated: 2026-12-01T17:41:32+03:00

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
| PASS | D6 offsite transfer failure | exit=42 |
| PASS | D7 concurrent lock exclusion | mkdir lock exclusive |
| PASS | D8 interrupted backup recovery docs | staging/recovery documented |
| PASS | D8 abandoned staging incomplete | not publishable as complete |
| PASS | D9 restore without confirm | exit=4 |
| PASS | D9 restore invalid set | exit=1 |
| PASS | D9 corrupt SQL pre-import | exit=1 |
| PASS | D9 unsafe extract blocked | exit=1 |
| PASS | D9 WP startup health failure | wait_wordpress_healthy exits non-zero |
| PASS | D10 last known-good retention | complete set preserved; incomplete ignored |
| PASS | D11 concurrent drill isolation | unique drill project ids + separate markers |
| PASS | D12 SQL verify regression | small/large/corrupt/truncated |

Summary: PASS=20 FAIL=0

## Covered by Stage C disposable E2E (evidence under .e2e-artifacts/)

- Full backup + verify + exact restore + media SHA + dispatcher caps
- Post-backup table removal
- Isolated restore drill (test-restore-isolated.sh) against genuine set
- Primary runtime volumes untouched
