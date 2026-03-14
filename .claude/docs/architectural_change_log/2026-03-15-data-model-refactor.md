# Seamless Database Experience (March 15, 2026)

## Summary

Added `linked_site_id` FK to databases table, created 3 new actions and 1 new job for database-site linking, added on-demand credential reveal endpoint, and updated 4 frontend pages with database management UI.

## Type of Architectural Change

**Data Flow + Pattern + Subsystem**

## What Changed

**Database/Schema Changes (1):**
- `database/migrations/2026_03_14_170647_add_linked_site_id_to_databases_table.php` — adds `linked_site_id` nullable FK to `databases` table (nullOnDelete)

**API/Route Changes (3 new routes):**
- `GET /projects/{project}/databases/{database}/credentials` — on-demand credential reveal (rate-limited)
- `DELETE /projects/{project}/databases/{database}/unlink-site` — unlink database from site
- `POST /projects/{project}/sites/{site}/database` — create database from site detail (rate-limited)

**New Actions (3):**
- `CreateDatabaseUser` — extracted SSH user creation into reusable action
- `LinkDatabaseToSite` — writes framework-aware env vars (Laravel + DATABASE_URL)
- `UnlinkDatabaseFromSite` — removes DB env vars and clears linked_site_id

**New Job (1):**
- `LinkDatabaseToSiteJob` — queued job for Bus::chain after CreateDatabaseJob

**Frontend Changes (4 pages):**
- Database show: Connection Details card + Quick Connect tabs + credential reveal
- Site show: Database card with add/view linked DB
- Site create: Optional database toggle section
- Project show: Linked site display on database list

**Statistics:**
- Lines added: 1392
- Lines removed: 125
- Files modified: 27

## Impact

- Database schema extended (non-breaking: nullable FK)
- 3 new API endpoints added
- Auto-user creation on database creation (behavior change in CreateDatabaseJob)
- Credentials no longer sent in Inertia page props (security improvement)

## Detailed Changes

The database experience was restructured from a multi-step manual process (create DB → create user → link to site → redeploy) into a one-step operation. Key architectural decisions:

1. **Job chaining** — `Bus::chain([CreateDatabaseJob, LinkDatabaseToSiteJob])` ensures the link job only runs after DB + user are fully created
2. **On-demand credential reveal** — passwords are never sent in Inertia page props; a separate rate-limited JSON endpoint serves them on explicit user action
3. **Framework-aware env vars** — both Laravel format (DB_CONNECTION, etc.) and DATABASE_URL written regardless of site type

## Before & After

**Before:**
- Database creation: DB only, no user
- User creation: manual step (username + password)
- Link to site: separate action, Laravel-only env vars, no DATABASE_URL
- Credentials: never shown after creation

**After:**
- Database creation: auto-generates `{dbname}_user` + 32-char password
- Link to site: one-step, writes both Laravel env vars + DATABASE_URL
- Credentials: viewable on-demand via rate-limited endpoint
- Site detail: shows linked DB with connection info
- Site create: optional inline database creation

## Affected Components

- `Database` model (new `linked_site_id` field, `linkedSite()` relationship)
- `Site` model (new `linkedDatabase()` relationship)
- `DatabaseController` (show, linkSite refactored; new revealCredentials, unlinkSite)
- `SiteController` (show, store updated; new createDatabase)
- `CreateDatabaseJob` (now auto-creates user)
- Frontend: database show, site show, site create, project show pages

## Migration/Compatibility

Backward compatibility confirmed. The `linked_site_id` column is nullable with no default — existing databases are unaffected. Existing manual user creation still works. The link-site action now delegates to the new action but produces the same result (plus DATABASE_URL).

## Verification

- [x] All affected code paths tested (87 tests pass)
- [x] Related documentation updated (CHANGELOG, progress, findings)
- [x] No breaking changes
- [x] PHPStan L9 clean, Pint clean, Rector clean
- [x] Security audit: 0 findings (pass 2)
