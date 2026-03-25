# servctl — Implementation Plan

## Goal

Build the v1 control plane for servctl: a self-managed SaaS platform where users can register existing VPS instances (Bring Your Own VPS) and manage sites, deployments, databases, and workers through a modern dashboard. Ship BYOV first, provider provisioning second.

---

## Phase 30: Automated Backups Hardening (2026-03-26)

### Goal

Fix three critical backup bugs (orphaned files, restore status, error logging) and add manual backup deletion + download.

### Wave 1 — Fix: File Cleanup + Restore Status + Error Logging (parallel)
- [ ] 1.1 Fix `RunScheduledBackups::cleanupExpiredBackups()` — before deleting DB records, SSH into the server and `rm` each expired backup file at `/home/backups/{filename}`. Log warning if file not found.
- [ ] 1.2 Fix `RestoreDatabase` job — update backup status to `completed` on success (add `restored_at` timestamp to track restore). On failure, keep existing `failed` behavior but ensure it's set.
- [ ] 1.3 Add `error_message` column to `database_backups` — migration. Populate in `BackupDatabase` and `RestoreDatabase` jobs on failure. Display in backup history UI.

### Wave 2 — Manual Backup Deletion + Download (depends on Wave 1)
- [ ] 2.1 Add `DatabaseController::deleteBackup()` — authorizes via policy, SSHes to server to `rm /home/backups/{filename}`, deletes DB record. Route: `DELETE /projects/{project}/databases/{database}/backups/{backup}`.
- [ ] 2.2 Add `DatabaseController::downloadBackup()` — authorizes via policy, uses SshService SFTP to stream the `.sql.gz` file as a download response. Route: `GET /projects/{project}/databases/{database}/backups/{backup}/download`.
- [ ] 2.3 Update backup history UI — add delete button (ConfirmModal) and download button per completed backup. Show error_message for failed backups.

### Wave 3 — Tests
- [ ] 3.1 Test cleanup deletes files via SSH before DB records
- [ ] 3.2 Test restore job sets restored_at on success and failed on error
- [ ] 3.3 Test deleteBackup removes file and DB record, authorization check
- [ ] 3.4 Test downloadBackup streams file, authorization check

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `vendor/bin/phpstan analyse --memory-limit=512M` — 0 errors
- `npm run lint:check` — clean

### Acceptance Criteria
- [ ] Expired backup files deleted from server during scheduled cleanup
- [ ] Restore job updates status so user knows outcome
- [ ] Failed backups show error message in UI
- [ ] Users can delete individual backups (file + record)
- [ ] Users can download backup .sql.gz files
- [ ] All new code has tests

---

## Phase 29: Production Hardening (2026-03-26)

### Goal

Consolidate flash messages into a global toast system, make the layout mobile-responsive with sidebar toggle, and add security headers middleware.

### Wave 1 — Global Toast System (no dependencies)
- [ ] 1.1 Create `resources/js/components/toast.tsx` — toast notification component with success/error/warning/info variants, auto-dismiss (5s), close button, slide-in animation. Uses Inertia shared `flash` data.
- [ ] 1.2 Add toast to AppLayout — render `<Toaster>` component that reads `usePage().props.flash` and shows toast on every page. Share flash data from Laravel via `HandleInertiaRequests` middleware.
- [ ] 1.3 Remove per-page flash rendering — remove inline `{flash?.message && ...}` blocks from all pages that have them. Flash is now handled globally.

### Wave 2 — Mobile Responsive Layout (parallel with Wave 1)
- [ ] 2.1 Add mobile sidebar toggle to AppLayout — hamburger button visible on `md:` and below. Sidebar slides in as overlay on mobile with backdrop. Close on navigation or backdrop click.
- [ ] 2.2 Add responsive classes to key pages — projects/index, servers/show, servers/index, sites/show, databases/index, sites/index. Use `overflow-x-auto` on tables.

### Wave 3 — Security Headers Middleware (parallel)
- [ ] 3.1 Create `app/Http/Middleware/SecurityHeaders.php` — adds X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy. Register globally.

### Wave 4 — Tests
- [ ] 4.1 Tests for security headers middleware
- [ ] 4.2 Frontend tests for toast component

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npm run test` — all frontend tests pass
- `vendor/bin/phpstan analyse --memory-limit=512M` — 0 errors
- `npm run lint:check` — clean

### Acceptance Criteria
- [ ] Flash messages appear as toast on all pages
- [ ] Toast supports success/error/warning with auto-dismiss
- [ ] Sidebar collapses on mobile with hamburger toggle
- [ ] Key pages are responsive
- [ ] Security headers present on all responses
- [ ] All new code has tests

---

## Phase 28: SSL Certificate Management (2026-03-25)

### Goal

Complete the SSL story: per-domain cert requests, cert expiry monitoring via `certbot certificates`, and an SSL overview card on the server show page.

### Wave 1 — Backend: GetSslCertificates Action + Per-Domain SSL Job (no dependencies)
- [ ] 1.1 Create `app/Actions/GetSslCertificates.php` — SSH exec `sudo certbot certificates 2>&1`, parse output into `[{domain, expiry, days_remaining, status}]`. Handle no certs, SSH failure. Return null on connection failure.
- [ ] 1.2 Create `app/Jobs/RequestDomainSslCertificate.php` — queued job for a SiteDomain. SSH exec `certbot --nginx -d {domain} --non-interactive --agree-tos --email admin@{domain} --redirect`. Updates `site_domains.ssl_status` to `active` or `failed`. Pattern matches existing `RequestSslCertificate` job.

### Wave 2 — Backend: Controller Endpoints + Routes (depends on Wave 1)
- [ ] 2.1 Add `sslCertificates(Server)` to `ServerController` — calls `GetSslCertificates`, returns JSON. Route: `GET /servers/{server}/ssl-certificates`.
- [ ] 2.2 Add `requestDomainSsl(Project, Site, SiteDomain)` to `DomainController` — validates DNS verified + custom domain, sets `ssl_status = 'pending'`, dispatches `RequestDomainSslCertificate`. Route: `POST /projects/{project}/sites/{site}/domains/{siteDomain}/request-ssl`.

### Wave 3 — Frontend: SSL Overview Card + Per-Domain Button (depends on Wave 2)
- [ ] 3.1 Add SSL certificates card to server show page — fetches `GET /servers/{id}/ssl-certificates` on mount. Shows table: domain, expiry date, days remaining with color badge (green >14d, amber 7-14d, red <7d/expired), status. Refresh button. Disabled when server offline.
- [ ] 3.2 Add per-domain "Request SSL" button on domains page(s) — visible when `ssl_status !== 'active'` and DNS is verified. Posts to the new endpoint. Shows pending/failed states.

### Wave 4 — Tests (alongside implementation)
- [ ] 4.1 Tests for `GetSslCertificates`: parses certbot output with multiple certs, handles no certs, handles SSH failure
- [ ] 4.2 Tests for `RequestDomainSslCertificate`: success sets active, failure sets failed, SSH failure sets failed
- [ ] 4.3 Tests for controller endpoints: ssl-certificates returns JSON, request-domain-ssl dispatches job, authorization checks

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npm run test` — all frontend tests pass
- `vendor/bin/phpstan analyse --memory-limit=512M` — 0 errors
- `npm run lint:check` — clean

### Acceptance Criteria
- [ ] Server show page displays SSL certificates card with expiry dates and status
- [ ] Certs expiring within 14 days show amber warning, within 7 days show red
- [ ] Per-domain SSL request button works on domains page
- [ ] Domain SSL status updates to pending → active/failed after job runs
- [ ] SSH failures handled gracefully
- [ ] Authorization enforced on all endpoints
- [ ] All new code has tests

---

## Phase 27: Server Firewall Management (2026-03-25)

### Goal

Add UFW firewall management to the server dashboard. Users can view rules, add/delete rules with presets, and toggle UFW on/off — all via SSH with no database persistence.

### Wave 1 — Backend: Actions (no dependencies)
- [ ] 1.1 Create `app/Actions/GetFirewallRules.php` — SSH exec `sudo ufw status numbered`, parse output into structured array. Returns `['status' => 'active'|'inactive', 'rules' => [{number, to, action, from}]]`. Handle inactive UFW (returns status only, empty rules). Handle SSH failure gracefully (return null).
- [ ] 1.2 Create `app/Actions/ManageFirewallRule.php` — three methods: `addRule(Server, port, protocol, action, ?sourceIp)` builds and executes `sudo ufw {allow|deny} [from {ip} to any] port {port} proto {protocol}`. `deleteRule(Server, number)` executes `sudo ufw --force delete {number}`. `toggle(Server, enable)` executes `echo "y" | sudo ufw enable` or `sudo ufw disable`. All use `escapeshellarg()` on user input. Returns `['success' => bool, 'output' => string]`.
- [ ] 1.3 Create `app/Http/Requests/StoreFirewallRuleRequest.php` — validates: `port` (required, integer, min:1, max:65535), `protocol` (required, in:tcp,udp,both), `action` (required, in:allow,deny), `source_ip` (nullable, ip). Authorizes via `ServerPolicy::update`.

### Wave 2 — Backend: Controller + Routes (depends on Wave 1)
- [ ] 2.1 Add firewall methods to `ServerController`: `firewallRules(Server)` → calls `GetFirewallRules`, returns JSON. `addFirewallRule(StoreFirewallRuleRequest, Server)` → calls `ManageFirewallRule::addRule()`, returns JSON. `deleteFirewallRule(Request, Server)` → validates `number` (required, integer, min:1), calls `ManageFirewallRule::deleteRule()`, returns JSON. `toggleFirewall(Request, Server)` → validates `enable` (required, boolean), calls `ManageFirewallRule::toggle()`, returns JSON.
- [ ] 2.2 Add routes: `GET /servers/{server}/firewall` → `firewallRules`, `POST /servers/{server}/firewall` → `addFirewallRule` (throttle:10,1), `DELETE /servers/{server}/firewall` → `deleteFirewallRule` (throttle:10,1), `POST /servers/{server}/firewall/toggle` → `toggleFirewall` (throttle:5,1).

### Wave 3 — Frontend: Firewall Card (depends on Wave 2)
- [ ] 3.1 Add firewall card to `resources/js/pages/servers/show.tsx` — new `<Card>` section below services. Fetches rules via `GET /servers/{id}/firewall` on mount. Shows: UFW status badge (active/inactive), rules table (number, to, action badge, from), delete button per rule with ConfirmModal, "Add Rule" inline form (port, protocol select, action select, optional source IP), preset buttons row (HTTP 80, HTTPS 443, SSH 22, MySQL 3306, PostgreSQL 5432, Redis 6379), UFW enable/disable toggle with ConfirmModal for disable. All actions disabled when `isServerOffline || isDeleting`.
- [ ] 3.2 Add loading and error states — spinner during fetch, error message on SSH failure, empty state when no rules exist.

### Wave 4 — Tests (written alongside each wave)
- [ ] 4.1 Tests for `GetFirewallRules`: parses active UFW output correctly, parses inactive UFW, handles SSH connection failure, handles empty rule set
- [ ] 4.2 Tests for `ManageFirewallRule`: add rule builds correct SSH command (tcp/udp/both, with/without source IP, allow/deny), delete rule uses --force flag, toggle enable/disable, SSH failure returns success=false
- [ ] 4.3 Tests for `StoreFirewallRuleRequest`: validates port range, rejects invalid protocol, validates source IP format, authorization check
- [ ] 4.4 Tests for controller endpoints: firewallRules returns JSON, addFirewallRule calls action, deleteFirewallRule calls action, toggleFirewall calls action, authorization on all endpoints, server offline returns error
- [ ] 4.5 Frontend tests: firewall card renders rules, preset buttons add rules, delete button triggers confirmation, toggle shows confirmation modal, disabled state when offline

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npm run test` — all frontend tests pass
- `vendor/bin/pint --dirty` — no formatting issues
- `vendor/bin/phpstan analyse --memory-limit=512M` — 0 errors
- `npm run lint:check && npm run types:check` — clean

### Acceptance Criteria
- [ ] Server show page displays firewall card with current UFW rules
- [ ] Users can add rules with port, protocol, action, and optional source IP
- [ ] Preset buttons add common rules (HTTP, HTTPS, SSH, MySQL, PostgreSQL, Redis) in one click
- [ ] Users can delete individual rules by number with confirmation
- [ ] Users can toggle UFW on/off with confirmation for disable
- [ ] All firewall actions disabled when server is offline or deleting
- [ ] SSH failures handled gracefully with user-visible error messages
- [ ] All user input escaped via `escapeshellarg()` before SSH execution
- [ ] Authorization enforced on all endpoints via ServerPolicy
- [ ] All new code has tests

### Risks / Unknowns
- **UFW output format variance:** Different Ubuntu versions may format `ufw status numbered` slightly differently. Parser should be resilient to whitespace variations.
- **Rule number shift after delete:** Deleting rule N shifts all rules above N down by 1. Frontend should re-fetch rules after every delete to avoid stale numbers.

---

## Phase 26: Provider Server Destroy (2026-03-25)

### Goal

Add proper server destruction with provider API integration. Provider-managed servers (DO/Vultr/Hetzner) are destroyed via API. BYOV servers can be "removed from servctl" without touching the VPS. Both paths use type-to-confirm and handle cascade cleanup of child resources.

### Wave 1 — Backend: DeleteServer Action + Form Request (no dependencies)
- [x] 1.1 Add `deleting` and `destroy_failed` to server status handling — update any status checks/enums that gate on server status (check `CheckAllServices` query, server show page guards, etc.)
- [x] 1.2 Create `app/Http/Requests/DeleteServerRequest.php` — validates `confirmed_name` (required, must match `$server->name`), `cleanup_ssh` (nullable, boolean, for BYOV), authorizes via `ServerPolicy::delete`
- [x] 1.3 Create `app/Actions/DeleteServer.php` — extracts existing inline logic from `ServerController::destroy()`: iterates `$server->sites` calling `DeleteSite::execute()` with `deleteDatabase: true`, explicitly deletes `$server->mailDomains` (with SSH cleanup via `RemoveMailDomain` if reachable), deletes `$server->databases` not linked to sites, then deletes the server record. Accepts `bool $cleanupSsh = true` param — when false, skips SSH cleanup and just cascade-deletes DB records.
- [x] 1.4 Add `digitalocean()`, `vultr()`, `hetzner()` factory states to `ServerFactory` — sets `provider` and `provider_id` fields with realistic values

### Wave 2 — Backend: DestroyProviderServer Job (depends on Wave 1)
- [x] 2.1 Create `app/Jobs/DestroyProviderServer.php` — queued job that: (a) resolves the `ProviderCredential` for the server's provider, (b) calls the provider API (`DELETE` endpoint per provider), (c) on success: calls `DeleteServer::execute()` for local cleanup, (d) on failure: sets `server->status = 'destroy_failed'`, logs error. Uses `Http::withToken()` pattern from `ProvisionServer`. Max 3 attempts with backoff.
- [x] 2.2 Implement provider-specific destroy methods in the job: `destroyDigitalOceanDroplet(apiKey, providerId)` → `DELETE https://api.digitalocean.com/v2/droplets/{id}`, `destroyVultrInstance(apiKey, providerId)` → `DELETE https://api.vultr.com/v2/instances/{id}`, `destroyHetznerServer(apiKey, providerId)` → `DELETE https://api.hetzner.cloud/v1/servers/{id}`

### Wave 3 — Backend: Controller Update (depends on Wave 1 + 2)
- [x] 3.1 Refactor `ServerController::destroy()` — use `DeleteServerRequest` for validation. If server has `provider` + `provider_id`: set `status = 'deleting'`, dispatch `DestroyProviderServer` job, redirect with flash "Server destruction initiated". If BYOV (no provider): call `DeleteServer::execute(cleanupSsh: $request->cleanup_ssh)` synchronously, redirect with flash "Server removed".
- [x] 3.2 Add `ServerController::retryDestroy(Server $server)` — for `destroy_failed` servers: re-dispatches `DestroyProviderServer` job, resets status to `deleting`. Route: `POST /servers/{server}/retry-destroy`.

### Wave 4 — Frontend: Server Destroy UI (depends on Wave 3)
- [x] 4.1 Update server show page(s) — add danger zone section at bottom with delete/destroy button. Two variants based on `server.provider`:
  - **Provider server:** "Destroy Server" button (destructive). ConfirmModal with `confirmText={server.name}`, description warns: "This will permanently destroy the server on {provider}, stop billing, and delete all sites, databases, and mail domains. This cannot be undone."
  - **BYOV server:** "Remove from servctl" button (destructive). ConfirmModal with `confirmText={server.name}`, description: "This removes the server from servctl. Your VPS will continue running." Checkbox: "Also clean up server files via SSH" (default unchecked).
- [x] 4.2 Add `deleting` status banner on server show page — amber banner "Server is being destroyed..." with spinner. Disable all action buttons when status is `deleting`.
- [x] 4.3 Add `destroy_failed` status banner on server show page — red banner "Server destruction failed" with "Retry" button that POSTs to retry-destroy endpoint.
- [x] 4.4 Update servers index page — show `deleting` and `destroy_failed` status badges. Hide or disable actions for servers in these states.

