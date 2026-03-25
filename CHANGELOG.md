# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- **Guided deploy UI** — deployment detail page redesigned with Overview and Logs tabs; Overview tab shows 7 phase progress cards (clone, runtimes, build, activate, migrate, services, health) with live status (waiting/running/done/failed) and animated indicator for the active phase; post-deploy result card shows site URL, commit hash, duration, and health status; Logs tab preserves the full raw streaming terminal experience unchanged
- **Deploy button loading state** — Deploy Now button on site pages shows a loading spinner while the POST request is in-flight, preventing double-clicks and giving immediate feedback
- **Active deploy badge on site pages** — amber "Deploy in progress" banner with spinner appears on site show pages when a deployment is pending or running, linking directly to the active deployment's detail page
- **Phase broadcasting** — `DeployLogUpdated` event now includes a `phase` field broadcast at each of 7 phase boundaries in `DeploySite` job, enabling real-time phase progress on the frontend

- **Server reboot** — functional reboot button with confirmation modal sends `sudo reboot` via SSH and immediately marks server offline; throttled at 5 requests/minute with activity logging
- **Offline status propagation** — when a server is offline, all child resource pages (sites, databases, mail domains, deployments) display a red "Server offline" banner and disable SSH-dependent action buttons; site status dots on the server page computed as offline; delete buttons remain enabled (local DB operations); auto-recovery when server comes back online via scheduled `services:check`

### Added

- **Backup download and delete** — download `.sql.gz` backup files via SFTP; delete individual backups (removes file from server + DB record) with confirmation
- **Global toast notifications** — replaced 16 per-page inline flash message blocks with a single Toaster component in AppLayout; supports success/error/warning/info variants with auto-dismiss (5s) and close button
- **Security headers middleware** — adds X-Frame-Options (DENY), X-Content-Type-Options (nosniff), Referrer-Policy, and Permissions-Policy headers to all responses
- **SSL certificate monitoring** — server show page displays all Let's Encrypt certificates with expiry dates and color-coded status badges (green >14 days, amber 7-14 days, red <7 days); data parsed live from `certbot certificates` via SSH
- **Per-domain SSL requests** — "Request SSL" button on the domains page for individual SiteDomains; dispatches certbot job and tracks status (pending/active/failed) per domain
- **Server firewall management** — manage UFW rules from the server dashboard; view current rules, add allow/deny rules with port/protocol/source IP, delete rules with confirmation, toggle UFW on/off; preset buttons for HTTP (80), HTTPS (443), SSH (22), MySQL (3306), PostgreSQL (5432), and Redis (6379)
- **Provider server destroy** — destroy DigitalOcean droplets, Vultr instances, and Hetzner servers directly from the dashboard via provider APIs; background job with retry on failure; `deleting` and `destroy_failed` status banners with retry button
- **BYOV server detach** — remove BYOV servers from servctl without touching the VPS; optional "clean up server files via SSH" checkbox for full cleanup before removal
- **Type-to-confirm server deletion** — both provider destroy and BYOV removal require typing the server name to confirm; provider modal includes billing stop warning

### Fixed

- **Backup orphaned file cleanup** — scheduled backup cleanup now SSH-deletes expired `.sql.gz` files from servers before removing DB records, preventing disk space accumulation
- **Restore status feedback** — restore job now sets `restored_at` timestamp on success and stores `error_message` on failure, so users can see restore outcomes
- **Backup error logging** — failed backups and restores now store error details on the backup record, visible in the backup history UI
- **Settings delete dialog broken** — replaced broken raw `<Dialog>` on site settings pages with the shared `ConfirmModal` component; delete now correctly sends `confirmed_name` for server-side validation and offers an optional "also delete linked database" checkbox
- **Project status ignoring server offline** — projects index and show pages now propagate server offline status to site/database status dots; projects index shows offline indicator when any underlying server is down instead of only reflecting deployment status

### Added

- **GitHub OAuth repo + branch picker** — replaced manual repository URL input with an OAuth-powered searchable combobox; lists all repos (owner, org, collaborator) with Private badge; branch dropdown auto-loads and defaults to `default_branch`; "Connect GitHub Account" prompt shown when no OAuth provider is connected
- **Private repository support** — scan and deploy phases now use authenticated `x-access-token` clone URLs from the connected SourceProvider; token is stripped from git remote after clone so it never persists on the server
- **Source provider branches endpoint** — `GET /source-providers/{id}/repos/{owner}/{repo}/branches` returns the GitHub branch list for a given repo; validated owner/repo params, 502 on GitHub API failure, ownership-scoped authorization
- **Stale request cancellation** — branch fetch requests are aborted via `AbortController` when the user selects a different repo before the previous request completes
- **Repository URL security** — `DeployFromPlanRequest` regex restricts HTTPS repository URLs to `github.com` only; non-github HTTPS and arbitrary-scheme URLs are rejected with a validation error

