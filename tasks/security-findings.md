# Security Audit — 2026-03-15 (Phase 13: Seamless Database Experience — Pass 2)

**Scope:** Changed files on branch `feat/seamless-database`
**Stack:** Laravel 12 / React TypeScript (Inertia)
**Files audited:** 18 (7 PHP backend, 1 migration, 1 form request, 1 route file, 4 TSX pages, 1 TSX component, 2 models)

## Prior Findings — Resolved

- **[FIXED] Medium — Password in Inertia props:** `DatabaseController::show()` no longer sends password/connection_string in page props. Credentials are now fetched on-demand via `GET /credentials` endpoint with `throttle:10,1`.
- **[FIXED] Low — Missing rate limit on createDatabase:** Route now has `throttle:5,1` middleware.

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
- `DatabaseController` — all methods call `$this->authorize()` with appropriate policies
- `revealCredentials()` — requires `view` authorization on database before returning sensitive data
- `SiteController::createDatabase()` — requires `update` authorization on site
- `linkSite()` scopes site lookup to database owner's sites via `$database->user->sites()->findOrFail()`
- `unlinkSite()` requires `update` authorization on database
- Route model binding with `scopeBindings()` prevents cross-tenant access

**Cryptographic Failures (OWASP A02):**
- Password encrypted at rest via `Crypt::encryptString()` in `CreateDatabaseUser.php:23`
- Password decrypted only in `revealCredentials()` (on-demand, rate-limited) and `LinkDatabaseToSite` (server-side only, re-encrypted into env vars)
- Auto-generated passwords use `Str::random(32)` (cryptographically secure via `random_bytes`)
- `DatabaseUser` model has `$hidden = ['password_encrypted']`
- `show()` page props contain only host, port, database name, username — no secrets

**Injection (OWASP A03):**
- Username/database name sanitized via `preg_replace('/[^a-zA-Z0-9_]/', '')` in `CreateDatabaseUser.php:59-60`
- Passwords wrapped with `escapeshellarg()` for SSH commands
- `database_name` validated with `regex:/^[a-zA-Z][a-zA-Z0-9_]*$/` in `StoreSiteRequest`
- No raw SQL — all queries use Eloquent ORM
- No `dangerouslySetInnerHTML` in frontend

**Insecure Design (OWASP A04):**
- `createDatabase` route: `throttle:5,1`
- `revealCredentials` route: `throttle:10,1`
- `deploy` route: `throttle:30,1` (pre-existing)
- Job chaining prevents race conditions between DB creation and linking

**Data Protection:**
- Environment variables stored encrypted (`value_encrypted` column)
- `UnlinkDatabaseFromSite` cleans up all 7 DB env vars on unlink
- Credentials endpoint returns JSON (not HTML) — no caching by default

**Frontend Security:**
- No `dangerouslySetInnerHTML`
- No client-side secrets in bundles
- Credentials fetched via `fetch()` only on explicit user action (reveal click)
- Credential state cleared from React component on unmount (component lifecycle)
- CSRF handled by Inertia automatically on all forms

**Job Security:**
- `LinkDatabaseToSiteJob` refreshes model, checks status is 'active', validates user exists
- `CreateDatabaseJob` checks status after creation, only creates user if none exist
- `Bus::chain()` guarantees sequential execution

## Summary

| Severity | Count |
|----------|-------|
| Critical | 0 |
| High     | 0 |
| Medium   | 0 |
| Low      | 0 |
| **Total** | **0** |