### Wave 5 — Tests (written alongside each wave per lesson constraint)
- [x] 5.1 Tests for `DeleteServer` action: server with sites cascades through DeleteSite, server with mail domains deletes them, server with unlinked databases deletes them, `cleanupSsh=false` skips SSH, server with no children deletes cleanly
- [x] 5.2 Tests for `DestroyProviderServer` job: mocks HTTP for each provider API, verifies `DeleteServer` called on success, verifies `destroy_failed` status on API failure, verifies retry logic
- [x] 5.3 Tests for `DeleteServerRequest`: validates `confirmed_name` matches server name, rejects wrong name, validates `cleanup_ssh` is boolean, authorizes via policy
- [x] 5.4 Tests for `ServerController::destroy()`: provider server dispatches job + sets deleting status, BYOV server calls DeleteServer synchronously, BYOV with cleanup_ssh=true does SSH cleanup, BYOV with cleanup_ssh=false skips SSH, authorization prevents other users
- [x] 5.5 Tests for `ServerController::retryDestroy()`: re-dispatches job for destroy_failed server, rejects retry for non-destroy_failed server, authorization check
- [x] 5.6 Frontend tests: ConfirmModal renders correctly for provider vs BYOV, delete button triggers correct request, deleting/destroy_failed banners render

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npm run test` — all frontend tests pass
- `vendor/bin/pint --dirty` — no formatting issues
- `vendor/bin/phpstan analyse --memory-limit=512M` — 0 errors
- `npm run lint:check && npm run types:check` — clean

### Acceptance Criteria
- [ ] Provider server: clicking "Destroy Server" + typing name → server marked `deleting` → provider API called → VPS destroyed → server record removed
- [ ] Provider server: API failure → status `destroy_failed` → retry button works
- [ ] BYOV server: clicking "Remove from servctl" + typing name → server record removed, VPS untouched
- [ ] BYOV server: "cleanup SSH" checkbox → runs DeleteSite SSH cleanup before removal
- [ ] All child resources (sites, databases, mail domains, deployments) cleaned up on both paths
- [ ] `deleting` status shows banner + disables actions on server pages
- [ ] `destroy_failed` status shows error banner with retry
- [ ] Type-to-confirm required for both provider and BYOV deletion
- [ ] Authorization: only server owner can destroy
- [ ] All new code has tests (action, job, controller, form request, frontend)

### Risks / Unknowns
- **Provider API key deleted before server:** If user deletes their ProviderCredential first, the destroy job can't authenticate. Handle gracefully — fall back to local-only cleanup with warning.
- **Server already deleted on provider side:** API may return 404. Treat as success (VPS already gone).

---

## Phase 25: Guided Deploy UI (2026-03-25)

### Goal
Transform the deployment detail page from a raw log terminal into a guided, phase-progress experience. Users see clear visual progress through 7 deploy phases on an Overview tab, with the raw streaming log preserved in a Logs tab. Also fixes deploy button responsiveness and adds an in-progress indicator on site pages.

### Requirements (from brainstorm — Approach C hybrid)
- Deploy button: loading state + spinner while POST is in-flight before redirect
- Deployment detail: two tabs — Overview (new) and Logs (existing, unchanged)
- Overview tab: phase progress cards (7 phases), post-deploy summary card, diagnostic cards
- Logs tab: raw streaming terminal (current experience, 100% preserved)
- Site show page: "deploy in progress" badge linking to active deployment
- Phase detection via `phase` field on `DeployLogUpdated` broadcast event (minimal backend change)

### Phase Map (7 phases broadcast from DeploySite)
1. `clone` — git clone, commit hash capture
2. `runtimes` — PHP/Node detection + installation
3. `build` — composer install, npm ci/install, npm run build
4. `activate` — symlink swap, permissions fix
5. `migrate` — artisan migrate, seed, storage:link, config:cache, APP_KEY
6. `services` — queue worker, scheduler, Reverb, Redis auto-detection
7. `health` — HTTP health check, final success/fail

### Wave 1 — Backend: Phase Broadcasting (no frontend dependencies)
- [x] 1.1 Add nullable `phase` string property to `app/Events/DeployLogUpdated.php` — include it in `broadcastWith()` array
- [x] 1.2 Update `broadcastLog(string $line, string $status, ?string $phase = null)` signature in `app/Jobs/DeploySite.php`
- [x] 1.3 Add phase broadcast calls at each of the 7 phase boundaries in `DeploySite::handle()` — broadcast a blank/header log line with the phase name at phase start (e.g., `$this->broadcastLog('', 'running', 'clone')`)

### Wave 2 — Frontend: New Components (parallel with Wave 1)
- [x] 2.1 Create `resources/js/components/deploy-phase-progress.tsx` — accepts `phases: DeployPhase[]` and `currentPhase: string | null`. Renders 7 phase cards in a vertical list. Each card: Lucide icon, phase label, status badge (waiting/running/done/failed), elapsed time for active/done phases. Running phase has a pulsing ring on its icon. Uses existing design tokens.
- [x] 2.2 Create `resources/js/components/deploy-result-card.tsx` — shown post-deploy. Success variant: green checkmark, "Deploy successful", site URL (clickable), commit hash (7 chars), duration, health status. Failed variant: red X, "Deploy failed", diagnostic summary, link to full diagnostics below.

### Wave 3 — Frontend: Deployment Detail Pages (depends on Wave 1 + 2)
- [x] 3.1 Update `resources/js/pages/projects/deployments/show.tsx`:
  - Add `Tabs` / `TabsList` / `TabsContent` (shadcn) wrapping the existing content
  - **Overview tab** (default): `<DeployPhaseProgress>` + post-deploy `<DeployResultCard>` + existing `<DiagnosticCard>` + existing `<HealthCheckBanner>`
  - **Logs tab**: existing streaming terminal block, 100% unchanged
  - Wire `phase` from incoming WebSocket events to `DeployPhaseProgress` — track `currentPhase` and `phaseTimings` (Record<phase, {startedAt, completedAt}>) in state
  - Auto-switch to Logs tab if user manually clicked it — do not force-switch on phase change
- [x] 3.2 Update `resources/js/pages/deployments/show.tsx` (legacy path) — identical tabs treatment as 3.1
- [x] 3.3 Update deploy buttons on `resources/js/pages/projects/sites/show.tsx` and `resources/js/pages/sites/show.tsx`:
  - Wrap deploy `router.post()` call in local `isDeploying` state
  - Disable button + show `<Loader2 className="animate-spin" />` while `isDeploying` is true
  - Reset on navigation away (Inertia handles this)

### Wave 4 — Frontend: Active Deploy Badge on Site Pages (depends on Wave 3 deploy button changes)
- [x] 4.1 In `resources/js/pages/projects/sites/show.tsx`: filter existing `deployments` prop for one with `status === 'pending' || status === 'running'`. If found, show a yellow/amber banner above the page content: "Deploy in progress — [branch] [commit]" with a link to that deployment's detail page and a `<Loader2>` spinner.
- [x] 4.2 In `resources/js/pages/sites/show.tsx`: same badge treatment.

### Verification
- `./vendor/bin/pest --compact` — all Pest tests pass
- `npm run test` — all Vitest tests pass
- `npm run types:check` — zero TypeScript errors
- Manual: trigger a deploy → Overview tab shows phase cards advancing in real-time
- Manual: click Logs tab during deploy → raw terminal streams normally
- Manual: deploy completes → result card shows URL + commit + duration
- Manual: deploy fails → result card shows failure + diagnostic card below
- Manual: click Deploy Now on site page → button spins until redirect
- Manual: navigate to site page while deploy runs → amber "deploy in progress" badge visible

### Acceptance Criteria
- [x] Deployment detail page has two tabs: Overview and Logs
- [x] Overview tab shows 7 phase cards with live status (waiting/running/done/failed)
- [x] Running phase card has animation indicator
- [x] Phase timings show elapsed seconds for active phase and total for completed phases
- [x] Post-deploy result card shows: site URL, commit hash, duration, health status
- [x] Logs tab is 100% identical to current raw terminal experience
- [x] Raw log still streams in real-time on the Logs tab
- [x] Deploy button shows loading state after click (no frozen button)
- [x] Site show page shows amber "deploy in progress" badge when a deploy is active
- [x] Badge links to the active deployment detail page
- [x] TypeScript strict — no `any` types in new components
- [x] All new components follow existing design token conventions (OKLCH palette, shadcn patterns)

### Risks / Unknowns
- Tabs component: verify shadcn `Tabs` is already installed in this project (likely yes — used elsewhere)
- Phase timing accuracy: client-side timing (from when WebSocket event arrives) vs server-side (from deploy job). Client-side is fine for UX purposes.
- Legacy `/deployments/{id}` route: confirm whether it's still in active use or purely legacy — if unused, can skip 3.2

---

## Phase 24: Seamless Deployment Platform (2026-03-24)

### Goal
Make deploying Laravel and Next.js apps seamless — user adds GitHub + envs and everything auto-configures. Fix multi-site port conflicts, add file explorer, per-site terminal, auto-detect queue workers, and harden error visibility so users always know what's happening.

### Wave 1 — Dynamic Node.js Port Assignment (no dependencies)
- [x] 1.1 Add migration: `node_port` (integer, nullable) column to `sites` table
- [x] 1.2 Update `Site` model: add `node_port` to `$fillable`, add `getNodePort(): int` method that returns `3000 + $this->id`
- [x] 1.3 Update `ProvisionSite::reverseProxyConfig()`: replace hardcoded `127.0.0.1:3000` with `127.0.0.1:{$site->getNodePort()}`
- [x] 1.4 Update `DeploySite` job: replace all hardcoded `:3000` references with `$site->getNodePort()` — affects pm2 start commands for Next.js, Nuxt.js, Node.js (search for `3000` in the file)
- [x] 1.5 Update `DeploySite` Reverb setup: if Reverb port also needs per-site isolation, assign `8080 + $site->id` (check if multiple Laravel-Echo sites conflict on port 8080)

### Wave 2 — Auto-Detect & Configure Queue Workers (depends on Wave 1 for deploy changes)
- [x] 2.1 Add `detectQueueUsage(string $siteType, array $envVars): ?array` method to `DeploySite` — checks if `QUEUE_CONNECTION` env var exists and is not `sync`/`null`. Returns `['connection' => $value, 'queue' => 'default']` or null.
- [x] 2.2 In `DeploySite` post-deploy phase (after migrations): call `detectQueueUsage()`. If detected, auto-enable worker: set `site.worker_enabled = true`, `site.worker_connection` = detected connection, `site.worker_queue = 'default'`, `site.worker_tries = 3`, `site.worker_timeout = 90`, `site.worker_sleep = 3`. Then call `ManageWorker::start()`.
- [x] 2.3 Add "Auto-detected" badge to worker section in `sites/show.tsx` — show green badge when worker was auto-configured, stored as `site.worker_auto_detected` (boolean column, migration)
- [x] 2.4 Ensure existing worker toggle UI in `sites/show.tsx` allows user to disable/re-enable auto-detected workers — toggling off sends POST to stop worker, toggling on restarts with saved config
- [x] 2.5 Add `SiteController::updateWorker(Request, Project, Site)` method if not already present — validates worker config fields, updates site, calls `ManageWorker::start()` or `ManageWorker::stop()`. Add route `PUT /projects/{project}/sites/{site}/worker`.
- [x] 2.6 Add worker config form to `sites/show.tsx` worker section — connection dropdown (redis, database, sqs, beanstalkd), queue input, tries/timeout/sleep number inputs. Save button + Restart button. Form visible only when worker enabled.

### Wave 3 — Per-Site Hybrid Command Runner (no backend dependencies on Wave 1/2)
- [x] 3.1 Add `SiteController::runCommand(Request, Project, Site)` method — validates `command` (required, string, max:2000). SSH exec: `cd /home/deploy/{domain}/current && {command}`. Capture stdout+stderr. Return JSON: `{output, exit_code, duration}`. Use `escapeshellarg()` on the domain path. Reject dangerous commands (rm -rf /, reboot, shutdown, etc. — blocklist).
- [x] 3.2 Add route `POST /projects/{project}/sites/{site}/terminal` for command execution
- [x] 3.3 Create `SiteTerminal` React component — terminal output area (monospace, dark bg `#0c0c0e`), command input fixed at bottom, Run button. Reuse visual patterns from `servers/terminal.tsx`.
- [x] 3.4 Add quick command bar to `SiteTerminal` — horizontal row of prefix buttons based on `site.type`: Laravel → `php artisan`, `composer`, `npm run`; Next.js/Nuxt.js/Node.js → `npm run`, `pm2`, `node`; Static → `npm run`. Clicking pre-fills input.
- [x] 3.5 Add command history — last 20 commands stored in `localStorage` keyed by `site-{id}-history`. Up/down arrows cycle through history. Clear history button.
- [x] 3.6 Add `SiteTerminal` as a new tab "Terminal" on the site show page — use Inertia deferred props so terminal component only loads when tab is active.

### Wave 4 — File Explorer (depends on Wave 1 for SFTP infrastructure)
- [x] 4.1 Add `SshService::connectSftp(Server $server, int $timeout = 30): ?SFTP` method — returns phpseclib3 SFTP connection. If method already exists from Phase 23, skip.
- [x] 4.2 Create `FileController` with methods:
  - `list(Request, Project, Site)` — validates `path` param (string, must start with site deploy base path). SFTP `nlist()` + `stat()` for each entry. Returns JSON: array of `{name, type (file|dir), size, modified_at, permissions}`. Limit to 500 entries per directory.
  - `read(Request, Project, Site)` — validates `path` param. SFTP `get()` file contents. Max 1MB. Returns JSON: `{content, size, encoding}`. Binary files return `{binary: true, size}`.
  - `write(Request, Project, Site)` — validates `path` + `content`. SFTP `put()`. Returns JSON: `{success, size}`.
  - `upload(Request, Project, Site)` — validates `file` (max 50MB) + `path` (destination dir). SFTP upload. Returns JSON: `{success, name, size}`.
  - `delete(Request, Project, Site)` — validates `path`. SFTP `delete()` for files, `rmdir()` for empty dirs. Reject deletion of site root or `.env` without confirmation param.
  - `createDirectory(Request, Project, Site)` — validates `path` + `name`. SFTP `mkdir()`.
  - `rename(Request, Project, Site)` — validates `old_path` + `new_name`. SFTP `rename()`.
  - `download(Request, Project, Site)` — validates `path`. Returns file as download response.
- [x] 4.3 Add routes in `routes/web.php` inside site group:
  - `GET .../files` → `list`
  - `GET .../files/read` → `read`
  - `PUT .../files/write` → `write`
  - `POST .../files/upload` → `upload`
  - `DELETE .../files` → `delete`
  - `POST .../files/directory` → `createDirectory`
  - `PUT .../files/rename` → `rename`
  - `GET .../files/download` → `download`
- [x] 4.4 Add `FilePolicy` or use `SitePolicy` — ensure user owns the site. Path validation: all paths must be within `/home/deploy/{domain}/` (prevent path traversal via `../`).
- [x] 4.5 Create `FileExplorer` React component — split panel: tree (left 250px resizable) + file list (right). Tree lazy-loads children on folder expand via API call. File icons based on extension (Lucide icons). Breadcrumb navigation at top.
- [x] 4.6 Create `FileEditor` React component — slide-over panel (shadcn `Sheet`). Shows file content with line numbers. Syntax highlighting via `@uiw/react-codemirror` (lightweight). Save button → PUT API. Download button. "Binary file" message for non-text files. Unsaved changes indicator. Warn on navigate-away.
- [x] 4.7 Add file action bar — Upload button (drag-and-drop zone using `react-dropzone` or native HTML5), New File button (modal with name input), New Folder button (modal), Refresh button. Delete via context menu or selection + delete key.
- [x] 4.8 Add confirmation modals — Delete file/folder requires type-to-confirm for `.env` files and directories with children. Simple confirm for other files.
- [x] 4.9 Add `FileExplorer` as a new tab "Files" on the site show page — use Inertia deferred props.

### Wave 5 — Error Handling Hardening (parallel with Waves 3-4)
- [x] 5.1 Create `ActivityLogController::index(Project, Site)` — queries `ActivityLog` where `subject_type = Site` or related models (Deployment, Database). Cursor-paginated, 20 per page. Returns Inertia page or JSON.
- [x] 5.2 Add route `GET /projects/{project}/sites/{site}/activity` → `ActivityLogController::index`
- [x] 5.3 Create `ActivityTimeline` React component — timeline-style list with relative timestamps (use `date-fns` `formatDistanceToNow`). Green dot for success, red for failure. Expandable detail rows. Filter dropdown: All, Deployments, Workers, Database, SSL, Config.
- [x] 5.4 Add `ActivityTimeline` as a new tab "Activity" on the site show page
- [x] 5.5 Add deploy failure banner to `sites/show.tsx` — persistent red/amber banner when last deployment failed. Shows error summary from `DiagnoseDeployment` + link to deployment log. Dismissed by next successful deploy.
- [x] 5.6 Add inline progress indicators for async operations — reuse `ImportProgressUpdated` event pattern for database imports (connect existing backend to UI). Show progress bar with percentage + stage text.
- [x] 5.7 Ensure all job `failed()` methods log to `ActivityLog` with error context — audit `DeploySite`, `ProvisionSiteJob`, `ImportDatabase`, `BackupDatabase`, `RestoreDatabase`. Add `LogActivity::log()` call in `failed()` method of any job missing it.
- [x] 5.8 Add error toast for WebSocket disconnection — if Echo connection drops, show amber toast "Real-time updates disconnected — refreshing automatically" and fall back to polling.

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npx vitest run` — all frontend tests pass
- Manual: Deploy two Next.js apps on same server → both run on different ports, no conflict
- Manual: Deploy Laravel app with `QUEUE_CONNECTION=redis` → worker auto-starts → can disable/re-enable via UI
- Manual: Run `php artisan migrate:status` from site terminal → see output
- Manual: Browse files in file explorer → open .env → edit → save → verify change on server
- Manual: Upload a file via file explorer → file appears in tree
- Manual: Delete a file → confirmation modal → file removed
- Manual: View activity log → see deployment history, worker changes, config updates
- Manual: Fail a deploy intentionally → error banner appears on site show page with diagnostic

### Acceptance Criteria
- [ ] Two Next.js sites on same server run on ports `3000+id` with no conflict
- [ ] Nginx reverse proxy uses dynamic port per Node site
- [ ] Queue worker auto-detected from `QUEUE_CONNECTION` env var during deploy
- [ ] Worker can be enabled/disabled/reconfigured via UI after auto-detection
- [ ] Per-site terminal executes commands in site's deploy directory
- [ ] Quick command buttons pre-fill framework-appropriate commands
- [ ] Command history persists across page reloads (localStorage)
- [ ] File explorer lists directory contents via SFTP
- [ ] Files can be viewed, edited (text), uploaded, downloaded, renamed, deleted
- [ ] Path traversal prevented — cannot access files outside site's deploy directory
- [ ] `.env` deletion requires type-to-confirm
- [ ] File editor shows syntax highlighting and unsaved changes indicator
- [ ] Activity log shows all site-related events with filtering
- [ ] Deploy failure banner shows on site page with diagnostic suggestion
- [ ] All async operations show progress indicators
- [ ] Job failures logged to ActivityLog
- [ ] WebSocket disconnect shows fallback notification
- [ ] All SSH commands use `escapeshellarg()` on user-supplied values
- [ ] Dangerous commands blocked in site terminal (rm -rf /, reboot, etc.)

---

## Phase 23: Database Management Panel (2026-03-24)

### Goal
Add a phpMyAdmin-style database management panel to the database show page. Users can import SQL dumps, drop/reset the database, run SQL queries, and browse table structure — all executed via SSH on the actual server.

### Wave 1 — Backend: SSH + Import Infrastructure (no dependencies)
- [x] 1.1 Add `connectSftp(Server, int $timeout = 30): ?SFTP` method to `SshService` — returns phpseclib3 SFTP connection (extends SSH2, supports file transfer + exec)
- [x] 1.2 Create `ImportDatabaseRequest` form request — validates `file` (required, file, mimes:sql,gz, max:102400 = 100MB)
- [x] 1.3 Create `ImportDatabase` job — SFTP upload file to `/tmp/import_{db}_{timestamp}.sql[.gz]`, then pipe into database: MySQL `mysql {db} < file` or `gunzip -c file | mysql {db}`; PostgreSQL `psql {db} < file` or `gunzip -c file | sudo -u postgres psql {db}`. Clean up temp file after. Set status tracking on DatabaseBackup model (reuse with type='import').

### Wave 2 — Backend: Controller Methods + Routes (depends on Wave 1)
- [x] 2.1 `DatabaseController::import(ImportDatabaseRequest, Project, Database)` — store uploaded file to temp, dispatch `ImportDatabase` job, redirect back with flash
- [x] 2.2 `DatabaseController::dropAllTables(Project, Database)` — SSH: MySQL `mysql -e "DROP DATABASE {db}; CREATE DATABASE {db} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"` / PostgreSQL equivalent. Redirect back with flash.
- [x] 2.3 `DatabaseController::runQuery(Request, Project, Database)` — validate `query` (required, string, max:10000). SSH exec: MySQL `mysql {db} -e {query} -B --column-names` / PostgreSQL `sudo -u postgres psql {db} -A -F'\t' -c {query}`. Parse tab-separated output into columns + rows. Limit to 1000 rows via `head -n 1001`. Return JSON response: `{columns, rows, row_count, truncated, execution_time}`.
- [x] 2.4 `DatabaseController::tables(Project, Database)` — SSH: MySQL `mysql {db} -e "SHOW TABLE STATUS" -B --column-names` / PostgreSQL `psql -c "SELECT ... FROM information_schema.tables ..."`. Return JSON: array of `{name, rows, engine, size}`.
- [x] 2.5 `DatabaseController::tableStructure(Request, Project, Database)` — validate `table` param. SSH: MySQL `DESCRIBE {table}` / PostgreSQL `SELECT ... FROM information_schema.columns ...`. Return JSON: array of `{column, type, nullable, key, default, extra}`.
- [x] 2.6 Add routes in `routes/web.php` inside database group:
  - `POST .../import` → `import`
  - `POST .../drop` → `dropAllTables`
  - `POST .../query` → `runQuery`
  - `GET .../tables` → `tables`
  - `GET .../tables/{table}/structure` → `tableStructure`

### Wave 3 — Frontend: Database Management Panel (depends on Wave 2 routes)
- [x] 3.1 Add "Import SQL" button + modal to database show page — drag-and-drop file upload (reuse pattern from `sites/new/upload.tsx`), accepts `.sql` and `.sql.gz`, shows file name/size, submit triggers POST with FormData
- [x] 3.2 Add "Drop Database" button + type-to-confirm modal (reuse ConfirmModal pattern) — user types database name to confirm, destructive variant
- [x] 3.3 Add SQL Query Runner panel — CodeMirror-style textarea (simple `<textarea>` for v1), "Execute" button, results displayed in scrollable table with column headers, show row count + execution time, handle errors gracefully (display error message), loading state during execution
- [x] 3.4 Add Table Browser panel — collapsible section listing all tables with row counts, click table name to expand and show column structure (name, type, nullable, key, default), auto-refresh via button

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npx vitest run` — all frontend tests pass
- Manual: upload a `.sql` file → import succeeds → data visible via query runner
- Manual: drop database → type name to confirm → database emptied → reimport works
- Manual: run SELECT query → results table shows data
- Manual: browse tables → see table list → expand to see columns

### Acceptance Criteria
- [ ] Import accepts `.sql` and `.sql.gz` files up to 100MB
- [ ] Import is queued (non-blocking) and shows status
- [ ] Drop database requires type-to-confirm with database name
- [ ] SQL query runner executes queries and displays results in a table
- [ ] Query results limited to 1000 rows with truncation indicator
- [ ] Table browser lists all tables with row counts
- [ ] Table structure shows columns, types, nullable, keys, defaults
- [ ] All SSH commands use `escapeshellarg()` on user-supplied values
- [ ] Both MySQL and PostgreSQL supported for all operations
- [ ] Server offline state disables all management buttons

---

