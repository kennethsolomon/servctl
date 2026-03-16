# Comprehensive Activity Logging (March 15, 2026)

## Summary

Added observer-based activity logging system with `LogsActivity` trait for automatic CRUD logging across 15 models, manual logging for 17 custom actions, and a paginated/filterable activity page.

## Type of Architectural Change

**Subsystem + Integration**

## What Changed

**New Subsystem:**

- `app/Concerns/LogsActivity.php` — Trait that registers `ActivityLogObserver` via `bootLogsActivity()`
- `app/Observers/ActivityLogObserver.php` — Handles created/updated/deleted events, derives action keys, skips when no auth

**Route Changes:**

- `routes/web.php` — Added `throttle:60,1` middleware to activity route

**Controller Changes:**

- `ActivityController` — Replaced `limit(50)->get()` with `paginate(25)`, added `resource_type` and `action` query filters
- Removed manual `LogActivity::log()` CRUD calls from `ProjectController`, `ServerController`, `SiteController` (observer handles these)
- Added manual `LogActivity::log()` for 17 custom actions across 5 controllers

**Model Changes:**

- Added `LogsActivity` trait + `activityProperties()` to 15 models
- Added `$hidden = ['bootstrap_log']` to Server model

**Frontend:**

- Extracted `action-config.ts` with 55+ action type configurations
- Added filter toolbar (resource type + action type selects) and pagination to activity page

**Statistics:**

- Lines added: 1401
- Lines removed: 130
- Files modified: 36

## Impact

- All model CRUD operations now automatically logged via observer pattern
- Activity page upgraded from flat 50-item list to paginated, filterable view
- No schema changes — existing `activity_logs` table reused

## Detailed Changes

Activity logging was only covering 7 out of 50+ operations (~14% coverage). The observer pattern auto-handles CRUD for any model using the `LogsActivity` trait, while semantic custom actions (deploy, backup, link, etc.) are logged explicitly in controllers. The `LogActivity::log()` action gained an optional `$userId` parameter for future use in queued job context.

## Before & After

**Before:**

- Manual `LogActivity::log()` calls in 4 controllers (7 actions total)
- Activity page: flat list, last 50 entries, no filters, no pagination

**After:**

- Observer auto-logs CRUD for 15 models + 17 manual custom action calls
- Activity page: paginated (25/page), filterable by resource type (15) and action type (20+)

## Affected Components

- All 15 models with `LogsActivity` trait
- `ActivityController` (pagination + filtering)
- `ProjectController`, `ServerController`, `SiteController` (removed manual CRUD logging)
- `DatabaseController`, `MailController`, `SourceProviderController` (added custom action logging)
- `activity/index.tsx` + new `activity/action-config.ts`

## Migration/Compatibility

Backward compatibility confirmed. No schema changes, no breaking API changes. The observer is additive — models without the trait are unaffected.

## Verification

- [x] All affected code paths tested (107 tests, 569 assertions)
- [x] Related documentation updated (CHANGELOG.md)
- [x] No breaking changes
- [x] Security audit passed (0 critical/high)
