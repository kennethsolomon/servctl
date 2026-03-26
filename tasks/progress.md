# servctl — Progress Log

## 2026-03-25

### Phase 25: Guided Deploy UI — COMPLETED
- Branch: `feature/guided-deploy-ui`
- Changes:
  - `app/Events/DeployLogUpdated.php` — added `phase: ?string` param + `broadcastWith()` method
  - `app/Jobs/DeploySite.php` — updated `broadcastLog()` signature; added 7 phase boundary broadcasts (clone/runtimes/build/activate/migrate/services/health)
  - `resources/js/components/deploy-phase-progress.tsx` — new component: 7 phase cards with live status + animation
  - `resources/js/components/deploy-result-card.tsx` — new component: success/failed result card with URL, commit hash, duration
  - `resources/js/pages/projects/deployments/show.tsx` — added Overview/Logs tabs, phase tracking state, DeployPhaseProgress + DeployResultCard
  - `resources/js/pages/deployments/show.tsx` — same tabs treatment (legacy path); also fixed pre-existing WifiOff import
  - `resources/js/pages/projects/sites/show.tsx` — isDeploying state, button loading state, active deploy amber banner
  - `resources/js/pages/sites/show.tsx` — same deploy button + banner treatment
- Tests: 1238 BE (3633 assertions) + 78 FE — all pass; 23 new BE tests + 28 new FE tests
- TypeScript: 0 new errors (fixed 1 pre-existing WifiOff error)
- Files changed: 10 (8 modified + 2 new components + 2 new test files + 1 new BE test file)

## 2026-03-23

### Hotfix: Project Status Offline Propagation — COMPLETED
- Branch: `hotfix/project-status-offline-propagation`
- Changes: Projects index and show pages now propagate server offline status to site/database status dots. Added `has_offline_server` flag to ProjectController::index() with batched offline server lookup. Extracted `resolveResourceStatus()` helper in projects/show.tsx. Added `status` to Server type for show page.
- Tests: 1143 BE (338 assertions on project tests) + 50 FE — all pass
- Files changed: 3 (+80/-59)

## 2026-03-22

### Phase 22: Server Reboot + Offline Status Propagation — COMPLETED
- Branch: `feature/server-reboot-offline-propagation`
- Changes: RebootServer action (SSH sudo reboot + graceful disconnect), reboot route with throttle, ConfirmModal on reboot button, server offline banner on 5 pages, disabled SSH-dependent buttons on all child pages, computed offline status for site dots
- Tests: 1143 BE (3468 assertions) + 50 FE — all pass; 10 new BE tests + 10 new FE tests
- Files changed: 15 (+633/-44)

## 2026-03-18

### Phase 21: GitHub OAuth Repo Flow — COMPLETED
- Branch: `feature/github-oauth-repo-flow`
- Changes: OAuth-powered repo + branch picker replacing manual URL input; branches endpoint in SourceProviderController; authenticated clone URLs (token-in-URL) for scan + deploy phases; AbortController for stale fetch cancellation; branchesError state with UI feedback; repository regex tightened to github.com-only HTTPS; dynamic flash message for OAuth callback
- Tests: 1133 BE (3455 assertions) + 40 FE — all green; github.tsx 98% coverage; new BE code 100%
- Files changed: 20+ across controllers, requests, models, jobs, routes, migrations, pages, tests

## 2026-03-17

### Phase 21B: GitHub OAuth Repo Flow — Frontend — IN PROGRESS
- [21B.2] Rewrote `resources/js/pages/sites/new/github.tsx` with two-state UI:
  - State A (no provider): centered card with GitHub icon, "Connect GitHub Account" link, ghost links to method picker
  - State B (has provider): server Select + domain Input, "Connected as @nickname" indicator, Combobox (Command+Popover) for repo selection with loading/error/private-badge states, branch Select (auto-defaults to repo.default_branch), Scan & Continue submit button
  - Data flow: fetch repos on mount, fetch branches on repo select, post to githubRoutes.scan on submit
  - All 7 Vitest tests pass; no new TypeScript errors

### Phase 21: GitHub OAuth Repo Flow — COMPLETE
- Full suite: 1127 tests, 3443 assertions — all green
- Fixed: DeployFromPlanRequest `repository` regex to accept both `owner/repo` and `https://` while rejecting `file://`/`git://` schemes

### Phase 21A: GitHub OAuth Repo Flow — IN PROGRESS
- [21A.2] Added `source_provider_id` to Site model `$fillable`; added `sourceProvider()` BelongsTo relationship to SourceProvider
- [21A.3] Added `branches()` method to `SourceProviderController` — fetches `GET /repos/{owner}/{repo}/branches?per_page=100` from GitHub API, returns JSON array of `{ name }` objects, aborts 502 on failure
- [21A.4] Added route `GET source-providers/{sourceProvider}/repos/{owner}/{repo}/branches` → `source-providers.branches` in `routes/web.php` after `source-providers.repositories`
- [21A.5] Changed `'type' => 'owner'` to `'type' => 'all'` in `repositories()` GitHub API call
- All 4 branch filter tests pass (7 assertions, 0.37s)
- [21A.6] Updated `SiteController::scanGithub()`: now requires `source_provider_id` (validated to current user), validates `repository` as `owner/repo` regex, loads `SourceProvider`, builds authenticated clone URL with token, passes `source_provider_id` in Inertia `source` array
- [21A.7] Updated `SiteController::deployFromPlan()`: stores `source_provider_id` on site create, added private `resolveRepositoryUrl()` helper that converts `owner/repo` format to full `https://github.com/{repo}.git` URL; updated `DeployFromPlanRequest` to accept nullable `source_provider_id` with user-scoped Rule::exists, relaxed `repository` from `url` to `string`
- All 5 GithubScanTest tests pass (22 assertions); all 4 source_provider_id DeployFromPlanTest tests pass (5 assertions)
- [21A.8] Updated `DeploySite` job: builds authenticated clone URL with `x-access-token` when `source_provider_id` is set; strips token from git remote after successful clone via `git remote set-url origin`; added `use App\Models\SourceProvider` import; all 3 targeted tests pass (10 assertions)