## Phase 22: Server Reboot + Offline Status Propagation (2026-03-22)

### Goal
Make the server reboot button functional and propagate offline status to child resources (sites, databases, mail domains) so users see accurate status and can't attempt impossible SSH actions on offline servers.

### Wave 1 — Backend: RebootServer Action (no dependencies)
- [x] 1.1 Create `app/Actions/RebootServer.php` — connects via SSH, sends `sudo reboot`, marks server status `'offline'`, logs `'server.rebooted'` activity
- [x] 1.2 Add `POST /servers/{server}/reboot` route in `routes/web.php`
- [x] 1.3 Add `ServerController::reboot()` method — authorize via ServerPolicy, call RebootServer action, flash message, redirect back

### Wave 2 — Frontend: Reboot Button Wiring (depends on Wave 1)
- [x] 2.1 Wire reboot button in `servers/show.tsx` — `handleReboot()` function with `router.post()`, loading state (spinner replacing RotateCw icon)
- [x] 2.2 Wrap reboot button in ConfirmModal (destructive variant): title "Reboot server", description about interruption, confirm label "Reboot server"
- [x] 2.3 Disable Reboot + Terminal buttons when `server.status === 'offline'`

### Wave 3 — Frontend: Offline Banner + Disabled States (parallel with Wave 2)
- [x] 3.1 Add server offline banner to `servers/show.tsx` — red alert with WifiOff icon, shown when `server.status === 'offline'`
- [x] 3.2 Server show: site status dots show as `'offline'` when server is offline (computed in JSX, not stored)
- [x] 3.3 Add server offline banner + disable SSH-dependent buttons in `sites/show.tsx` — Deploy Now, Provision, Start/Stop Worker, Enable/Disable Scheduler, Check DNS, Enable SSL
- [x] 3.4 Add server offline banner + disable SSH-dependent buttons in `databases/show.tsx` — Backup, Create User, Reset Password, Restore
- [x] 3.5 Add server offline banner + disable SSH-dependent buttons in `mail/show-domain.tsx` — Toggle Spam/Webmail, Add/Delete Mailbox/Alias, Regenerate DKIM
- [x] 3.6 Add server offline banner + disable Rollback in `deployments/show.tsx`

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `npx vitest run` — all frontend tests pass
- Manual: click Reboot on an active server → confirmation modal appears → confirm → server transitions to offline → banner appears → child page buttons disabled
- Manual: after server comes back online (or simulate via `services:check`) → status returns to active → buttons re-enabled

### Acceptance Criteria
- [x] Reboot button sends `sudo reboot` via SSH and immediately marks server offline
- [x] ConfirmModal appears before reboot executes
- [x] Reboot + Terminal buttons disabled when server is offline
- [x] Red "Server offline" banner appears on server show, site show, database show, mail show-domain, and deployment show pages
- [x] All SSH-dependent action buttons disabled on child pages when server is offline
- [x] Sites on server show page display offline status dots when server is offline
- [x] Auto-recovery works: when server comes back online via CheckServiceStatus, all pages reflect active status again
- [x] Activity log records `server.rebooted` event
- [x] Delete buttons remain enabled on all pages (local DB operations)

### Risks/Unknowns
- SSH `sudo reboot` may disconnect before the command response arrives — RebootServer action must handle SSH disconnect gracefully (not treat it as an error)
- 30-second polling on server show page will pick up status change; no extra WebSocket work needed

---

## Hotfix: Server Status Not Recovering After Restart (2026-03-22)

### Goal
Fix offline servers never transitioning back to active — expand scheduled checks to include offline servers.

#### Wave 1 (parallel)
- [x] Backend: Change `CheckAllServices` query from `where('status', 'active')` to `whereIn('status', ['active', 'offline'])`
- [x] Backend: Update `CheckAllServicesTest` to verify offline servers are included in the check

#### Wave 2 (depends on Wave 1)
- [x] Verify: Run test suite — all tests pass (1133 tests, 3455 assertions)

### Verification
- `./vendor/bin/pest --compact` — all tests pass
- `php artisan services:check` — reports checking both active and offline servers

### Acceptance Criteria
- Offline servers are re-checked every 5 minutes by the scheduler
- When SSH reconnects, status transitions `offline` → `active` automatically
- Existing Refresh button on server show page works for offline servers
- No blocking calls on page load

---

## Open Questions — Resolved

| Question            | Decision                                        | Rationale                                                 |
| ------------------- | ----------------------------------------------- | --------------------------------------------------------- |
| Auth strategy       | Adapt starter kit auth with custom shadcn UI    | Don't reinvent auth; restyle the views                    |
| Billing provider    | Defer to post-MVP; use Stripe when ready        | Focus on core platform first                              |
| Agent communication | SSH-based for v1                                | Simpler, fewer moving parts; agent daemon is a v2 concern |
| Monitoring          | Built-in basic metrics via SSH polling + Reverb | Keep dependencies minimal for v1                          |
| CI/CD scope         | GitHub webhook auto-deploy for v1               | Most common provider; GitLab as fast-follow               |

---

## Design System (from Pencil mockups)

**Theme**: shadcn Dark + Zinc base + Blue accent

- Background: `#09090b` — Card: `#18181b` — Border: `#ffffff1a`
- Primary/Accent: `#1d4ed8` (Blue) — Success: `#22c55e` — Error: `#ef4444` — Warning: `#f59e0b`
- Foreground: `#fafafa` — Muted: `#a1a1aa`

**Typography**:

- UI text: Inter (headings 28px bold, body 13-14px)
- Data/metrics: JetBrains Mono (server names, IPs, commit hashes, percentages)

**Screens mocked** (8 total in `pencil-shadcn.pen`):

1. Dashboard — stats cards, server list, recent deploys
2. Server List — table with status, IP, region, specs, CPU/RAM
3. Server Detail — resource progress bars, info panel, sites list
4. Add Server — form with name, IP, SSH port/user, provider select
5. Site List — table with domain, server, type, branch, last deploy
6. Deploy Log — info bar + terminal output with green command highlights
7. Database List — table with name, type, server, size, linked site
8. Login — centered card with logo, email/password, GitHub OAuth

**Layout pattern**: 256px sidebar (fixed) + fluid content area, 32/40px padding, 28px section gap

---

## Phase 1: Project Foundation

- [x] 1.1 Scaffold Laravel app with Inertia + React + TypeScript via `/laravel-new servctl`
- [x] 1.2 Run `/laravel-init` to configure dev tooling (Larastan, Pest, Pint, Rector)
- [x] 1.3 Install and configure shadcn/ui (replace default Breeze/starter kit UI components)
- [x] 1.4 Install Laravel Reverb and Echo for real-time features
- [x] 1.5 Set up base layout matching mockups: 256px sidebar, dark Zinc theme, JetBrains Mono via Google Fonts
    - Sidebar: blue "S" logo, "servctl" in JetBrains Mono, Platform + Settings nav sections, user footer
    - Content area: fluid width, 32/40px padding, Inter for headings
- [x] 1.6 Design and migrate core database schema:
    - `users` (extended with team/org support if needed)
    - `servers` (name, ip, ssh_port, ssh_user, status, os, cpu, ram, disk, type, provider, region)
    - `server_ssh_keys` (public_key, private_key_encrypted, fingerprint)
    - `sites` (server_id, domain, type, php_version, web_root, status)
    - `deployments` (site_id, commit_hash, branch, status, log, deployed_at)
    - `databases` (server_id, name, type, status)
    - `database_users` (database_id, username, password_encrypted)
    - `services` (server_id, name, type, status — nginx, mysql, redis, etc.)
    - `activity_logs` (auditable actions across all resources)
- [x] 1.7 Create Eloquent models with strict mode, factories, and relationships
- [x] 1.8 Verify: `php artisan migrate:fresh` runs clean, `/laravel-lint` passes, `/laravel-test` passes

## Phase 2: Auth & Dashboard

- [x] 2.1 Build Login page matching mockup: centered card, logo, email/password inputs, "Forgot password?" link, blue "Sign In" button, "or" divider, "Continue with GitHub" outline button, sign up link
- [x] 2.2 Build Register page (same layout as login, additional name + confirm password fields)
- [x] 2.3 Build Forgot Password + Email Verification pages (reuse login card layout)
- [x] 2.4 Build Dashboard matching mockup: 4 stats cards (Servers/Sites/Deployments/Uptime), two-column bottom (Servers panel with green dots + CPU/RAM, Recent Deployments panel with status dots + commit hashes)
- [x] 2.5 Verify: user can register, login, see dashboard, logout

## Phase 3: Server Management (Bring Your Own VPS)

- [x] 3.1 Build "Add Server" page matching mockup: breadcrumb, card form with Server Name, IP Address, SSH Port + SSH User (side by side), Provider select, Cancel + "Add Server" buttons
- [x] 3.2 Generate SSH key pair per server (store private key encrypted via `Crypt`, display public key for user to copy)
- [x] 3.3 "Test Connection" action — verify SSH connectivity with the generated key
- [x] 3.4 Server bootstrap action via SSH (queued job):
    - Detect OS (Ubuntu LTS check)
    - Read CPU, RAM, disk, network info
    - Install Docker if not present
    - Install required packages (nginx, certbot, etc.)
    - Save detected specs to `servers` table
- [x] 3.5 Build Server Detail page matching mockup: breadcrumb, server name + green status dot + Reboot/Delete buttons, 3 resource cards (CPU/Memory/Disk with progress bars + color coding), two-column bottom (Server Info key-value panel + Sites on this server list)
- [x] 3.6 Server settings: edit name, SSH port, delete server (with confirmation)
- [x] 3.7 Build Server List page matching mockup: table with columns Status (green/red dot), Name (JetBrains Mono), IP Address, Region, Specs, CPU%, RAM% (amber if >70%)
- [x] 3.8 Verify: full add-server flow works against a test VPS, specs detected correctly

## Phase 4: Site Management

- [x] 4.1 "Create Site" flow — select server, enter domain, choose type (Laravel, Node, static), PHP version
- [x] 4.2 Site provisioning action via SSH:
    - Create directory structure
    - Generate nginx config (reverse proxy to Docker container or direct)
    - Set up SSL via Let's Encrypt (certbot)
    - Create `.env` file template
- [x] 4.3 Site detail page: domain, status, deployment info, environment variables editor
- [x] 4.4 Environment variables management (create, update, delete, bulk edit)
- [x] 4.5 Domain management: add/remove domains, force HTTPS toggle, www redirect
- [x] 4.6 Site settings: PHP version change, web root, delete site
- [x] 4.7 Build Site List page matching mockup: table with Status dot, Domain, Server (mono), Type, Branch (mono), Last Deploy (red text for failed)
- [x] 4.8 Verify: create a Laravel site, access it via domain, SSL works

## Phase 5: Deployment Pipeline

- [x] 5.1 Git repository connection: link GitHub repo (OAuth or deploy key), select branch
- [x] 5.2 Deploy action via SSH:
    - Clone/pull repo into release directory
    - Run build commands (composer install, npm build, migrations)
    - Symlink current release
    - Restart services (php-fpm, queue workers)
    - Zero-downtime atomic deploys using release directories
