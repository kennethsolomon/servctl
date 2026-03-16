---
date: 2026-03-15
branch: feat/one-click-app-templates
phase: 16
type: Feature Addition
summary: One-click app templates with three deployment sources and deployment diagnostics
---

## Summary

Added a complete one-click app template system (Phase 16) that provides three paths to deploy a new site: pre-built templates (WordPress, Laravel, Next.js, Nuxt.js, Static), GitHub repository cloning, and ZIP file upload. All three sources converge into a unified Deployment Plan screen before deployment begins.

## Type

Feature Addition — new subsystem, new routes, new models columns, new actions, new jobs, new frontend pages

## What Changed

### New Subsystem: App Template Registry

- `app/Templates/AppTemplate.php` — abstract base class for all templates
- `app/Templates/TemplateRegistry.php` — config-based registry (no DB records)
- `app/Templates/WordPressTemplate.php`, `LaravelTemplate.php`, `NextJsTemplate.php`, `NuxtJsTemplate.php`, `StaticTemplate.php` — five concrete templates

### New Actions

- `app/Actions/ScanProject.php` — ProjectScanner: detects framework, PHP extensions, services, env vars, build commands from cloned repo or extracted ZIP
- `app/Actions/DiagnoseDeployment.php` — 8 error pattern matchers (composer, npm, build, SQL, permissions, disk, port, memory) + fallback
- `app/Actions/CheckSiteHealth.php` — post-deploy HTTP health check with SSRF protection (RFC 1918, loopback, link-local filtering)
- `app/Actions/DownloadWordPress.php` — downloads and extracts WordPress from wordpress.org
- `app/Actions/GenerateWpConfig.php` — fetches WordPress salts from API (fallback: generated), writes wp-config.php via SSH
- `app/Actions/ProvisionWordPressDatabase.php` — creates MySQL DB + user via SSH, stores encrypted credentials, generates wp-config.php

### New Jobs

- `app/Jobs/DeployWordPress.php` — full WordPress deployment pipeline: PHP runtime, WP download, MySQL provisioning, nginx config, permissions, health check

### New DTOs

- `app/DTOs/DeploymentPlan.php` — serializable plan passed to Inertia for pre-deploy checklist (source_type, template, requirements, env_vars, etc.)
- `app/DTOs/DiagnosticResult.php` — typed diagnostic result with severity, title, description, suggestion, steps

### New Controllers

- `app/Http/Controllers/TemplateController.php` — template gallery index
- `app/Http/Controllers/UploadController.php` — ZIP upload with ZIP Slip prevention, path traversal rejection

### Schema Changes

- `sites.source_type` (nullable string) — 'template', 'github', 'upload'
- `sites.template_slug` (nullable string) — e.g., 'wordpress', 'laravel'
- `deployments.diagnostics` (nullable JSON) — array of DiagnosticResult

### New Routes (routes/web.php)

```
GET  /sites/new                      → TemplateController@index    (source selector)
GET  /sites/new/templates            → TemplateController@gallery  (template gallery)
GET  /sites/new/github               → SiteController@github       (GitHub repo input)
POST /sites/new/scan/github          → SiteController@scanGithub   (smart scan)
POST /sites/new/scan/upload          → UploadController@scan       (ZIP upload + scan)
GET  /sites/new/plan                 → SiteController@plan         (deployment plan)
POST /sites/new/deploy               → SiteController@deployFromPlan (execute)
```

### New Frontend Pages (resources/js/pages/sites/new/)

- `index.tsx` — Source selector (3 cards: Template Gallery, GitHub Repo, ZIP Upload)
- `templates.tsx` — Template gallery (5 templates with icons, features, requirements)
- `github.tsx` — GitHub repo URL input with framework auto-detection
- `upload.tsx` — Client-side ZIP upload with size validation
- `plan.tsx` — Deployment Plan screen (checklist of requirements, env vars, build commands before deploy)

### New React Components

- `resources/js/components/diagnostic-card.tsx` — shows a DiagnosticResult with severity color coding
- `resources/js/components/health-check-banner.tsx` — post-deploy health status banner on deployment show page

## Before & After

**Before:** Sites could only be created from a GitHub repository via the existing StoreSiteRequest flow. No pre-deploy checklist, no post-deploy diagnostics.

**After:** Three deployment sources (template, GitHub, upload) each funnel through a ProjectScanner that detects framework requirements. A Deployment Plan DTO is shown to the user before deployment begins. Post-deploy health checks run automatically and surface results via DiagnosticCard/HealthCheckBanner components.

## Affected Components

- **SiteController** — extended with `github()`, `scanGithub()`, `plan()`, `deployFromPlan()` methods
- **Deployment model** — added `diagnostics` JSON cast
- **Site model** — added `source_type`, `template_slug` fillable columns
- **DeploySite job** — extended to support `source_type === 'template'` routing to DeployWordPress
- **routes/web.php** — 7 new routes under `/sites/new/`
- **Frontend pages** — 5 new pages under `resources/js/pages/sites/new/`

## Migration / Compatibility

- Migration: `2026_03_15_200000_add_template_fields_to_sites_and_deployments.php` — 3 additive nullable columns, no breaking changes
- No existing site/deployment data affected
- Existing deploy flow unchanged — new routes are additive

## Security Additions

- SSRF protection in `CheckSiteHealth` — blocks RFC 1918, loopback, link-local IPs
- IDOR protection on scan endpoints — `server_id` validated against authenticated user's servers
- ZIP Slip prevention in `UploadController` — path traversal rejection on all extracted paths
- `DeployFromPlanRequest` — validates source type, template slug, repository URL (https/http only), env var keys (uppercase-only)