### Phase 20: Simplify Project Creation + Fix Template Detection — COMPLETED
- [20A.1] Migration: drop `repository` and `default_branch` from projects table (SQLite, 4ms)
- [20A.2] Removed `repository` and `default_branch` from Project model `$fillable`
- [20A.3] Removed both validation rules from StoreProjectRequest
- [20A.4] Removed `repository` from ProjectController index response + both from update validation
- [20A.5] Removed both from ProjectFactory definition
- [20A.6] Removed both form fields from create.tsx
- [20A.7] Removed both from edit.tsx (type + form + fields)
- [20A.8] Removed `project.repository` conditional from index.tsx
- [20A.9] Removed `project.repository` + `project.default_branch` display from show.tsx
- [20A.10] Updated ProjectTest — removed repo/branch assertions, replaced repo URL validation test with `test_store_ignores_repository_and_default_branch_fields`, added `test_index_does_not_include_repository_or_default_branch`
- [20A.11] OnboardingTest — no changes needed (references site-level repository)
- [20B.1] Added `toDeploymentPlan()` to AppTemplate — parses requirements for PHP/Node versions + services, derives build commands from siteType. Added MySQL to LaravelTemplate requirements.
- [20B.2] Replaced TemplateController::scan() — removed ScanProject/temp dir, uses `$template->toDeploymentPlan()` directly
- [20B.3] Created `tests/Unit/Templates/TemplateDeploymentPlanTest.php` — 6 unit tests for all 5 templates + toArray
- [20B.4] Updated TemplateControllerTest — 6 new tests (per-template siteType, ScanProject not called), removed ScanProject mock
- Tests: 1111 passed (3399 assertions) — all green
- Files changed: 13 (1 migration, 4 PHP, 4 TSX, 1 factory, 3 test files)

### Hotfix: Deploy abort-on-failure + pm2 auto-install — COMPLETED
- Branch: `fix/deploy-abort-on-failure`
- Changes: DeploySite job now checks SSH exit codes and aborts before symlink swap on failure. Auto-installs pm2 for Node-based sites. Fixed blank StatusDot on deployment tables. Extracted runCommand helper to eliminate loop duplication.
- Tests: 29 DeploySite tests passed (108 assertions), 1100 BE + 20 FE total
- Files changed: 5 (DeploySite.php, 2x show.tsx, test file, phpstan-baseline)
- Commits: 3 (fix, style, refactor)

## 2026-03-16

[19A.1] Added CSS landing page animations to resources/css/app.css
[19C.1] Created app/Http/Controllers/RoadmapController.php — 3 groups, 13 items total
[19C.2] Added /roadmap, /waitlist (POST), /join/{token} routes to routes/web.php
[19A.2] Created resources/js/layouts/landing-layout.tsx — fixed nav (logo, Roadmap, Pricing links, Sign in, Get started) + footer (3 columns, no social icons)
[19B.2] Verified Resend config in .env.example and config/mail.php
[19B.3] Created app/Models/Waitlist.php — fillable, casts, referredBy/referrals relations, isInvited()
[19A.3] Replaced resources/js/pages/welcome.tsx — full Deep Space landing page: Hero (scan-beam, WaitlistForm), Connect (browser mockup), Deploy (terminal animation), Feature Grid (8 cards), Stats Bar, CTA Banner (WaitlistForm)
[19B.4] Created database/factories/WaitlistFactory.php — email, name, referral_token, position, invited() state
[19B.5] Created StoreWaitlistRequest — email required+unique, name nullable
[19B.6] Created JoinWaitlist action — handle(email, name, referralToken), creates entry, sends mail
[19B.7] Created WaitlistConfirmationMail + blade template
[19B.11] Created WaitlistController — store() + join() with signed URL validation

### Phase 18 — Full UI Redesign — Deep Space — COMPLETED
- Branch: `feature/ui-redesign-deep-space`
- Changes: Deep Space design system applied across all 57 pages and shared components — OKLCH palette, Syne + Outfit fonts, StatusDot component, semantic Badge variants, Echo consolidation, security hardening (isSafeUrl, getCsrfToken, shell injection prevention), review fixes (router.visit, res.json catch, button CVA, card shadow CSS var, status-dot memo)
- Tests: BE 1047 passed (3182 assertions); FE 10 passed — coverage expanded to pages/hooks/lib
- Files changed: 80+ (5 commits)

### Phase 18 — Deep Space UI Redesign (Tasks 18.8–18.10)

- Task 18.8 — `app-sidebar.tsx`:
    - Added `bg-gradient-to-b from-[var(--primary-deep)] to-[var(--surface)]` to `SidebarHeader`
    - Added `isActive` helper using `url.startsWith()` for infrastructure/settings/project nav groups
    - Applied `border-l-2 border-[var(--primary)] bg-[var(--surface)] text-foreground` to active items
    - Applied `text-muted-foreground hover:bg-[var(--surface)] hover:text-foreground transition-colors duration-150` to inactive items
    - Added `border-t border-[var(--border)]` to `SidebarFooter`
- Task 18.8 (also) — `nav-main.tsx`: same active/inactive className pattern applied to `NavMain` items
- Task 18.9 — `app-logo.tsx`: verified `font-mono` already present on "servctl" wordmark (no change needed)
- Task 18.9 — `app-logo-icon.tsx`: verified renders correctly (no change needed)
- Task 18.10 — `auth-simple-layout.tsx`: added `bg-[radial-gradient(ellipse_80%_50%_at_50%_-20%,oklch(0.35_0.20_245_/_0.3),transparent)]` to outer container alongside `bg-background`
- TypeScript check: 4 pre-existing errors in unrelated files (sites/new/plan.tsx, sites/new/upload.tsx, sites/show.tsx) — none introduced by these changes

### Phase 17 — Delete Site + Reusable Confirm Modal — COMPLETED

