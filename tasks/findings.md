# Brainstorm Findings

---

## Phase 30: Automated Backups Hardening (2026-03-26)

### Problem

Backup infrastructure is 90% built. Three critical bugs: (1) cleanup deletes DB records but not files, (2) restore never updates status to completed, (3) failures are silent with no error details. Also missing manual backup deletion and download.

### Key Decisions

- Fix file cleanup — SSH `rm` expired files before deleting DB records
- Fix restore status — update to `completed`/`failed` after restore job
- Fix error logging — store error message on backup record
- Manual backup deletion — endpoint + UI delete button, removes file + DB record
- Backup download — SFTP download, stream response

### Open Questions

- None

---

## Phase 29: Production Hardening (2026-03-26)

### Problem

Project is ~70% hardened. Three high-impact gaps: (1) flash messages are copy-pasted across 10+ pages with no global system, (2) mobile layout is broken — no sidebar toggle, 77% of pages lack responsive classes, (3) no security headers middleware (CSP, X-Frame-Options).

### Key Decisions

- **Global toast component** — create `<Toaster>` in AppLayout that reads Inertia shared `flash` data. Supports success/error/warning variants. Auto-dismiss after 5s. Replace all per-page flash rendering.
- **Mobile responsive layout** — add hamburger toggle to sidebar in AppLayout. Make sidebar a slide-over on mobile. Add responsive grid classes to top 6 pages: projects/index, servers/show, sites/show, databases/index, servers/index, sites/index.
- **Security headers middleware** — add Laravel middleware for CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy. Applied globally.
- **Scope limit** — NOT touching all 49 pages for responsive. Focus on layout + 6 key pages. Other pages can be hardened incrementally.

### Open Questions

- None

---

## Phase 28: SSL Certificate Management (2026-03-25)

### Problem

Site-level SSL works (certbot + nginx, status tracking, request button), but per-domain SSL has no endpoint, there's no cert expiry visibility, and the server page has no SSL overview.

### Key Decisions

- **Per-domain SSL request endpoint** — extend DomainController with `requestSsl(SiteDomain)` that dispatches a job similar to `RequestSslCertificate` but for a specific SiteDomain. Updates `site_domains.ssl_status`.
- **Cert expiry monitoring** — new `GetSslCertificates` action that SSH execs `certbot certificates` and parses domain + expiry date. Display on server show page and site pages.
- **SSL overview card on server show page** — shows all sites with their SSL status, expiry dates, and quick "Request SSL" / "Renew" actions.
- **No new model** — cert data is transient (parsed from certbot on server), site_domains already has `ssl_status`.
- **Expiry warning threshold** — amber badge when cert expires within 14 days, red when within 7 days or expired.

### Chosen Approach: Focused gap-fill

**Backend:**
- `GetSslCertificates` action: SSH exec `certbot certificates`, parse into `[{domain, expiry, days_remaining}]`
- `RequestDomainSslCertificate` job: like `RequestSslCertificate` but for a SiteDomain record
- Controller endpoints: `GET /servers/{server}/ssl-certificates` (JSON), `POST /projects/{project}/sites/{site}/domains/{siteDomain}/request-ssl`

**Frontend:**
- SSL certificates card on server show page with expiry dates and status
- Per-domain "Request SSL" button on domains page
- Expiry warning badges (green >14d, amber 7-14d, red <7d)

### Open Questions

- None

---

## Phase 27: Server Firewall Management (2026-03-25)

### Problem

No firewall management UI exists. Users can only manage UFW rules via the server terminal. UFW is installed during bootstrap (ports 22, 80, 443) and mail provisioning opens additional ports, but there's no visibility or control from the dashboard.

### Key Decisions

- **Approach B — Action + Controller + Dedicated Card:** Create `GetFirewallRules` action (parses `ufw status numbered`), `ManageFirewallRule` action (add/delete/toggle). Extend `ServerController` with firewall endpoints. Add "Firewall" card to server show page.
- **No new model:** Firewall rules are read directly from UFW via SSH — no database persistence needed. Rules are the source of truth on the server itself.
- **Presets:** Quick-add buttons for common ports (HTTP 80, HTTPS 443, SSH 22, MySQL 3306, PostgreSQL 5432, Redis 6379).
- **Validation:** Port (1-65535), protocol (tcp/udp/both), action (allow/deny), optional source IP (valid IPv4/IPv6 or CIDR).
- **Offline handling:** Disable all firewall actions when server is offline (existing `isServerOffline` pattern).
- **SSH safety:** All user inputs escaped via `escapeshellarg()`. Port validated as integer. Protocol from allowlist. Source IP validated via Laravel's `ip` rule.
- **Toggle UFW:** Enable/disable UFW with confirmation modal (disabling removes all firewall protection).
- **Rule deletion:** By rule number from `ufw status numbered` output. Requires confirmation.

### Chosen Approach: B — Action + Controller + Firewall Card

**Backend:**
- `GetFirewallRules` action: SSH exec `ufw status numbered`, parse output into structured array `[{number, to, action, from, protocol}]` + UFW status (active/inactive)
- `ManageFirewallRule` action: `addRule(port, protocol, action, sourceIp?)`, `deleteRule(number)`, `toggleUfw(enable)`
- Controller endpoints on ServerController: `GET .../firewall` (JSON), `POST .../firewall` (add), `DELETE .../firewall/{number}` (delete), `POST .../firewall/toggle` (enable/disable)
- Form request for add rule validation

**Frontend:**
- Firewall card on server show page (below services card)
- Rules table: number, to (port/protocol), action (allow/deny badge), from (IP or "Anywhere")
- Delete button per rule
- "Add Rule" form: port input, protocol select, action select, optional source IP
- Preset buttons row (HTTP, HTTPS, SSH, MySQL, PostgreSQL, Redis)
- UFW toggle with confirmation modal
- All disabled when server is offline or deleting

### Open Questions

- None

---

## Phase 26: Provider Server Destroy (2026-03-25)

### Problem

Server deletion exists (`ServerController::destroy()`) but never calls provider APIs to destroy the actual VPS. Provider-managed servers (DO/Vultr/Hetzner) keep running and billing after removal from servctl. BYOV servers have no "just unlink" option — deletion runs SSH cleanup even when the user may want to keep the VPS running.

### Key Decisions

- **Two-phase deletion with detach option (Approach C):** Provider servers get "Destroy server" (API delete + local cleanup). BYOV servers get "Remove from servctl" (DB cleanup only, VPS untouched). Both use type-to-confirm.
- **Background job for provider API calls:** `DestroyProviderServer` job handles the async API call. Server marked as `deleting` status immediately. Handles timeouts/retries.
- **Cascade chain:** DeleteSite for each site (existing pattern), delete mail domains (not just nullify), delete databases, then delete server record.
- **Billing warning:** Provider destroy modal shows explicit warning about VPS destruction and billing stop.
- **Mail domain handling:** Mail domains currently use `nullOnDelete` — Phase 26 will explicitly delete them during server destroy (with SSH cleanup for mail configs if server is reachable).
- **No DeleteServer action exists yet** — logic is inline in controller. Extract to `DeleteServer` action.
- **Server factory needs provider states** — add `digitalocean()`, `vultr()`, `hetzner()` states for testing.

### Chosen Approach: C — Two-Phase with Detach Option

**Provider servers (has provider + provider_id):**
1. User clicks "Destroy Server" → ConfirmModal (type server name, billing warning)
2. Controller dispatches `DestroyProviderServer` job, sets status = `deleting`
3. Job: calls provider API (`DELETE /v2/droplets/{id}`, etc.), then runs `DeleteServer` action for local cleanup
4. On success: server record deleted. On failure: status = `destroy_failed`, user can retry.

**BYOV servers (no provider):**
1. User clicks "Remove from servctl" → ConfirmModal (type server name, warning that VPS keeps running)
2. Option checkbox: "Also clean up server files via SSH" (default unchecked)
3. If checked: runs DeleteSite for each site (SSH cleanup), then deletes record
4. If unchecked: just deletes DB records (cascade handles child resources)

**Frontend:**
- Server show page: delete button in danger zone or settings area
- Different modal content based on whether server is provider-managed
- `deleting` status shows spinner/banner on server pages
- `destroy_failed` shows error with retry button

### Open Questions

- None

---

## Hotfix: Server Status Not Syncing (2026-03-22)

### Problem

Two bugs with server status detection:
1. **Offline detection was missing** — `CheckServiceStatus` silently returned `[]` when SSH failed, never updating server status. Fixed: now transitions `active` → `offline` on SSH failure.
2. **Coming back online is broken** — `CheckAllServices` only queries `Server::where('status', 'active')`. Once a server is `offline`, it's never checked again. The server is stuck offline forever even after restarting in Vultr.

