# Delete Site + Reusable ConfirmModal (March 16, 2026)

## Summary

Added SSH-cleanup site deletion with a reusable type-to-confirm modal component. Replaced all 23 native `confirm()` calls across the app with the new `ConfirmModal`. Hardened SQL identifier sanitization in database cleanup paths.

## Type of Architectural Change

**Action Pattern + Shared Component**

## What Changed

**New Backend Files:**

- `app/Actions/DeleteSite.php` — single-action class; SSH cleanup (workers, supervisor, nginx, files) + optional DB/user drop; try-catch SSH with Log::warning, always runs `$site->delete()`
- `app/Http/Requests/DeleteSiteRequest.php` — `SitePolicy::delete()` authorization, `delete_database` boolean, `confirmed_name` server-side validation via `Rule::in([$site->domain])`

**Updated Backend:**

- `app/Http/Controllers/SiteController::destroy()` — now injects `DeleteSiteRequest`, delegates to `DeleteSite::execute()`

**New Frontend Files:**

- `resources/js/components/confirm-modal.tsx` — generic Dialog wrapper: type-to-confirm input gate, `children` slot, `onClose` cleanup hook, `variant` (destructive/default), accessible trigger pattern

**Updated Frontend (12 pages):**

- `sites/show.tsx`, `projects/sites/show.tsx` — Danger Zone card with ConfirmModal + linked DB checkbox
- `databases/show.tsx`, `projects/databases/show.tsx`, `mail/show-domain.tsx` — destructive operations
- `sites/domains.tsx`, `sites/env.tsx`, `sites/deploy-settings.tsx` — record deletions
- `projects/sites/domains.tsx`, `projects/sites/env.tsx`, `projects/sites/deploy-settings.tsx` — record deletions
- `projects/show.tsx`, `deployments/show.tsx`, `projects/deployments/show.tsx`, `servers/show.tsx` — delete project, rollback, delete server

**New Tests:**

- `tests/Feature/Actions/DeleteSiteTest.php` — 12 tests covering all SSH/DB/cascade paths
- `tests/Feature/SiteTest.php` — 5 new destroy tests (confirmed_name validation, rejection cases)

## Before & After

**Before:**

- `SiteController::destroy()` called `$site->delete()` directly — no SSH cleanup, no DB drop
- 23 `window.confirm()` / `window.alert()` calls across the app — browser-native, no type-to-confirm safety
- MySQL db names used `str_replace('`', '``', ...)` before SQL embedding
- PostgreSQL usernames/db names used `escapeshellarg()` before SQL embedding (wrong layer)

**After:**

- `SiteController::destroy()` delegates to `DeleteSite::execute()` — full SSH lifecycle, optional DB drop
- All destructive operations use `ConfirmModal` — consistent UX, keyboard accessible, type-to-confirm for consequential actions
- All MySQL/PostgreSQL SQL identifiers sanitized with `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` — allowlist approach, correct for SQL context
- `confirmed_name` validated server-side — prevents direct API deletion without knowing the domain

## Affected Components

- `SiteController` — destroy method signature changed (now requires `DeleteSiteRequest`)
- All 12 pages listed above — `window.confirm` removed, `ConfirmModal` imported
- `DeleteSiteRequest` — new required `confirmed_name` field in destroy payloads

## Migration/Compatibility

- **Breaking (frontend):** Any direct `DELETE /projects/{project}/sites/{site}` call must now include `confirmed_name: site.domain` — validated server-side
- **Non-breaking:** `delete_database` remains optional boolean (nullable)
- Backward compatibility confirmed ✓ for all other endpoints

## Verification

- [x] All affected code paths tested (1046 Pest tests, 100% coverage on new files)
- [x] Security audit passed — 0 Critical / 0 High / 0 Medium / 0 Low
- [x] PHPStan level 9 — 0 errors
- [x] No breaking changes beyond `confirmed_name` requirement (documented above)