- Branch: `feat/delete-site-cleanup`
- Changes:
    - Created `app/Actions/DeleteSite.php` — SSH cleanup (workers, supervisor, nginx, files), optional DB drop, always soft-fails on SSH error
    - Created `app/Http/Requests/DeleteSiteRequest.php` — SitePolicy authorization, `delete_database` boolean, `confirmed_name` server-side validation
    - Created `resources/js/components/confirm-modal.tsx` — reusable Dialog with type-to-confirm input, `onClose` cleanup hook, `children` slot
    - Updated `SiteController::destroy()` — delegates to `DeleteSite` action
    - Updated `resources/js/pages/sites/show.tsx` + `projects/sites/show.tsx` — Danger Zone with ConfirmModal
    - Replaced all 23 native `confirm()`/`window.alert()` calls across 12 pages with `ConfirmModal`
    - Security: `preg_replace` allowlist for all MySQL/PostgreSQL SQL identifiers; `escapeshellarg` for all shell args
- Tests: 1046 passed (110 in SiteTest + DeleteSiteTest) — 100% coverage on new files
- Files changed: 41 (6 new, 35 modified)
- Security audit: 0 Critical / 0 High / 0 Medium / 0 Low (14 findings fixed across 2 audit rounds)
- Review: clean — 4 nitpicks fixed (SSH test assertions, confirmText alignment, double-auth comment, missing-field test)

## 2026-03-15

### Phase 16 — Step 9: Implement (execute-plan)

**Batch 1 (16.1–16.3): DTOs, Templates, Migration**

- Created `app/DTOs/DiagnosticResult.php` — readonly DTO with severity, title, description, suggestion, steps, docsUrl
- Created `app/DTOs/DeploymentPlan.php` — readonly DTO with all scanner + controller fields
- Created `app/Templates/AppTemplate.php` — abstract base class with slug/name/siteType/sourceType/sourceUrl/linkedDirs/toArray
- Created `app/Templates/{WordPress,Laravel,NextJs,NuxtJs,Static}Template.php` — 5 concrete templates
- Created `app/Templates/TemplateRegistry.php` — static all() + find()
- Created migration `2026_03_15_200000_add_template_fields_to_sites_and_deployments.php`
- Updated `Site` model: source_type, template_slug in $fillable
- Updated `Deployment` model: diagnostics in $fillable + array cast

**Batch 2 (16.4–16.7): Actions**

- Created `app/Actions/ScanProject.php` — scans temp dir, detects framework/PHP/Node/extensions/services/env vars, deletes dir via try/finally
- Created `app/Actions/DiagnoseDeployment.php` — 8 error patterns + fallback diagnostic
- Created `app/Actions/CheckSiteHealth.php` — HTTP GET, returns DiagnosticResult for 502/500/404/timeout/blank-page
- Created `app/Actions/DownloadWordPress.php` — SSH: wget + unzip wordpress.org/latest.zip
- Created `app/Actions/GenerateWpConfig.php` — SSH: replace DB placeholders, fetch salts from api.wordpress.org

**Batch 3 (16.8–16.12): Backend (requests, controllers, job, routes)**

- Created `app/Http/Requests/DeployFromPlanRequest.php` — validates source_type/template_slug/repository/branch/env_vars
- Updated `app/Http/Requests/StoreSiteRequest.php` — added 'wordpress' to type enum
- Created `app/Http/Controllers/TemplateController.php` — index() + scan()
- Created `app/Http/Controllers/UploadController.php` — show() + scan()
- Updated `app/Http/Controllers/SiteController.php` — added showNew/showGithub/scanGithub/deployFromPlan
- Updated `app/Providers/AppServiceProvider.php` — provision nginx wordpress config
- Created `app/Jobs/DeployWordPress.php` — full SSH deploy for WordPress sites
- Updated `routes/web.php` — 9 new routes for template/github/upload/plan flows

**Batch 4 (16.13–16.18): Frontend + DeploySite integration**

- Created `resources/js/pages/sites/new/index.tsx` — source selector (Template/GitHub/ZIP)
- Created `resources/js/pages/sites/new/templates.tsx` — template gallery with server select
- Created `resources/js/pages/sites/new/github.tsx` — GitHub repo form
- Created `resources/js/pages/sites/new/upload.tsx` — ZIP upload with drag-and-drop
- Created `resources/js/pages/sites/new/plan.tsx` — deployment plan + deploy button
- Created `resources/js/components/diagnostic-card.tsx` — severity-based card with icon/title/description/steps
- Created `resources/js/components/health-check-banner.tsx` — success/unhealthy banner
- Updated `resources/js/pages/deployments/show.tsx` — render DiagnosticCard + HealthCheckBanner
- Updated `app/Jobs/DeploySite.php` — post-deploy health check + error diagnosis on failure
- Updated `resources/js/pages/projects/show.tsx` — "Add Site" → `/projects/{project}/sites/new`
- Ran `php artisan wayfinder:generate` for new routes
- Added `<ini name="memory_limit" value="512M"/>` to phpunit.xml (OOM fix for 200+ tests)

**Result:** 1018 tests pass (3113 assertions)

## 2026-03-14

- Brainstorm complete: app name (servctl), tech stack, architecture decisions recorded
- Implementation plan written to `tasks/todo.md` (9 phases, 56 steps)
- Frontend design complete: 8 screens mocked in Pencil (`pencil-shadcn.pen`)
    - Dashboard, Server List, Server Detail, Add Server, Site List, Deploy Log, Database List, Login
    - Design system: Dark + Zinc + Blue shadcn theme, JetBrains Mono for data, Inter for UI
- Plan updated with design references and mockup specs
- Plan approved, execution started

### Step 1.1 — Scaffold Laravel app

- Ran `laravel new servctl --react --pest --no-interaction` in `/Users/kennethsolomon/Herd/`
- Laravel 12.54.1, React + Inertia + TypeScript, Pest
- Moved `tasks/` files from `cpanel/` to `servctl/`
- npm install completed (0 vulnerabilities)
- Git initialized, initial commit created
- Note: `laravel new --react` flag requires `--no-interaction` to avoid infinite loop in v5.23
- Project path: `/Users/kennethsolomon/Herd/servctl` (servctl.test via Herd)

### Step 1.2 — Dev tooling

- Installed larastan/larastan:^3.0, rector/rector:^2.0
- Created phpstan.neon (level 9 + baseline for starter kit errors), rector.php, pint.json
- Configured strict models via `Model::shouldBeStrict()` in AppServiceProvider
- Installed pestphp/pest:^3.8 + pest-plugin-laravel (required -W for phpunit compat)
- PHPStan L9 passes, Pest 40/40 green

### Step 1.3 — shadcn/ui

