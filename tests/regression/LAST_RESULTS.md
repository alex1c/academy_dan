# Phase 1.1.1 regression results

Generated: 2026-12-01T17:42:08+03:00
Host: MINGW64_NT-10.0-26200 alex-home 3.6.9-b4195d69.x86_64 2026-06-06 17:49 UTC x86_64 Msys

| Status | Check | Detail |
|--------|-------|--------|
| PASS | 1 env loading | spaces/quotes/dollars; rejects unsafe |
| PASS | 2 git executable modes + LF | 100755 indexed scripts |
| PASS | 3 compose rendering | production/local/restore-test |
| PASS | 6 invalid gzip+checksum rejected | plain text gzip must FAIL |
| PASS | 7 mixed/incomplete sets rejected | verify-backup --set |
| PASS | 10 concurrent flock | inode preserved; mutual exclusion |
| PASS | 11 retention last-good preserved | simulated |
| PASS | 12 offsite failure propagation | non-zero exit |
| PASS | 13 restore confirmation gate | refused without ACADEMY_CONFIRM=YES |
| PASS | 15-16 baseline pins + child theme headers | manifest + style.css |
| NOT TESTED | 15 dispatcher runtime caps | requires live WP — use wp-baseline-verify.sh |
| PASS | 18 secret scan (working tree) | check-secrets.sh |
| PASS | 18 secret scan (git history) | no high-confidence secret assignments |
| NOT TESTED | 4 normal backup/restore | run manually against disposable stack; see tests/regression/README.md |
| NOT TESTED | 5 content restore matrix | requires seeded disposable WP — see e2e notes |
| NOT TESTED | 8 post-backup table drop | requires disposable DB restore drill |
| NOT TESTED | 9 interrupted backup/restore | manual fault injection on disposable stack |
| NOT TESTED | 14 drill isolation | run test-restore-isolated.sh --set <set> with primary up/down |
| NOT TESTED | 17 resource load evidence | optional local siege/ab — do not invent prod numbers |
| PASS | P1-07 apache protect+ACME | Include before ProxyPass; ACME excluded |

Summary: PASS=13 FAIL=0 NOT_TESTED=7