### Fixed

- **Marketing landing page** — "Mission Control" Deep Space landing page replacing the placeholder welcome screen; hero with animated scan-beam + dot-grid, step-by-step narrative (Connect → Deploy → Monitor → Scale) with UI mockup panels, feature grid (8 cards), stats bar, and CTA banner
- **Waitlist system** — full early-access funnel: `POST /waitlist` stores email + generates referral token + sends confirmation email; `waitlist:invite --batch=N` CLI command invites up to 500 entries per run with signed 7-day URLs; `/join/{token}` invite landing page; `redeemed_at` single-use gate prevents token reuse
- **Invite-gated registration** — `CreateNewUser` Fortify action validates `waitlist_invite_token` session key (set by `/join/{token}`), confirms the invite exists and is unredeemed, atomically creates user + marks invite redeemed in a DB transaction; direct `/register` access returns 403 without a valid session token
- **Public roadmap page** — `/roadmap` with Shipped / In Progress / Coming Soon columns using `StatusDot` indicators; static data, no auth required
- **Rate limiting on public endpoints** — `throttle:5,1` on `POST /waitlist`; `throttle:20,1` on `GET /join/{token}`
- `Waitlist` model with `referredBy` + `referrals` self-referential relationships, `isInvited()` helper, `SESSION_INVITE_KEY` constant, and separate `referral_token` (12-char public) vs `invite_token` (32-char private one-use) tokens
- `WaitlistForm` React component — inline email+submit pill with loading state, success confirmation, and field-level error display
- `LandingLayout` — fixed blurred nav, footer with product/resources/legal columns

### Fixed

- **Deploy job aborts on command failure** — `DeploySite` now checks SSH exit codes after clone, build, and post-deploy commands; aborts before symlink swap on failure, preventing broken releases from going live
- **Auto-install pm2 for Node-based sites** — deploys for Next.js, Nuxt, and Node.js sites automatically install pm2 globally if not present on the server
- **Blank deployment StatusDot** — fixed missing status-to-dot mapping on site deployment tables (`success` → `active`, `running` → `provisioning`)
- **Waitlist registration atomicity** — `User::create()` and invite `redeemed_at` update wrapped in `DB::transaction()`, preventing partial state if save fails after user creation

### Changed

- **Simplified project creation** — removed unused `repository` and `default_branch` fields from projects; create/edit forms now only require name and optional description
- **Fixed template detection** — app templates (Next.js, Laravel, Nuxt.js, WordPress, Static) now use template metadata for "Detected Configuration" instead of scanning an empty temp directory; Next.js templates correctly report as `nextjs` instead of `static`

### Removed

- `repository` and `default_branch` columns from `projects` table (unused metadata that duplicated site-level fields)

---

## Previous Changes

- **Full UI Redesign — Deep Space** — complete visual overhaul across all 57 pages and shared components
- Deep Space OKLCH palette: `#0d1117` base, `#1e2a3a` surfaces, `#3b82f6` accent, semantic status colors
- Typography: Syne (display/headings) + Outfit (body) with responsive fluid sizes
- Unified design system: CSS custom properties (`--card-inset-highlight`, OKLCH vars), shadcn/ui tokens rewired to Deep Space palette
- All 57 Inertia pages restyled: servers, sites, deployments, databases, mail, projects, providers, activity, auth, onboarding
- `StatusDot` component — pure display pill with ARIA `role="img"` + `aria-label`, wrapped in `React.memo`
- `LoadingButton`, `DiagnosticCard`, `HealthCheckBanner`, sidebar, auth layouts — all aligned to new design tokens
- Navigation replaced `window.location.href` with `router.visit()` throughout (servers, sites, deployments, mail index pages)
- Echo WebSocket instances consolidated into a single connection on `servers/show.tsx` with proper timer cleanup

### Added