- Already included in React starter kit (25 components)
- Added table, progress, tabs via `npx shadcn@latest add`

### Step 1.4 — Reverb + Echo

- Installed laravel/reverb:^1.8 + laravel-echo + pusher-js
- Ran `php artisan reverb:install`

### Step 1.5 — Base layout

- Updated app-logo.tsx: blue "S" square + "servctl" in JetBrains Mono
- Updated app-sidebar.tsx: Platform nav (Dashboard, Servers, Sites, Databases, Deployments, Activity) + Settings nav (SSH Keys, Settings)
- Updated app.css: Zinc dark theme with Blue accent (oklch values), Inter + JetBrains Mono fonts
- Updated app.blade.php: Inter + JetBrains Mono from fonts.bunny.net

### Step 1.6 — Database schema

- Created 8 migrations: servers, server_ssh_keys, sites, deployments, databases, database_users, services, activity_logs
- All 12 migrations pass with migrate:fresh

### Step 1.7 — Eloquent models

- Created 8 models with HasFactory, fillable, casts, relationships
- Updated User model with hasMany Servers/Sites/Databases/ActivityLogs
- PHPStan baseline regenerated for HasFactory generic warnings

### Step 1.8 — Verification

- migrate:fresh: all 12 migrations DONE
- PHPStan L9: 0 errors
- Pest: 40 passed (146 assertions)
- Vite build: success
- **Phase 1 complete**

### Steps 2.1-2.3 — Auth pages

- Updated auth-simple-layout.tsx: servctl logo + branding, left-aligned, bold title
- Updated login.tsx: "Welcome back", "or" divider, GitHub OAuth button, sign up link
- Register/ForgotPassword/VerifyEmail inherit new layout automatically

### Step 2.4 — Dashboard

- Built dashboard.tsx matching mockup: header with title + "Add Server" button
- 4 StatsCards: Servers (3), Sites (12), Deployments (47), Uptime (99.9%)
- Two-column bottom: Servers panel (green dots, CPU/RAM with amber warning), Recent Deployments panel (success/failed dots, commit hashes in mono)
- Currently uses static demo data (will wire to backend in Phase 3+)

### Step 2.5 — Verification

- Vite build: success
- Pest: 40 passed (146 assertions)
- **Phase 2 complete**

### Steps 3.1, 3.5, 3.7 — Server management pages + routes + controller

- Created ServerController with index/create/store/show/destroy
- Created StoreServerRequest form request with validation
- Added 5 routes: GET/POST /servers, GET /servers/create, GET/DELETE /servers/{server}
- Built servers/index.tsx: table with status dots, mono fonts, amber RAM warning
- Built servers/create.tsx: form with name, IP, port+user side-by-side, provider select
- Built servers/show.tsx: resource progress bars, Server Info panel, Sites list
- Vite build: success, Pest: 40/40 green

### Steps 3.2-3.4, 3.6 — SSH backend + bootstrap

- Installed phpseclib/phpseclib:~3.0
- Created GenerateSshKeyPair action: 4096-bit RSA, Crypt::encryptString, MD5 fingerprint
- Created TestServerConnection action: phpseclib3 SSH2, 10s timeout
- Created BootstrapServer job: detects OS, CPU, RAM, disk via SSH, updates server status
- Updated ServerController: store calls GenerateSshKeyPair, added testConnection + bootstrap methods
- Added test-connection + bootstrap routes
- Updated show.tsx: Test Connection/Bootstrap buttons for pending servers, copyable public key, flash messages
- Server delete with confirmation already in show.tsx via router.delete

### Phase 4 — Site management (pages + controller)

- Created SiteController with index/create/store/show/destroy
- Created StoreSiteRequest with validation
- Built sites/index.tsx, sites/create.tsx, sites/show.tsx
- 5 site routes registered

### Phase 5 — Deployment pipeline

- Created DeployController with deploy/show/rollback
- Created DeploySite job: SSH clone, composer install, symlink current
- Created RollbackDeployment job: re-symlink to specified release
- Built deployments/show.tsx: terminal card with black bg, green $ commands
- Updated sites/show.tsx: Deploy Now triggers POST, deployment rows clickable
- 3 deployment routes registered

### Phase 6 — Database management (pages + controller)

- Created DatabaseController with index/create/store/destroy
- Created StoreDatabaseRequest with regex validation for db names
- Built databases/index.tsx, databases/create.tsx
- 4 database routes registered

**All builds pass, 40 tests green, all routes verified.**

### Phase 7 — Workers & Schedulers

- ManageWorker action: start/stop/restart/status via SSH
- ManageScheduler action: enable/disable cron entries
- Worker config migration added to sites table
- Site detail: Workers & Schedulers card with toggle controls

### Phase 8 — Server Monitoring

- ServerMetric model + migration
- CollectServerMetrics job via SSH
- ServerMetricsUpdated broadcast event
- metrics:collect command scheduled every minute
- Server detail: alert indicators for CPU >80%, RAM >85%, Disk >80%
- API endpoint for metrics history

### Phase 9 — Provider Provisioning

- ProviderCredential model + migration (encrypted API keys)
- ProviderController: index, store, destroy, createServer
- ProvisionServer job: DO/Vultr/Hetzner API integration via Http facade
- Polls until server ready, then dispatches BootstrapServer
- Provider page: credentials list, add form, create server form
- 4 routes registered

**All 9 phases implemented. All builds pass, 40 tests green.**

## 2026-03-14 — Project-Centric Restructuring

### Plan: Migrate from server-centric to project-centric architecture (like Laravel Cloud)

**Current hierarchy**: User → Servers → Sites → Deployments
**Target hierarchy**: User → Projects → Sites/Databases/Deployments (Servers = infrastructure)

#### Step 1: Database — Project model + migrations

- Create `projects` table: id, user_id, name, description, repository, default_branch, status
- Add `project_id` (nullable FK) to `sites` and `databases` tables

#### Step 2: Models — Project + relationship updates

- Create Project model with hasMany Sites, Databases, Deployments
- Update Site, Database models: belongsTo Project
- Update User model: hasMany Projects

#### Step 3: Routes — Project-scoped URL structure

