# Security Audit — 2026-03-15 (Phase 15: Preset-Based Worker Configuration)

**Scope:** Changed files on branch `feat/preset-worker-config`
**Stack:** Laravel 12 / React TypeScript (Inertia)
**Files audited:** 9 (2 PHP actions, 1 PHP controller, 1 model, 1 migration, 1 route file, 1 TSX page, 2 test files)

## Prior Findings — Status

All prior findings from Phase 14 remain resolved or accepted. No regressions.

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

None.

## Low / Informational

None.

## Passed Checks

**Access Control (OWASP A01):**
- `updateWorkerSettings()` at `SiteController.php:140` uses `$this->authorize('update', $site)` — proper policy check
- `startWorker()`, `stopWorker()` both verify authorization — no IDOR possible
- Route uses `scopeBindings()` — cross-tenant access prevented via route model binding
- Worker settings rejection when running (`$site->worker_enabled` check at line 142) prevents race conditions

**Cryptographic Failures (OWASP A02):**
- No secrets or credentials stored in worker settings
- `worker_command` is not sensitive data — no encryption needed

**Injection (OWASP A03):**
- `ManageWorker.php:88` — `$site->domain` passed through `escapeshellarg()` before use in SSH commands
- `ManageWorker.php:104-105` — `$connection` and `$queue` passed through `escapeshellarg()`
- `ManageWorker.php:100-102` — `$tries`, `$timeout`, `$sleep` cast to `(int)` with `max()` bounds — no injection possible
- `ManageWorker.php:119` — Node `$command` passed through `escapeshellarg()` before SSH exec
- `ManageWorker.php:118,121` — Worker name and CWD both escaped with `escapeshellarg()`
- `SiteController.php:158` — Node `worker_command` validated with regex `^[^;&|`$()]+$` — blocks shell metacharacters (`;`, `&`, `|`, backticks, `$`, parentheses)
- `SiteController.php:151` — Queue name validated with regex `^[a-zA-Z0-9_,\-]+$` — whitelist-only characters
- `SiteController.php:150` — Connection validated with `in:` rule — closed set, no injection vector
- Double protection: validation at controller layer + `escapeshellarg()` at action layer

**Insecure Design (OWASP A04):**
- Worker settings endpoint has no rate limiting middleware — low risk since it's a settings form behind auth, not a high-frequency endpoint
- `startNode()` returns early if `worker_command` is empty (line 114) — prevents executing empty commands

**Frontend Security:**
- No `dangerouslySetInnerHTML` in WorkersCard component
- No client-side secrets in frontend code
- Form values submitted via Inertia `useForm` — CSRF handled automatically
- React JSX auto-escapes all interpolated values — no XSS vectors
- Command preview is rendered as text content in `<p>` element, not HTML

**Data Protection:**
- No PII in worker settings
- `worker_command` not in `$hidden` array — acceptable since it's not sensitive
- Integer fields (`tries`, `timeout`, `sleep`) bounded with `min`/`max` validation

**Migration Safety:**
- All 3 new columns are nullable with safe defaults — no breaking changes to existing data
- `down()` method properly drops all 3 columns — clean rollback

## Summary

| Severity | Count |
|----------|-------|
| Critical | 0 |
| High     | 0 |
| Medium   | 0 |
| Low      | 0 |
| **Total** | **0** |