- [x] 5.3 Build Deploy Log page matching mockup: breadcrumb (Sites > domain > Deploy #N), success/fail badge, info bar (Commit/Branch/Duration/Server in mono), black terminal card with green `$` commands + gray output, "Deploy complete." message
- [x] 5.4 Deploy log streaming via Reverb (real-time typewriter output in terminal card)
- [x] 5.5 Deploy history page: list past deployments, status, commit, duration
- [x] 5.6 Rollback action: revert to previous release symlink
- [x] 5.7 Auto-deploy via GitHub webhook (push to branch triggers deploy)
- [x] 5.8 Deploy settings: deploy script editor, linked files/dirs, pre/post hooks
- [x] 5.9 Verify: push to GitHub triggers deploy, logs stream in real-time, rollback works

## Phase 6: Database Management

- [x] 6.1 "Create Database" flow — select server (data node), name, type (MySQL/PostgreSQL)
- [x] 6.2 Create database + user via SSH commands
- [x] 6.3 Build Database List page matching mockup: table with Name (mono), Type, Server (mono), Size (mono), Linked Site (blue link), Backup action
- [x] 6.4 Database user management: create, reset password, delete
- [x] 6.5 Link database credentials to site environment variables automatically
- [x] 6.6 Backup action: dump database to file, store on server or object storage
- [x] 6.7 Restore action: restore from backup file
- [x] 6.8 Verify: create database, link to site, backup and restore work

## Phase 7: Workers & Schedulers

- [x] 7.1 Queue worker management: add/remove workers per site, configure connection/queue/tries
- [x] 7.2 Worker process control via SSH: start, stop, restart, status
- [x] 7.3 Cron/scheduler management: add cron entries for sites
- [x] 7.4 Worker and scheduler status on site detail page
- [x] 7.5 Verify: queue worker processes jobs, cron entries execute on schedule

## Phase 8: Server Monitoring & Real-time

- [x] 8.1 Periodic server metrics collection via SSH (CPU, RAM, disk, load average)
- [x] 8.2 Broadcast metrics via Reverb to dashboard
- [x] 8.3 Server resource usage charts on server detail page
- [x] 8.4 Service status monitoring (nginx, mysql, redis, docker) with auto-refresh
- [x] 8.5 Alert indicators: disk > 80%, memory > 85%, services down
- [x] 8.6 Verify: metrics update in real-time on dashboard, alerts trigger correctly

## Phase 9: Provider Provisioning (post-BYOV)

- [x] 9.1 Provider credentials management: store API keys for DO, Vultr, Hetzner (encrypted)
- [x] 9.2 "Create Server" flow — select provider, region, plan, server role
- [x] 9.3 DigitalOcean integration: create droplet, wait for ready, bootstrap
- [x] 9.4 Vultr integration: create instance, wait for ready, bootstrap
- [x] 9.5 Hetzner integration: create server, wait for ready, bootstrap
- [x] 9.6 Provider server list: show provider-managed servers with provider metadata
- [x] 9.7 Delete/destroy provider server action (with strong confirmation)
- [x] 9.8 Verify: provision a server on each provider, auto-bootstrap completes

---

## Verification Commands

```bash
/laravel-lint          # Must pass: Pint + PHPStan L9 + Rector
/laravel-test          # Must pass: all Pest tests green with coverage
php artisan migrate:fresh --seed   # Schema valid, seeders run clean
```

## Acceptance Criteria

- [ ] User can register, log in, and access the dashboard
- [ ] User can add an existing Ubuntu VPS via SSH and see its specs
- [ ] User can create a site on a registered server with a domain and SSL
- [ ] User can connect a GitHub repo and deploy with real-time logs
- [ ] User can rollback a deployment to the previous release
- [ ] User can create and manage databases on data nodes
- [ ] User can manage queue workers and cron jobs per site
- [ ] Server metrics display in real-time on the dashboard
- [ ] All lint, test, and security checks pass

## Risks / Unknowns

- **SSH key security**: private keys must be encrypted at rest (use Laravel's `Crypt` facade or a dedicated vault)
- **SSH reliability**: long-running SSH commands may timeout; need async job processing for bootstrap/deploy
- **Docker networking**: container-to-host networking for nginx reverse proxy needs careful setup
- **Let's Encrypt rate limits**: staging certs for development, prod certs for live
- **Provider API rate limits**: queue provider API calls, handle retries gracefully
- **Multi-tenancy isolation**: Docker container resource limits must be enforced strictly
- **Reverb scaling**: single Reverb instance is fine for v1 (20-50 apps), plan for horizontal scaling later

---

## Phase 10: Functional Email System (Postfix + Dovecot + OpenDKIM + rspamd)

### Goal

Make the Email page fully functional — creating a mail domain provisions a real mail server on the VPS (Postfix SMTP + Dovecot IMAP), mailboxes actually work, users can send/receive email from clients like Thunderbird/Apple Mail, spam filtering is available as an opt-in, and webmail (Roundcube) is available as an opt-in.

### Three Modes

Users choose their mail setup complexity at domain creation time:

1. **None** — No mail services installed. The Email page is informational only (DNS records shown for reference). No server resources consumed. User can upgrade to Standard or Full later.
2. **Standard** (default) — Postfix + Dovecot + OpenDKIM only. Lightweight (~50MB RAM). Full send/receive, IMAP client access (Apple Mail, Thunderbird, etc.). No spam filtering.
3. **Full** (opt-in) — adds rspamd (~200MB extra RAM). Spam filtering on inbound mail. User can enable/disable at any time.

Users can switch between modes at any time. Upgrading provisions services; downgrading stops/disables them (does not uninstall, so re-enabling is fast).

Both Standard and Full modes support webmail (Roundcube) as a separate opt-in. None mode has no webmail option.

### Constraints (from findings + security audit)

- Follow existing Action + Job pattern (Action does SSH work, Job dispatches async)
- Use `escapeshellarg()` on all user-supplied values in SSH commands (security audit CWE-78)
- Virtual mailbox setup (not system users) — Dovecot manages storage under `/var/mail/vhosts/`
- DKIM auto-generated, with manual override option
- Mail runs on the same VPS the user registered (no dedicated mail node for v1)
- All existing DB schema (mail_domains, mailboxes, mail_aliases) stays — add columns via new migrations only

### Plan

**Step 10.1: Schema updates**

- [x] 10.1.1 New migration: add to `mail_domains`:
    - `mail_mode` (string, default `'none'`) — `none`, `standard`, or `full` (backed enum)
    - `dkim_private_key_encrypted` (text, nullable) — encrypted DKIM private key
    - `mail_server_provisioned` (boolean, default false) — tracks if Postfix+Dovecot installed on this server
    - `webmail_enabled` (boolean, default false) — Roundcube opt-in
    - `spam_filtering_enabled` (boolean, default false) — rspamd opt-in
    - `provisioning_log` (text, nullable) — log output for provisioning progress
- [x] 10.1.1b Create `app/Enums/MailMode.php` — backed string enum: `None`, `Standard`, `Full`
- [x] 10.1.2 Update MailDomain model: add new fields to fillable/casts, add `dkim_private_key_encrypted` to $hidden
- [x] 10.1.3 Run `php artisan migrate` — verify clean

**Step 10.2: DKIM key generation action**

- [x] 10.2.1 Create `app/Actions/GenerateDkimKeyPair.php` — generates 2048-bit RSA key pair using phpseclib3, returns DTO with private key (encrypted) + public key (DNS TXT record value)
- [x] 10.2.2 Wire into `storeDomain()` in MailController — auto-generate DKIM on domain creation, store private key encrypted + public key in `dkim_key`
- [x] 10.2.3 Add "Regenerate DKIM" endpoint to allow manual override

**Step 10.3: Mail server provisioning job (Standard mode — Postfix + Dovecot + OpenDKIM)**

- [x] 10.3.1 Create `app/Actions/ProvisionMailServer.php` — idempotent SSH action that installs on the VPS:
    - Postfix (SMTP, virtual mailbox config, SASL auth via Dovecot)
    - Dovecot (IMAP, LMTP delivery, virtual users via passwd-file)
    - OpenDKIM (signing daemon, milter integration with Postfix)
    - Firewall: open ports 25, 587, 465, 993 via UFW
    - **Does NOT install rspamd** — that's a separate opt-in step
- [x] 10.3.2 Create `app/Jobs/ProvisionMailServerJob.php` — queued job dispatching the action
- [x] 10.3.3 Wire: when a mail domain is created with mode `standard` or `full`, dispatch `ProvisionMailServerJob` (skip if mode is `none` or `mail_server_provisioned` already true on that server)
- [x] 10.3.4 On success: set `mail_server_provisioned = true`, update domain status to `active`

**Step 10.4: Virtual domain configuration action**

- [x] 10.4.1 Create `app/Actions/ConfigureMailDomain.php` — SSH action that:
    - Adds domain to Postfix `virtual_mailbox_domains`
    - Creates `/var/mail/vhosts/{domain}/` directory
    - Deploys DKIM signing key for this domain
    - Reloads Postfix + OpenDKIM
- [x] 10.4.2 Called after mail server is provisioned (chained from ProvisionMailServerJob)

**Step 10.5: Mailbox provisioning action**

- [x] 10.5.1 Create `app/Actions/ProvisionMailbox.php` — SSH action that:
    - Adds entry to Dovecot virtual users passwd file (`/etc/dovecot/users`)
    - Adds entry to Postfix virtual mailbox map
    - Creates maildir at `/var/mail/vhosts/{domain}/{user}/`
    - Sets quota via Dovecot quota plugin
    - Runs `postmap` to rebuild hash maps
- [x] 10.5.2 Wire into `storeMailbox()` — dispatch after DB save
- [x] 10.5.3 Update mailbox status: `provisioning` → `active` on success, `failed` on error

**Step 10.6: Mail alias provisioning action**

- [x] 10.6.1 Create `app/Actions/ProvisionMailAlias.php` — SSH action that:
    - Adds entry to Postfix `virtual_alias_maps`
    - Runs `postmap` to rebuild
- [x] 10.6.2 Wire into `storeAlias()` — dispatch after DB save

**Step 10.7: Removal actions**

- [x] 10.7.1 Create `app/Actions/RemoveMailbox.php` — removes user from Dovecot passwd + Postfix maps, optionally deletes maildir
- [x] 10.7.2 Create `app/Actions/RemoveMailAlias.php` — removes entry from Postfix virtual alias map
- [x] 10.7.3 Create `app/Actions/RemoveMailDomain.php` — removes domain from Postfix virtual domains, removes DKIM key, cleans up Dovecot config
- [x] 10.7.4 Wire into existing `destroyMailbox()`, `destroyAlias()`, `destroyDomain()` in MailController

**Step 10.8: TLS certificates for mail**

- [x] 10.8.1 Create `app/Actions/RequestMailCertificate.php` — runs certbot for `mail.{domain}` using standalone or nginx plugin
- [x] 10.8.2 Configure Postfix + Dovecot to use the Let's Encrypt cert
- [x] 10.8.3 Wire: request cert after DNS is verified and domain is provisioned

**Step 10.9: Spam filtering (rspamd) — opt-in**

- [x] 10.9.1 Create `app/Actions/EnableSpamFiltering.php` — SSH action that:
    - Installs rspamd (`apt-get install rspamd`)
    - Configures rspamd as Postfix milter (adds `smtpd_milters` entry)
    - Enables rspamd service
    - Reloads Postfix
- [x] 10.9.2 Create `app/Actions/DisableSpamFiltering.php` — SSH action that:
    - Removes rspamd milter from Postfix config
    - Stops and disables rspamd service
    - Reloads Postfix
    - (Does NOT uninstall — just disables, so re-enabling is fast)
- [x] 10.9.3 Add controller endpoints: `POST /mail/domains/{mailDomain}/spam-filtering/toggle`
- [x] 10.9.4 Wire: toggle `spam_filtering_enabled` on MailDomain

**Step 10.10: Webmail (Roundcube) — opt-in**

- [x] 10.10.1 Create `app/Actions/EnableWebmail.php` — SSH action that:
    - Installs Roundcube (apt or from release tarball)
    - Configures nginx vhost at `mail.{domain}` (or `webmail.{domain}`)
    - Configures Roundcube to connect to local Dovecot IMAP + Postfix SMTP
    - Requests SSL cert for webmail subdomain
- [x] 10.10.2 Create `app/Actions/DisableWebmail.php` — removes nginx vhost + Roundcube config
- [x] 10.10.3 Add controller endpoints: `POST /mail/domains/{mailDomain}/webmail/enable` and `DELETE .../webmail/disable`
- [x] 10.10.4 Wire: toggle `webmail_enabled` on MailDomain

**Step 10.11: UI updates**

- [x] 10.11.1 Create domain page: add **Mail Mode** radio/select with 3 options:
    - **None** — "No mail services. DNS records shown for reference only." (no RAM usage)
    - **Standard** — "Send & receive email. Connect via Apple Mail, Thunderbird, etc." (~50MB RAM)
    - **Full** — "Standard + spam filtering via rspamd." (~250MB RAM)
    - Default selection: None
- [x] 10.11.2 Show domain page: add provisioning status indicator (pending/provisioning/active/failed)
- [x] 10.11.2b Show domain page: add "Mail Mode" card — shows current mode with option to switch. Upgrading triggers provisioning; downgrading disables services. Show warning when switching modes.
- [x] 10.11.3 Show DKIM key in DNS config section (already partially done — ensure it shows after auto-generation)
- [x] 10.11.4 Add A record for `mail.{domain}` to DNS instructions
- [x] 10.11.5 Add "Client Connection Info" card: IMAP server (`mail.{domain}:993`), SMTP server (`mail.{domain}:587`), username (full email), encryption (STARTTLS/SSL)
- [x] 10.11.6 Add "Spam Filtering" toggle card — shows status, enable/disable button, RAM usage note
- [x] 10.11.7 Add "Webmail" toggle card — shows status, enable/disable button, link to `https://mail.{domain}` when enabled
- [x] 10.11.8 Add "Regenerate DKIM" button with confirmation
- [x] 10.11.9 Show mailbox status (provisioning/active/failed) with appropriate badge colors
- [x] 10.11.10 Disable mailbox/alias creation until domain status is `active`

**Step 10.12: Lint + Test + Security**

- [x] 10.12.1 Run `/laravel-lint` — fix all issues
- [x] 10.12.2 Write Pest tests: DKIM generation, mail domain provisioning (mock SSH), mailbox CRUD with provisioning, alias CRUD, spam filtering toggle, webmail toggle, DNS verification with DKIM
- [x] 10.12.3 Run `/laravel-test` — all green (88 tests, 421 assertions)
- [x] 10.12.4 Run `/security-check` on all changed files — 3 passes: 17 found → fixed, 9 found → fixed, 0 remaining

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All tests green
php artisan migrate    # New migration applies cleanly
```

### Acceptance Criteria

- [ ] User can create a mail domain in **None** mode — no services provisioned, only DNS records shown
- [ ] User can create a mail domain in **Standard** mode — Postfix + Dovecot + OpenDKIM provisioned
- [ ] User can create a mail domain in **Full** mode — Standard + rspamd provisioned
- [ ] User can switch between modes at any time (upgrade provisions, downgrade disables)
- [ ] Adding a mail domain (Standard/Full) auto-generates DKIM keys and shows them in DNS config
- [ ] Creating a mailbox provisions it on the server — user can connect via Apple Mail / Thunderbird
- [ ] Creating an alias configures Postfix virtual forwarding
- [ ] TLS certs are requested for mail.{domain} after DNS verification
- [ ] Webmail (Roundcube) can be enabled per domain (Standard/Full only)
- [ ] Deleting domain/mailbox/alias cleans up server-side configs
- [ ] UI shows mail mode selector, provisioning status, connection info, and opt-in toggles
- [ ] Mailbox/alias creation disabled when mode is None
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- **Port 25 blocking**: Many VPS providers block outbound port 25 by default (anti-spam). Users may need to request unblock from their provider. We should detect this and show a warning.
- **Reverse DNS (rDNS)**: For mail deliverability, the server IP needs rDNS set to `mail.{domain}`. This is provider-dependent and we can only instruct the user.
- **IP reputation**: New IPs have no mail reputation — emails may land in spam initially. Consider adding a deliverability tips section.
- **Certbot for mail subdomain**: Requires `mail.{domain}` DNS A record pointing to server. Added to DNS instructions in step 10.11.4.

---

## Phase 11: Production Hardening (Security, Errors, Loading, Mobile)

### Goal

Fix remaining security vulnerabilities, add custom error pages, improve loading feedback, and make tables mobile-responsive.

### Plan

**Step 11.1: Security — Fix SSH key injection (HIGH)**

- [x] 11.1.1 `ServerController:58` — wrapped public key with `escapeshellarg()`

**Step 11.2: Security — Fix supervisor config path traversal (MEDIUM)**

- [x] 11.2.1 `DeploySite:355-360` — wrapped file paths and supervisorctl args with `escapeshellarg()`

**Step 11.3: Custom error pages (404, 500, 403)**

- [x] 11.3.1 Created `resources/js/pages/errors/error.tsx` — 404/403/500/503, dark theme, "Go to Dashboard" link
- [x] 11.3.2 Registered in `bootstrap/app.php` via `$exceptions->respond()` for Inertia rendering
- [x] 11.3.3 Vite build + tests pass

**Step 11.4: Loading spinners on submit buttons**

- [x] 11.4.1 Created `resources/js/components/loading-button.tsx` — wraps Button with Loader2 spinner
- [x] 11.4.2 Replaced buttons in 7 pages: servers/create, projects/create, sites/create, databases/create, mail/create-domain, mail/show-domain (mailbox + alias), auth/login

**Step 11.5: Mobile-responsive tables**

- [x] 11.5.1 Already handled — shadcn Table component has `overflow-x-auto` + `whitespace-nowrap` built in
- [x] 11.5.2 No changes needed

**Step 11.6: Lint + Test**

- [x] 11.6.1 Pint pass, Vite build success
- [x] 11.6.2 88 tests pass (421 assertions)
- [ ] 11.6.3 Run `/security-check` on changed files

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All tests green
```

### Acceptance Criteria

- [ ] No command injection in SSH key handling or supervisor config paths
- [ ] 404/500/403 show custom branded error pages matching dark theme
- [ ] Submit buttons show spinner + text during form submission
- [ ] Data tables scroll horizontally on mobile without page overflow
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- None — all items are well-scoped with clear fixes

---

## Phase 12: Fix Security Settings Page Navigation

### Goal

Remove the `password.confirm` middleware from `SecurityController` so the Security settings page loads inline within `SettingsLayout` — matching the Profile and Appearance pages — instead of redirecting to Fortify's standalone "Confirm your password" page.

### Plan

- [x] 12.1 Remove `HasMiddleware` interface and `middleware()` method from `SecurityController.php`
- [x] 12.2 Remove unused `Middleware` and `Features` imports from `SecurityController.php`
- [x] 12.3 Verify: navigate to `/settings/security` — page loads within SettingsLayout with sidebar visible
- [x] 12.4 Verify: password change form still validates current password correctly
- [x] 12.5 Verify: 2FA enable/disable still works
- [x] 12.6 Run `/laravel-lint` — must pass clean
- [x] 12.7 Run `/laravel-test` — all tests must pass

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All Pest tests green
```

### Acceptance Criteria

- [ ] Clicking "Security" in settings sidebar loads the Security page inline (sidebar visible, no redirect)
- [ ] Password update still requires current password (validated by `PasswordUpdateRequest`)
- [ ] 2FA management still works (enable, disable, recovery codes)
- [ ] All lint and test checks pass

### Risks / Unknowns

- None — single-file change, well-understood behavior

---

## Phase 13: Seamless Database Experience

### Goal

Make database creation and site linking a one-step operation. Auto-generate credentials, show them clearly with copy buttons, and write framework-aware env vars (Laravel format + `DATABASE_URL` for Node/Nuxt/Next).

### Constraints (from lessons + findings)

- Follow existing Action + Job pattern
- Use `escapeshellarg()` on all user-supplied values in SSH commands
- Encrypted credentials at rest via `Crypt` facade
- Authorization via policies — never inline checks
- No over-engineering — keep the simple manual flows working alongside the new streamlined ones

### Plan

**Step 13.1: Schema — Track linked site on database**

- [x] 13.1.1 New migration: add `linked_site_id` (nullable FK → sites, nullOnDelete) to `databases` table
- [x] 13.1.2 Update Database model: add `linked_site_id` to fillable, add `linkedSite()` belongsTo relationship
- [x] 13.1.3 Update Site model: add `linkedDatabase()` hasOne relationship (where `linked_site_id = site.id`)
- [x] 13.1.4 Run `php artisan migrate` — verify clean

**Step 13.2: Auto-create database user on database creation**

- [x] 13.2.1 Create `app/Actions/CreateDatabaseUser.php` — extracts SSH user creation logic from `DatabaseController::storeUser()`:
    - Accepts Database, username, password
    - Runs SSH CREATE USER + GRANT ALL (MySQL or PostgreSQL)
    - Creates DatabaseUser record with encrypted password
    - Returns the DatabaseUser
- [x] 13.2.2 Update `CreateDatabaseJob::handle()` — after creating the database, call `CreateDatabaseUser` with auto-generated credentials:
    - Username: `{dbname}_user`
    - Password: `Str::random(32)`
- [x] 13.2.3 Update `DatabaseController::storeUser()` — delegate to the new `CreateDatabaseUser` action (DRY)

**Step 13.3: Framework-aware env var linking**

- [x] 13.3.1 Create `app/Actions/LinkDatabaseToSite.php`:
    - Accepts Database, Site, DatabaseUser
    - Sets `database.linked_site_id = site.id`
    - Determines site type and writes env vars:
        - **Laravel/Laravel-Echo:** `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
        - **Node/Nuxt/Next:** `DATABASE_URL` (connection string format: `mysql://user:pass@host:port/db`)
        - **All types:** writes BOTH formats so users have flexibility
    - Returns the connection info array
- [x] 13.3.2 Create `app/Actions/UnlinkDatabaseFromSite.php`:
    - Clears `database.linked_site_id`
    - Removes DB-related env vars from the site (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DATABASE_URL`)
- [x] 13.3.3 Update `DatabaseController::linkSite()` — delegate to `LinkDatabaseToSite` action
- [x] 13.3.4 Add `DatabaseController::unlinkSite()` — calls `UnlinkDatabaseFromSite` action

**Step 13.4: Backend — Connection info on database show**

- [x] 13.4.1 Update `DatabaseController::show()` — pass connection info to frontend:
    - Host (server IP), port (3306/5432), database name, username
    - Decrypted password (for reveal button)
    - Connection string (`mysql://user:pass@host:port/db`)
    - Laravel `.env` block (pre-formatted)
    - `DATABASE_URL` one-liner
    - Linked site (if any)

**Step 13.5: Backend — Create database from site detail**

- [x] 13.5.1 Add `SiteController::createDatabase()` method:
    - Accepts: database name, type (mysql/postgresql)
    - Creates Database record (project-scoped, on site's server)
    - Dispatches `CreateDatabaseJob` (which auto-creates user per step 13.2)
    - After job: calls `LinkDatabaseToSite` to auto-link
    - Returns connection info
- [x] 13.5.2 Add route: `POST /projects/{project}/sites/{site}/database`

**Step 13.6: Backend — Optional database on site creation**

- [x] 13.6.1 Update `StoreSiteRequest` — add optional fields: `create_database` (boolean), `database_name` (string), `database_type` (mysql/postgresql)
- [x] 13.6.2 Update `SiteController::store()` — if `create_database` is true:
    - Create Database record
    - Use Laravel job chaining: `Bus::chain([new CreateDatabaseJob($db), new LinkDatabaseToSiteJob($db, $site)])->dispatch()`
    - `CreateDatabaseJob` creates the DB + auto-generates user (step 13.2)
    - `LinkDatabaseToSiteJob` runs after DB is ready, calls `LinkDatabaseToSite` action
- [x] 13.6.3 Create `app/Jobs/LinkDatabaseToSiteJob.php` — queued job that:
    - Fetches the first DatabaseUser from the database
    - Calls `LinkDatabaseToSite` action to write env vars + set linked_site_id
    - Only runs after `CreateDatabaseJob` succeeds (chain guarantees this)

**Step 13.7: Routes**

- [x] 13.7.1 Add route: `DELETE /projects/{project}/databases/{database}/unlink-site`
- [x] 13.7.2 Add route: `POST /projects/{project}/sites/{site}/database`

**Step 13.8: Frontend — Database show page (Connection Details card)**

- [x] 13.8.1 Add "Connection Details" card to `databases/show.tsx`:
    - Host, Port, Database, Username — visible with copy buttons
    - Password — masked by default, reveal toggle + copy button
    - Connection String — visible with copy button
- [x] 13.8.2 Add "Quick Connect" tabs: Laravel `.env` block, Node `DATABASE_URL`, Raw table
- [x] 13.8.3 Show linked site badge with unlink button
- [x] 13.8.4 Update database list (`databases/index.tsx`) — populate Linked Site column using `linkedSite` relationship

**Step 13.9: Frontend — Database create page (Link to Site option)**

- [x] 13.9.1 Add optional "Link to Site" dropdown to `databases/create.tsx`
- [x] 13.9.2 Pass `site_id` in the store request when selected

**Step 13.10: Frontend — Site detail page (Database card)**

- [x] 13.10.1 Add "Database" card to `sites/show.tsx`:
    - **No database linked:** "Add Database" button → dialog with name (pre-filled from domain slug), type selector
    - **Database linked:** Connection Details (host, port, db, user, password reveal/copy, connection string), link to database detail page, unlink button
- [x] 13.10.2 Update `SiteController::show()` — pass `linkedDatabase` with connection info

**Step 13.11: Frontend — Site create page (optional database toggle)**

- [x] 13.11.1 Add collapsible "Database" section to `sites/create.tsx`:
    - Switch toggle: "Create a database for this site"
    - When enabled: database name (pre-filled from domain slug, e.g., `myapp_prod`), type dropdown (MySQL/PostgreSQL)
- [x] 13.11.2 Pass `create_database`, `database_name`, `database_type` in the store request

**Step 13.12: Lint + Test + Security**

- [ ] 13.12.1 Run `/laravel-lint` — fix all issues
- [ ] 13.12.2 Write Pest tests:
    - Database creation auto-generates user
    - `LinkDatabaseToSite` writes correct env vars for Laravel site
    - `LinkDatabaseToSite` writes `DATABASE_URL` for Node/Nuxt site
    - `UnlinkDatabaseFromSite` removes env vars
    - Create database from site detail page
    - Site creation with `create_database` toggle
    - Connection info returned on database show
- [ ] 13.12.3 Run `/laravel-test` — all green
- [ ] 13.12.4 Run `/security-check` — 0 issues

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All Pest tests green
php artisan migrate    # New migration applies cleanly
```

### Acceptance Criteria

- [ ] Creating a database auto-generates a `{dbname}_user` with random password
- [ ] Database show page displays Connection Details card with host, port, db, user, password (reveal/copy), connection string
- [ ] "Quick Connect" tabs show Laravel `.env` block and Node `DATABASE_URL`
- [ ] Linking a database to a Laravel site writes 6 env vars (DB_CONNECTION, etc.)
- [ ] Linking a database to a Node/Nuxt site writes `DATABASE_URL` connection string
- [ ] Both formats written regardless of site type
- [ ] Site detail page shows linked database with connection info, or "Add Database" button
- [ ] "Add Database" from site detail creates DB + user + links env vars in one step
- [ ] Site creation form has optional "Create a database" toggle
- [ ] Database list page shows linked site name
- [ ] Unlinking a database removes env vars from the site
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- **Job chaining for site creation + DB creation:** Using `Bus::chain()` — `CreateDatabaseJob` runs first, then `LinkDatabaseToSiteJob` writes env vars only after DB + user are ready. If the chain fails midway, the database exists but isn't linked — user can retry linking manually from the site detail page.
- **Auto-generated username uniqueness:** `{dbname}_user` could collide if a user creates the same DB name on different servers. This is fine — MySQL/PostgreSQL users are per-server, not global.

---

## Phase 14: Comprehensive Activity Logging

### Goal

Expand activity logging from 7 actions to full coverage of all user-facing operations using a model observer for CRUD + manual logging for custom actions. Add pagination and resource/action type filtering to the activity page.

### Constraints (from lessons + findings)

- Write tests during implementation (lesson: never defer tests)
- Follow existing Action pattern — `LogActivity::log()` stays as the core logging method
- Observer must handle missing auth context (queued jobs) — accept optional `$userId`
- Remove existing manual `LogActivity::log()` CRUD calls to avoid duplicates once observer handles them
- No over-engineering — trait + observer, not a full event-sourcing system

### Plan

**Step 14.1: `LogsActivity` trait + `ActivityLogObserver`**

- [x] 14.1.1 Create `app/Concerns/LogsActivity.php` trait:
    - Requires `activityProperties(): array` method on model (returns loggable attributes)
    - Optional `activityAction(): string` override (default: snake_case model name)
    - The trait registers the observer via `booted()` static method
- [x] 14.1.2 Create `app/Observers/ActivityLogObserver.php`:
    - Handles `created`, `updated`, `deleted` events
    - Derives action key: `{model_snake}.created`, `{model_snake}.updated`, `{model_snake}.deleted`
    - Calls `LogActivity::log()` with action, subject model, and `activityProperties()` result
    - Skips logging if `Auth::id()` is null (queued jobs without user context)
    - Skips `updated` if no dirty attributes changed (prevents noise)
- [x] 14.1.3 Write Pest tests for observer: created/updated/deleted events log correctly, skips when no auth

**Step 14.2: Update `LogActivity` action for job context**

- [x] 14.2.1 Update `app/Actions/LogActivity.php`:
    - Add optional `?int $userId = null` parameter to `log()` method
    - Use `$userId ?? Auth::id()` — allows jobs to pass the initiating user
    - Return null if neither is available
- [x] 14.2.2 Write Pest test: LogActivity with explicit userId

**Step 14.3: Add `LogsActivity` trait to all models**

- [x] 14.3.1 Add trait + `activityProperties()` to: `Project`, `Server`, `Site`, `Deployment`
- [x] 14.3.2 Add trait + `activityProperties()` to: `Database`, `DatabaseUser`, `DatabaseBackup`
- [x] 14.3.3 Add trait + `activityProperties()` to: `MailDomain`, `Mailbox`, `MailAlias`
- [x] 14.3.4 Add trait + `activityProperties()` to: `SourceProvider`, `ProviderCredential`
- [x] 14.3.5 Add trait + `activityProperties()` to: `EnvironmentVariable`, `SiteDomain`, `Service`
- [x] 14.3.6 Write Pest tests: verify each model's trait integration creates activity logs

**Step 14.4: Remove duplicate manual CRUD logging**

- [x] 14.4.1 Remove `LogActivity::log('project.created', ...)` and `LogActivity::log('project.deleted', ...)` from `ProjectController`
- [x] 14.4.2 Remove `LogActivity::log('server.created', ...)` and `LogActivity::log('server.deleted', ...)` from `ServerController`
- [x] 14.4.3 Remove `LogActivity::log('site.created', ...)` from `SiteController`
- [x] 14.4.4 Keep `LogActivity::log('site.deployed', ...)` and `LogActivity::log('site.rollback', ...)` in `DeployController` (custom actions, not CRUD)
- [x] 14.4.5 Remove `use App\Actions\LogActivity` imports where no longer needed

**Step 14.5: Add manual logging for custom (non-CRUD) actions**

- [x] 14.5.1 `ServerController`: add logging for `connection_tested`, `bootstrap_started`
- [x] 14.5.2 `SiteController`: add logging for `ssl_requested`, `provisioned`
- [x] 14.5.3 `DatabaseController`: add logging for `backup_started`, `restore_started`, `linked_to_site`, `unlinked_from_site`
- [x] 14.5.4 `DatabaseController`: add logging for `password_reset` (on DatabaseUser)
- [x] 14.5.5 `MailController`: add logging for `dns_verified`, `dkim_regenerated`, `mode_changed`, `spam_filtering_toggled`, `webmail_toggled`
- [x] 14.5.6 `SourceProviderController`: add logging for `connected`
- [x] 14.5.7 Write Pest tests for each custom action log

**Step 14.6: Backend — Pagination + filtering on ActivityController**

- [x] 14.6.1 Update `ActivityController::index()`:
    - Replace `->limit(50)->get()` with `->paginate(25)`
    - Accept `subject_type` query param — filter by morph class (map snake_case to FQCN)
    - Accept `action` query param — filter by action string (e.g., `created`, `deleted`, `deployed`)
    - Pass available filter options to frontend (resource types, action types)
- [x] 14.6.2 Write Pest tests: pagination returns correct structure, filters narrow results

**Step 14.7: Frontend — Activity page with filters + pagination**

- [x] 14.7.1 Update `activity/index.tsx`:
    - Add filter toolbar above card: Resource type `<Select>` + Action type `<Select>` + "Clear filters" button
    - Filters use `router.get()` with query params (`preserveState: true`)
    - Clear filters resets both selects and navigates without query params
- [x] 14.7.2 Update activity card:
    - Show total count badge in CardHeader
    - Add pagination controls at bottom: Previous/Next buttons + "Page X of Y" text
    - Use Inertia pagination links from backend response
    - Disable Previous on first page, Next on last page
- [x] 14.7.3 Extend `actionConfig` map with all new action types:
    - Database: created, deleted, updated, backup_started, restore_started, linked_to_site, unlinked_from_site
    - Database user: created, deleted, password_reset
    - Mail domain: created, deleted, updated, dns_verified, dkim_regenerated, mode_changed, spam_filtering_toggled, webmail_toggled
    - Mailbox: created, deleted
    - Mail alias: created, deleted
    - Provider: created, deleted
    - Source provider: connected, deleted
    - Environment variable: created, updated, deleted
    - Site domain: created, deleted
    - Service: updated
    - Database backup: created, deleted
    - Deployment: created
    - Server: connection_tested, bootstrap_started, updated
    - Site: deleted, updated, ssl_requested, provisioned
- [x] 14.7.4 Update `ActivityEntry` type to accept paginated response structure
- [x] 14.7.5 Handle empty state when filters return no results: "No activity matches your filters." + Clear filters link

**Step 14.8: Lint + Test + Security**

- [x] 14.8.1 Run `/laravel-lint` — fix all issues
- [x] 14.8.2 Run `/laravel-test` — all green with 100% coverage on new code
- [x] 14.8.3 Run `/security-check` — 0 issues

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All Pest tests green
php artisan migrate    # No new migrations needed (activity_logs schema unchanged)
```

### Acceptance Criteria

- [ ] Creating/updating/deleting any model with `LogsActivity` trait auto-logs to activity_logs
- [ ] Observer skips logging when no authenticated user (queued jobs without context)
- [ ] Observer skips `updated` events when no attributes actually changed
- [ ] Custom actions (deploy, rollback, backup, etc.) logged with semantic action names
- [ ] No duplicate logs — manual CRUD calls removed from controllers where observer handles them
- [ ] Activity page paginates at 25 per page with Previous/Next controls
- [ ] Resource type filter narrows results (e.g., show only Database activities)
- [ ] Action type filter narrows results (e.g., show only "created" events)
- [ ] Both filters combinable (e.g., Database + created)
- [ ] Clear filters resets to unfiltered view
- [ ] All 40+ action types have icons and labels in the frontend config
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- **Observer + queued jobs**: Jobs run without auth context. CRUD operations triggered by jobs (e.g., `CreateDatabaseJob` creates a `DatabaseUser`) won't be logged by the observer since `Auth::id()` is null. This is acceptable — the initiating action (e.g., database creation) is already logged by the controller. If needed later, jobs can pass `$userId` to `LogActivity::log()` directly.
- **High-frequency models**: `EnvironmentVariable` and `Service` may generate many `updated` events. The dirty-attribute check in the observer mitigates this, but monitor for noise.
- **Existing tests**: Removing manual `LogActivity::log()` calls from controllers may break existing tests that assert on those calls. Update affected tests to verify observer-based logging instead.

---

## Phase 15: Preset-Based Worker Configuration

### Goal

Add configurable worker settings with preset-based UX: Laravel sites get a structured form (connection, queue, tries, timeout, sleep), Node sites get a generic command field running under pm2, static sites hide the section entirely. Scheduler hidden for Node sites.

### Constraints (from lessons + findings)

- Write tests during implementation (lesson: never defer tests)
- Follow existing Action pattern — `ManageWorker` and `ManageScheduler` stay as the core actions
- Use `escapeshellarg()` on all user-supplied values in SSH commands
- Node command must be validated for basic safety (no `&&`, `;`, `|` — prevent command chaining)
- Match existing site detail page card pattern (shadcn dark theme)

### Plan

**Step 15.1: Schema — Add worker settings columns**

- [x] 15.1.1 New migration: add to `sites` table:
    - `worker_timeout` (integer, nullable, default 90) — job timeout in seconds
    - `worker_sleep` (integer, nullable, default 3) — seconds between polls
    - `worker_command` (string, nullable) — raw command for Node sites
- [x] 15.1.2 Update Site model: add new fields to `$fillable` and `$casts`
- [x] 15.1.3 Run `php artisan migrate` — verify clean

**Step 15.2: Backend — Update ManageWorker for two-track support**

- [x] 15.2.1 Update `ManageWorker::start()`:
    - Laravel: build command with `--timeout={timeout} --sleep={sleep}` flags (in addition to existing `--queue` and `--tries`)
    - Node: run `worker_command` under pm2 (`pm2 start "{command}" --name "{domain}-worker" --cwd "{directory}"`)
    - Validate site type before executing
- [x] 15.2.2 Update `ManageWorker::stop()`:
    - Laravel: keep existing `pkill` behavior
    - Node: use `pm2 delete "{domain}-worker"` instead of pkill
- [x] 15.2.3 Update `ManageWorker::status()`:
    - Laravel: keep existing `pgrep` behavior
    - Node: use `pm2 show "{domain}-worker"` to check if process exists
- [x] 15.2.4 Write Pest tests for ManageWorker: Laravel start with timeout/sleep, Node start with pm2, Node stop with pm2 delete, status check for both types

**Step 15.3: Backend — Worker settings endpoint**

- [x] 15.3.1 Add `SiteController::updateWorkerSettings()` method:
    - Accepts PUT request with worker config fields
    - Laravel sites: validate connection (in:redis,database,sqs,beanstalkd), queue (regex), tries (min:1), timeout (min:0), sleep (min:0)
    - Node sites: validate command (required, no shell metacharacters: `&&`, `||`, `;`, `|`, `` ` ``), directory (string)
    - Updates site model, returns flash message
    - Worker must be stopped before settings can be changed (abort if `worker_enabled`)
- [x] 15.3.2 Add route: `PUT /projects/{project}/sites/{site}/worker/settings`
- [x] 15.3.3 Write Pest tests: save Laravel settings, save Node settings, reject while running, reject invalid Node command

**Step 15.4: Backend — Update SiteController::show()**

- [x] 15.4.1 Pass `worker_timeout`, `worker_sleep`, `worker_command` to frontend (already in model, just ensure they're in the Inertia response)

**Step 15.5: Frontend — Workers & Schedulers card redesign**

- [x] 15.5.1 Update `Site` TypeScript type: add `worker_timeout: number`, `worker_sleep: number`, `worker_command: string | null`
- [x] 15.5.2 Add worker settings form using `useForm`:
    - **Laravel/Laravel-Echo:** 2-column row (Connection Select + Queue Input), 3-column row (Tries + Timeout + Sleep number inputs), command preview block (`bg-zinc-950 font-mono text-xs`), Save Settings button
    - **Node/Next/Nuxt:** full-width Command Input (font-mono), full-width Directory Input (font-mono, pre-filled with deploy path), pm2 info note, Save Settings button
    - Form PUT to `${p}/worker/settings`
    - All fields disabled when `site.worker_enabled === true` with note "Stop the worker to edit settings"
- [x] 15.5.3 Conditional rendering:
    - `site.type === 'static'` → hide entire Workers & Schedulers card
    - `isLaravel` (laravel/laravel-echo) → show Laravel form + scheduler section
    - `isNode` (nextjs/nuxtjs/nodejs) → show Node form, hide scheduler section
- [x] 15.5.4 Update worker header: Laravel shows "Queue Worker", Node shows "Background Worker"
- [x] 15.5.5 Update worker subtitle: Laravel shows assembled command preview, Node shows the raw command

**Step 15.6: Lint + Test + Security**

- [x] 15.6.1 Run `/laravel-lint` — fix all issues, loop until clean
- [x] 15.6.2 Run `/laravel-test` — all green with 100% coverage on new code
- [x] 15.6.3 Run `/security-check` — 0 issues

### Verification Commands

```bash
/laravel-lint          # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test          # All Pest tests green
php artisan migrate    # New migration applies cleanly
```

### Acceptance Criteria

- [ ] Laravel sites show structured form with Connection, Queue, Tries, Timeout, Sleep fields
- [ ] Node sites show Command and Directory text inputs
- [ ] Static sites hide the Workers & Schedulers card entirely
- [ ] Scheduler section hidden for Node sites
- [ ] Laravel worker command includes `--timeout` and `--sleep` flags
- [ ] Node worker runs under pm2 with auto-restart
- [ ] Node worker stops via `pm2 delete` (not pkill)
- [ ] Worker settings saved via PUT endpoint
- [ ] Settings form disabled when worker is running
- [ ] Command preview updates live as Laravel fields change
- [ ] Node command rejects shell metacharacters (`&&`, `;`, `|`)
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- **pm2 availability on Node sites:** pm2 is installed during Node site deployment (`DeploySite.php`). If a site hasn't been deployed yet, pm2 may not be available. The start action should check and fail gracefully with a flash message.
- **nohup fragility for Laravel:** Worker runs via nohup — no auto-restart on crash. Acceptable for v1. Supervisor is a v2 upgrade path.

---

## Phase 16: One-Click App Templates

### Goal

Add three deployment sources (Template Gallery, GitHub Repo, ZIP Upload) that converge into a Deployment Plan screen with smart dependency scanning, a blocking pre-deploy checklist, and 3-layer error handling with actionable fix suggestions — making deployment accessible to non-technical users.

### Constraints (from lessons + findings + design)

- Write tests alongside implementation (lesson: never defer tests)
- TDD: write failing tests first (step 8), then implement to make them pass (step 9)
- Config-based templates (PHP classes, not DB records) — version-controlled and testable
- ProjectScanner is framework-agnostic — same logic for all 3 sources
- Pre-deploy checklist is BLOCKING — deploy button disabled until all items resolved
- Every error: what happened → why → how to fix it
- Existing site creation flow preserved (link to "advanced setup")
- Use `escapeshellarg()` on all user-supplied values in SSH commands
- ZIP upload max 500MB, `.zip` only
- WordPress: download from wordpress.org, generate wp-config.php, no WP-CLI
- Match existing shadcn dark theme, card patterns, and form conventions
- No new npm dependencies — use existing shadcn, lucide, Inertia components

### Plan

**Step 16.1: Schema — Add source tracking + diagnostics columns**

- [x] 16.1.1 New migration: add to `sites` table:
    - `source_type` (string, nullable) — enum: `template`, `github`, `zip`
    - `template_slug` (string, nullable) — which template was used (e.g., `wordpress`, `laravel`)
- [x] 16.1.2 Same migration: add to `deployments` table:
    - `diagnostics` (JSON, nullable) — stores diagnostic results for failed deploys
- [x] 16.1.3 Update Site model: add `source_type`, `template_slug` to `$fillable`
- [x] 16.1.4 Update Deployment model: add `diagnostics` to `$fillable` and cast as `array`
- [x] 16.1.5 Add `wordpress` to site type validation (update `StoreSiteRequest` to accept `wordpress` in the `type` `in:` rule)
- [x] 16.1.6 Run `php artisan migrate` — verify clean

**Step 16.2: DTOs — DeploymentPlan + DiagnosticResult**

- [x] 16.2.1 Create `app/DTOs/DeploymentPlan.php` — readonly class with:
    - `framework` (string|null) — detected framework name
    - `siteType` (string) — mapped site type (laravel, nextjs, etc.)
    - `runtimeRequirements` (array) — [{type, version, installed}]
    - `extensionRequirements` (array) — [{name, installed}]
    - `serviceRequirements` (array) — [{type: mysql|postgresql|redis, required, available}]
    - `environmentVariables` (array) — [{key, value, required, description}]
    - `actionItems` (array) — [{type, title, description, suggestion, blocking, resolved}]
    - `warnings` (array) — non-blocking info messages
    - `buildCommands` (array) — detected build commands
    - `toArray(): array` method for Inertia serialization
- [x] 16.2.2 Create `app/DTOs/DiagnosticResult.php` — readonly class with:
    - `severity` (string) — `error`, `warning`, `info`
    - `title` (string)
    - `description` (string)
    - `suggestion` (string)
    - `steps` (array) — ordered fix steps
    - `docsUrl` (string|null)

**Step 16.3: Template System — Config-based template classes**

- [x] 16.3.1 Create `app/Templates/AppTemplate.php` — abstract class defining:
    - `slug(): string` — unique identifier
    - `name(): string` — display name
    - `description(): string` — 1-2 sentence description
    - `version(): string` — template version (e.g., "6.7", "12")
    - `siteType(): string` — maps to site type enum
    - `icon(): string` — lucide icon name or `svg` key
    - `requirements(): array` — runtime + service requirements
    - `defaultEnvVars(): array` — key-value pairs
    - `linkedDirs(): array` — persistent directories
    - `linkedFiles(): array` — persistent files
    - `source(): array` — {type: 'url'|'repo', url: string, branch?: string}
    - `toArray(): array` — for Inertia serialization
- [x] 16.3.2 Create `app/Templates/WordPressTemplate.php`:
    - slug: `wordpress`, type: `wordpress`, source: `https://wordpress.org/latest.zip`
    - Requirements: PHP 8.4, MySQL
    - Default env vars: none (wp-config.php handles it)
    - Linked dirs: `wp-content/uploads`
- [x] 16.3.3 Create `app/Templates/LaravelTemplate.php`:
    - slug: `laravel`, type: `laravel`, source: repo `laravel/laravel`
    - Requirements: PHP 8.4, Node 22, composer, npm
    - Default env vars: APP_NAME, APP_ENV, APP_DEBUG, APP_URL, etc.
    - Linked dirs: `storage`
- [x] 16.3.4 Create `app/Templates/NextJsTemplate.php`:
    - slug: `nextjs`, type: `nextjs`, source: repo starter
    - Requirements: Node 22
    - Default env vars: NODE_ENV=production, PORT=3000
- [x] 16.3.5 Create `app/Templates/NuxtJsTemplate.php`:
    - slug: `nuxtjs`, type: `nuxtjs`, source: repo starter
    - Requirements: Node 22
    - Default env vars: NODE_ENV=production, NUXT_PORT=3000
- [x] 16.3.6 Create `app/Templates/StaticTemplate.php`:
    - slug: `static`, type: `static`, source: none (ZIP/GitHub only)
    - Requirements: none
- [x] 16.3.7 Create `app/Templates/TemplateRegistry.php`:
    - `all(): array` — returns all template instances
    - `find(string $slug): ?AppTemplate`
    - Registered in `AppServiceProvider` as singleton

**Step 16.4: ProjectScanner Action — Smart dependency detection**

- [x] 16.4.1 Create `app/Actions/ScanProject.php` with `execute(string $projectPath, ?Server $server = null): DeploymentPlan`:
    - Takes a local path (temp dir with cloned/extracted project files)
    - Optionally takes a Server to check installed capabilities
- [x] 16.4.2 Implement framework detection:
    - `composer.json` with `laravel/framework` → `laravel`
    - `package.json` with `next` → `nextjs`
    - `package.json` with `nuxt` → `nuxtjs`
    - `package.json` without next/nuxt → `nodejs`
    - `wp-config-sample.php` or `wp-includes/` → `wordpress`
    - No composer.json/package.json and has `index.html` → `static`
    - Fallback: `static`
- [x] 16.4.3 Implement runtime requirement detection:
    - PHP version from `composer.json` → `require.php` (reuse logic from `DetectProjectRuntime`)
    - Node version from `.nvmrc`, `.node-version`, `package.json` → `engines.node`
    - Check installed status against server if provided
- [x] 16.4.4 Implement PHP extension detection:
    - Parse `composer.json` → `require` keys starting with `ext-`
    - Common extensions: gd, redis, imagick, intl, mbstring, xml, curl, zip, bcmath, pgsql, mysql
- [x] 16.4.5 Implement service requirement detection:
    - `composer.json` has `predis/predis` or `phpredis` → Redis required
    - `composer.json` has `doctrine/dbal` or env has `DB_CONNECTION` → Database required
    - `.env.example` has `DB_CONNECTION=mysql` → MySQL specifically
    - `.env.example` has `DB_CONNECTION=pgsql` → PostgreSQL specifically
    - `wp-config-sample.php` → MySQL required
- [x] 16.4.6 Implement env var scanning:
    - Parse `.env.example` line by line
    - Keys with empty values or placeholder values (e.g., `=`, `=null`, `=your-key-here`) → required action items
    - Keys with real defaults (e.g., `APP_ENV=production`) → auto-populated, not blocking
    - Known keys get descriptions (STRIPE_SECRET_KEY → "Stripe secret key", MAIL_MAILER → "Mail driver", etc.)
- [x] 16.4.7 Implement build command detection:
    - `composer.json` exists → `composer install --no-dev --optimize-autoloader`
    - `package.json` exists → `npm ci`
    - `package.json` has `build` script → `npm run build`
    - Laravel → `php artisan migrate --force`, `php artisan config:cache`, etc.
- [x] 16.4.8 Assemble `DeploymentPlan` DTO with all detected items

**Step 16.5: DeploymentDiagnostics Action — Error pattern matching**

- [x] 16.5.1 Create `app/Actions/DiagnoseDeployment.php` with `execute(string $errorOutput, string $siteType, string $domain): array<DiagnosticResult>`:
    - Takes raw stderr/stdout from failed command
    - Returns array of matched diagnostics
- [x] 16.5.2 Implement error pattern registry — array of patterns, each with:
    - `pattern` (regex)
    - `severity` (error/warning/info)
    - `title`, `description`, `suggestion`, `steps`
- [x] 16.5.3 Add deploy-time patterns:
    - `composer install` failure → check composer.json syntax
    - `npm ci` failure → lock file out of sync
    - `npm run build` failure → TypeScript/import error
    - `php artisan migrate` failure → SQL conflict
    - `Permission denied` → chown command
    - `No space left on device` → disk full
    - `EADDRINUSE` → port conflict
    - `Allowed memory size` → memory limit
- [x] 16.5.4 Add fallback: unknown errors get generic "Check the full log" diagnostic

**Step 16.6: Health Check Action — Post-deploy verification**

- [x] 16.6.1 Create `app/Actions/CheckSiteHealth.php` with `execute(Site $site): DiagnosticResult|null`:
    - Makes HTTP GET to `$site->url` with 10s timeout
    - Returns null if healthy (2xx response with non-empty body)
    - Returns DiagnosticResult for each failure type:
        - HTTP 502 → "App not running"
        - HTTP 500 → "App crashed"
        - HTTP 404 → "Web root may be wrong"
        - Connection timeout → "DNS not resolving"
        - 200 + empty body → "Blank page"
- [x] 16.6.2 Integrate into `DeploySite` job:
    - After successful deploy, call `CheckSiteHealth`
    - Store result in `deployment.diagnostics` JSON column
    - Broadcast health check result via existing `DeployLogUpdated` event

**Step 16.7: WordPress Actions**

- [x] 16.7.1 Create `app/Actions/DownloadWordPress.php` with `execute(SSH2 $ssh, string $releaseDir): void`:
    - Downloads `https://wordpress.org/latest.zip` to server temp dir
    - Extracts to release directory
    - Removes the zip file after extraction
    - Moves files from nested `wordpress/` subdirectory to release root
    - Sets permissions: `chown -R www-data:www-data`
- [x] 16.7.2 Create `app/Actions/GenerateWpConfig.php` with `execute(SSH2 $ssh, string $releaseDir, Database $database, DatabaseUser $dbUser): void`:
    - Reads `wp-config-sample.php` from release dir
    - Replaces DB_NAME, DB_USER, DB_PASSWORD, DB_HOST placeholders with actual values
    - Fetches unique salts from `https://api.wordpress.org/secret-key/1.1/salt/`
    - Replaces the salt placeholders with fetched values
    - Writes `wp-config.php` to release dir
- [x] 16.7.3 Update `app/Actions/ProvisionSite.php`:
    - Add `wordpress` case to Nginx config generation — same as Laravel (PHP-FPM with try_files)
    - WordPress web root is `/` (not `/public`)

**Step 16.8: Backend — TemplateController + routes**

- [x] 16.8.1 Create `app/Http/Controllers/TemplateController.php`:
    - `index(Project $project)` → Inertia page listing all templates (from TemplateRegistry)
    - `scan(Request $request, Project $project)` → accepts template_slug + server_id + domain, creates temp dir, downloads/clones template source, runs ScanProject, returns Deployment Plan page
- [x] 16.8.2 Create `app/Http/Controllers/UploadController.php`:
    - `scan(Request $request, Project $project)` → accepts ZIP file + server_id + domain, validates (.zip, max 500MB), extracts to temp dir, runs ScanProject, returns Deployment Plan page
- [x] 16.8.3 Add scan endpoint to `SiteController`:
    - `scanGithub(Request $request, Project $project)` → accepts repo URL + branch + server_id + domain, clones to temp dir, runs ScanProject, returns Deployment Plan page
- [x] 16.8.4 Add deploy-from-plan endpoint to `SiteController`:
    - `deployFromPlan(Request $request, Project $project)` → accepts full plan data (type, source_type, template_slug, domain, server_id, env_vars, etc.)
    - Creates Site with source_type + template_slug
    - Sets up env vars from plan
    - For WordPress: dispatches WordPress-specific deploy job
    - For others: dispatches standard ProvisionSiteJob + DeploySite
    - Redirects to deployment show page
- [x] 16.8.5 Add `app/Http/Requests/DeployFromPlanRequest.php` — validation for plan deployment:
    - server_id (required, exists)
    - domain (nullable, ValidDomain)
    - type (required, in: laravel, laravel-echo, nextjs, nuxtjs, nodejs, static, wordpress)
    - source_type (required, in: template, github, zip)
    - template_slug (required_if source_type=template)
    - repository (required_if source_type=github)
    - branch (nullable, string)
    - env_vars (nullable, array of key-value pairs)
- [x] 16.8.6 Add routes to `routes/web.php`:
    - `GET /projects/{project}/sites/new` → source selector page
    - `GET /projects/{project}/sites/new/templates` → template gallery
    - `POST /projects/{project}/sites/new/templates/scan` → scan template
    - `GET /projects/{project}/sites/new/github` → GitHub repo page
    - `POST /projects/{project}/sites/new/github/scan` → scan GitHub repo
    - `GET /projects/{project}/sites/new/upload` → ZIP upload page
    - `POST /projects/{project}/sites/new/upload/scan` → upload + scan ZIP
    - `GET /projects/{project}/sites/new/plan` → deployment plan page
    - `POST /projects/{project}/sites/new/deploy` → deploy from plan

**Step 16.9: WordPress Deploy Job**

- [x] 16.9.1 Create `app/Jobs/DeployWordPress.php`:
    - Extends the deployment pipeline but replaces git clone with:
        1. Call `DownloadWordPress::execute()` — download + extract
        2. Call `InstallRuntime::install()` — ensure PHP-FPM
        3. Symlink shared dirs (`wp-content/uploads`)
        4. Write env vars to release dir
        5. Call `GenerateWpConfig::execute()` — write wp-config.php with DB creds
        6. Symlink `current` → release
        7. Set permissions
        8. Call `CheckSiteHealth::execute()` — verify site loads
    - Broadcasts deploy log updates via existing Reverb events
    - Stores diagnostics on failure

**Step 16.10: Update DeploySite job — Diagnostics integration**

- [x] 16.10.1 Wrap each deployment phase in try/catch
- [x] 16.10.2 On caught error: call `DiagnoseDeployment::execute()` with the error output
- [x] 16.10.3 Store diagnostic results in `deployment.diagnostics` JSON column
- [x] 16.10.4 After successful deploy: call `CheckSiteHealth::execute()`, store result in diagnostics
- [x] 16.10.5 Broadcast diagnostics via `DeployLogUpdated` event (new `diagnostics` field in payload)

**Step 16.11: Frontend — Source Selector page**

- [x] 16.11.1 Create `resources/js/pages/sites/new/index.tsx`:
    - Page heading: "New Site" with subtitle
    - Three clickable Card components in `grid grid-cols-1 sm:grid-cols-3 gap-4`
    - Cards: App Template (LayoutGrid icon), GitHub Repo (Github icon), Upload ZIP (Upload icon)
    - Each card: icon, title, description paragraph
    - Hover state: `hover:border-primary/50 transition-colors cursor-pointer`
    - Click navigates to sub-page via Inertia `router.visit()`
    - "Advanced setup" link at bottom to existing `/projects/{project}/sites/create`
- [x] 16.11.2 Update `Site` TypeScript type in `resources/js/types/`:
    - Add `source_type: 'template' | 'github' | 'zip' | null`
    - Add `template_slug: string | null`
- [x] 16.11.3 Update `Deployment` TypeScript type:
    - Add `diagnostics: DiagnosticResult[] | null`

**Step 16.12: Frontend — Template Gallery page**

- [x] 16.12.1 Create `resources/js/pages/sites/new/templates.tsx`:
    - Server select dropdown + Domain input (optional) above grid
    - Template cards in `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4`
    - Each card: logo area (48px with framework tint bg), name, version badge, description, requirement chips
    - Selected state: `border-primary ring-2 ring-primary/20`
    - "Scan & Continue" button (disabled until server + template selected)
    - POST to `/projects/{project}/sites/new/templates/scan` on submit

**Step 16.13: Frontend — GitHub Repo page**

- [x] 16.13.1 Create `resources/js/pages/sites/new/github.tsx`:
    - Server select + Domain input above card
    - Card with Tabs (variant="line"): "URL" and "My Repositories"
    - URL tab: repository URL input + branch input
    - My Repositories tab (shown if sourceProviders exist): search input + scrollable repo list from props
    - Selected repo: `bg-primary/10 border-l-2 border-primary`
    - "Scan & Continue" button
    - Info alert at bottom if no source provider connected
    - POST to `/projects/{project}/sites/new/github/scan` on submit

**Step 16.14: Frontend — ZIP Upload page**

- [x] 16.14.1 Create `resources/js/pages/sites/new/upload.tsx`:
    - Server select + Domain input above card
    - Dropzone component with native `<input type="file" accept=".zip">`:
        - Dashed border, UploadCloud icon, "Drag and drop" text, ".zip up to 500MB" hint
        - Drag-over state: `border-primary bg-primary/10`
        - After file selected: show file name + size + remove button
    - "Scan & Continue" button
    - Tips list below card (don't include node_modules, vendor, .git)
    - POST as `multipart/form-data` to `/projects/{project}/sites/new/upload/scan`
    - Show loading spinner during upload + scan

**Step 16.15: Frontend — Deployment Plan page**

- [x] 16.15.1 Create `resources/js/pages/sites/new/plan.tsx`:
    - Detection Summary card at top:
        - Framework icon + name + version
        - Server name + domain
        - Runtime/service chips (PHP 8.4, Node 22, MySQL, Redis)
    - Action Items card:
        - Card header: "Action Items (X remaining)"
        - Each item: flex row with status icon, label, description, status/action
        - Resolved items: green Check icon, `text-muted-foreground`, "Auto-installed" or "Created" label
        - Pending items: amber AlertTriangle icon, `border-l-2 border-amber-500 pl-4`, inline Input for env vars
        - Failed items: red X icon, `border-l-2 border-destructive pl-4`, error message
        - Each env var input saves immediately via Inertia PUT
    - Build Commands card: mono-font list of detected commands (read-only)
    - Deploy button at bottom:
        - Disabled state: `opacity-50 cursor-not-allowed`, shows "(X items remaining)"
        - Enabled state: primary variant, "Deploy Now"
        - POST to `/projects/{project}/sites/new/deploy`
    - Back button to return to source page

**Step 16.16: Frontend — Diagnostic Card component**

- [x] 16.16.1 Create `resources/js/components/diagnostic-card.tsx`:
    - Props: `severity`, `title`, `description`, `suggestion`, `steps[]`
    - Renders `border-l-4` card with severity-based colors:
        - error: `border-destructive bg-destructive/5`
        - warning: `border-amber-500 bg-amber-500/5`
        - info: `border-blue-500 bg-blue-500/5`
    - Icon: AlertTriangle (warning), XCircle (error), Info (info)
    - Title in `font-medium text-sm`
    - Description in `text-sm text-muted-foreground`
    - "How to fix" section with numbered steps in `font-mono text-xs`

**Step 16.17: Frontend — Health Check Banner + deploy page integration**

- [x] 16.17.1 Create `resources/js/components/health-check-banner.tsx`:
    - Success: green border, CheckCircle2 icon, "Your site is live at {url}", response time
    - Unhealthy: amber border, AlertTriangle icon, error description + suggestion + action buttons
    - Action buttons: `Button variant="outline" size="sm"` linking to relevant pages
- [x] 16.17.2 Update `resources/js/pages/deployments/show.tsx`:
    - Render DiagnosticCard components from `deployment.diagnostics` array
    - Show HealthCheckBanner at top after deployment completes (success or unhealthy)
    - Diagnostic cards appear inline after the terminal log output

**Step 16.18: Update existing navigation**

- [x] 16.18.1 Update "Add Site" / "New Site" buttons across the app to link to `/projects/{project}/sites/new` instead of `/projects/{project}/sites/create`
- [x] 16.18.2 Keep `/projects/{project}/sites/create` route and page for "Advanced setup" link
- [x] 16.18.3 Add Wayfinder route generation for new routes (`npm run wayfinder` or equivalent)

### Verification Commands

```bash
php artisan migrate              # New migration applies cleanly
php artisan tinker               # TemplateRegistry::all() returns 5 templates
./vendor/bin/pest --compact      # All tests pass
/laravel-lint                    # Pint + PHPStan L9 + Rector — 0 errors
/laravel-test                    # All Pest + Vitest tests pass with coverage
/security-check                  # 0 issues
```

### Acceptance Criteria

- [ ] Source Selector page shows 3 options (Template, GitHub, ZIP) + advanced setup link
- [ ] Template Gallery shows 5 templates (WordPress, Laravel, Next.js, Nuxt.js, Static)
- [ ] Selecting a template + server triggers scan and shows Deployment Plan
- [ ] GitHub Repo accepts URL or selects from connected repos, scans on submit
- [ ] ZIP Upload accepts .zip files up to 500MB, scans on submit
- [ ] Deployment Plan shows detected framework, runtimes, extensions, services
- [ ] Action Items are BLOCKING — Deploy button disabled until all resolved
- [ ] Env var inputs inline in checklist allow user to enter values
- [ ] Auto-install buttons work for PHP extensions and Node version upgrades
- [ ] WordPress template downloads from wordpress.org, creates DB, generates wp-config.php
- [ ] WordPress sites show WordPress setup wizard after deploy
- [ ] Deploy-time errors show DiagnosticCard with what happened + how to fix
- [ ] Post-deploy health check shows HealthCheckBanner (success or failure)
- [ ] Diagnostics stored in deployment.diagnostics JSON column
- [ ] Existing site creation flow still works via "Advanced setup" link
- [ ] All lint, test, and security checks pass

### Risks / Unknowns

- **Temp directory cleanup:** Scanning clones/extracts to temp dirs. Must clean up on success AND failure. Use `try/finally` with `File::deleteDirectory()`. Consider a scheduled command to purge stale temp dirs older than 1 hour.
- **WordPress download reliability:** `wordpress.org` could be slow or down. Add timeout (30s) and retry (1x). If it fails, show diagnostic: "Couldn't download WordPress. Try again in a few minutes."
- **Salt API reliability:** `api.wordpress.org/secret-key/1.1/salt/` could fail. Fallback: generate salts locally using `Str::random(64)` for each salt constant.
- **Large ZIP uploads:** 500MB upload over slow connections may timeout. Laravel's `upload_max_filesize` and `post_max_size` in php.ini must be configured. Show progress bar during upload.
- **Scanning accuracy:** Framework detection heuristics may misidentify projects. Allow user to override detected framework on the Deployment Plan page (dropdown to change site type).
- **Server capability check:** ScanProject needs SSH to check installed PHP extensions/services on the server. If SSH fails, mark items as "unknown" (not blocking) and let the deploy attempt handle it.

---

## Phase 17: Delete Site + Reusable Confirm Modal

### Goal

Add SSH-cleanup site deletion with type-to-confirm safety, and replace all 23 native `confirm()` calls across the app with a generic reusable `ConfirmModal` component.

---

#### Wave 1 — Foundation (parallel)

- [x] 17.1 Create `app/Http/Requests/DeleteSiteRequest.php` — validates `delete_database` as boolean
- [x] 17.2 Create `resources/js/components/confirm-modal.tsx` — generic Dialog wrapper:
    - Props: `title`, `description?`, `confirmText?`, `confirmLabel?`, `variant?`, `trigger`, `onConfirm`, `children?`
    - If `confirmText` provided: show JetBrains Mono input, confirm button disabled until exact match
    - If `confirmText` omitted: confirm button immediately enabled
    - `children` slot: renders between input and buttons (used for DB checkbox)
    - Top border: `border-t-2 border-red-500` (destructive) or `border-amber-500` (default)
    - Processing state: spinner on confirm button while `onConfirm` runs
    - `DialogContent` uses `p-0` + inner `p-6` wrapper so border extends full width

#### Wave 2 — Backend action + controller (depends on 17.1)

- [x] 17.3 Create `app/Actions/DeleteSite.php`:
    - Signature: `execute(Site $site, bool $deleteDatabase = false): void`
    - Provisioning gate: if `$site->status !== 'active'`, skip SSH, go directly to `$site->delete()`
    - SSH cleanup (active sites only): connect via `SshService::connectToServer()`
        - Stop workers: `pm2 delete {safeDomain}-worker 2>/dev/null || true` + `pkill -f queue:work.*{safeDomain} 2>/dev/null || true`
        - Remove supervisor configs: `rm -f /etc/supervisor/conf.d/worker-{safeDomain}.conf /etc/supervisor/conf.d/reverb-{safeDomain}.conf` + `supervisorctl reread && supervisorctl update 2>/dev/null || true`
        - Remove nginx: `rm -f /etc/nginx/sites-enabled/{safeDomain} /etc/nginx/sites-available/{safeDomain}` + `sudo nginx -t && sudo systemctl reload nginx`
        - Remove files: `rm -rf {safeDeployPath}/{safeDomain}`
    - All domain/path values through `escapeshellarg()` before use
    - Try-catch the entire SSH block: `Log::warning()` on failure, never throw — DB delete always runs
    - Database cleanup (if `$deleteDatabase && $site->linkedDatabase()`):
        - Load linked `$database` with `databaseUsers`
        - MySQL: `DROP USER '{safeUsername}'@'%'; FLUSH PRIVILEGES;` per user, then `DROP DATABASE IF EXISTS \`{safeDbName}\``
        - PostgreSQL: `DROP ROLE IF EXISTS {safeUsername};` per user, then `DROP DATABASE IF EXISTS {safeDbName};` (as postgres user)
        - Delete `DatabaseUser` records, then `Database` record
    - Finally: `$site->delete()` (cascades Deployments, EnvironmentVariables, SiteDomains)
- [x] 17.4 Update `SiteController::destroy()` — inject `DeleteSiteRequest`, call `app(DeleteSite::class)->execute($site, $request->boolean('delete_database'))`, redirect to `projects.show`

#### Wave 3 — Site delete UI (depends on 17.2, 17.4)

- [x] 17.5 Update `resources/js/pages/sites/show.tsx`:
    - Remove old `window.confirm()` delete handler
    - Add Danger Zone section (bottom of page, `mt-8`): red-tinted card (`border-red-900/60`, `hover:bg-red-950/20`)
    - `ConfirmModal` with `confirmText={site.domain || site.server.ip_address}`, type-to-confirm input
    - `children`: if `site.linked_database`, show checkbox "Also delete linked database `{db.name}` (`{db.type}`)"
    - Pass `delete_database` bool in router.delete data payload
- [x] 17.6 Update `resources/js/pages/projects/sites/show.tsx` — same Danger Zone treatment as 17.5

#### Wave 4 — Replace all remaining confirm() calls (depends on 17.2, parallel tasks)

- [x] 17.7 `resources/js/pages/databases/show.tsx` — replace lines 109 (delete DB), 122 (delete user), 143 (restore backup) with `ConfirmModal`
- [x] 17.8 `resources/js/pages/projects/databases/show.tsx` — replace lines 183, 196, 217, 233 (delete DB, delete user, restore backup, unlink) with `ConfirmModal`
- [x] 17.9 `resources/js/pages/mail/show-domain.tsx` — replace lines 112, 118, 136, 149 (delete domain, regen DKIM, delete mailbox, delete alias) with `ConfirmModal`
- [x] 17.10 `resources/js/pages/sites/domains.tsx:69`, `sites/env.tsx:71`, `sites/deploy-settings.tsx:91` — replace with `ConfirmModal`
- [x] 17.11 `resources/js/pages/projects/sites/domains.tsx:76`, `projects/sites/env.tsx:78`, `projects/sites/deploy-settings.tsx:98` — replace with `ConfirmModal`
- [x] 17.12 `resources/js/pages/projects/show.tsx:110` (delete project), `deployments/show.tsx:129` + `projects/deployments/show.tsx:121` (rollback), `servers/show.tsx:173` (delete server) — replace with `ConfirmModal`

### Tests (Write Tests step — TDD red phase)

#### Wave 5 — Pest tests (parallel)

- [x] 17.13 `tests/Feature/Actions/DeleteSiteTest.php`:
    - `it('skips SSH and deletes record for unprovisioned site')` — site with status != 'active', no SSH calls
    - `it('runs SSH cleanup for active site')` — mock SSH, assert commands called in order
    - `it('deletes linked database when deleteDatabase is true')` — assert DROP queries, records deleted
    - `it('preserves linked database when deleteDatabase is false')`
    - `it('continues deletion even when SSH connection fails')` — SSH returns null, site still deleted
    - `it('logs warning when SSH cleanup fails')`
- [x] 17.14 `tests/Feature/Http/Controllers/SiteController/DestroyTest.php`:
    - `it('requires authentication')`
    - `it('authorizes only site owner')`
    - `it('accepts delete_database boolean in request')`
    - `it('redirects to project after deletion')`
    - `it('rejects delete_database with non-boolean value')`

#### Wave 6 — Vitest tests (parallel)

- [x] 17.15 `resources/js/components/__tests__/confirm-modal.test.tsx`:
    - Renders trigger element
    - Opens dialog on trigger click
    - When `confirmText` provided: confirm button disabled until text matches exactly
    - When `confirmText` provided: confirm button enabled on exact match
    - When `confirmText` omitted: confirm button immediately enabled
    - Calls `onConfirm` when confirm button clicked
    - Closes after confirm
    - Renders children slot (DB checkbox content)
    - `variant="default"` uses amber border, `variant="destructive"` uses red border

### Verification

```bash
./vendor/bin/pest --coverage --compact       # 100% coverage on new code
npm run types:check                          # TypeScript strict — 0 errors
npm run lint                                 # ESLint clean
vendor/bin/pint --dirty                      # Pint clean
./vendor/bin/phpstan analyse                 # PHPStan level 9 — 0 errors
vendor/bin/rector --dry-run                  # Rector — 0 changes suggested
```

### Acceptance Criteria

- [x] Deleting an active site: nginx config removed, site directory removed, workers stopped on server
- [x] Deleting with `delete_database=true`: DB and users dropped on server, DB record deleted
- [x] Deleting an unprovisioned site: SSH skipped entirely, only DB record deleted
- [x] SSH failure is non-fatal: site record always deleted even if server unreachable
- [x] `ConfirmModal` with `confirmText`: confirm button disabled until exact text typed
- [x] `ConfirmModal` without `confirmText`: simple confirm/cancel, no input field
- [x] All 23 native `confirm()` calls replaced with `ConfirmModal`
- [x] No `window.confirm` or `window.alert` remaining in `resources/js`
- [x] PHPStan level 9 passes, Pest 100% coverage on new files, TypeScript strict

### Risks / Unknowns

- **`site->status` value for provisioned sites**: brainstorm assumed `'active'` — verify against actual status enum/values in `Site` model before implementing the provisioning gate in 17.3
- **`DialogContent` padding override**: shadcn `DialogContent` has built-in padding; `p-0` override needed so top border extends full width — test this in Storybook or browser before finalizing
- **PostgreSQL user drop**: `DROP ROLE` may fail if the role owns objects; may need `REASSIGN OWNED` first — handle with try-catch per user, log and continue

---

## Phase 18: Full UI Redesign — Deep Space ✓ COMPLETED 2026-03-16

### Goal

Replace the default shadcn/Zinc aesthetic with a logo-derived "Deep Space" design system across all 57 pages and shared components. No backend changes — frontend CSS/component styling only.

### Design System Reference

**Color Palette (OKLCH):**

| CSS Variable         | Value                   | Usage                                |
| -------------------- | ----------------------- | ------------------------------------ |
| `--background`       | `oklch(0.09 0.015 240)` | Page background (`#080D17`)          |
| `--surface`          | `oklch(0.13 0.018 240)` | Card backgrounds (`#0E1628`)         |
| `--surface-raised`   | `oklch(0.16 0.018 240)` | Hover/elevated (`#131D33`)           |
| `--border`           | `oklch(0.22 0.025 240)` | Default borders (`#1B2D52`)          |
| `--border-active`    | `oklch(0.50 0.22 220)`  | Hover/active borders (`#2C7BE8`)     |
| `--primary`          | `oklch(0.58 0.22 220)`  | Primary actions (`#2C7BE8`)          |
| `--primary-bright`   | `oklch(0.72 0.18 215)`  | Glow/highlights (`#52B4F8`)          |
| `--primary-deep`     | `oklch(0.35 0.20 245)`  | Sidebar gradient (`#1B3E9F`)         |
| `--foreground`       | `oklch(0.95 0.005 240)` | Primary text (`#EEF2FF`)             |
| `--muted-foreground` | `oklch(0.55 0.02 240)`  | Secondary text (`#8896B3`)           |
| `--success`          | `oklch(0.65 0.17 155)`  | Active/online teal-green (`#22D3A0`) |
| `--warning`          | `oklch(0.78 0.16 65)`   | Warning amber (`#F59E0B`)            |
| `--destructive`      | `oklch(0.60 0.22 25)`   | Error/destructive red (`#EF4444`)    |

**Typography:** Syne (headings) + Outfit (body) + JetBrains Mono (mono)

**No backend changes.** No new PHP actions, migrations, or Pest tests. ESLint + TypeScript + Prettier must pass after each wave.

---

#### Wave 1 — Foundation: Design Tokens (parallel)

- [x] 18.1 Install fonts: `npm install @fontsource/syne @fontsource/outfit`
- [x] 18.2 Update `resources/css/app.css`:
    - Replace `:root` and `.dark` color variables with OKLCH Deep Space palette (13 tokens above)
    - Import `@fontsource/syne/400.css`, `@fontsource/syne/700.css`, `@fontsource/outfit/400.css`, `@fontsource/outfit/500.css`
    - Set `--font-sans: 'Outfit', sans-serif` and `--font-display: 'Syne', sans-serif` CSS variables
    - Add `letter-spacing: -0.02em` rule on `h1, h2, h3` via CSS
    - Add `@keyframes pulse-ring` — scale(1) → scale(1.8) at 0%/100%, opacity 1→0 over 2s for status dot outer ring
    - Add `@keyframes shimmer` — translateX(-100%) → translateX(100%) over 1.5s for skeleton loading
    - Remove old Zinc/neutral color values

#### Wave 2 — Core shadcn Components (depends on Wave 1)

- [x] 18.3 Update `resources/js/components/ui/card.tsx`:
    - Background: `bg-[var(--surface)]`
    - Border: `border-[var(--border)]` (blue-tinted)
    - Hover: top border transitions to `var(--border-active)` via `hover:border-t-[var(--border-active)]`
    - Replace `shadow-sm` with inner glow: `shadow-[inset_0_1px_0_oklch(0.30_0.025_240)]`
    - Transition: `transition-[border-color,box-shadow] duration-200 ease-out`
- [x] 18.4 Update `resources/js/components/ui/button.tsx`:
    - Primary variant: add subtle gradient `bg-gradient-to-b from-primary/90 to-primary`
    - Hover: `hover:-translate-y-px hover:shadow-[0_4px_12px_oklch(0.58_0.22_220_/_0.3)]`
    - Destructive hover: same lift in red shadow
    - Ghost hover: `hover:bg-[var(--surface-raised)]`
    - Transition: `transition-[transform,box-shadow] duration-150`
- [x] 18.5 Update `resources/js/components/ui/badge.tsx`:
    - Add variant `active`: `bg-success/15 text-success border-success/30`
    - Add variant `pending`: `bg-warning/15 text-warning border-warning/30`
    - Add variant `failed`: `bg-destructive/15 text-destructive border-destructive/30`
    - Add variant `inactive`: `bg-muted/15 text-muted-foreground border-muted/30`
    - Keep existing `default`, `secondary`, `outline`, `destructive` variants
- [x] 18.6 Update `resources/js/components/ui/table.tsx`:
    - Header cells (`<TableHead>`): `bg-[var(--surface)] text-xs uppercase tracking-wider text-muted-foreground`
    - Row hover (`<TableRow>`): `hover:bg-[var(--surface-raised)] transition-colors duration-150`
    - Border: `border-[var(--border)]`
    - Remove inner padding from `<TableCell>` that creates gutter inside cards — use `px-4` directly
- [x] 18.7 Update `resources/js/components/ui/input.tsx`:
    - Background: `bg-[var(--surface)]`
    - Border: `border-[var(--border)]`
    - Focus: `focus:border-[var(--border-active)] focus:ring-1 focus:ring-[var(--border-active)]`
    - Placeholder: `placeholder:text-muted-foreground/50`

#### Wave 3 — Layout Shell (parallel with Wave 2, depends on Wave 1)

- [x] 18.8 Update `resources/js/components/app-sidebar.tsx`:
    - Sidebar background: `oklch(0.08 0.015 240)` (slightly darker than `--background`)
    - Logo/header area: gradient `from-[var(--primary-deep)] to-[var(--surface)]` behind logo block
    - Active nav item: `border-l-2 border-[var(--primary)] bg-[var(--surface)] text-foreground`
    - Inactive nav item: `text-muted-foreground hover:bg-[var(--surface)] transition-colors duration-150`
    - User footer: `border-t border-[var(--border)]`
- [x] 18.9 Update `resources/js/components/app-logo.tsx` and `resources/js/components/app-logo-icon.tsx`:
    - Logo text "servctl": `font-mono text-foreground`
    - Apply `font-display` (Syne) class for the wordmark if used separately
- [x] 18.10 Update `resources/js/layouts/auth/auth-simple-layout.tsx`:
    - Centered layout: `bg-[var(--background)] min-h-screen flex items-center justify-center`
    - Subtle background texture: `bg-[radial-gradient(ellipse_at_top,var(--primary-deep)/20%,transparent_70%)]`

#### Wave 4 — Shared Components (depends on Wave 2+3)

- [x] 18.11 Create `resources/js/components/status-dot.tsx` — new reusable `<StatusDot>` component:
    - Props: `status: 'active' | 'online' | 'pending' | 'provisioning' | 'failed' | 'offline' | 'inactive'`
    - Renders 3-layer structure:
        - Outer container: `relative inline-flex items-center justify-center w-4 h-4`
        - Outer ring: `absolute inset-0 rounded-full opacity-20 animate-[pulse-ring_2s_infinite]` (active/online only)
        - Inner dot: `w-1.5 h-1.5 rounded-full z-10`
    - Color map: active/online → `var(--success)`, pending/provisioning → `var(--warning)`, failed/offline → `var(--destructive)`, inactive → `var(--muted-foreground)`
    - No animation on pending/offline/failed — only active/online states pulse
- [x] 18.12 Update `resources/js/components/loading-button.tsx`:
    - Inherit new button styles (no changes needed if button.tsx is updated — verify pass-through)
- [x] 18.13 Update `resources/js/components/diagnostic-card.tsx`:
    - Border colors → use `var(--destructive)`, `var(--warning)`, `var(--primary-bright)` instead of hardcoded hex
    - Background tint → `bg-[var(--destructive)]/5`, `bg-[var(--warning)]/5`, `bg-[var(--primary-bright)]/5`
- [x] 18.14 Update `resources/js/components/health-check-banner.tsx`:
    - Success: `border-[var(--success)] bg-[var(--success)]/5`
    - Warning: `border-[var(--warning)] bg-[var(--warning)]/5`
- [x] 18.15 Update `resources/js/components/confirm-modal.tsx`:
    - Card background: `bg-[var(--surface)]` for dialog content
    - Border: `border-[var(--border)]`
    - Top accent border (destructive): `border-t-2 border-[var(--destructive)]`
    - Confirm input: `font-mono bg-[var(--background)] border-[var(--border)]`

#### Wave 5a — Core Domain Pages: Dashboard + Servers + Projects (depends on Wave 4, parallel tasks)

All pages in this wave share these common changes:

- Page title: `text-3xl font-bold tracking-tight` (Syne via `font-display` or heading rule)
- Page subtitle: `text-sm text-muted-foreground mt-1`
- Page header layout: `flex items-start justify-between pb-6 border-b border-[var(--border)]`
- Replace inline `h-2 w-2 rounded-full bg-green-500` status dots → `<StatusDot status="..." />`
- Replace hardcoded `bg-green-500`/`bg-red-500` badge colors → `<Badge variant="active">` / `<Badge variant="failed">`

- [x] 18.16 Update `resources/js/pages/dashboard.tsx`:
    - Apply page header pattern (title "Dashboard", no subtitle)
    - Stats cards: `text-3xl font-bold` numbers, `text-xs uppercase tracking-wider text-muted-foreground` labels
    - Replace status dots in server list panel with `<StatusDot>`
    - Replace deployment status badges with semantic `<Badge>` variants
- [x] 18.17 Update `resources/js/pages/servers/index.tsx`:
    - Page header pattern with "Servers" title + subtitle showing count/status
    - Replace status column dots with `<StatusDot>`
    - Server names and IPs: `font-mono text-sm`
    - Table: full-bleed layout (no inner card padding)
- [x] 18.18 Update `resources/js/pages/servers/show.tsx`:
    - Page header: server name (`font-mono text-3xl font-bold`) + status badge
    - Resource metrics (CPU/RAM/Disk): progress bars using `var(--primary)` fill
    - Services list: `<StatusDot>` per service
- [x] 18.19 Update `resources/js/pages/servers/create.tsx`:
    - Page header pattern ("Add Server")
    - Form inputs: updated styling via Wave 2 input changes (automatic)
- [x] 18.20 Update `resources/js/pages/servers/terminal.tsx`:
    - Terminal container: `bg-[var(--background)] border border-[var(--border)]`
    - Terminal text: `font-mono text-sm text-foreground`
    - Command prompt: `text-[var(--primary-bright)]`
- [x] 18.21 Update `resources/js/pages/projects/index.tsx`:
    - Page header pattern ("Projects" title)
    - Project cards: updated card styles (automatic from Wave 2)
- [x] 18.22 Update `resources/js/pages/projects/show.tsx`:
    - Page header: project name as title, resource count subtitle
    - Sites and servers lists: `<StatusDot>` for status, `<Badge>` for states
- [x] 18.23 Update `resources/js/pages/projects/create.tsx`:
    - Page header pattern ("New Project")
- [x] 18.24 Update `resources/js/pages/projects/edit.tsx`:
    - Page header pattern ("Edit Project")

#### Wave 5b — Sites Pages (depends on Wave 4, parallel with 5a)

- [x] 18.25 Update `resources/js/pages/sites/index.tsx`:
    - Page header ("Sites" title + count subtitle)
    - Table: full-bleed, `<StatusDot>` for status, `font-mono` for domain column
- [x] 18.26 Update `resources/js/pages/sites/show.tsx`:
    - Page header: domain as title (`font-mono`) + status badge
    - All section cards: updated styles (automatic)
    - Status indicators in deployment timeline: semantic `<Badge>` variants
- [x] 18.27 Update `resources/js/pages/sites/create.tsx`:
    - Page header ("Create Site")
- [x] 18.28 Update `resources/js/pages/sites/deploy-settings.tsx`:
    - Page header ("Deploy Settings")
    - Branch/commit display: `font-mono`
- [x] 18.29 Update `resources/js/pages/sites/domains.tsx`:
    - Page header ("Domains")
    - Domain names: `font-mono`
- [x] 18.30 Update `resources/js/pages/sites/env.tsx`:
    - Page header ("Environment Variables")
    - Env var keys/values: `font-mono text-sm`
- [x] 18.31 Update `resources/js/pages/sites/logs.tsx`:
    - Page header ("Logs")
    - Log output: `font-mono text-xs bg-[var(--background)] text-foreground`
- [x] 18.32 Update `resources/js/pages/sites/settings.tsx`:
    - Page header ("Settings")
- [x] 18.33 Update `resources/js/pages/sites/new/index.tsx`:
    - Source selector cards: hover border glow, icon tint
- [x] 18.34 Update `resources/js/pages/sites/new/templates.tsx`:
    - Template cards: selected state uses `border-[var(--border-active)]`
- [x] 18.35 Update `resources/js/pages/sites/new/github.tsx`:
    - Repo list selected: `bg-[var(--surface)] border-l-2 border-[var(--primary)]`
- [x] 18.36 Update `resources/js/pages/sites/new/upload.tsx`:
    - Dropzone: `border-[var(--border)] hover:border-[var(--border-active)]`
    - Drag-over: `border-[var(--primary)] bg-[var(--primary)]/5`
- [x] 18.37 Update `resources/js/pages/sites/new/plan.tsx`:
    - Action items: pending uses `border-l-2 border-[var(--warning)]`, failed uses `border-l-2 border-[var(--destructive)]`, resolved uses `text-muted-foreground`
- [x] 18.38 Update project-namespaced site pages (`resources/js/pages/projects/sites/`):
    - `create.tsx`, `deploy-settings.tsx`, `domains.tsx`, `env.tsx`, `show.tsx` — same patterns as Wave 5b above

#### Wave 5c — Databases + Deployments (depends on Wave 4, parallel with 5a+5b)

- [x] 18.39 Update `resources/js/pages/databases/index.tsx`:
    - Page header ("Databases" + count)
    - Status dots: `<StatusDot>`
    - DB type badges: `<Badge variant="secondary">`
- [x] 18.40 Update `resources/js/pages/databases/show.tsx`:
    - Page header: DB name (`font-mono`) as title
    - Connection detail values: `font-mono`
    - Status: `<StatusDot>`
- [x] 18.41 Update `resources/js/pages/databases/create.tsx`:
    - Page header ("New Database")
- [x] 18.42 Update `resources/js/pages/projects/databases/show.tsx`:
    - Same as 18.40 but project-namespaced
- [x] 18.43 Update `resources/js/pages/deployments/index.tsx`:
    - Page header ("Deployments" + count)
    - Status badges: semantic `<Badge>` variants
    - Commit hashes: `font-mono text-xs`
- [x] 18.44 Update `resources/js/pages/deployments/show.tsx`:
    - Page header: commit hash (`font-mono`) as subtitle under "Deployment"
    - Terminal log: `bg-[var(--background)] font-mono text-xs`
    - `<DiagnosticCard>` and `<HealthCheckBanner>`: updated tokens (automatic from Wave 4)
- [x] 18.45 Update `resources/js/pages/projects/deployments/show.tsx`:
    - Same as 18.44 but project-namespaced
- [x] 18.46 Update `resources/js/pages/projects/show.tsx` (already listed in 5a, cross-check 18.22 covers this)

#### Wave 5d — Mail + Activity + Misc Domain Pages (depends on Wave 4, parallel with 5a-5c)

- [x] 18.47 Update `resources/js/pages/mail/index.tsx`:
    - Page header ("Mail" + domain count)
    - Domain status: `<StatusDot>` or `<Badge>`
- [x] 18.48 Update `resources/js/pages/mail/show-domain.tsx`:
    - Page header: domain name (`font-mono`) as title
    - DNS verification status: `<Badge>` variants
- [x] 18.49 Update `resources/js/pages/mail/create-domain.tsx`:
    - Page header ("Add Mail Domain")
- [x] 18.50 Update `resources/js/pages/activity/index.tsx`:
    - Page header ("Activity")
    - Activity icons and timestamps: semantic colors from palette
- [x] 18.51 Update `resources/js/pages/providers/index.tsx`:
    - Page header ("Providers")
    - Provider cards: updated card styles
- [x] 18.52 Update `resources/js/pages/source-providers/index.tsx`:
    - Page header ("Source Providers")
- [x] 18.53 Update `resources/js/pages/ssh-keys/index.tsx`:
    - Page header ("SSH Keys")
    - Key fingerprints: `font-mono text-xs`

#### Wave 6 — Auth + Onboarding Pages (depends on Wave 3, parallel with Wave 5)

- [x] 18.54 Update `resources/js/pages/auth/login.tsx`:
    - Background: radial gradient from `var(--primary-deep)/20%` to transparent at top
    - Auth card: `bg-[var(--surface)] border-[var(--border)]`
    - Logo mark: centered above card
    - "servctl" wordmark: `font-mono`
    - Page title "Sign In": `font-display text-2xl font-bold`
- [x] 18.55 Update other auth pages (register, forgot-password, verify-email, confirm-password, two-factor):
    - Same background gradient + card treatment as 18.54
    - Page title uses `font-display`
- [x] 18.56 Update `resources/js/pages/onboarding/index.tsx`:
    - Onboarding steps: updated card styles, `<StatusDot>` for completed/pending steps

#### Wave 7 — Error + Guide Pages (depends on Wave 1, parallel with Wave 5+6)

- [x] 18.57 Update `resources/js/pages/errors/error.tsx`:
    - Background: `bg-[var(--background)]`
    - Error code: `text-[var(--primary-bright)] font-display text-8xl font-bold`
    - Message: `text-foreground text-xl`
    - "Go to Dashboard" button: primary variant (automatic)
- [x] 18.58 Update `resources/js/pages/guide.tsx`:
    - Page header ("Guide")
    - Code blocks: `bg-[var(--background)] font-mono`
    - Section headings: `font-display`

### Verification Commands

```bash
npm run format           # Prettier — format resources/
npm run lint             # ESLint — 0 errors
npm run types:check      # TypeScript strict — 0 errors
npm run build            # Vite production build — 0 errors
```

### Acceptance Criteria

- [x] All pages use OKLCH Deep Space color palette — no remaining Zinc/neutral hardcoded colors
- [x] Syne font renders on all page titles and section headings
- [x] Outfit font renders on all body text
- [x] JetBrains Mono remains on all code, IPs, hostnames, hashes, env vars
- [x] `<StatusDot>` component used consistently — no remaining `h-2 w-2 rounded-full bg-green-500` patterns
- [x] Semantic `<Badge>` variants (active/pending/failed/inactive) used — no `bg-green-500`/`bg-red-500`
- [x] Card hover: top border transitions to primary blue (200ms)
- [x] Button hover: lifts -1px with blue shadow (150ms)
- [x] Sidebar: gradient header, 2px left border on active nav item, surface hover
- [x] Auth pages: radial gradient background, Deep Space card
- [x] All pages pass TypeScript strict, ESLint, and Prettier checks
- [x] `npm run build` completes with 0 errors

### Risks / Unknowns

- **Tailwind v4 CSS variable resolution**: OKLCH values must be written correctly in CSS variables; Tailwind v4 should resolve `bg-[var(--surface)]` correctly — verify in Wave 1 before proceeding
- **Syne + Outfit font loading**: `@fontsource` packages provide self-hosted fonts; verify they tree-shake correctly in Vite build (only import needed weights)
- **Existing hardcoded colors**: grep for `bg-zinc-`, `bg-gray-`, `bg-green-`, `bg-red-`, `text-zinc-` patterns across all pages before starting — document count per wave
- **shadcn component regeneration**: If any component was regenerated from shadcn CLI after initial setup, manual edits may be overwritten — keep Wave 2 changes minimal and well-documented

---

## Phase 19: Landing Page + Waitlist + Roadmap (2026-03-16)

### Goal

Replace the placeholder `welcome.tsx` with a conversion-focused "Mission Control" marketing landing page using the Deep Space palette. Add a waitlist/early access system (Laravel + Loops.so + Resend). Add a public `/roadmap` page.

### Milestone A: Landing Page

#### Wave 1 — Foundations (parallel)

- [x] 19A.1 Add CSS keyframe animations to `resources/css/app.css`:
    - `@keyframes scan-beam` — 1px horizontal rule translating top→bottom over hero (10s loop, opacity 0→0.4→0)
    - `@keyframes float-panel` — translateY 0→-10px→0 (5s ease-in-out infinite)
    - `@keyframes terminal-reveal` — opacity 0 + translateY 4px → opacity 1 + translateY 0 (0.4s forwards)
    - `@keyframes fade-in-up` — opacity 0 + translateY 16px → opacity 1 + translateY 0 (0.6s forwards)
    - `.animate-scan-beam`, `.animate-float-panel`, `.terminal-line` (with `--delay` CSS var), `.animate-fade-in-up` helper classes
- [x] 19A.2 Create `resources/js/layouts/landing-layout.tsx`:
    - Fixed top nav: `bg-[var(--background)]/90 backdrop-blur` sticky, logo (real `servctl-logo.png` via `<img>`), nav links (Roadmap, Pricing), "Sign In" ghost button, "Get Started" primary button
    - Footer: logo + "Mission control for your servers", 3 link columns (Product, Resources, Legal), divider, copyright line (no social icons)
    - Props: `children: React.ReactNode`

#### Wave 2 — Landing Page (depends on Wave 1)

- [x] 19A.3 Replace `resources/js/pages/welcome.tsx` entirely with Deep Space landing page using `LandingLayout`:
    - **Hero**: radial blue bloom `bg-[radial-gradient(...)]`, dot-grid inline style, `.animate-scan-beam` overlay, Syne 76px headline (white line 1, `text-[var(--primary-bright)]` line 2), Outfit 18px subheadline, inline email form (`<WaitlistForm>` — email input + "Request Early Access" submit button in one pill row), "View Roadmap →" small text link below the form — NO separate standalone CTA buttons
    - **Connect (Step 01)**: `id="connect"` anchor, text left + browser-chrome mockup right — mock Add Server form card (Name, IP, SSH Key select, Test Connection button in `var(--surface-raised)` card with `var(--border)`)
    - **Deploy (Step 02)**: terminal panel left (`.animate-float-panel` + staggered `.terminal-line` with `--delay` CSS vars) + text right — mock `$` commands → `✓ Deploy complete` success line
    - **Feature Grid**: heading + `grid grid-cols-2 lg:grid-cols-4 gap-4` — 8 cards (Sites, Databases, Workers, Email, SSL, Monitoring, Providers, Activity Log) using `var(--surface)` bg + `var(--border)` border + hover `var(--border-active)` top border
    - **Stats Bar**: `bg-[var(--surface)]` bar — 4 stat blocks: "10,000+ Servers", "99.9% Uptime", "<60s Deploy", "5 Providers"
    - **CTA Banner**: radial glow bg centered, Syne 52px headline "Your next server is waiting.", `<WaitlistForm submitLabel="Get Early Access">` (email input + "Get Early Access" button — different label from hero to avoid redundancy), trust line — NO extra standalone buttons
    - No auth imports, no Inertia shared props — this is a public marketing page
    - Dot-grid: inline `style={{ backgroundImage: 'radial-gradient(var(--border) 1px, transparent 1px)', backgroundSize: '32px 32px' }}`

### Milestone B: Waitlist / Early Access

#### Wave 1 — Schema (parallel)

- [x] 19B.1 Create migration `create_waitlists_table`:
    - `id` (bigIncrements), `email` (string, unique), `name` (string, nullable), `referral_token` (string, unique), `referred_by_id` (foreignId nullable → waitlists.id), `position` (unsignedInteger, default 0), `invited_at` (timestamp nullable), `timestamps`
- [x] 19B.2 Verify Resend mail driver configured: check `MAIL_MAILER=resend` in `.env.example`, `config/mail.php` has `resend` driver entry; add `RESEND_API_KEY=` to `.env.example` if missing

#### Wave 2 — Models (depends on Wave 1)

- [x] 19B.3 Create `app/Models/Waitlist.php`:
    - `$fillable`: email, name, referral_token, referred_by_id, position, invited_at
    - `referredBy()` belongsTo self, `referrals()` hasMany self
    - `isInvited(): bool` → `invited_at !== null`
    - Cast `invited_at` as `datetime`
- [x] 19B.4 Create `database/factories/WaitlistFactory.php` using Faker email, nullable name, unique referral_token (Str::random(12))

#### Wave 3 — Backend (depends on Wave 2)

- [x] 19B.5 Create `app/Http/Requests/StoreWaitlistRequest.php`:
    - `email` required|email|max:255|unique:waitlists
    - `name` nullable|string|max:255
- [x] 19B.6 Create `app/Actions/JoinWaitlist.php`:
    - `handle(StoreWaitlistRequest $request): Waitlist`
    - Generates `referral_token` = `Str::random(12)`, sets `position` = `Waitlist::count() + 1`
    - Creates Waitlist entry
    - Dispatches `WaitlistConfirmationMail` via `Mail::to($waitlist->email)->send()`
    - Returns created Waitlist
- [x] 19B.7 Create `app/Mail/WaitlistConfirmationMail.php` (Markdown mailable):
    - Subject: "You're on the list — servctl early access"
    - Body: position number, referral link (`url('/') . '?ref=' . $waitlist->referral_token`), "We'll send your invite soon" message
    - Template: `resources/views/mail/waitlist-confirmation.blade.php`
- [x] 19B.8 Create `app/Actions/InviteFromWaitlist.php`:
    - `handle(Waitlist $entry): void`
    - Generates `invite_token` = `Str::random(32)`, stores in a new `waitlist_invite_tokens` table OR as a signed URL (use `URL::temporarySignedRoute('waitlist.join', now()->addDays(7), ['token' => $token])`)
    - Sets `invited_at = now()` on the entry
    - Sends `WaitlistInviteMail` via Resend
- [x] 19B.9 Create `app/Mail/WaitlistInviteMail.php` (Markdown mailable):
    - Subject: "Your servctl invite is ready"
    - Body: magic join link, 7-day expiry notice
    - Template: `resources/views/mail/waitlist-invite.blade.php`
- [x] 19B.10 Create `app/Console/Commands/WaitlistInvite.php`:
    - Signature: `waitlist:invite {--batch=50 : Number of entries to invite}`
    - Fetches oldest uninvited entries (`invited_at = null`) ordered by position, limited to `--batch`
    - Calls `InviteFromWaitlist->handle($entry)` for each
    - Outputs count of invited entries
- [x] 19B.11 Create `app/Http/Controllers/WaitlistController.php`:
    - `store(StoreWaitlistRequest $request)`: calls `JoinWaitlist->handle($request)`, returns `back()->with('waitlist_success', true)` OR JSON `{position: N}` for Inertia
    - `join(Request $request, string $token)`: validates signed URL, redirects to `/register?invite_token={token}` (or renders join page)
- [x] 19B.12 Add routes to `routes/web.php`:
    - `Route::post('/waitlist', [WaitlistController::class, 'store'])->name('waitlist.store')`
    - `Route::get('/join/{token}', [WaitlistController::class, 'join'])->name('waitlist.join')`

#### Wave 4 — Frontend (depends on Wave 3)

- [x] 19B.13 Create `resources/js/components/waitlist-form.tsx`:
    - `useForm({ email: '' })` (Inertia form helper), `POST` to `route('waitlist.store')`
    - Input: `type="email"`, placeholder "you@company.com", Deep Space styled (`bg-[var(--surface)] border-[var(--border)]`)
    - Submit button: "Request Early Access" primary variant with loading state
    - Success state: replaces form with "You're on the list! We'll be in touch." confirmation message
    - Error state: inline field error on email
- [x] 19B.14 Create `resources/js/pages/join.tsx` (public Inertia page for `/join/{token}`):
    - Shows "Your invite is ready" Deep Space card
    - "Create your account" button → links to `/register`
    - Expiry notice
    - Uses `LandingLayout`

### Milestone C: Roadmap Page

#### Wave 1 — Route + Controller (parallel with Milestone B)

- [x] 19C.1 Create `app/Http/Controllers/RoadmapController.php`:
    - `index()`: returns `Inertia::render('roadmap', ['items' => [...]])`
    - Hardcoded roadmap data: 3 groups — Shipped (green), In Progress (blue), Coming Soon (muted)
    - Shipped: Server Management, Deployments, Databases, Workers, Email Server, Monitoring
    - In Progress: Landing Page + Waitlist, Activity Log v2, Roadmap Page
    - Coming Soon: Team Collaboration, Billing (Stripe), Documentation (Mintlify), Kubernetes Support
- [x] 19C.2 Add `Route::get('/roadmap', [RoadmapController::class, 'index'])->name('roadmap')` to `routes/web.php` (public, no auth middleware)

#### Wave 2 — Frontend (depends on Wave 1)

- [x] 19C.3 Create `resources/js/pages/roadmap.tsx`:
    - Uses `LandingLayout`
    - Page header: "Roadmap" (Syne) + subtext "What we've shipped and what's coming next"
    - 3-column grid (`grid-cols-1 md:grid-cols-3 gap-6`):
        - **Shipped** — green `<Badge>` header, list of items with `<StatusDot status="active" />` dots
        - **In Progress** — blue `<Badge>` header, items with animated pulse dots (`<StatusDot status="pending" />`)
        - **Coming Soon** — muted `<Badge>` header, items with `<StatusDot status="inactive" />`
    - Each item: card with title + optional description, `var(--surface)` bg

### Tests (write alongside implementation — lessons.md requirement)

#### Wave 1 — Backend Tests (parallel with Milestone B Wave 3)

- [x] 19T.1 `tests/Feature/WaitlistTest.php`:
    - `it('stores a waitlist entry with valid email')` — POST /waitlist → 302, DB has entry, referral_token set
    - `it('rejects duplicate email on waitlist')` → 422 validation error
    - `it('rejects invalid email on waitlist')` → 422 validation error
    - `it('sends confirmation email on signup')` — `Mail::fake()`, assert `WaitlistConfirmationMail` sent
    - `it('join route validates signed url')` — unsigned request → 403
- [x] 19T.2 `tests/Unit/JoinWaitlistTest.php`:
    - `it('assigns sequential position')` — 2 entries → positions 1, 2
    - `it('generates unique referral token')`
- [x] 19T.3 `tests/Feature/WaitlistInviteCommandTest.php`:
    - `it('invites up to batch limit')` — 100 entries → only 50 invited, `invited_at` set, mail sent

#### Wave 2 — Frontend Tests (parallel with Milestone B Wave 4)

- [x] 19T.4 `resources/js/tests/waitlist-form.test.tsx`:
    - Renders email input + submit button
    - Shows success state after mock POST success
    - Shows field error on validation failure

### Future Task (placeholder — do not implement now)

- [ ] FUTURE: Add Mintlify documentation site — integrate after landing page is live and first users onboarded

### Verification Commands

```bash
npm run format           # Prettier — resources/
npm run lint             # ESLint — 0 errors
npm run types:check      # TypeScript strict — 0 errors
npm run build            # Vite production build — 0 errors
./vendor/bin/pint        # PHP formatting clean
./vendor/bin/phpstan analyse  # 0 errors
./vendor/bin/pest --coverage --compact  # All tests pass
```

### Acceptance Criteria

- [ ] `/` landing page renders fully with Deep Space tokens — no hardcoded hex colors
- [ ] Hero section has scan-beam animation, inline email form ("Request Early Access" submit), and "View Roadmap →" text link — no standalone dual buttons
- [ ] Connect + Deploy narrative sections render with browser-chrome / terminal mockup panels
- [ ] Feature grid (8 cards) renders and cards have hover state (border-active top)
- [ ] Stats bar renders 4 metrics
- [ ] CTA banner has single email form (`<WaitlistForm>`) with success state
- [ ] `<WaitlistForm>` POSTs to `/waitlist`, shows confirmation on success, shows validation error on duplicate
- [ ] `POST /waitlist` stores entry, assigns position, sends confirmation email, returns success
- [ ] `php artisan waitlist:invite --batch=50` marks entries invited, sends invite emails
- [ ] `/join/{token}` validates signed URL, renders join page
- [ ] `/roadmap` renders 3-column Kanban (Shipped / In Progress / Coming Soon) with correct items
- [ ] `LandingLayout` nav + footer renders on `/`, `/roadmap`, `/join/{token}`
- [ ] All Pest tests pass; all Vitest tests pass; 100% coverage on new code
- [ ] `npm run build` completes with 0 errors

### Risks / Unknowns

- **Resend driver**: Laravel 12 ships with `resend` driver natively — verify `composer.json` has `resend/resend-php` or `resend/laravel` package; install if missing
- **Signed URLs for invite**: `URL::temporarySignedRoute` requires `APP_KEY` set — valid in all envs
- **WaitlistForm + Inertia routing**: The landing page is a public page — ensure Wayfinder generates `route('waitlist.store')` correctly for unauthenticated users
- **Font loading on public page**: `LandingLayout` must include or inherit the Syne + Outfit font imports from `app.css` — verify fonts load on unauthenticated routes

---

## Phase 20: Simplify Project Creation + Fix Template Detection (2026-03-17) ✓ COMPLETED 2026-03-17

### Goal

Remove unused `repository` and `default_branch` fields from the Project model (they duplicate site-level data) and fix the template detection bug where all templates are detected as "static site" instead of using the template's own metadata.

### Milestone A: Drop Project Repo Fields

#### Wave 1 — Schema + Backend (parallel)

- [x] 20A.1 Create migration `drop_repository_and_default_branch_from_projects`:
    - `Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['repository', 'default_branch']));`
    - Down: re-add both columns as nullable string + string with default 'main'
- [x] 20A.2 Update `app/Models/Project.php`:
    - Remove `'repository'` and `'default_branch'` from `$fillable`
- [x] 20A.3 Update `app/Http/Requests/StoreProjectRequest.php`:
    - Remove `'repository'` and `'default_branch'` validation rules
- [x] 20A.4 Update `app/Http/Controllers/ProjectController.php`:
    - Remove `'repository'` from the `index()` response mapping (line 33)
    - Remove `'repository'` and `'default_branch'` from `update()` validation rules (lines 102-103)
- [x] 20A.5 Update `database/factories/ProjectFactory.php`:
    - Remove `'repository'` and `'default_branch'` from `definition()`

#### Wave 2 — Frontend (depends on Wave 1)

- [x] 20A.6 Update `resources/js/pages/projects/create.tsx`:
    - Remove `repository` and `default_branch` from `useForm` initial data
    - Remove both form field blocks (repository input + default_branch input)
- [x] 20A.7 Update `resources/js/pages/projects/edit.tsx`:
    - Remove `repository` and `default_branch` from the `Project` type
    - Remove both from `useForm` initial data
    - Remove both form field blocks
- [x] 20A.8 Update `resources/js/pages/projects/index.tsx`:
    - Remove the `project.repository` conditional block (lines 168-175)
- [x] 20A.9 Update `resources/js/pages/projects/show.tsx`:
    - Remove the `project.repository` conditional block (lines 180-185)

#### Wave 3 — Tests (depends on Wave 1, 2)

- [x] 20A.10 Update `tests/Feature/ProjectTest.php`:
    - Remove `'repository'` and `'default_branch'` from create/update test data
    - Remove the "rejects invalid repository URL" validation tests (no longer applicable)
    - Verify create/update still work with just `name` + `description`
- [x] 20A.11 Update `tests/Feature/OnboardingTest.php`:
    - No changes needed — OnboardingTest references site-level repository, not project-level

### Milestone B: Fix Template Detection

#### Wave 1 — Add `toDeploymentPlan()` to AppTemplate (parallel with Milestone A)

- [x] 20B.1 Add `toDeploymentPlan(): DeploymentPlan` method to `app/Templates/AppTemplate.php`:
    - Maps template metadata to `DeploymentPlan` DTO:
        - `framework` → `$this->name()`
        - `siteType` → `$this->siteType()`
        - `projectType` → `$this->siteType()`
        - `phpVersion` → parse from `requirements()` (e.g., "PHP 8.2+" → "8.2"), null if no PHP
        - `nodeVersion` → parse from `requirements()` (e.g., "Node 18+" → "18"), null if no Node
        - `services` → parse from `requirements()` (e.g., "MySQL" → ['mysql'])
        - `buildCommands` → derive from siteType (laravel: composer+artisan, nextjs/nuxtjs: npm ci + npm run build, wordpress: [], static: [])

#### Wave 2 — Update TemplateController (depends on Wave 1)

- [x] 20B.2 Update `app/Http/Controllers/TemplateController.php` `scan()` method:
    - Remove the temp directory creation, `ScanProject` call, and cleanup logic
    - Replace with: `$plan = $template->toDeploymentPlan();`
    - Remove the `ScanProject` import and constructor parameter
    - Keep the same Inertia response shape (`plan->toArray()`, `source` array)

#### Wave 3 — Tests (depends on Wave 1, 2)

- [x] 20B.3 Add unit tests for `AppTemplate::toDeploymentPlan()`:
    - Test each template (Laravel, Next.js, Nuxt.js, WordPress, Static) returns correct `DeploymentPlan`
    - Verify framework name, siteType, phpVersion, nodeVersion, services, buildCommands
- [x] 20B.4 Update `tests/Feature/Phase16/TemplateControllerTest.php`:
    - Verify scan endpoint returns correct siteType per template (not 'static' for all)
    - Add test: Next.js template scan returns `siteType: 'nextjs'`
    - Add test: Laravel template scan returns `siteType: 'laravel'`
    - Add test: WordPress template scan returns `siteType: 'wordpress'`

### Verification Commands

```bash
php artisan migrate                    # Migration runs clean
./vendor/bin/pest --coverage --compact # All tests pass, 100% coverage on new code
./vendor/bin/pint --dirty              # PHP formatting clean
./vendor/bin/phpstan analyse           # 0 errors at level 9
npm run build                          # Vite production build — 0 errors
npm run types:check                    # TypeScript strict — 0 errors
```

### Acceptance Criteria

- [x] `projects` table has no `repository` or `default_branch` columns
- [x] Create/edit project forms show only `name` and `description`
- [x] Project index and show pages have no repository/branch display
- [x] Template scan returns correct `siteType` per template (nextjs, laravel, wordpress, nuxtjs, static)
- [x] "Detected Configuration" on plan page shows template's known config (e.g., "Next.js" not "Static Site")
- [x] `ScanProject` is NOT called during template flow — only GitHub and upload flows
- [x] All existing tests pass after migration
- [x] New tests cover `toDeploymentPlan()` for all 5 templates
- [x] PHPStan level 9 clean, Pint clean, `npm run build` clean

### Risks / Unknowns

- **Existing projects with repo data**: Migration drops columns — any existing data is lost. This is intentional since the data was unused metadata. No data migration needed.
- **Factory changes**: Tests using `ProjectFactory` that assert on `repository` or `default_branch` will need updating — covered in Wave 3 tasks.
- **TypeScript types**: Any shared type definitions referencing `Project.repository` or `Project.default_branch` may need updating — check `resources/js/types/` for generated types.

---

## Phase 21: GitHub OAuth Repo Flow (2026-03-17) ✓ COMPLETED 2026-03-18

See PR #12 — all tasks complete, all acceptance criteria met.