- `/projects` — list/create projects
- `/projects/{project}` — project overview
- `/projects/{project}/sites/...` — site management within project
- `/projects/{project}/databases/...` — database management within project
- `/projects/{project}/deployments/...` — deployments within project
- `/servers` stays top-level as infrastructure

#### Step 4: Controllers — ProjectController + scoped controllers

- ProjectController: index, create, store, show, edit, update, destroy
- Update SiteController: scope queries to project
- Update DatabaseController: scope queries to project
- Update DeployController: scope queries to project
- Update DashboardController: show projects overview

#### Step 5: Frontend — Project-centric UI

- Project switcher in sidebar (like Laravel Cloud)
- project/index, project/show, project/create pages
- Nest sites/databases/deployments pages under project context
- Update breadcrumbs to include project

### Completed — Project-centric restructuring

**Backend:**

- Created `projects` table: id, user_id, name, description, repository, default_branch, status
- Added `project_id` (nullable FK) to sites + databases tables
- Created Project model with HasFactory, relationships (sites, databases, deployments via hasManyThrough)
- Created ProjectController (index, create, store, show, edit, update, destroy)
- Created ProjectPolicy + StoreProjectRequest
- Updated SiteController, DeployController, DatabaseController, EnvController, DomainController, DeploySettingsController — all now accept Project as first route parameter
- Routes restructured: `/projects/{project}/sites/...`, `/projects/{project}/databases/...`
- Servers remain at top-level `/servers/...` (infrastructure layer)

**Frontend:**

- Created 10 project-scoped pages: projects/index, create, show, edit + projects/sites/create, show, env, settings, domains, deploy-settings + projects/databases/create, show + projects/deployments/show
- Updated sidebar: Dashboard + Projects as primary nav, contextual project nav when viewing a project (Overview, Sites, Databases), Infrastructure section (Servers, Deployments, Activity, Email)
- Updated dashboard: 3-column layout with Projects, Servers, Recent Deployments panels + Projects count in stats

**Tests:**

- Updated all 24 affected tests to use project-scoped route names
- All 84 tests pass, PHPStan L9 clean, Vite build succeeds

## 2026-03-14 — Phase 10: Functional Email System

### What was built

Made the Email page fully functional with Postfix + Dovecot + OpenDKIM + rspamd (opt-in).

**Three mail modes:**

- **None** (default) — No mail services, DNS records shown for reference only (0 RAM)
- **Standard** — Postfix + Dovecot + OpenDKIM (~50MB RAM). Full send/receive, IMAP client access.
- **Full** — Standard + rspamd spam filtering (~250MB RAM). User can toggle on/off.

**Backend (16 new files):**

- `app/Enums/MailMode.php` — backed string enum (none/standard/full)
- `app/DTOs/DkimKeyPair.php` — readonly DTO for DKIM key pairs
- `app/Actions/GenerateDkimKeyPair.php` — 2048-bit RSA via phpseclib3
- `app/Actions/ProvisionMailServer.php` — idempotent SSH: installs Postfix, Dovecot, OpenDKIM, optionally rspamd, opens firewall ports
- `app/Actions/ConfigureMailDomain.php` — adds domain to Postfix virtual domains, deploys DKIM key
- `app/Actions/ProvisionMailbox.php` — creates virtual user in Dovecot + Postfix maps via SSH
- `app/Actions/ProvisionMailAlias.php` — updates Postfix virtual alias maps
- `app/Actions/RemoveMailbox.php` / `RemoveMailAlias.php` / `RemoveMailDomain.php` — cleanup via SSH
- `app/Actions/RequestMailCertificate.php` — certbot for mail.{domain}, configures Postfix/Dovecot TLS
- `app/Actions/EnableSpamFiltering.php` / `DisableSpamFiltering.php` — rspamd toggle
- `app/Actions/EnableWebmail.php` / `DisableWebmail.php` — Roundcube toggle
- `app/Jobs/ProvisionMailServerJob.php` — queued job orchestrating provisioning

**Controller updates:**

- `MailController` — added `mail_mode` validation, DKIM auto-generation, provisioning dispatch, mode switching, spam/webmail toggles
- 5 new routes: regenerate-dkim, update-mail-mode, toggle-spam-filtering, enable/disable-webmail

**Frontend updates:**

- `create-domain.tsx` — 3-mode radio selector with RAM usage indicators
- `show-domain.tsx` — complete redesign: status badges, Mail Mode card, DNS config (now includes A record), Client Connection Info card (IMAP/SMTP settings), Spam Filtering toggle card, Webmail toggle card, Regenerate DKIM button, mailbox status badges, disabled state when mode is None
- `index.tsx` — added Mode column to domain list table

**Schema:**

- New migration adds `mail_mode`, `dkim_private_key_encrypted`, `mail_server_provisioned`, `webmail_enabled`, `spam_filtering_enabled`, `provisioning_log` to mail_domains

**Tests:**

- 10 mail tests (up from 5): none mode creation, standard mode creation (with DKIM verification), mailbox CRUD (with mocked provisioning), alias CRUD, none mode blocking, delete with cleanup, DKIM regeneration, mode switching
- All 88 tests pass, PHPStan L9 clean (baseline updated), Vite build succeeds

### Post-deploy debugging (real VPS: servctl.com on Vultr)

**Bugs found and fixed during live testing:**

1. **Mailbox stuck on "provisioning"** — `password_encrypted` NOT NULL constraint blocked the security fix that nulls the password after hashing. Fix: migration to make column nullable.
2. **Dovecot TLS using self-signed cert** — `RequestMailCertificate` wrote to `conf.d/` file but `dovecot.conf` had `ssl_cert` set directly, overriding it. Fix: update `dovecot.conf` directly via sed + restart (not reload).
3. **TLS cert not auto-requested** — `RequestMailCertificate` was never called. Fix: auto-dispatch `RequestMailCertificateJob` when DNS verification passes.
4. **Dovecot auth failure (bcrypt prefix)** — PHP `password_hash()` outputs `$2y$` prefix, Dovecot BLF-CRYPT expects `$2a$`. Fix: `str_replace('$2y$', '$2a$', ...)`.
5. **Apple Mail "Unable to verify" with host:port** — Apple Mail auto-detects ports; `mail.servctl.com:993` format confused it. Fix: separate server/port/encryption in Connection Info card.
6. **No provisioning feedback** — mailbox stuck showing "provisioning" with no info. Fix: added `status_message` column, step-by-step progress updates in `ProvisionMailbox`, auto-polling UI every 5s.