- **SSH-cleanup site deletion** — `DeleteSite` action performs full server cleanup on deletion: stops pm2/queue workers, removes supervisor configs, removes nginx config and reloads, removes site files from deploy path
- **Reusable `ConfirmModal` component** — generic type-to-confirm Dialog replacing all native `confirm()` calls: mono input gate, `children` slot for contextual options (e.g., DB checkbox), `onClose` cleanup hook, destructive/default variants
- **Delete with linked database** — optional checkbox on site deletion to simultaneously drop the linked database and all its users via SSH (MySQL and PostgreSQL)
- **Server-side type-to-confirm validation** — `confirmed_name` field in `DeleteSiteRequest` validated against `$site->domain`, preventing accidental deletion via direct API calls

### Changed

- **Replaced all 23 native `confirm()` / `window.alert()` calls** across 12 pages with `ConfirmModal` — consistent UX, keyboard accessible, no browser-native dialogs

### Fixed

- **SQL identifier injection** — MySQL db names and PostgreSQL usernames/db names now sanitized with `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` before embedding in SQL statements (previously `str_replace`/`escapeshellarg` in SQL context was insufficient)
- **Modal state not reset on successful confirm** — `onClose` callback now fires in `handleConfirm()` as well as on cancel, so parent `deleteDatabase` state resets correctly after confirm

### Added

- **One-click app templates** — three deployment sources converging into a unified Deployment Plan screen
- Template Gallery: WordPress, Laravel, Next.js, Nuxt.js, Static — config-based PHP classes, no DB records
- GitHub Repo source: clone + smart scan flow with framework auto-detection
- ZIP Upload source: client-side upload with ZIP Slip prevention and path traversal rejection
- ProjectScanner action — detects framework, runtime requirements, PHP extensions, services, env vars, build commands
- DeploymentPlan DTO — serializable plan passed to Inertia for pre-deploy checklist
- DeployWordPress job — full pipeline: PHP runtime, WP download, MySQL provisioning, nginx config, permissions, health check
- ProvisionWordPressDatabase action — creates MySQL DB + user via SSH, stores encrypted credentials, generates wp-config.php
- GenerateWpConfig action — fetches WordPress salts from API (fallback: generated), writes wp-config.php via SSH
- DiagnoseDeployment action — 8 error pattern matchers (composer, npm, build, SQL, permissions, disk, port, memory) + fallback
- CheckSiteHealth action — post-deploy HTTP health check with SSRF protection (RFC 1918, loopback, link-local IP filtering)
- `source_type`, `template_slug` columns on `sites` table
- `diagnostics` JSON column on `deployments` table
- DiagnosticCard and HealthCheckBanner React components for deployment show page
- `DeployFromPlanRequest` — validates source type, template slug, repository URL (https/http only), env var keys (uppercase-only)
- IDOR protection on all scan endpoints — server_id validated against authenticated user's servers
- **Preset-based worker configuration** — two-track UX for queue workers based on site type — two-track UX for queue workers based on site type
- Laravel sites: structured form with connection, queue, tries, timeout, sleep fields + live command preview
- Node sites: generic command field running under pm2 with auto-restart
- `PUT /worker/settings` endpoint with per-type validation (regex blocks shell metacharacters for Node)
- Worker settings locked while worker is running
- Workers & Schedulers card hidden for static sites, scheduler hidden for Node sites
- `worker_timeout`, `worker_sleep`, `worker_command` columns on sites table
- **Comprehensive activity logging** — observer-based auto-logging for all model CRUD + 17 custom actions
- `LogsActivity` trait + `ActivityLogObserver` for automatic created/updated/deleted logging
- Activity logging on 15 models: Project, Server, Site, Database, Mail, Provider, and more
- Manual logging for custom actions: deploy, rollback, backup, restore, link/unlink, SSL, bootstrap, mail toggles
- Optional `$userId` parameter on `LogActivity::log()` for queued job context
- Activity page pagination (25 per page) with Previous/Next controls
- Resource type filter (15 types) and action type filter (20+ actions) on activity page
- 55+ action type configs with icons and color coding in frontend
- Rate limiting (`throttle:60,1`) on activity endpoint
- **Seamless database experience** — one-step database creation with auto-generated credentials
- Auto-create database user (`{dbname}_user` + 32-char random password) on database creation
- Framework-aware env var linking: Laravel format (`DB_CONNECTION`, etc.) + `DATABASE_URL` for Node/Nuxt
- Connection Details card on database show page with copy buttons and Quick Connect tabs (Laravel .env, DATABASE_URL, Connection String)
- On-demand credential reveal via rate-limited API endpoint (password not in page props)
- Database card on site detail page: one-click "Add Database" or view linked DB credentials
- Optional "Create database" toggle on site creation form with job chaining (`Bus::chain`)
- Linked site display on database list and project overview
- Unlink database action (removes env vars from site)
- `CreateDatabaseUser` action extracted from controller for reuse across jobs
- `LinkDatabaseToSite` / `UnlinkDatabaseFromSite` actions
- `LinkDatabaseToSiteJob` for async job chaining
- `linked_site_id` FK on databases table
- **Functional email system** — Postfix + Dovecot + OpenDKIM + rspamd (opt-in)
- Three mail modes: None (0 RAM), Standard (~50MB), Full with spam filtering (~250MB)
- Auto-generated 2048-bit DKIM keys on domain creation with manual regeneration option
- Mail server provisioning via SSH (queued jobs): Postfix, Dovecot, OpenDKIM, firewall
- Virtual mailbox provisioning: Dovecot passwd-file + Postfix virtual maps
- Virtual alias provisioning: Postfix virtual alias maps
- TLS certificates for mail subdomains via certbot
- Optional Roundcube webmail (per-domain toggle with persisted des_key)
- Optional rspamd spam filtering (per-domain toggle)
- Client connection info card: IMAP/SMTP server settings for Apple Mail, Thunderbird, etc.
- Mail mode switcher: upgrade/downgrade between None, Standard, Full at any time
- DNS configuration display: A, MX, SPF, DKIM, DMARC records with mail subdomain
- Mailbox/alias cleanup on deletion (server config + maildir removal)
- MailMode backed enum (none/standard/full)
- DkimKeyPair DTO for type-safe DKIM key handling
- Rate limiting on all mail provisioning and mutation endpoints