Additionally, the server is BYOV (provider/provider_id are null), so provider API sync doesn't apply — SSH connectivity is the only detection mechanism.

### Key Decisions

- Background scheduler (`services:check`) must also check `offline` servers so they can auto-recover
- Manual "Refresh Status" button should be available on the server show page when the server is offline (existing `refreshServices` endpoint already calls `CheckServiceStatus` which transitions `offline` → `active`)
- No blocking API/SSH calls on page load — status syncs happen via background scheduler or manual button click
- Provider API sync (`SyncServerStatus` + `SyncAllServerStatuses`) kept for future provider-managed servers

### Chosen Approach: B — Expand query + manual refresh button

**Backend:**
- `CheckAllServices` query: change `where('status', 'active')` to `whereIn('status', ['active', 'offline'])`

**Frontend:**
- Server show page: make "Refresh Services" button visible/available when server is offline (it may currently be hidden or non-functional for offline servers)

### Open Questions
- None

---

## Phase 20: Simplify Project Creation + Fix Template Detection (2026-03-17)

### Problem

Two UX issues in the site creation flow:
1. **Project creation asks for repository URL and branch** — these fields are unused metadata. The actual repo is specified at the site level. Having them on the project is confusing and redundant.
2. **App template always detects "static site"** — `TemplateController::scan()` runs `ScanProject` on an empty temp directory, which falls through the detection chain to "static". The template's own metadata (`AppTemplate::siteType()`) is ignored.

### Chosen Approach: Approach A — Clean Removal + Template Metadata Fix

**Project simplification:**
- Migration: drop `repository` and `default_branch` columns from `projects` table
- Update `StoreProjectRequest` — remove both validation rules
- Update `ProjectController` — remove from create/edit/update
- Update `create.tsx` and `edit.tsx` — remove both form fields
- Update `Project` model — remove from `$fillable`

