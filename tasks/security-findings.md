# Security Audit — 2026-03-15 (Phase 14: Comprehensive Activity Logging — Pass 2)

**Scope:** Changed files on branch `feat/comprehensive-activity-logging`
**Stack:** Laravel 12 / React TypeScript (Inertia)
**Files audited:** 28 (17 PHP models, 6 PHP controllers, 1 observer, 1 trait, 1 action, 1 TSX page, 1 route file)

## Prior Findings — Resolved

- **[FIXED] High — SQL injection in sshChangePassword:** Password now SQL-escaped via `str_replace("'", "''", $password)` before interpolation in SSH-exec'd SQL strings (`DatabaseController.php:286`).
- **[FIXED] Medium — Server bootstrap_log exposed:** Added `protected $hidden = ['bootstrap_log']` to Server model.
- **[FIXED] Medium — Full subject serialized to frontend:** Server `$hidden` now covers `bootstrap_log`. All models with sensitive fields already have `$hidden` arrays (SourceProvider, Mailbox, DatabaseUser, MailDomain, ProviderCredential, EnvironmentVariable, Site).
- **[FIXED] Low — Activity endpoint missing rate limiting:** Route now has `throttle:60,1` middleware.
- **[ACCEPTED] Medium — Observer drops logs in job context:** Acceptable for v1. Initiating controller action is always logged. Documented for future improvement.
- **[ACCEPTED] Low — No policy check on eager-loaded subjects:** Acceptable for current single-user-per-resource architecture. Documented for future team features.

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
- Activity page behind `auth` + `verified` middleware
- Query scoped to `$request->user()->activityLogs()` — users only see own activities
- Filter `resource_type` uses hardcoded allowlist — no IDOR possible
- Filter `action` is parameterized via Eloquent `where()` — no bypass
- Route model binding with `scopeBindings()` prevents cross-tenant access

**Cryptographic Failures (OWASP A02):**
- No sensitive data (passwords, tokens, API keys) in activity log properties
- All models with sensitive columns have `$hidden` arrays
- Server model now hides `bootstrap_log`

**Injection (OWASP A03):**
- `resource_type` filter resolves through static map — no user input in SQL
- `action` filter uses parameterized bindings + LIKE wildcard escaping
- `sshChangePassword()` now SQL-escapes single quotes in passwords
- Frontend renders properties via JSX interpolation (auto-escaped) — no XSS
- No `dangerouslySetInnerHTML` in activity page

**Insecure Design (OWASP A04):**
- Activity endpoint rate-limited at `throttle:60,1`
- Activity properties whitelist only non-sensitive fields per model

**Logging (OWASP A09):**
- All 15 models' `activityProperties()` return only display-safe fields
- `DatabaseUser`: logs `username` only (not `password_encrypted`)
- `SourceProvider`: logs `provider`, `name` (not `token`)
- `EnvironmentVariable`: logs `key` only (not `value_encrypted`)
- Manual `LogActivity::log()` calls pass only display-safe properties

**Frontend Security:**
- No `dangerouslySetInnerHTML`
- No client-side secrets in bundles
- CSRF handled by Inertia automatically
- React JSX auto-escapes all interpolated values

## Summary

| Severity | Count |
|----------|-------|
| Critical | 0 |
| High     | 0 |
| Medium   | 0 |
| Low      | 0 |
| **Total** | **0** |