### Changed

- **SshService extraction** — centralized all SSH connections into `App\Services\SshService`, replacing duplicated boilerplate across 20 actions, 7 jobs, and 4 controllers (-374 lines)
- 18 action classes refactored to `readonly class` (PHP 8.2) via Rector
- DeploySite now resolves DetectProjectRuntime, InstallRuntime, ProvisionSite via DI container

### Fixed

- SQL injection in `sshChangePassword` — password now SQL-escaped before interpolation in SSH-exec'd SQL
- SQL injection in `CreateDatabaseUser` — password now SQL-escaped with `str_replace("'", "''")` in CREATE USER statements
- Public key injection in OnboardingController — now uses `escapeshellarg()` (matching ServerController)
- Server `bootstrap_log` exposed via activity subject serialization — added to `$hidden`
- Removed duplicate manual activity logging calls (observer handles CRUD automatically)
- Security settings page redirected to Fortify's standalone "Confirm your password" page instead of loading inline within SettingsLayout — removed redundant `password.confirm` middleware
- SSH key injection in ServerController — public key now escaped with `escapeshellarg()`
- Supervisor config path traversal in DeploySite — file paths and program names escaped
- Dovecot TLS cert using self-signed instead of Let's Encrypt — now updates `dovecot.conf` directly
- Dovecot bcrypt `$2y$` prefix rejected — replaced with `$2a$` for BLF-CRYPT compatibility
- Mailbox stuck on "provisioning" forever — `password_encrypted` column now nullable
- TLS certificate auto-requested on DNS verification pass
- Step-by-step provisioning progress for mailboxes (Connecting → Creating IMAP account → etc.)
- Auto-polling UI (5s refresh) while domain or mailbox is provisioning
- Client connection info now shows server/port/encryption as separate rows (Apple Mail compatible)

### Added

- Custom error pages for 404/403/500/503 (Inertia, dark theme)
- Reusable `LoadingButton` component with spinner animation
- Loading spinners on 7 key submit forms (servers, projects, sites, databases, mail, login)

### Testing

- **895 tests, 2868 assertions, 99.3% coverage** — up from 107 tests (23.8%)
- 60+ new test files covering controllers, actions, jobs, models, policies, rules, events, commands
- SSH-dependent code fully testable via mocked SshService
- DNS verification testable via namespace function override
- Added `dg/bypass-finals` and `phpstan/phpstan-mockery` dev dependencies

### Security

- 3 security audit passes: 26 findings found and fixed across Critical, High, Medium, Low
- All SSH commands use escapeshellarg() with defense-in-depth domain validation
- Mailbox passwords hashed locally (bcrypt), reversible copy nulled after provisioning
- DKIM private keys and Roundcube des_key encrypted at rest, excluded from $fillable
- Generic error messages in provisioning logs (no internal details leaked to frontend)