**Template detection fix:**
- In `TemplateController::scan()`, build `DeploymentPlan` from `AppTemplate` metadata (siteType, nodeVersion, requirements) instead of running `ScanProject::execute()` on an empty dir
- Keep "Detected Configuration" section on plan page — shows the template's known config (e.g., "Next.js, Node 18+")
- `ScanProject` only runs for GitHub and upload flows (where there's real code to scan)

### Key Decisions
- Drop columns (not just hide) — no use case for project-level repo since site-level is the real link
- Template metadata is authoritative for template flow; ScanProject is for real code only

---

## Phase 21: GitHub OAuth Repo Flow (2026-03-17)

### Problem

Private repos are broken. The scan phase does an unauthenticated `git clone` (fails for private repos). The deployment phase clones server-side with no GitHub auth. The SourceProvider OAuth token exists with `repo` scope but is only used for listing repos — never passed to `git clone`.

### Chosen Approach: Approach B — OAuth-First with Repo + Branch Picker

**Frontend — SourceProvider-aware GitHub page:**
- If no SourceProvider → show "Connect GitHub" card with explanation + connect button
- If SourceProvider exists → searchable repo picker (shadcn `Command` Combobox) + branch picker dropdown
- Repo picker: fetches repos from `GET /source-providers/{id}/repositories` (client-side search of up to 100 repos)
- Branch picker: after repo selected, fetches branches from new `GET /source-providers/{id}/repos/{owner}/{repo}/branches` endpoint
- Branch defaults to repo's `default_branch`
- Eliminates manual URL input entirely

**Backend changes:**
- Update `repositories()` to use `type: 'all'` (include org + collaborator repos, not just owner)
- New endpoint: `GET /source-providers/{id}/repos/{owner}/{repo}/branches` → fetches branches from GitHub API
- `scanGithub()` — accept `source_provider_id` instead of raw URL; build authenticated clone URL: `https://x-access-token:{token}@github.com/{owner}/{repo}.git`
- `DeploySite` — use stored `source_provider_id` to retrieve token for authenticated server-side clone
- After clone on server: `git remote set-url origin {clean_url}` to strip token from git config
- Store `source_provider_id` on Site model for re-deploys (need migration)

**New components:**
- Install shadcn `Command` + `Popover` for searchable repo Combobox
- No new React components needed — inline in `github.tsx`

### Key Decisions
- OAuth-first (not hybrid) — one clean path, no private/public confusion
- GitHub flow requires OAuth connection — manual URL eliminated
- Token cleaned from server post-clone for security
- Branch listing via API (Approach B) — polished UX, fetch branches after repo selection
- Repo search: client-side filtering of fetched repos via Command Combobox
- Org repos included: change `type: 'owner'` to `type: 'all'`
- `source_provider_id` stored on Site model for re-deploy auth

### Existing Code to Leverage
- `SourceProviderController::repositories()` already works — just change `type` param
- `resources/js/pages/projects/sites/create.tsx` has a working `fetchRepos` pattern with `useEffect` + `useState` + fetch
- `SourceProviderTest` already mocks GitHub API with `Http::fake()` — follow same pattern for branches endpoint
- `DeploySiteHandleTest` mocks SSH with phpseclib3 — follow same pattern for token-in-URL tests

---

## Phase 22: Server Reboot + Offline Status Propagation (2026-03-22)

### Problem

Two issues:
1. **Server reboot button is non-functional** — UI button exists in `servers/show.tsx:331-334` but has no onClick handler, no route, no controller method, no action class.
2. **Offline status not propagated** — When a server goes offline, child resources (sites, databases, mail domains) still show "active". Users can attempt impossible actions (deploy, manage workers) on resources whose server is unreachable.

### Key Decisions

- **Reboot mechanism:** `sudo reboot` via SSH for all servers (simplest — works for BYOV and provider-managed)
- **Immediate status update:** Reboot action marks server as `'offline'` immediately after sending the command (don't wait for 5-min poll)
- **No migration needed:** Child resource status is computed at read time, not stored
- **Auto-recovery:** `CheckServiceStatus` (runs every 5 min) already transitions `offline` → `active` when SSH reconnects — children automatically reflect this since they compute from server status
- **UI behavior:** Disable action buttons (deploy, manage workers, etc.) when server is offline

### Chosen Approach: C — Computed Status (No DB Writes on Children)

**Backend:**
- New `RebootServer` action: connects via SSH, sends `sudo reboot`, immediately marks server status as `'offline'`
- New route: `POST /servers/{server}/reboot` in `routes/web.php`
- New controller method: `ServerController::reboot()` — authorize via policy, call action, flash message, redirect back
- Add computed `is_server_online` accessor/attribute to Site, Database, MailDomain models (checks `$this->server->status === 'active'`)
- Activity logging: `LogActivity::log('server.rebooted', $server)`

**Frontend:**
- Wire reboot button onClick → POST to reboot route (with loading state)
- Add confirmation modal before reboot (reuse existing ConfirmModal)
- Pass `server.status` to child resource pages via Inertia props (already available via relationships)
- Disable action buttons (deploy, manage workers, start/stop scheduler, etc.) when `server.status !== 'active'`
- Show "Server offline" banner/badge on site/database/mail pages when server is down

**No changes needed:**
- No migration (computed status, not stored)
- No changes to `CheckServiceStatus` (already handles offline → active recovery)
- No changes to `CheckAllServices` (already queries `['active', 'offline']` servers)

### Existing Code to Leverage
- `SshService::connectToServer()` — SSH connection infrastructure ready
- `TestServerConnection` action — pattern for SSH-based actions with error handling
- `CheckServiceStatus` — already handles offline detection and recovery
- `ConfirmModal` component — reusable for reboot confirmation
- `ServiceStatusUpdated` event — broadcasts server status changes to frontend
- `LogActivity::log('server.rebooted', $server)` — already referenced in test expectations

### Frontend Design Spec

**Reboot button (server show page):**
- Wrap in ConfirmModal (destructive variant, red confirm button)
- Modal: "Reboot server" / "This will immediately reboot the server. All running processes will be interrupted."
- Loading state with spinner while request in flight
- Disabled when server is offline (can't SSH to offline server)

**Server Offline Banner (all child pages):**
- Red alert: `border-red-500/30 bg-red-500/10` with WifiOff icon
- Text: "Server is offline — actions that require SSH are disabled."
- Appears on: server show, site show, database show, mail show-domain, deployment show

**Disabled buttons when server offline:**
- Server show: Reboot, Terminal disabled. Refresh Services + Delete stay enabled.
- Site show: Deploy Now, Provision, Start/Stop Worker, Enable/Disable Scheduler, Check DNS, Enable SSL disabled. Delete Site stays enabled.
- Database show: Backup, Create User, Reset Password, Restore disabled. Delete Database stays enabled.
- Mail show-domain: Toggle Spam/Webmail, Add/Delete Mailbox/Alias, Regenerate DKIM disabled. Delete Domain, Verify DNS, Update Mode stay enabled.
- Deployment show: Rollback disabled.

**Sites list on server show:** When server offline, site status dots show as `offline` (computed, not stored).

### Open Questions
- None
- Token is already encrypted in `SourceProvider` model via Laravel `encrypted` cast

### Security Constraints
- Token must NEVER be exposed to frontend (it's already `$hidden` on the model)
- Token-in-URL is only used server-side (scan clone + deploy clone)
- After server-side clone: strip token from git remote URL
- `source_provider_id` validated for ownership (existing `SourceProviderPolicy`)

### Open Questions — All Resolved
- Branch listing: **API** (Approach B selected) — new endpoint fetches from GitHub API
- Pagination: **Client-side search** via shadcn Command Combobox — 100 repos per page sufficient for v1
- Organizations: **Include all** — change `type: 'owner'` to `type: 'all'`

---

## Phase 19: Landing Page — "Mission Control" (2026-03-16)

### Problem

The current `welcome.tsx` uses hardcoded hex colors incompatible with the Deep Space palette and has no marketing content. The product needs a conversion-focused landing page that shows the actual product UI before signup.

### Chosen Approach: Approach B — "Mission Control" Narrative

Step-by-step storytelling arc: Connect → Deploy → Monitor → Scale. Each section pairs left/right text with a rendered browser-chrome UI mockup panel. Deep Space color scheme throughout.

### Design Decisions

**File**: `docs/design/landing-page.pen` (save from active Pencil canvas)

**Sections** (top to bottom):
1. **Fixed Nav** — logo (AppLogoIcon + "servctl" JetBrains Mono) + Docs/Pricing/Changelog + Sign In + Get Started
2. **Hero** — radial blue bloom gradient, dot-grid bg, Syne 76px headline (white line 1, `--primary-bright` line 2), Outfit 18px subheadline, dual CTAs
3. **Connect (Step 01)** — text left, browser chrome mockup right (Add Server form: name, IP, SSH key card, Test Connection button)
4. **Deploy (Step 02)** — terminal panel left, text right (staggered `$` commands, `✓` success lines, deploy complete indicator)
5. **Feature Grid** — header + 2 rows × 4 cards: Sites, Databases, Workers, Email, SSL, Monitoring, Providers, Activity Log
6. **Stats Bar** — 4 metrics: 10,000+ / 99.9% / <60s / 5 providers
7. **CTA Banner** — radial glow bg, Syne 52px headline, dual buttons
8. **Footer** — logo + tagline, 3 link columns, divider, copyright + social

**Color tokens used** (all Deep Space CSS variables):
- `--background #080D17`, `--surface #0E1628`, `--surface-raised #131D33`
- `--border #1B2D52`, `--border-active #2C7BE8`
- `--primary #2C7BE8`, `--primary-bright #52B4F8`, `--primary-deep #1A3B7A`
- `--success #22C585`, `--warning #E8B84B`
- `--foreground #F0F4FF`, `--muted-foreground #6B7FA8`

**Typography**:
- Display/headings: Syne 700, tracking -0.02em to -0.03em
- Body: Outfit 400/500/600
- Code/data: JetBrains Mono

**Animations** (CSS-only, no framer-motion):
- Hero scan beam: `@keyframes scan-beam` translating 1px horizontal line across hero vertically (10s loop)
- Mockup float: `@keyframes float-panel` translateY 0→-10px→0 (5s ease-in-out)
- Terminal line reveal: staggered `animation-delay` + `@keyframes fade-in` (opacity + translateY 4px)
- Feature card hover: `transition-all duration-200`, border + bg shift
- Primary button glow: `hover:shadow-[0_0_24px_oklch(0.58_0.22_220_/_0.45)]`

**Implementation notes**:
- Replace `welcome.tsx` entirely (current file has incompatible hardcoded hex colors)
- Dot grid background: inline `style` prop with `radial-gradient` + `backgroundSize: '32px 32px'`
- Section anchors: `#connect`, `#deploy`, `#monitor`, `#scale`
- Terminal animation: CSS `animation-fill-mode: forwards` + staggered `animation-delay` per line
- Responsive: `grid-cols-1 md:grid-cols-2` on narrative sections, `grid-cols-2 lg:grid-cols-4` on feature grid

### Early Access / Waitlist Decision

**Approach:** DIY Laravel + Loops.so for email sequences

**CTA copy:** "Request Early Access" (not "Join Waitlist" — sounds exclusive, professional)

**Form placement:** Inline in hero + inline in CTA banner (both mocked)

**Trust line:** "No credit card required · First 100 users get lifetime pricing"

**Schema:** `waitlists` table — `id`, `email`, `name` (nullable), `referral_token`, `referred_by_id`, `position`, `invited_at`, `timestamps`

**Email:** Resend for transactional (free tier: 100/day), Loops.so ($20/mo) for sequences

**Referral mechanic:** unique `?ref=TOKEN` link in confirmation email — tracks referrals, moves user up queue

**Batch invites:** `php artisan waitlist:invite --batch=50` command — converts oldest entries to trial users weekly

**This is a separate implementation phase** from the landing page — implement after landing page is live.

### Roadmap Page

**Route:** `/roadmap` (public, no auth)
**Layout:** Same nav as landing page, "Roadmap" link active state
**Three columns:**
- **Shipped** (green badge) — Server Mgmt, Deployments, Databases + Workers, Email Server, Monitoring
- **In Progress** (blue badge) — Landing Page + Waitlist, Activity Log v2, Roadmap Page
- **Coming Soon** (muted badge) — Team Collaboration, Billing (Stripe), Documentation (Mintlify), Kubernetes Support

**Pencil mockup:** `Roadmap Page` frame in `docs/design/landing-page.pen`

### Confirmed Decisions

1. **Early access invite** — Magic link (`/join/{token}`), single-use, 7-day expiry, `php artisan waitlist:invite --batch=50`
2. **Secondary CTA** — "View Roadmap" (links to `/roadmap`)
3. **Docs** — Skip for now; add **Mintlify** as future task after launch

### Open Questions
- None — design is decision-complete.

---

## Phase 18: Full UI Redesign — Deep Space (2026-03-16)

### Problem

The current UI reads as "default shadcn" — nothing custom or distinctive. Hardcoded status colors, flat cards, generic sidebar, minimal typography hierarchy. The product needs a modern, futuristic but clean aesthetic that matches the brand and stands out from generic admin dashboards.

### Chosen Approach: Approach A — "Deep Space"

Logo-derived blue palette. Precision dark surfaces. Mission-control aesthetic.

### Color Palette (derived from servctl-logo.png)

The logo contains a blue gradient: bright cyan-blue highlights (outer icons) → mid blue (middle ring) → deep indigo-blue (center). Palette derived from this:

| Token                 | OKLCH                   | Approx Hex | Usage                                       |
| --------------------- | ----------------------- | ---------- | ------------------------------------------- |
| Background            | `oklch(0.09 0.015 240)` | `#080D17`  | Page background                             |
| Surface               | `oklch(0.13 0.018 240)` | `#0E1628`  | Card backgrounds                            |
| Surface Raised        | `oklch(0.16 0.018 240)` | `#131D33`  | Hover/elevated cards                        |
| Border                | `oklch(0.22 0.025 240)` | `#1B2D52`  | Default borders                             |
| Border Active         | `oklch(0.50 0.22 220)`  | `#2C7BE8`  | Hover/active borders                        |
| Primary (mid-blue)    | `oklch(0.58 0.22 220)`  | `#2C7BE8`  | Primary actions, active states              |
| Primary Bright (glow) | `oklch(0.72 0.18 215)`  | `#52B4F8`  | Highlights, glow effects                    |
| Primary Deep          | `oklch(0.35 0.20 245)`  | `#1B3E9F`  | Deep accent, sidebar gradient               |
| Foreground            | `oklch(0.95 0.005 240)` | `#EEF2FF`  | Primary text                                |
| Muted Foreground      | `oklch(0.55 0.02 240)`  | `#8896B3`  | Secondary text                              |
| Success               | `oklch(0.65 0.17 155)`  | `#22D3A0`  | Active/online (teal-green, not plain green) |
| Warning               | `oklch(0.78 0.16 65)`   | `#F59E0B`  | Warning states                              |
| Destructive           | `oklch(0.60 0.22 25)`   | `#EF4444`  | Error/destructive                           |

### Typography Changes

- Page titles: `text-3xl font-bold tracking-tight` (up from `text-2xl`)
- Section headings: `text-lg font-semibold tracking-tight`
- Body: `text-sm` (unchanged)
- Mono: `font-mono` (unchanged — JetBrains Mono)
- Muted: tighter — `text-xs text-muted-foreground` for meta info
- Add `letter-spacing: -0.02em` on headings via CSS

### Card Redesign

- Background: `var(--surface)` (blue-tinted dark, not neutral gray)
- Border: `1px solid var(--border)` (blue-tinted, not gray)
- Border-radius: keep `0.625rem`
- On hover: top border transitions to `var(--border-active)` (primary blue)
- No `shadow-sm` — replace with subtle inner glow: `box-shadow: inset 0 1px 0 oklch(0.30 0.025 240)`
- Transition: `border-color 200ms ease, box-shadow 200ms ease`

### Sidebar Redesign

- Background: slightly darker than main (`oklch(0.08 0.015 240)`)
- Header section: subtle gradient `from-[oklch(0.35 0.20 245)] to-[oklch(0.13 0.018 240)]` behind logo
- Active nav item: 2px left border in primary blue + `bg-surface` background
- Inactive nav item: transparent background, muted text
- Hover: `bg-surface` with smooth 150ms transition
- Logo text "servctl" stays monospace

### Status Indicators (replace plain dots)

Replace `h-2 w-2 rounded-full bg-green-500` pattern with 3-layer structure:

- Inner dot: 6px, solid color
- Outer ring: 10px, 20% opacity of same color, absolute positioned
- Active states: CSS `@keyframes pulse` animation on outer ring
- Colors: use new semantic tokens (success teal-green, not green-500)

### Buttons

- Primary: `bg-primary` with subtle gradient overlay (`from-primary/90 to-primary`)
- Hover: translate-y -1px + box-shadow in primary color at 30% opacity
- Transition: 150ms
- Destructive: same lift effect in red
- Ghost: hover background uses `surface-raised`

### Tables

- Header: `bg-surface` (slight tint, not transparent)
- Row hover: `bg-surface-raised` (blue-tinted, not gray)
- Remove inner card padding on tables — full-bleed to card edges
- Border: `border-border` (blue-tinted)

### Page Header Pattern (consistent across all pages)

```
<div className="flex items-start justify-between pb-6 border-b border-border">
  <div>
    <h1 className="text-3xl font-bold tracking-tight">Page Title</h1>
    <p className="text-sm text-muted-foreground mt-1">Subtitle</p>
  </div>
  <Button>Primary Action</Button>
</div>
```

### Badge Variants

- `active`: teal-green background + text
- `pending`: amber background + text
- `failed`: red background + text
- `inactive`: muted background + text
- Remove plain `bg-green-500` / `bg-red-500` throughout

### Micro-animations

| Element             | Animation                             |
| ------------------- | ------------------------------------- |
| Status dot (active) | Outer ring pulse, 2s infinite         |
| Card hover          | Border-color + inner glow, 200ms ease |
| Button hover        | translate-y(-1px) + box-shadow, 150ms |
| Sidebar nav item    | Background fade, 150ms                |
| Skeleton loading    | Shimmer sweep, 1.5s infinite          |
| Page transitions    | None (Inertia handles, keep fast)     |

### Scope — All 57 Pages + 30 UI Components

**Wave 1 — Design Tokens (app.css):** New OKLCH palette, typography scale, animation keyframes
**Wave 2 — Core UI Components:** card, button, badge, table, input, sidebar
**Wave 3 — Layout Shell:** app-sidebar.tsx, app-header.tsx, layouts
**Wave 4 — Shared Components:** status indicators (extracted), loading-button, diagnostic-card, health-check-banner, confirm-modal
**Wave 5 — Domain Pages:** dashboard, servers (index/show/create/terminal), projects (index/show/create/edit), sites (all), databases, deployments, mail, activity, providers, ssh-keys, settings
**Wave 6 — Auth Pages:** login, register, forgot-password, 2FA, verify-email
**Wave 7 — Error & Misc:** error page, onboarding, guide, welcome

### Key Decisions

| Decision        | Choice                             | Reason                                            |
| --------------- | ---------------------------------- | ------------------------------------------------- |
| Color source    | Logo-derived OKLCH palette         | Consistent brand identity                         |
| Background tint | Blue-tinted dark, not neutral gray | Cohesive with logo colors                         |
| Success color   | Teal-green (not green-500)         | Distinguishable from generic                      |
| Card hover      | Top border glow, not shadow        | Subtle, not overdone                              |
| Status dots     | 3-layer with pulse                 | Modern but not distracting                        |
| Tables          | Full-bleed in cards                | Cleaner, more data-forward                        |
| Typography      | Larger headings, tight tracking    | More hierarchy and presence                       |
| Glass/blur      | No — approach A only               | Approach B risk: visual noise on data-dense pages |

### Open Questions

- None — approach approved

---

## Phase 25: Guided Deploy UI (2026-03-25)

### Problem

The deployment detail page shows a raw streaming terminal log as the primary experience. Users (especially non-technical ones) have no sense of progress, no clear "it worked" moment, and no contextual help when something fails. Additional friction points: deploy button has no loading state, list/site pages are static while a deploy runs.

### Key Discoveries

**Backend:**
- `DeploySite` job has 19 sequential steps, cleanly grouped into 7 logical phases
- `DeployLogUpdated` event broadcasts `{deployment_id, log_line, status}` on private channel `deployment.{id}`
- Diagnostic pattern matching already exists (`DiagnoseDeployment`) — produces structured `{title, description, suggestion, steps}`
- Health check (`CheckSiteHealth`) runs post-deploy and stores result in `deployment.diagnostics`

**Frontend (current):**
- Dual-layer real-time: WebSocket (instant) + 3s polling fallback
- Detail page has streaming terminal, status badge, duration timer, health check banner, diagnostic cards
- List/site pages are completely static — no live updates
- Deploy button has no loading state

### Chosen Approach: Approach C Hybrid

**Overview tab** (new default): 7 phase progress cards + post-deploy result card + diagnostic cards
**Logs tab** (preserved): existing raw streaming terminal, 100% unchanged
**Phase detection**: add `phase` field to `DeployLogUpdated` event — minimal backend change
**Active deploy badge**: derive from existing `deployments` prop on site show pages — no extra backend query

### Key Decisions

| Decision | Choice | Reason |
|----------|--------|--------|
| Phase detection | Broadcast `phase` field in event | More reliable than log string parsing |
| Raw log | Preserved in Logs tab | Power users need it; no functionality lost |
| Phase timing | Client-side from WebSocket arrival | Sufficient for UX; avoids server clock sync |
| Active deploy badge | Filter existing deployments prop | No extra N+1 query needed |
| Pre-deploy checklist | Deferred to later | Out of scope for this phase |
| Deploy cancellation | Deferred to later | Out of scope for this phase |

### Open Questions

- Confirm shadcn `Tabs` is installed (verify before implementation)
- Confirm `/deployments/{id}` legacy route is still in active use (if not, skip updating it)

---

## Phase 17: Delete Site + Reusable Confirm Modal (2026-03-16)

### Problem

- `SiteController::destroy()` only calls `$site->delete()` — no SSH cleanup. Orphaned nginx configs, site directories, workers, and databases remain on the server.
- All destructive confirmations across the app use `window.confirm()` or `window.alert()` — non-standard, no type-to-confirm safety.

### Chosen Approach: Approach C — Synchronous `DeleteSite` Action + Generic `ConfirmModal` component

---

### Part 1: `ConfirmModal` React Component

**Generic** — not delete-specific. Replaces all `window.confirm()` and `window.alert()` calls across the app.

**Props:**

```ts
interface ConfirmModalProps {
    title: string;
    description?: string;
    confirmText?: string; // if provided, user must type this to enable the button
    confirmLabel?: string; // default: "Confirm"
    variant?: 'destructive' | 'default'; // default: 'destructive'
    trigger: React.ReactNode; // any button/element that opens the modal
    onConfirm: () => void; // caller handles the Inertia router call
}
```

**Behavior:**

- If `confirmText` is provided → shows input field, confirm button disabled until value matches exactly
- If `confirmText` is omitted → just shows confirm/cancel buttons (no typing required)
- Trigger can be any element — the component wraps it in `DialogTrigger`

**Usage examples:**

```tsx
// Type-to-confirm (site delete)
<ConfirmModal
    title="Delete site"
    description="This will remove all site files, nginx config, and workers."
    confirmText={site.domain}
    trigger={<Button variant="destructive">Delete Site</Button>}
    onConfirm={() => router.delete(route('projects.sites.destroy', ...))}
/>

// Simple confirm (no typing required)
<ConfirmModal
    title="Stop worker"
    confirmLabel="Stop"
    trigger={<Button>Stop</Button>}
    onConfirm={() => router.post(...)}
/>
```

**Placement:** `resources/js/components/confirm-modal.tsx`

**Replace all** existing `window.confirm()` / `window.alert()` calls across pages with `ConfirmModal`.

---

### Part 2: `DeleteSite` PHP Action

**Location:** `app/Actions/DeleteSite.php`

**Provisioning check:**

- If site has never been provisioned (`provisioned_at` is null OR status is `pending`/`provisioning`): skip all SSH cleanup, just delete DB record. Any in-progress provisioning job will fail gracefully when the site is gone.
- If provisioned: run full SSH cleanup sequence below.

**SSH cleanup sequence (provisioned sites):**

1. Stop workers — kill pm2 (`pm2 delete {domain}-worker 2>/dev/null || true`) and Laravel queue workers (`pkill -f queue:work.*{domain} 2>/dev/null || true`)
2. Remove supervisor configs — `/etc/supervisor/conf.d/worker-{domain}.conf`, `/etc/supervisor/conf.d/reverb-{domain}.conf` + `supervisorctl reread && supervisorctl update`
3. Remove nginx config — `rm -f /etc/nginx/sites-enabled/{domain}` + `rm -f /etc/nginx/sites-available/{domain}` → `sudo nginx -t && sudo systemctl reload nginx`
4. Remove site directory — `rm -rf /home/deploy/{domain}/`
5. If `$deleteDatabase = true` AND site has a linked database:
    - Drop database users via SSH (`DROP USER '{username}'@'%'` for MySQL or `DROP ROLE IF EXISTS` for PostgreSQL)
    - Drop the database (`DROP DATABASE IF EXISTS`)
    - Delete DatabaseUser records
    - Delete Database record
6. `$site->delete()` — cascades: Deployments, EnvironmentVariables, SiteDomains

**Error handling:** Try-catch SSH block — log errors with `Log::warning()`, never throw. DB delete always runs even if SSH fails.

**All user values through `escapeshellarg()`** — domain, database name, usernames.

---

### Part 3: Controller + Frontend wiring

**`SiteController::destroy()`** — updated to:

```php
public function destroy(Project $project, Site $site, DeleteSiteRequest $request): RedirectResponse
{
    $this->authorize('delete', $site);
    app(DeleteSite::class)->execute($site, deleteDatabase: $request->boolean('delete_database'));
    return to_route('projects.show', $project);
}
```

**`DeleteSiteRequest`** — validates `delete_database` boolean.

**Frontend modal** (in `sites/show.tsx`) — replaces current `window.confirm()`:

```tsx
<ConfirmModal
    title="Delete site"
    description="Removes all server files, nginx config, and active workers. This cannot be undone."
    confirmText={site.domain}  // or site.server.ip_address if no domain set
    trigger={<Button variant="destructive">Delete Site</Button>}
    onConfirm={() => router.delete(..., { data: { delete_database: deleteDb } })}
>
    {/* Optional checkbox for linked database rendered as modal children */}
    {site.linked_database && (
        <Checkbox ... />
    )}
</ConfirmModal>
```

---

### Key Decisions

| Decision              | Choice                                                 | Reason                                                                        |
| --------------------- | ------------------------------------------------------ | ----------------------------------------------------------------------------- |
| Confirmation text     | Site domain or IP address                              | Unambiguous — user knows exactly what they're deleting                        |
| Confirm text optional | Yes — `confirmText` prop optional                      | Not all actions need type-to-confirm; simple confirmations just need a button |
| DB cleanup            | User's choice (checkbox in modal)                      | Linked DB may have data user wants to keep                                    |
| SSH failure           | Non-fatal — log + continue                             | DB cleanup must succeed even if server unreachable                            |
| Unprovisioned sites   | Skip SSH, delete DB record only                        | No server resources exist yet                                                 |
| Reusability           | Generic `ConfirmModal` replaces all `window.confirm()` | Consistent UX across servers, databases, projects                             |
| Synchronous           | Action (not Job)                                       | SSH cleanup is fast (<2s), no queue needed                                    |

### Open Questions

- None — approach approved

---

## App Name

**servctl** — servctl.com (purchased)

## Problem Statement

Build a self-managed SaaS platform (cPanel + auto-deploy) that supports:

- **Bring Your Own VPS**: users register existing VPS instances, platform reads actual resources
- **Platform-Provisioned VPS**: control plane creates VPS via provider APIs (Hetzner, DigitalOcean, Vultr)

Target: small-launch, Singapore-first, lean self-managed. Commercial positioning: "Bring your own server or let us create one for you."

## Tech Stack (Agreed)

- **Backend**: Laravel (PHP 8.4+, Actions pattern, strict models, Nuno Maduro conventions)
- **Frontend**: React + TypeScript
- **Glue**: Inertia.js
- **UI Kit**: shadcn/ui (custom UI, not using Breeze defaults)
- **Real-time**: Laravel Reverb + Echo (deploy logs, server status, resource metrics)
- **Scaffold**: Nuno Maduro's Laravel starter kit via `/laravel-new`
- **Dev tooling**: claude-skills-laravel plugin (Larastan L9, Pest, Pint, Rector)

## Architecture (from plan)

- 4 logical node types: Control Plane, App Nodes, Data Nodes, Mail Nodes
- Docker-based workload isolation on Linux VPS nodes
- Control plane never hosts customer workloads
- v1 target: 20-50 active apps, single region (Singapore)

## v1 Ship Order

1. Bring Your Own VPS (first shipping path)
2. Platform-Provisioned VPS (Hetzner, DO, Vultr)
3. Mail hosting deferred until dedicated mail tier exists

## Key Decisions

- Custom UI with shadcn — not using Breeze/Jetstream auth scaffolding defaults
- Laravel Reverb for WebSocket real-time features (deploy logs, server monitoring)
- Docker per-host orchestration (no Kubernetes in v1)
- Ubuntu LTS as primary OS target
- Managed object storage for backups/artifacts where possible

## Open Questions

- Auth strategy: custom auth or adapt starter kit auth with custom UI?
- Billing provider: Stripe? Paddle? (plan mentions billing logic on control plane)
- Agent communication: SSH-based commands or dedicated agent daemon on managed nodes?
- Monitoring stack: built-in metrics collection or integrate with external tools?
- CI/CD integration scope for v1 (GitHub/GitLab webhooks for auto-deploy?)

## Stack Detection (auto-generated by /laravel-init)

- Framework: Laravel 12
- Stack: Inertia + React (TypeScript)
- PHP: 8.4
- Testing: Pest v4
- Tools: PHPStan level 9, Rector, Pint

---

## Guide Page (2026-03-14)

### Problem

Users need an in-app tutorial covering all servctl workflows.

### Decision

Single scrollable guide page at `/guide` with anchor-linked TOC on right, content on left. 12 sections: Getting Started, Servers, Providers, Projects, Sites, Deployments, Env Vars, Databases, Workers, Domains, GitHub Integration, Email.

### Approach

- Static Inertia page via `Route::inertia` (no controller)
- "Guide" sidebar item with BookOpen icon
- Each section: intro + numbered steps referencing UI locations
- Uses existing Card/shadcn components, dark theme

---

## Functional Email System (2026-03-14)

### Problem

The Email page is UI-only. Creating mailboxes/aliases saves to the DB but doesn't provision anything on the actual VPS. Users need fully functional email hosting: send, receive, IMAP client access, spam filtering, and optional webmail.

### Current State

- **Working:** CRUD for domains/mailboxes/aliases (DB only), DNS verification, full React UI, authorization policies
- **Missing:** All server-side provisioning — no Postfix, Dovecot, DKIM, spam filter, or SSH commands
- **SSL:** Certbot installed during bootstrap, but mail-specific certs not yet requested
- **Firewall:** Only ports 22, 80, 443 open — mail ports (25, 587, 993) blocked

### Chosen Approach: Postfix + Dovecot + OpenDKIM + rspamd

Industry-standard self-hosted mail stack (same as cPanel, Plesk, RunCloud).

| Component         | Role                                                                       |
| ----------------- | -------------------------------------------------------------------------- |
| **Postfix**       | SMTP — sends and receives mail                                             |
| **Dovecot**       | IMAP — mailbox access via clients (Thunderbird, Apple Mail, etc.)          |
| **OpenDKIM**      | DKIM signing for outbound mail (auto-generated, manual override supported) |
| **rspamd**        | Spam filtering (modern, fast, low memory, has web UI)                      |
| **Roundcube**     | Webmail (optional, auto-provisioned per domain)                            |
| **Let's Encrypt** | TLS certs for mail.{domain} (SMTP/IMAP encryption)                         |

### Key Decisions

- Mail runs on the same VPS the user registered (no dedicated mail server for v1)
- DKIM keys auto-generated on domain creation, with option to manually override
- Webmail (Roundcube) is opt-in per domain, automated installation
- rspamd chosen over SpamAssassin (faster, lower memory, modern)
- Firewall ports (25, 587, 465, 993) opened during mail provisioning
- Virtual mailbox setup (not system users) — Dovecot manages mailbox storage

### Implementation Pieces

1. **`ProvisionMailDomain` job** — installs mail stack on VPS via SSH (idempotent), generates DKIM, configures virtual domains
2. **`ProvisionMailbox` action** — creates virtual mailbox user on server via SSH
3. **`ProvisionMailAlias` action** — updates Postfix virtual alias map via SSH
4. **`RemoveMailbox` / `RemoveMailAlias` actions** — cleanup via SSH
5. **`RemoveMailDomain` action** — removes domain config from Postfix/Dovecot
6. **`EnableWebmail` job** — installs Roundcube on nginx (optional per-domain)
7. **Firewall** — open mail ports during provisioning
8. **TLS** — certbot for `mail.{domain}` subdomain
9. **UI updates** — provisioning status indicators, DKIM key display, webmail toggle, IMAP/SMTP connection info for clients

### Open Questions

- None — approach approved

---

## Fix Security Settings Page Navigation (2026-03-15)

### Problem

Clicking "Security" in the settings sidebar redirects to Fortify's standalone "Confirm your password" page (centered card, no sidebar) instead of loading the Security settings page inline within SettingsLayout — breaking consistency with Profile and Appearance pages.

### Root Cause

`SecurityController.php:26` applies `password.confirm` middleware on the `edit` action. Because `confirmPassword => true` in `config/fortify.php:154`, Fortify intercepts and redirects to `/user/confirm-password` before the Security page loads.

### Chosen Approach: Remove `password.confirm` middleware from SecurityController

- The current password field in the update form already validates the user's identity (`PasswordUpdateRequest`)
- The 2FA setup modal has its own confirmation flow
- The Fortify `password.confirm` middleware is redundant and breaks navigation consistency
- Profile and Appearance pages have no such middleware — Security should match

### Changes Required

1. `SecurityController.php` — remove the `HasMiddleware` interface and the `middleware()` method entirely
2. No config changes needed — `confirmPassword` can stay `true` for other Fortify features

### Open Questions

- None — approach approved

---

## Seamless Database Experience (2026-03-15)

### Problem

Creating a database and connecting it to a deployed app requires 5+ manual steps: create database, create database user, link to site, redeploy. Credentials are hard to find after creation (encrypted, never shown again). Env var format is hardcoded to Laravel conventions — Node/Nuxt apps use `DATABASE_URL` connection strings instead.

### Current State

- **Database creation:** Creates only the DB — no user auto-generated
- **User creation:** Manual step with username + password input
- **Link to site:** Separate action that writes 6 Laravel-specific env vars (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`)
- **Credential visibility:** Password encrypted and never shown again after creation
- **Framework support:** Only Laravel env var format — no `DATABASE_URL` connection string
- **Site creation:** No option to create a database inline
- **Site detail:** No database section — must navigate to databases separately

### Chosen Approach: "Seamless Database" (Approach B with 2a + 2b)

Make database creation a one-step operation that auto-generates credentials, shows them clearly, and links to sites with framework-aware env var formats.

#### 1. Auto-generate database user on database creation

- When a database is created, auto-generate a user: `{dbname}_user` + random 32-char password
- No separate "create user" step needed (manual user creation still available for advanced use)
- Show credentials immediately after creation in a "Connection Details" card

#### 2a. "Database" card on Site Detail page (existing sites)

- Site detail page gets a "Database" section
- **No database linked:** Shows "Add Database" button
    - Click → modal with: database name (pre-filled from domain, e.g., `myapp_prod`), type (MySQL/PostgreSQL)
    - One action → creates DB + user + links env vars + shows credentials
- **Database already linked:** Shows connection info with reveal/copy buttons, option to unlink

#### 2b. "Link to Site" on Database Create page (database-centric flow)

- Database creation form gets an optional "Link to Site" dropdown
- Select a site → after DB + user creation, auto-links env vars
- Credentials shown on the database detail page

#### 3. Framework-aware env var linking

When linking a database to a site, write env vars based on site type:

- **Laravel sites:** `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- **Node/Nuxt/Next sites:** `DATABASE_URL=mysql://user:pass@host:port/dbname`
- **Both formats** written regardless of type (primary format + secondary)

#### 4. Connection Details card on Database Detail page

Permanent card on the database show page:

| Field             | Example                                 |
| ----------------- | --------------------------------------- |
| Host              | `192.168.1.10`                          |
| Port              | `3306`                                  |
| Database          | `myapp_prod`                            |
| Username          | `myapp_prod_user`                       |
| Password          | `••••••••` (reveal + copy)              |
| Connection String | `mysql://user:pass@host:3306/db` (copy) |

Plus framework-specific copy blocks:

- Laravel `.env` block
- Node `DATABASE_URL` one-liner

#### 5. Site creation form — optional database toggle (new sites)

- Collapsible "Database" section in the create site form
- Toggle: "Create a database for this site"
- Auto-fills: database name from domain, type auto-detected or selectable
- Shows generated credentials before submitting
- `SiteController::store()` chains: create site → create DB → create user → link env vars → provision → deploy

### Key Decisions

- Auto-generated username format: `{dbname}_user` (predictable, readable)
- Password: 32-char random (Str::random(32))
- Both env var formats written (Laravel + DATABASE_URL) so users can use either
- Existing manual user creation preserved for advanced use cases
- Credentials always viewable via reveal button on database detail page (decrypted from `password_encrypted`)

### Open Questions

- None — approach approved

---

## Phase 14: Comprehensive Activity Logging (2026-03-15)

### Problem

Activity logging only covers 7 out of 50+ user-facing operations (~14% coverage). Database, mail, provider, environment variable, site domain, and many site/server operations are completely unlogged. The activity page is also limited — no pagination, no filtering, hardcoded to 50 entries.

### Current State

**Logged (7 actions in 4 controllers):**

- `project.created`, `project.deleted` (ProjectController)
- `server.created`, `server.deleted` (ServerController)
- `site.created` (SiteController)
- `site.deployed`, `site.rollback` (DeployController)

**Not logged (40+ operations):**

- All database operations (create, delete, user create/delete, link/unlink, backup, restore)
- All mail operations (domain CRUD, mailbox CRUD, alias CRUD, spam toggle, webmail toggle, DKIM regen)
- Site deletion, settings update, SSL request, provisioning, worker/scheduler management
- Provider credentials CRUD, source provider connect/disconnect
- Environment variable changes, site domain changes

**Frontend limitations:**

- No pagination (last 50 entries only)
- No filtering by resource type or action
- Frontend has icon configs for `database.created`/`database.deleted` but they're never triggered

### Chosen Approach: Observer for CRUD + Manual for Custom Actions (Approach B)

**1. `LogsActivity` trait + Observer for automatic CRUD logging:**

- Trait added to all models that should be tracked
- Observer auto-logs `created`, `updated`, `deleted` model events
- Action names derived from model: `database.created`, `server.deleted`, `mail_domain.updated`
- Properties auto-captured from model attributes (configurable per model)

**2. Manual `LogActivity::log()` for domain-specific actions:**

- Deploy, rollback, backup, restore, link/unlink, toggle spam, enable/disable webmail, DKIM regeneration
- These get semantic action names: `database.backup_started`, `mail.spam_filtering_enabled`, `site.ssl_requested`
- Called explicitly in controllers/jobs where the action happens

**3. Frontend: Pagination + Filtering:**

- Cursor-based pagination (efficient for append-only logs)
- Filter by resource type dropdown (Server, Site, Database, Mail, Provider, etc.)
- Filter by action type (created, deleted, deployed, etc.)
- Infinite scroll or "Load more" pattern

### Models to Add `LogsActivity` Trait

All relevant models: Project, Server, Site, Deployment, Database, DatabaseUser, MailDomain, Mailbox, MailAlias, SourceProvider, ProviderCredential, EnvironmentVariable, SiteDomain, Service, DatabaseBackup

Exclude: ServerMetric (too noisy), ActivityLog (self-referential), ServerSshKey (internal)

### Custom Actions to Log Manually

| Action            | Key                                  | Where                       |
| ----------------- | ------------------------------------ | --------------------------- |
| Deploy            | `site.deployed`                      | DeployController (existing) |
| Rollback          | `site.rollback`                      | DeployController (existing) |
| Test connection   | `server.connection_tested`           | ServerController            |
| Bootstrap         | `server.bootstrap_started`           | ServerController            |
| SSL request       | `site.ssl_requested`                 | SiteController              |
| Site provisioning | `site.provisioned`                   | SiteController              |
| Database backup   | `database.backup_started`            | DatabaseController          |
| Database restore  | `database.restore_started`           | DatabaseController          |
| Database link     | `database.linked_to_site`            | DatabaseController          |
| Database unlink   | `database.unlinked_from_site`        | DatabaseController          |
| Password reset    | `database_user.password_reset`       | DatabaseController          |
| DNS verify        | `mail_domain.dns_verified`           | MailController              |
| DKIM regenerate   | `mail_domain.dkim_regenerated`       | MailController              |
| Mail mode change  | `mail_domain.mode_changed`           | MailController              |
| Spam toggle       | `mail_domain.spam_filtering_toggled` | MailController              |
| Webmail toggle    | `mail_domain.webmail_toggled`        | MailController              |
| GitHub connect    | `source_provider.connected`          | SourceProviderController    |

### Phase 14 Open Questions

- None — approach approved

---

## Phase 15: Preset-Based Worker Configuration (2026-03-15)

### Problem

The Workers & Schedulers section only has start/stop buttons with no settings UI. The backend already stores `worker_connection`, `worker_queue`, and `worker_tries` on the Site model, but the frontend has no way to edit them. Additionally, the worker is hardcoded to `php artisan queue:work` — completely useless for Node/Next.js/Nuxt.js projects.

### Current State

- **Backend:** 3 configurable fields exist in DB (`worker_connection`, `worker_queue`, `worker_tries`) — never exposed in UI
- **Frontend:** Only start/stop (worker) and enable/disable (scheduler) buttons
- **Worker command:** Hardcoded to `php artisan queue:work {connection} --queue={queue} --tries={tries}`
- **Scheduler:** Hardcoded to `php artisan schedule:run` via cron — only useful for Laravel
- **Site types:** `laravel`, `laravel-echo`, `nextjs`, `nuxtjs`, `nodejs`, `static`
- **Node deploys already use pm2** for the main process (`DeploySite.php:245-276`)

### Chosen Approach: Preset-Based Worker Configuration (Two-Track UX)

Smart defaults per site type with full customizability.

#### 1. Laravel Preset (Guided Form)

For `laravel` / `laravel-echo` sites, show a structured form with individual fields:

| Field      | Type     | Default | Notes                            |
| ---------- | -------- | ------- | -------------------------------- |
| Connection | dropdown | redis   | redis, database, sqs, beanstalkd |
| Queue      | text     | default | comma-separated queue names      |
| Tries      | number   | 3       | min 1                            |
| Timeout    | number   | 90      | seconds, min 0                   |
| Sleep      | number   | 3       | seconds between polls            |

Fields assembled into: `php artisan queue:work {connection} --queue={queue} --tries={tries} --timeout={timeout} --sleep={sleep}`

#### 2. Node Preset (Generic Command)

For `nextjs` / `nuxtjs` / `nodejs` sites, show a free-text command field:

| Field     | Type | Default          | Notes                                               |
| --------- | ---- | ---------------- | --------------------------------------------------- |
| Command   | text | (empty)          | e.g., `node worker.js`, `npx ts-node src/worker.ts` |
| Directory | text | site deploy path | editable working directory                          |

Worker runs under pm2 (already installed for Node deploys) — gives auto-restart for free.

#### 3. Static Sites

Hide the Workers & Schedulers section entirely — static sites have no background processes.

#### 4. Scheduler

- **Laravel sites:** Keep current behavior (`php artisan schedule:run` every minute via cron)
- **Node sites:** Hide scheduler section (Node apps use in-process scheduling like node-cron)
- No scheduler configuration needed beyond enable/disable

### Schema Changes

- Add `worker_timeout` (integer, nullable, default 90) to `sites` table
- Add `worker_sleep` (integer, nullable, default 3) to `sites` table
- Add `worker_command` (string, nullable) to `sites` table — stores raw command for Node sites
- Existing columns (`worker_connection`, `worker_queue`, `worker_tries`) stay as-is

### Backend Changes

- `ManageWorker::start()` — for Laravel: use structured fields to build artisan command with `--timeout` and `--sleep` flags. For Node: run `worker_command` under pm2.
- `ManageWorker::stop()` — for Node: use `pm2 delete` instead of `pkill`
- `SiteController` — add `updateWorkerSettings()` endpoint to save config before starting
- Validation: Laravel fields validated individually. Node command validated for basic safety (no `&&`, `;`, pipes — prevent command chaining).

### Frontend Changes

- Workers & Schedulers card: add settings form above start/stop buttons
- Conditional rendering based on `site.type`:
    - Laravel/Laravel-Echo → structured form with dropdowns and inputs
    - Node/Next/Nuxt → command + directory text fields
    - Static → hide entire section
- Settings saved via PUT before worker is started
- Show current config as subtitle text (as it does now, but editable)

### Key Decisions

- Two-track UX (structured vs generic) rather than a single command field for all types
- pm2 for Node workers (already installed, gives auto-restart)
- nohup for Laravel workers (existing behavior, supervisor is a v2 upgrade)
- Hide workers entirely for static sites
- Hide scheduler for Node sites
- New columns for timeout/sleep/command rather than a JSON blob

### Open Questions

- None — approach approved

---

## Phase 16: One-Click App Templates (2026-03-15)

### Problem

Deploying an app on servctl requires 5+ manual steps (create project, add server, create site, configure Git, deploy) and assumes Git knowledge. Non-technical users can't deploy common apps like WordPress without developer help. There's no way to upload a ZIP file, no pre-deploy validation, and no actionable error messages when deployments fail.

### Current State

- **Deployment is Git-only** — no file upload, no template gallery
- **No pre-deploy validation** — deploys happen immediately, fail at runtime if config is missing
- **Error messages are raw** — stderr from SSH commands shown as-is, no fix suggestions
- **6 site types supported:** laravel, laravel-echo, nextjs, nuxtjs, nodejs, static
- **Runtime detection exists** — `DetectProjectRuntime` reads composer.json/package.json/.nvmrc
- **Default env vars exist** — `SetupDefaultEnvVars` sets framework-specific defaults
- **WordPress not supported** — no download-from-source flow, no wp-config.php generation

### Chosen Approach: Config-Based Templates + Scan Engine + 3-Layer Error Handling (Approach A)

Three deployment sources that converge into a single Deployment Plan screen with smart dependency scanning, a blocking pre-deploy checklist, and actionable error messages with fix suggestions at every layer.

#### Deployment Sources

**1. Template Gallery** — Pre-built app templates (config-based PHP classes, not DB records)

- v1 templates: WordPress, Laravel, Next.js, Nuxt.js, Static HTML
- Each template defines: source (URL/repo), site type, default env vars, required services, linked dirs/files
- One-click: select template → auto-fills everything → review checklist → deploy

**2. GitHub Repo** — Connect existing repository

- Enter repo URL (or select from connected GitHub account)
- Clone to temp directory → scan → show Deployment Plan
- Auto-detects framework, runtimes, dependencies, required env vars

**3. ZIP Upload** — Upload application as ZIP file

- Any framework supported (not WordPress-only)
- Upload → extract to temp → scan → show Deployment Plan
- Max size: 500MB, validates ZIP integrity
- Auto-detects framework same as GitHub flow

#### Site Creation Flow (Updated)

```
"New Site" button → Choose source:
  ├─ Template Gallery → pick template → auto-fills everything
  ├─ GitHub Repo → enter URL → clone to temp → scan
  └─ ZIP Upload → upload → extract to temp → scan
         │
         ▼
   Deployment Plan Screen (all 3 converge here)
   ├─ Detected: framework, runtime versions, dependencies
   ├─ Action Items (BLOCKING): missing env vars, required services
   ├─ Auto-resolved: runtime install, extension install, DB creation
   └─ [Deploy] button (disabled until all blocking items resolved)
         │
         ▼
   Existing DeploySite pipeline (unchanged)
```

The existing "advanced" site creation flow (project → server → site → Git → deploy) remains available for power users.

#### ProjectScanner — Smart Dependency Detection

New `ProjectScanner` action that analyzes any project source and returns a `DeploymentPlan` DTO:

**What it scans:**

- `composer.json` → PHP version, extensions (`ext-gd`, `ext-redis`, etc.), framework detection
- `package.json` → Node version, build scripts, framework detection (next, nuxt)
- `.env.example` → required environment variables (keys without default values become action items)
- `.nvmrc` / `.node-version` → exact Node version requirement
- `Dockerfile` → detect if project expects Docker (surface as info, not error)
- `wp-config-sample.php` → WordPress detection, DB requirement
- `requirements.txt` / `Pipfile` → Python detection (future, surface as unsupported)

**What it returns (DeploymentPlan DTO):**

- `framework`: detected framework name
- `runtimeRequirements`: array of {type, version, installed}
- `extensionRequirements`: array of {name, installed}
- `serviceRequirements`: array of {type: mysql|postgresql|redis, required, available}
- `environmentVariables`: array of {key, value, required, description}
- `actionItems`: array of {type, title, description, suggestion, blocking, resolved}
- `warnings`: array of non-blocking info messages
- `detectedBuildCommands`: array of detected build commands

#### Pre-Deploy Checklist (Blocking)

| Category          | Example Item                                    | How User Resolves                      |
| ----------------- | ----------------------------------------------- | -------------------------------------- |
| **Env Vars**      | `STRIPE_SECRET_KEY` required but not set        | User enters value in inline form       |
| **Database**      | App requires MySQL but none linked              | User clicks "Create Database" (inline) |
| **PHP Extension** | `ext-gd` required but not installed             | Auto-install button (runs via SSH)     |
| **Node Version**  | Needs Node 22, server has Node 20               | Auto-upgrade button                    |
| **Service**       | Redis required but not running                  | Auto-install button                    |
| **Manual**        | "Set up Stripe webhook at dashboard.stripe.com" | User checks checkbox when done         |

Deploy button disabled until all blocking items show green checkmarks.

#### WordPress Template — Special Handling

1. Downloads latest WordPress from `wordpress.org/latest.zip`
2. Extracts to release directory
3. Auto-creates MySQL database + user (using existing `CreateDatabaseJob`)
4. Generates `wp-config.php` with DB credentials + salts (from wordpress.org/secret-key API)
5. Sets site type to PHP-FPM (same Nginx config as Laravel)
6. User visits domain → sees WordPress setup wizard

No WP-CLI, no plugin management — just install and hand off to the user.

#### 3-Layer Error Handling with Fix Suggestions

Every error: **What happened** → **Why** → **How to fix it**

**Layer 1: Pre-Deploy Scan Errors (on Deployment Plan screen)**

| Error                   | User Sees                                        | Suggested Fix                                                           |
| ----------------------- | ------------------------------------------------ | ----------------------------------------------------------------------- |
| Missing PHP extension   | "Your app requires `gd` but it's not installed." | "Click 'Install' to add it automatically."                              |
| Node version mismatch   | "Your app needs Node 22, server has Node 20."    | "Click 'Upgrade' to install Node 22."                                   |
| Missing env var         | "Your app requires `STRIPE_SECRET_KEY`."         | "Enter your Stripe secret key. Find it at dashboard.stripe.com/apikeys" |
| No database             | "Your app needs MySQL but none available."       | "Go to Server Settings to install MySQL first."                         |
| ZIP too large           | "File is 520MB. Maximum is 500MB."               | "Remove node_modules, vendor, .git from your ZIP."                      |
| Invalid ZIP             | "Not a valid ZIP archive."                       | "Make sure you're uploading a .zip file."                               |
| Git clone failed (auth) | "Can't access repository. May be private."       | "Connect GitHub in Settings > Source Providers."                        |
| Git clone failed (404)  | "Repository not found."                          | "Check the URL: https://github.com/user/repo"                           |

**Layer 2: Deploy-Time Errors (in deploy log)**

| Error Pattern          | Detection                 | Suggested Fix                                                               |
| ---------------------- | ------------------------- | --------------------------------------------------------------------------- |
| composer install fails | Exit code, stderr         | "Check `composer.json` for syntax errors. Run `composer validate` locally." |
| npm ci fails           | Exit code, stderr         | "Lock file out of sync. Run `npm install` locally and commit lock file."    |
| npm run build fails    | Exit code                 | "Build error — usually TypeScript or import. Fix locally, push again."      |
| migrate fails          | SQL error in output       | "Migration conflict. Check migration files for duplicate tables."           |
| Permission denied      | stderr match              | "Run: `chown -R www-data:www-data /home/deploy/{domain}` in Terminal."      |
| Disk full              | `No space left on device` | "Delete old deployments or increase disk space."                            |
| Port in use            | `EADDRINUSE`              | "Port 3000 taken. Change PORT in Environment Variables."                    |
| Memory exhausted       | `Allowed memory size`     | "Add `COMPOSER_MEMORY_LIMIT=-1` to env vars, or increase RAM."              |

**Layer 3: Post-Deploy Health Check**

After deploy succeeds, HTTP request to site. If unhealthy:

| Error             | Detection        | Suggested Fix                                                                      |
| ----------------- | ---------------- | ---------------------------------------------------------------------------------- |
| 502 Bad Gateway   | HTTP 502         | "App not running. Check PM2 (Node) or PHP-FPM (Laravel) in Services."              |
| 500 Server Error  | HTTP 500         | "App crashed. Check deploy log or Environment Variables."                          |
| 404 Not Found     | HTTP 404         | "Web root may be wrong. Laravel: `/public`, Next.js: `/`."                         |
| DNS not resolving | Timeout          | "Add A record: `{domain} → {server_ip}` at DNS provider."                          |
| Blank page        | 200 + empty body | "Empty response. Laravel: `php artisan config:cache`. Static: check `index.html`." |

#### `DeploymentDiagnostics` Action

Pattern-matches errors → actionable suggestions:

- Input: error string + context (site type, domain, server)
- Matches against expandable regex patterns
- Returns `DiagnosticResult` DTO: severity, title, description, suggestion, docs_url
- Fallback: "Something went wrong. Check the full log above."
- Frontend renders diagnostic cards prominently in deploy log

#### New Backend Pieces

| Piece                   | Type       | Purpose                                                 |
| ----------------------- | ---------- | ------------------------------------------------------- |
| `ProjectScanner`        | Action     | Scans project source → DeploymentPlan DTO               |
| `DeploymentPlan`        | DTO        | Framework, runtimes, extensions, env vars, action items |
| `DiagnosticResult`      | DTO        | Error title, description, suggestion, severity          |
| `DeploymentDiagnostics` | Action     | Pattern-match errors → fix suggestions                  |
| `DownloadWordPress`     | Action     | Downloads + extracts WordPress from wordpress.org       |
| `GenerateWpConfig`      | Action     | Generates wp-config.php with DB creds + salts           |
| `TemplateController`    | Controller | Template listing, template-based site creation          |
| `UploadController`      | Controller | ZIP upload, extraction, scanning                        |
| Template classes        | Config     | One PHP class per template                              |

#### New Frontend Pieces

| Piece               | Type      | Purpose                                                           |
| ------------------- | --------- | ----------------------------------------------------------------- |
| Template Gallery    | Page      | Grid of templates with descriptions                               |
| Source Selector     | Component | Choose: Template / GitHub / ZIP                                   |
| Deployment Plan     | Page      | Checklist with action items, env var inputs, auto-install buttons |
| Diagnostic Card     | Component | Error + suggestion in deploy log                                  |
| ZIP Upload Dropzone | Component | Drag-and-drop ZIP upload                                          |
| Health Check Banner | Component | Post-deploy diagnostics if unhealthy                              |

#### Schema Changes

- `sites` table: add `source_type` enum (`template`, `github`, `zip`) — nullable
- `sites` table: add `template_slug` string — nullable, tracks which template
- `deployments` table: add `diagnostics` JSON — nullable, stores diagnostic results

### Key Decisions

- Config-based templates (PHP classes) — version-controlled, tested, no DB table
- ProjectScanner is framework-agnostic — works for all 3 sources
- Pre-deploy checklist is BLOCKING — deploy button disabled until resolved
- WordPress: download from wordpress.org, no Git, no WP-CLI, just install + wizard
- 3-layer error handling: pre-deploy, deploy-time, post-deploy health check
- Every error: what happened + why + how to fix
- ZIP upload supports any framework
- Existing advanced site creation flow preserved
- `DeploymentDiagnostics` is pattern-based and expandable

### Open Questions

- None — approach approved