**End result:** Apple Mail connected successfully to `contact@servctl.com` via IMAP (993) + SMTP (587) with Let's Encrypt TLS.

**Phase 10 complete.**

## 2026-03-15 — Phase 13: Seamless Database Experience

### Backend (Steps 13.1–13.7)

**Schema:**

- Migration: added `linked_site_id` (nullable FK → sites, nullOnDelete) to `databases` table
- Database model: added `linked_site_id` to fillable, `linkedSite()` belongsTo
- Site model: added `linkedDatabase()` hasOne

**Actions (3 new):**

- `CreateDatabaseUser` — extracted SSH user creation from controller, reusable action
- `LinkDatabaseToSite` — writes framework-aware env vars (Laravel format + DATABASE_URL) + sets linked_site_id
- `UnlinkDatabaseFromSite` — removes DB env vars + clears linked_site_id

**Jobs (1 new):**

- `LinkDatabaseToSiteJob` — queued job wrapping LinkDatabaseToSite action (for Bus::chain)

**Controller updates:**

- `CreateDatabaseJob` — now auto-creates `{dbname}_user` + random 32-char password after DB creation
- `DatabaseController::storeUser()` — delegates to CreateDatabaseUser action
- `DatabaseController::show()` — passes connectionInfo (host, port, db, user, password, connection_string, laravel_env, database_url) to frontend
- `DatabaseController::linkSite()` — delegates to LinkDatabaseToSite action
- `DatabaseController::unlinkSite()` — new method, delegates to UnlinkDatabaseFromSite action
- `SiteController::show()` — passes linkedDatabase + connectionInfo to frontend
- `SiteController::store()` — optional database creation via Bus::chain([CreateDatabaseJob, LinkDatabaseToSiteJob])
- `SiteController::createDatabase()` — new method, creates DB from site detail page via Bus::chain
- `StoreSiteRequest` — added optional create_database, database_name, database_type fields

**Routes (2 new):**

- `DELETE projects/{project}/databases/{database}/unlink-site`
- `POST projects/{project}/sites/{site}/database`

**PHPStan:** L9 clean (baseline regenerated for 447 errors)

### Frontend (Steps 13.8–13.11)

**Database show page (`databases/show.tsx`):**

- Added "Connection Details" card: host, port, database, username (visible with copy), password (masked + reveal + copy)
- Added "Quick Connect" tabs: Laravel `.env` block, `DATABASE_URL`, Connection String — each with copy buttons
- Added linked site badge in header with Unlink button
- Updated Link to Site dialog

**Site detail page (`sites/show.tsx`):**

- Added "Database" card:
    - No DB linked: "Add Database" button → dialog with name (pre-filled from domain), type selector
    - DB linked: connection details grid (host, port, username, password reveal/copy, connection string), "View Database" button
- Added CopyButton reusable component

**Site create page (`sites/create.tsx`):**

- Added collapsible "Database" section with Switch toggle
- When enabled: database name input (pre-filled from domain), type dropdown
- Installed shadcn Switch component

**Project show page (`projects/show.tsx`):**

- Updated database list to show linked site name (e.g., "mysql on server1 · linked to myapp.com")
- Updated ProjectController to eager-load `linkedSite` on databases

**Vite build:** Passes clean

## 2026-03-15 — Phase 14: Comprehensive Activity Logging

### Steps 14.1–14.2: LogsActivity trait + Observer + LogActivity update

- Created `app/Concerns/LogsActivity.php` — trait with `bootLogsActivity()` (registers observer), abstract `activityProperties()`, and `activityActionPrefix()` (snake_case model name)
- Created `app/Observers/ActivityLogObserver.php` — handles created/updated/deleted events, derives action key, skips when no auth or no dirty attributes
- Updated `app/Actions/LogActivity.php` — added optional `?int $userId` parameter for job context
- Created `tests/Feature/ActivityLogTest.php` — 8 tests covering observer events, skip conditions, explicit userId, activity page

### Step 14.3: Added LogsActivity trait to 15 models

- Project, Server, Site, Deployment, Database, DatabaseUser, DatabaseBackup, MailDomain, Mailbox, MailAlias, SourceProvider, ProviderCredential, EnvironmentVariable, SiteDomain, Service
- Each model implements `activityProperties()` returning relevant attributes

### Step 14.4: Removed duplicate manual CRUD logging

- Removed `LogActivity::log()` calls for project.created, project.deleted from ProjectController
- Removed server.created, server.deleted from ServerController
- Removed site.created from SiteController
- Kept site.deployed, site.rollback in DeployController (custom actions)

### Step 14.5: Added manual logging for 17 custom actions

- ServerController: connection_tested, bootstrap_started
- SiteController: ssl_requested, provisioned
- DatabaseController: backup_started, restore_started, linked_to_site, unlinked_from_site, password_reset
- MailController: dns_verified, dkim_regenerated, mode_changed, spam_filtering_toggled, webmail_toggled (x2 for enable/disable)
- SourceProviderController: connected

### Step 14.6: Backend pagination + filtering

- Updated ActivityController: paginate(25), resource_type filter (maps snake_case to FQCN), action filter (exact or suffix match), passes filter options to frontend

### Step 14.7: Frontend activity page redesign

- Extended actionConfig from 9 to 55+ entries covering all model CRUD + custom actions
- Added filter toolbar: Resource type Select + Action type Select + Clear filters button
- Added pagination controls: Previous/Next buttons + "Page X of Y"
- Total count badge in card header
- Empty state differentiates "no activity" vs "no matches for filters"

### Verification

- Vite build: passes
- Pest: 95 tests, 431 assertions — all green

## 2026-03-15 — Phase 15: Preset-Based Worker Configuration

### Steps 15.1–15.5: Schema + Backend + Frontend

**Schema (15.1):**

- Migration: added `worker_timeout` (int, nullable, default 90), `worker_sleep` (int, nullable, default 3), `worker_command` (string, nullable) to `sites` table
- Site model: added 3 new fields to `$fillable` and `$casts`

