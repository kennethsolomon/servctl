# GitHub OAuth Repo Flow (March 18, 2026)

## Summary

Added OAuth-powered repository + branch picker for GitHub site deployments. Extended the `Site` model with a `source_provider_id` FK, added a new `branches` API endpoint, rewrote `github.tsx` with a two-state UI, and threaded the OAuth token through scan and deploy phases for private repo support.

## Type of Architectural Change

**Data Flow + Control Flow + Integration**

## What Changed

**Database/Schema Changes (1):**
- `database/migrations/2026_03_17_081306_add_source_provider_id_to_sites_table.php` — nullable FK `source_provider_id` on `sites` with `nullOnDelete()`

**API/Route Changes:**
- `GET /source-providers/{sourceProvider}/repos/{owner}/{repo}/branches` — new endpoint returning GitHub branch list; owner/repo params validated by regex before API call; 502 on GitHub API failure
- `POST projects/{project}/sites/github/scan` — updated to accept `source_provider_id` + `repository` (owner/repo format) + `branch` instead of raw URL; builds authenticated clone URL internally
- `POST projects/{project}/sites/deploy-from-plan` — updated to store `source_provider_id` on Site; `DeployFromPlanRequest` regex now restricts HTTPS URLs to `github.com` only

**Model Changes:**
- `Site` — added `source_provider_id` to `$fillable`, added `sourceProvider()` BelongsTo relationship

**Job Changes:**
- `DeploySite` — conditionally builds `x-access-token:{token}@github.com/...` clone URL when `source_provider_id` is set; strips token from git remote post-clone via `git remote set-url`

**Component/Module Changes:**
- `resources/js/pages/sites/new/github.tsx` — two-state UI: "Connect GitHub" card (no provider) vs. server/domain/repo/branch form (has provider); fetch repos on mount; fetch branches + cancel stale requests with `AbortController` on repo select; `branchesError` inline error state
- `resources/js/components/ui/command.tsx` + `popover.tsx` — shadcn components installed for searchable combobox

**Statistics:**
- Lines added: 2158
- Lines removed: 158
- Files modified: 25

## Impact

- Database/data model structure changed (`sites` table)
- API contract updated — `scanGithub` endpoint signature changed; new `branches` endpoint added
- `DeploySite` job now performs two SSH git commands when `source_provider_id` is set (clone with token, then remote set-url)
- Frontend github.tsx completely rewritten — no manual URL input

## Before & After

**Before:**
- `sites/new/github.tsx` had a plain text input for repository URL (e.g. `https://github.com/user/repo.git`)
- No branch selection — branch was hardcoded or entered manually
- No authentication — private repos required manual token management
- `source_provider_id` not stored on Site

**After:**
- `github.tsx` shows a searchable combobox listing all GitHub repos (owner + org + collaborator)
- Branch dropdown auto-populates from GitHub API after repo selection, defaults to `default_branch`
- Scan uses authenticated clone URL via SourceProvider OAuth token
- Deploy job reads `site->source_provider_id` → loads SourceProvider → builds auth URL → strips token post-clone
- `source_provider_id` stored on Site for future re-deploys

## Affected Components

- `app/Models/Site.php` — new relationship
- `app/Http/Controllers/SiteController.php` — `scanGithub()`, `deployFromPlan()`
- `app/Http/Controllers/SourceProviderController.php` — new `branches()` method
- `app/Http/Requests/DeployFromPlanRequest.php` — updated `repository` regex
- `app/Jobs/DeploySite.php` — authenticated clone + token cleanup
- `routes/web.php` — new branch route
- `resources/js/pages/sites/new/github.tsx` — complete rewrite

## Migration/Compatibility

Backward compatible ✓

- `source_provider_id` is nullable — existing sites without a source provider continue to work
- `DeploySite` job has a conditional: falls back to unauthenticated clone when `source_provider_id` is null (template + ZIP upload sites unaffected)
- No changes to existing `repositories()` endpoint contract (aside from `type: 'all'` fetching org/collaborator repos)

## Verification

- [x] All affected code paths tested — 1133 BE tests (3455 assertions), 40 FE tests
- [x] Related documentation updated — CHANGELOG.md updated
- [x] No breaking changes — nullable FK, backward-compatible job logic
- [x] Dependent systems verified — existing template + ZIP deploy flows pass full test suite
