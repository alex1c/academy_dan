# P1 1.1.5 results

Generated: 2026-12-01T18:47:35+03:00
Project: academy_dan_p115_20261201184413_1907
PRIMARY_SHA_BEFORE=7a4f56011d9e29980d27a3087105b2e1250f6ef83ef5388bc6e87ccd6ecc432a
PRIMARY_SHA_DURING_TEST_FROZEN=7a4f56011d9e29980d27a3087105b2e1250f6ef83ef5388bc6e87ccd6ecc432a

| Status | Check | Detail |
|--------|-------|--------|
| PASS | P1-02 lock blocks mutations | plain/skip-plugins/multi-flags all exit 3 |
| PASS | P1-02 public lock bypass refused | exit=1 |
| PASS | P1-02 lock release after success | wp ok; no leftover mkdir lock |
| PASS | P1-02 lock release after failure | no leftover mkdir lock |
| PASS | P1-02 concurrent backup vs wp.sh | wp exit 3 while ops lock held |
| PASS | P1-01 post-failure state | empty DB, marker, verified safety, wp stopped |
| PASS | P1-01 refuse normal restore with marker | exit=1 |
| PASS | P1-01 continue-recovery | content restored; marker cleared |
| PASS | P1-03 primary .env isolation | sha unchanged through P1 harness (before=7a4f56011d9e29980d27a3087105b2e1250f6ef83ef5388bc6e87ccd6ecc432a) |

Summary: PASS=9 FAIL=0
