# Simplify Project Model + Fix Template Detection (March 17, 2026)

## Summary

Dropped unused `repository` and `default_branch` columns from the `projects` table. Added `toDeploymentPlan()` to `AppTemplate` so template scanning uses template metadata instead of running `ScanProject` on an empty temp directory.

## Type of Architectural Change

**Data Flow + Pattern**

## What Changed

**Database/Schema Changes:**
- Migration: `drop_repository_and_default_branch_from_projects` — removes two columns
- `ProjectFactory` updated to match new schema

**Template Detection Pattern:**
- `AppTemplate::toDeploymentPlan()` added — maps template metadata (name, siteType, requirements) to `DeploymentPlan` DTO
- `TemplateController::scan()` no longer creates temp directories or calls `ScanProject` — uses template metadata directly

**Frontend:**
- 4 project pages updated to remove repo/branch form fields and display blocks

**Statistics:**
- Lines added: 669
- Lines removed: 190
- Files modified: 21

## Detailed Changes

The `projects` table had `repository` and `default_branch` columns that were optional metadata fields. They duplicated site-level data (each site has its own `repository` and `branch`), were never read by any backend logic, and confused users during project creation. Both columns were dropped.

The template scan flow previously created an empty temp directory and ran `ScanProject::execute()` on it. Since the directory was empty, all templates were detected as "static site" regardless of the actual template type (Next.js, Laravel, etc.). The fix adds `toDeploymentPlan()` to the `AppTemplate` base class, which builds a `DeploymentPlan` DTO from the template's own metadata — no filesystem I/O needed.

## Before & After

**Before:**
- Project creation form: name, description, repository URL, default branch
- Template scan: create temp dir → (optionally write wp-config marker) → `ScanProject::execute()` → returns "static" for all non-WordPress templates

**After:**
- Project creation form: name, description
- Template scan: `$template->toDeploymentPlan()` → returns correct framework/siteType/version per template

## Affected Components

- `Project` model, factory, form request, controller
- `TemplateController::scan()` method
- `AppTemplate` base class (new method)
- 4 React project pages (create, edit, index, show)
- `LaravelTemplate` (added MySQL to requirements)

## Migration/Compatibility

Breaking change: `repository` and `default_branch` columns are dropped. Any existing data in these columns is lost. This is intentional — the data was unused metadata. The `down()` migration re-adds both columns as nullable.

## Verification

- [x] All affected code paths tested (1111 BE + 20 FE tests pass)
- [x] Related documentation updated (CHANGELOG, task files)
- [x] Breaking changes documented (column drop is intentional)
- [x] Dependent systems verified (no code references dropped columns)
