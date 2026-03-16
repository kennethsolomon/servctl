# Preset-Based Worker Configuration (March 15, 2026)

## Summary

Added two-track worker configuration: Laravel sites get structured queue worker settings (connection, queue, tries, timeout, sleep), Node sites get a generic command field running under pm2. Static sites hide the workers section entirely.

## Type of Architectural Change

**Data Flow + Control Flow**

## What Changed

**Database/Schema Changes (1):**

- `database/migrations/2026_03_15_073912_add_worker_settings_to_sites_table.php` — adds `worker_timeout`, `worker_sleep`, `worker_command` to `sites`

**API/Route Changes (1):**

- `routes/web.php` — new `PUT /projects/{project}/sites/{site}/worker/settings` endpoint

**Statistics:**

- Lines added: 682
- Lines removed: 85
- Files modified: 10

## Impact

- Site model extended with 3 new nullable columns
- ManageWorker action refactored from Laravel-only to two-track (Laravel artisan + Node pm2)
- New controller endpoint for saving worker settings

## Detailed Changes

The worker system was hardcoded to `php artisan queue:work` — useless for Node/Next.js/Nuxt.js sites. Refactored `ManageWorker` into a two-track system: Laravel sites build the artisan command from structured fields, Node sites run a user-defined command under pm2. The `start()` method now uses a `$started` flag to prevent setting `worker_enabled=true` when no process was actually started (e.g., Node site with empty command).

## Before & After

**Before:**

- Single `ManageWorker::start()` that always runs `php artisan queue:work`
- No timeout or sleep configuration
- No support for Node/Next/Nuxt sites
- Frontend: start/stop buttons only, no settings form

**After:**

- `ManageWorker` dispatches to `startLaravel()` or `startNode()` based on site type
- Laravel: `--timeout` and `--sleep` flags added to artisan command
- Node: `pm2 start {command} --name {domain}-worker` with auto-restart
- Frontend: conditional form (Laravel structured fields vs Node command input)
- Static sites: Workers card hidden entirely

## Affected Components

- `app/Actions/ManageWorker.php` — core refactor
- `app/Http/Controllers/SiteController.php` — new `updateWorkerSettings()` method
- `app/Models/Site.php` — 3 new fillable/cast fields
- `resources/js/pages/projects/sites/show.tsx` — `WorkersCard` component extracted

## Migration/Compatibility

Backward compatibility confirmed. All 3 new columns are nullable with safe defaults (timeout=90, sleep=3, command=null). Existing sites continue to work without changes. No breaking API changes.

## Verification

- [x] All affected code paths tested (908 tests, 2893 assertions)
- [x] Related documentation updated (CHANGELOG.md)
- [x] No breaking changes
- [x] Dependent systems verified (ManageScheduler unchanged)
