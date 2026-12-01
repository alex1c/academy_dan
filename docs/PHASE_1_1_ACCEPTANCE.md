# Phase 1.1 infrastructure acceptance

**Independent Codex verdict:** APPROVE WITH CONDITIONS  
**Accepted infrastructure SHA:** `e8fd2dde08eb46e3baae45b99f306acc80637a67`  
**Branch:** `main`  
**Date recorded:** 2026-12-01

## Summary

All three remaining Phase 1.1.5 P1 findings were independently **CLOSED**.  
No open P0/P1 deployment blockers remain for controlled server deployment.

Positive disposable E2E and targeted P1 regressions were accepted. Backup/archive/manifest, Apache ACME/installer isolation, credential volume handling, and ops locking are accepted for publication.

## Non-blocking P2 technical debt (do not fix in 1.2.1)

| ID | Debt | Guidance |
|----|------|----------|
| P2-DEBT-01 | Dotenv backslash escaping | Use **plain / base64-compatible** values only. Do not rely on backslash escapes in `.env` (loader rejects `\`). |
| P2-DEBT-02 | `test-p1-115.sh` side effects on operator `.env` | Run `tests/regression/test-p1-115.sh` only from a **disposable repository copy** (or ensure the operator understands it may temporarily append a comment and restores the original on EXIT). |

## Production-stage gates (still required on server — not proven by local acceptance)

These remain **mandatory operator/server steps** before calling the portal production-ready:

1. Apache access protection Include **before** ProxyPass + ACME webroot exception.
2. Certbot issuance and renewal (webroot; installer remains gated).
3. systemd backup timers installed and monitored.
4. External/offsite backup storage configured, encrypted at rest, and recovery drilled.
5. Wordfence WAF learning → enable (operator UI; not auto-enforced by install scripts).
6. Enforced administrator 2FA (Wordfence Login Security; operator enrollment).
7. UpdraftPlus remote storage configuration (operator UI).
8. Shared-host resource measurements under real multi-tenant load (Compose limits are configured, not capacity-proven).

## Publication

Phase **1.2.1** publishes the accepted tree to GitHub (`https://github.com/alex1c/academy_dan`).  
No production SSH or live deploy is authorized by this acceptance document alone — proceed only with an explicit server-deployment phase.

## Related evidence

- `docs/PHASE_1_1_5_CLOSURE.md`
- `docs/PHASE_1_1_3_CLOSURE.md`
- `tests/regression/P1_115_RESULTS.md`
- `tests/regression/FAILURE_INJECTION_RESULTS.md`
