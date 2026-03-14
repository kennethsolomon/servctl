# Security Audit — 2026-03-15 (Phase 13: Seamless Database Experience)

**Scope:** Changed files on branch `feat/seamless-database`
**Stack:** Laravel 12 / React TypeScript (Inertia)
**Files audited:** 18 (7 PHP backend, 1 migration, 1 form request, 1 route file, 4 TSX pages, 1 TSX component, 3 models)

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

- **[DatabaseController.php:67]** Decrypted password sent to frontend via Inertia props in `connectionInfo`
  **Standard:** OWASP A02 — Cryptographic Failures (CWE-200: Exposure of Sensitive Information)
  **Risk:** The database password is decrypted server-side and passed as a plain prop to the React page. While Inertia transmits this over HTTPS and the route requires auth, the password is visible in the page's JSON payload (view-source, browser devtools, Inertia page props). This is by design (user needs to see/copy their own credentials), but the password remains in the DOM/JS state for the duration of the page visit.
  **Recommendation:** This is acceptable for the intended UX (user viewing their own credentials). No change needed, but consider: (1) adding a separate API endpoint that returns the password only on explicit "reveal" click rather than preloading it, or (2) clearing the password from React state after a timeout.

## Low / Informational

- **[SiteController.php:78]** `createDatabase` route has no rate limiting
  **Standard:** OWASP A04 — Insecure Design (CWE-770: Allocation of Resources Without Limits)
  **Recommendation:** Add `throttle` middleware (e.g., `throttle:5,1`) to prevent rapid database creation. The `store` route for sites already dispatches provisioning jobs — adding database creation amplifies the resource impact per request.

- **[DatabaseController.php:168]** `unlinkSite` has no confirmation/CSRF beyond Inertia default
  **Standard:** Informational
  **Recommendation:** Inertia's CSRF protection handles this. The frontend already shows a `confirm()` dialog. No action needed.

## Passed Checks

**Access Control (OWASP A01):**
- `DatabaseController` — all methods call `$this->authorize()` with appropriate policies (view, update, delete)
- `SiteController::createDatabase()` — calls `$this->authorize('update', $site)` before creating database
- `SiteController::show()` — calls `$this->authorize('view', $site)` before exposing connection info
- `linkSite()` validates `site_id` exists AND scopes to the database owner's sites via `$database->user->sites()->findOrFail()`
- `unlinkSite()` requires `update` authorization on the database
- Route model binding with `scopeBindings()` ensures project/site/database belong together
- `StoreSiteRequest` validates `server_id` belongs to the authenticated user

**Injection (OWASP A03):**
- `CreateDatabaseUser.php:59-60` — username and database name sanitized via `preg_replace('/[^a-zA-Z0-9_]/', '')`
- `CreateDatabaseUser.php:63-68` — passwords wrapped with `escapeshellarg()` for shell safety
- `StoreSiteRequest:32` — `database_name` validated with `regex:/^[a-zA-Z][a-zA-Z0-9_]*$/` preventing injection in DB names
- `StoreDatabaseRequest` (unchanged) — same regex validation on `name` field
- No `dangerouslySetInnerHTML` in any frontend file
- No raw SQL — all queries use Eloquent ORM

**Cryptographic Failures (OWASP A02):**
- `CreateDatabaseUser.php:23` — password encrypted at rest via `Crypt::encryptString()`
- `LinkDatabaseToSite.php:26` — password decrypted only when needed for env var writing, re-encrypted via `Crypt::encryptString()` at line 46
- `CreateDatabaseJob.php:36` — auto-generated password uses `Str::random(32)` (cryptographically secure via PHP's `random_bytes`)
- `DatabaseUser` model has `$hidden = ['password_encrypted']` — never serialized to frontend

**Data Protection:**
- Environment variables stored encrypted (`value_encrypted` column, `Crypt::encryptString`)
- `UnlinkDatabaseFromSite` properly cleans up all 7 DB-related env vars on unlink
- Connection string contains password but is only exposed to the authenticated owner

**Input Validation (OWASP A03):**
- `StoreSiteRequest` — `create_database` is boolean, `database_name` has alphanumeric regex, `database_type` is enum-validated
- `DatabaseController::storeUser()` — username validated with `regex:/^[a-zA-Z][a-zA-Z0-9_]*$/`, password min 8 chars
- `DatabaseController::linkSite()` — `site_id` validated with `exists:sites,id`

**Frontend Security:**
- No `dangerouslySetInnerHTML` usage
- No client-side secrets or API keys in browser bundles
- Copy-to-clipboard via `navigator.clipboard.writeText()` — no injection vector
- All forms use Inertia `useForm` which handles CSRF automatically

**Job Security:**
- `LinkDatabaseToSiteJob` — refreshes database model before acting, checks status is 'active', checks user exists
- `CreateDatabaseJob` — checks status after creation, only creates user if DB is active and no users exist
- `Bus::chain()` ensures sequential execution — link job only runs after create job succeeds

## Summary

| Severity | Count |
|----------|-------|
| Critical | 0 |
| High     | 0 |
| Medium   | 1 |
| Low      | 1 |
| **Total** | **2** |