**ManageWorker (15.2):**

- Refactored into two-track: Laravel (artisan queue:work with --timeout/--sleep flags) and Node (pm2 start/stop/status)
- Laravel: existing behavior + new `--timeout` and `--sleep` flags
- Node: `pm2 start {command} --name {domain}-worker --cwd {dir}`, `pm2 delete` for stop, `pm2 show` for status
- Added `LARAVEL_TYPES` and `NODE_TYPES` constants for type checking
- 23 unit tests pass (10 new: timeout flag, sleep flag, defaults, Node pm2 start/stop/status, Node without command)

**Settings endpoint (15.3):**

- `SiteController::updateWorkerSettings()` — PUT endpoint
- Laravel validation: connection (in list), queue (regex), tries (min:1), timeout (min:0), sleep (min:0)
- Node validation: command (required, no shell metacharacters via regex `/^[^;&|`$()]+$/`)
- Rejects changes while worker is running
- Route: `PUT /projects/{project}/sites/{site}/worker/settings`
- 5 feature tests pass: save Laravel settings, save Node settings, reject while running, reject metacharacters, reject invalid connection

**Frontend (15.5):**

- Extracted `WorkersCard` component from inline JSX
- Two-track conditional rendering: Laravel form (Connection Select, Queue, Tries, Timeout, Sleep + command preview) vs Node form (Command + pm2 info)
- Static sites: card hidden entirely
- Scheduler: shown only for Laravel sites
- Settings disabled when worker is running
- Save button enabled only when form is dirty
- Vite build: passes

**Files changed:**

- `database/migrations/2026_03_15_073912_add_worker_settings_to_sites_table.php` (new)
- `app/Models/Site.php` (updated fillable + casts)
- `app/Actions/ManageWorker.php` (refactored two-track)
- `app/Http/Controllers/SiteController.php` (added updateWorkerSettings)
- `routes/web.php` (added worker settings route)
- `resources/js/pages/projects/sites/show.tsx` (WorkersCard component)
- `tests/Unit/Actions/ManageWorkerTest.php` (23 tests)
- `tests/Feature/SiteTest.php` (67 tests, +5 new)

### [2026-03-15] Phase 16: One-Click App Templates — COMPLETED

- Branch: `feat/one-click-app-templates`
- Changes:
    - 3 deployment sources: Template Gallery, GitHub Repo, ZIP Upload
    - ProjectScanner action (334 LOC) — framework detection, dependency scanning, env var discovery
    - 6 template classes (WordPress, Laravel, Next.js, Nuxt.js, Static, + registry)
    - DeployWordPress job — full pipeline: PHP install, WP download, MySQL provisioning, nginx config, health check
    - ProvisionWordPressDatabase + GenerateWpConfig actions
    - DiagnoseDeployment action — 8 error patterns + fallback
    - CheckSiteHealth action — SSRF-safe HTTP health check with IP filtering
    - 5 new Inertia pages (source selector, template gallery, GitHub/ZIP inputs, deployment plan, upload)
    - DeployFromPlanRequest — validates source_type, template_slug, repository, env_vars (uppercase enforcement)
    - Security: IDOR protection, ZIP Slip prevention, SSRF prevention (RFC 1918/loopback/link-local), env var injection prevention, URL scheme validation
- Tests: 1030 tests passing (3134+ assertions) — 122 new Phase 16 tests
- Files changed: 48 committed + review fixes
- Commits: 5d0dc50, e0a02d8, 417c385, 188d48a, ecffa8c

## 2026-03-16

### Phase 18 — Deep Space UI Redesign — Tasks 18.3–18.7 (styling pass)

- `resources/js/components/ui/card.tsx` — Added top-border accent, inset shadow, hover border-active transition
- `resources/js/components/ui/button.tsx` — Added `transform` to transition; `default` + `destructive` get lift+glow on hover; `ghost` uses `--surface-raised`
- `resources/js/components/ui/badge.tsx` — Added 4 semantic variants: `active`, `pending`, `failed`, `inactive` using CSS token colors
- `resources/js/components/ui/table.tsx` — `TableHead` uppercase/tracking/muted style + `--surface` bg; `TableRow` border-border + `--surface-raised` hover; `TableCell` px-4/py-3 padding
- `resources/js/components/ui/input.tsx` — `--surface` bg, placeholder opacity 50%, `--border-active` focus ring
- TypeScript: 0 new errors (4 pre-existing errors in unrelated files)

### Phase 17 — Step 9: Implement (execute-plan)

**Wave 1 (17.1–17.2): Foundation**

- Created `app/Http/Requests/DeleteSiteRequest.php` — validates `delete_database` as nullable boolean
- Created `resources/js/components/confirm-modal.tsx` — generic Dialog wrapper with type-to-confirm input, children slot, top border variant, named export `ConfirmModal`

**Wave 2 (17.3–17.4): Backend action + controller**

- Created `app/Actions/DeleteSite.php` — provisioning gate (skip SSH if not active), SSH cleanup (stop workers/supervisor/nginx/files), optional DB drop (MySQL DROP USER/DROP DATABASE, PostgreSQL DROP ROLE/DROP DATABASE), Log::warning on SSH failure, $site->delete() always runs last
- Updated `app/Http/Controllers/SiteController.php` — destroy() now injects DeleteSiteRequest + delegates to DeleteSite::execute()

**Wave 3 (17.5–17.6): Site delete UI**

- Updated `resources/js/pages/sites/show.tsx` — removed window.confirm() Delete handler, added LinkedDatabase type + optional prop, added Danger Zone card with ConfirmModal (type-to-confirm, optional DB checkbox)
- Updated `resources/js/pages/projects/sites/show.tsx` — removed inline confirm() Delete button from header, added deleteDatabase state, added Danger Zone card with ConfirmModal

**Wave 4 (17.7–17.12): Replace all remaining confirm() calls**

- `databases/show.tsx` — 3 ConfirmModal replacements (delete DB, delete user, restore backup)
- `projects/databases/show.tsx` — 4 ConfirmModal replacements (delete DB, delete user, restore backup, unlink)
- `mail/show-domain.tsx` — 4 ConfirmModal replacements (delete domain, regen DKIM, delete mailbox, delete alias)
- `sites/domains.tsx`, `sites/env.tsx`, `sites/deploy-settings.tsx` — 1 each
- `projects/sites/domains.tsx`, `projects/sites/env.tsx`, `projects/sites/deploy-settings.tsx` — 1 each
- `projects/show.tsx`, `deployments/show.tsx`, `projects/deployments/show.tsx`, `servers/show.tsx` — 1 each
- Fixed all default imports to named: `import { ConfirmModal } from '@/components/confirm-modal'`
- 0 `confirm()` calls remain across entire codebase (verified with grep)

---

## Phase 18: Full UI Redesign — Deep Space

### Wave 1 — Foundation (✓)

- **18.1**: `npm install @fontsource/syne @fontsource/outfit` — installed successfully
- **18.2**: Replaced `resources/css/app.css` — 13 OKLCH Deep Space tokens in `.dark`, Outfit/Syne font imports, `--font-display: 'Syne'` CSS var, `pulse-ring`/`shimmer` keyframes, heading letter-spacing rule, new `--color-surface/surface-raised/border-active/primary-bright/primary-deep/success/warning` in `@theme`

### Wave 2 — Core shadcn Components (✓)

- **18.3 card.tsx**: Border-t-2 top accent + hover:border-t-[--border-active] + inset shadow
- **18.4 button.tsx**: Hover lift (-translate-y-px) + glow shadow on primary/destructive; ghost uses --surface-raised
- **18.5 badge.tsx**: 4 new variants: active (--success), pending (--warning), failed (--destructive), inactive (muted)
- **18.6 table.tsx**: TableHead uppercase/muted/--surface bg; TableRow --surface-raised hover; TableCell px-4 py-3
- **18.7 input.tsx**: bg-[--surface], placeholder opacity 50%, focus ring uses --border-active

### Wave 3 — Layout Shell (✓)

- **18.8 app-sidebar.tsx**: Gradient header (--primary-deep → --surface); active nav = 2px left border + --surface bg; footer border-t
- **18.9 app-logo**: font-mono already present, no changes
- **18.10 auth-simple-layout.tsx**: Radial gradient bg-[radial-gradient(ellipse_80%_50%...)] overlay added

### Wave 4 — Shared Components (✓)

- **18.11 status-dot.tsx**: Created new component — 7 statuses, inner dot + outer pulse ring (active/online only), aria-label
- **18.12 loading-button.tsx**: No changes needed — inherits button styles
- **18.13 diagnostic-card.tsx**: amber-500 → var(--warning), blue-500 → var(--primary)
- **18.14 health-check-banner.tsx**: green-500 → var(--success), amber-500 → var(--warning) throughout
- **18.15 confirm-modal.tsx**: red/amber → var(--destructive)/var(--warning), DialogContent bg-[--surface], input bg-[--surface]

### Wave 5a — Dashboard + Servers + Projects (✓)

- 9 files updated: dashboard.tsx, servers/index.tsx, servers/show.tsx, servers/create.tsx, servers/terminal.tsx, projects/index.tsx, projects/show.tsx, projects/create.tsx, projects/edit.tsx
- All: text-3xl font-bold tracking-tight headings, border-b header pattern, StatusDot/Badge semantic variants

### Wave 5b — Sites Pages (✓)

- 15 files updated: sites/index.tsx, sites/show.tsx, sites/create.tsx, sites/deploy-settings.tsx, sites/domains.tsx, sites/env.tsx, sites/settings.tsx, sites/new/index.tsx, sites/new/templates.tsx, sites/new/github.tsx, sites/new/upload.tsx, sites/new/plan.tsx, projects/sites/{create,deploy-settings,domains,env,settings,show,logs}.tsx

### Wave 5c+5d — Databases + Deployments + Mail + Activity + Misc (✓)

- 13 files updated: databases/{index,show,create}.tsx, projects/databases/{show,create}.tsx, deployments/{index,show}.tsx, projects/deployments/show.tsx, mail/{index,show-domain,create-domain}.tsx, activity/index.tsx, providers/index.tsx, source-providers/index.tsx, ssh-keys/index.tsx

### Wave 6+7 — Auth + Error + Misc (✓)

- errors/error.tsx: error code → text-8xl + color: var(--primary-bright)
- onboarding/index.tsx: green-500 → var(--success), current step → var(--primary)
- Auth pages: no changes needed (inherit auth-simple-layout gradient + card styles)

### Vitest Tests (✓)

- 10/10 pass: StatusDot renders all 7 statuses, pulse ring on active/online only, no ring on others, aria-label correct

### TypeScript

- Before Phase 18: 15 pre-existing errors
- After Phase 18: 9 errors (all pre-existing, 6 fixed by our refactoring)
- 0 new errors introduced

[19B.8] Created InviteFromWaitlist action — signed URL (7-day), sets invited_at, sends WaitlistInviteMail
[19B.9] Created WaitlistInviteMail + blade template
[19B.10] Created waitlist:invite artisan command — batch limit, ordered by position, calls InviteFromWaitlist
[19C.3] Created resources/js/pages/roadmap.tsx — 3-column kanban (Shipped/In Progress/Coming Soon), StatusDot indicators, LandingLayout
[19B.13] Created resources/js/components/waitlist-form.tsx — inline email+submit, success state, error display, submitLabel prop
[19B.14] Created resources/js/pages/join.tsx — invite ready card, create account CTA, 7-day expiry notice

### 2026-03-17 Phase 19: Landing Page + Waitlist + Roadmap — COMPLETED
- Branch: `feature/landing-page-waitlist-roadmap`
- Changes: Landing page (Deep Space design, Mission Control narrative, hero + steps + features + CTA), waitlist system (model, factory, migration, actions, mails, controller, command, routes), roadmap page, join invite page, DB transaction atomicity fix, SESSION_INVITE_KEY constant, test correctness fix
- Tests: 1097 BE (Pest) + 20 FE (Vitest) passed — 100% coverage on all Phase 19 files
- Files changed: 25 implementation + 4 test files + 8 commit fixes
- Commits: 70590b1 → 73c66e3 → b4c1e85 → 2dd4333 → 0e8c35a → 829e268

### [2026-03-26 09:47:40] Session ended
- Branch: feature/backup-hardening
- Commits this session: 0
