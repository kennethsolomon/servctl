# servctl — Implementation Plan

## Goal
Build the v1 control plane for servctl: a self-managed SaaS platform where users can register existing VPS instances (Bring Your Own VPS) and manage sites, deployments, databases, and workers through a modern dashboard. Ship BYOV first, provider provisioning second.

---

## Open Questions — Resolved

| Question | Decision | Rationale |
|----------|----------|-----------|
| Auth strategy | Adapt starter kit auth with custom shadcn UI | Don't reinvent auth; restyle the views |
| Billing provider | Defer to post-MVP; use Stripe when ready | Focus on core platform first |
| Agent communication | SSH-based for v1 | Simpler, fewer moving parts; agent daemon is a v2 concern |
| Monitoring | Built-in basic metrics via SSH polling + Reverb | Keep dependencies minimal for v1 |
| CI/CD scope | GitHub webhook auto-deploy for v1 | Most common provider; GitLab as fast-follow |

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
- [ ] 3.2 Generate SSH key pair per server (store private key encrypted via `Crypt`, display public key for user to copy)
- [ ] 3.3 "Test Connection" action — verify SSH connectivity with the generated key
- [ ] 3.4 Server bootstrap action via SSH (queued job):
  - Detect OS (Ubuntu LTS check)
  - Read CPU, RAM, disk, network info
  - Install Docker if not present
  - Install required packages (nginx, certbot, etc.)
  - Save detected specs to `servers` table
- [x] 3.5 Build Server Detail page matching mockup: breadcrumb, server name + green status dot + Reboot/Delete buttons, 3 resource cards (CPU/Memory/Disk with progress bars + color coding), two-column bottom (Server Info key-value panel + Sites on this server list)
- [ ] 3.6 Server settings: edit name, SSH port, delete server (with confirmation)
- [x] 3.7 Build Server List page matching mockup: table with columns Status (green/red dot), Name (JetBrains Mono), IP Address, Region, Specs, CPU%, RAM% (amber if >70%)
- [ ] 3.8 Verify: full add-server flow works against a test VPS, specs detected correctly

## Phase 4: Site Management
- [ ] 4.1 "Create Site" flow — select server, enter domain, choose type (Laravel, Node, static), PHP version
- [ ] 4.2 Site provisioning action via SSH:
  - Create directory structure
  - Generate nginx config (reverse proxy to Docker container or direct)
  - Set up SSL via Let's Encrypt (certbot)
  - Create `.env` file template
- [ ] 4.3 Site detail page: domain, status, deployment info, environment variables editor
- [ ] 4.4 Environment variables management (create, update, delete, bulk edit)
- [ ] 4.5 Domain management: add/remove domains, force HTTPS toggle, www redirect
- [ ] 4.6 Site settings: PHP version change, web root, delete site
- [ ] 4.7 Build Site List page matching mockup: table with Status dot, Domain, Server (mono), Type, Branch (mono), Last Deploy (red text for failed)
- [ ] 4.8 Verify: create a Laravel site, access it via domain, SSL works

## Phase 5: Deployment Pipeline
- [ ] 5.1 Git repository connection: link GitHub repo (OAuth or deploy key), select branch
- [ ] 5.2 Deploy action via SSH:
  - Clone/pull repo into release directory
  - Run build commands (composer install, npm build, migrations)
  - Symlink current release
  - Restart services (php-fpm, queue workers)
  - Zero-downtime atomic deploys using release directories
- [ ] 5.3 Build Deploy Log page matching mockup: breadcrumb (Sites > domain > Deploy #N), success/fail badge, info bar (Commit/Branch/Duration/Server in mono), black terminal card with green `$` commands + gray output, "Deploy complete." message
- [ ] 5.4 Deploy log streaming via Reverb (real-time typewriter output in terminal card)
- [ ] 5.5 Deploy history page: list past deployments, status, commit, duration
- [ ] 5.6 Rollback action: revert to previous release symlink
- [ ] 5.7 Auto-deploy via GitHub webhook (push to branch triggers deploy)
- [ ] 5.8 Deploy settings: deploy script editor, linked files/dirs, pre/post hooks
- [ ] 5.9 Verify: push to GitHub triggers deploy, logs stream in real-time, rollback works

## Phase 6: Database Management
- [ ] 6.1 "Create Database" flow — select server (data node), name, type (MySQL/PostgreSQL)
- [ ] 6.2 Create database + user via SSH commands
- [ ] 6.3 Build Database List page matching mockup: table with Name (mono), Type, Server (mono), Size (mono), Linked Site (blue link), Backup action
- [ ] 6.4 Database user management: create, reset password, delete
- [ ] 6.5 Link database credentials to site environment variables automatically
- [ ] 6.6 Backup action: dump database to file, store on server or object storage
- [ ] 6.7 Restore action: restore from backup file
- [ ] 6.8 Verify: create database, link to site, backup and restore work

## Phase 7: Workers & Schedulers
- [ ] 7.1 Queue worker management: add/remove workers per site, configure connection/queue/tries
- [ ] 7.2 Worker process control via SSH: start, stop, restart, status
- [ ] 7.3 Cron/scheduler management: add cron entries for sites
- [ ] 7.4 Worker and scheduler status on site detail page
- [ ] 7.5 Verify: queue worker processes jobs, cron entries execute on schedule

## Phase 8: Server Monitoring & Real-time
- [ ] 8.1 Periodic server metrics collection via SSH (CPU, RAM, disk, load average)
- [ ] 8.2 Broadcast metrics via Reverb to dashboard
- [ ] 8.3 Server resource usage charts on server detail page
- [ ] 8.4 Service status monitoring (nginx, mysql, redis, docker) with auto-refresh
- [ ] 8.5 Alert indicators: disk > 80%, memory > 85%, services down
- [ ] 8.6 Verify: metrics update in real-time on dashboard, alerts trigger correctly

## Phase 9: Provider Provisioning (post-BYOV)
- [ ] 9.1 Provider credentials management: store API keys for DO, Vultr, Hetzner (encrypted)
- [ ] 9.2 "Create Server" flow — select provider, region, plan, server role
- [ ] 9.3 DigitalOcean integration: create droplet, wait for ready, bootstrap
- [ ] 9.4 Vultr integration: create instance, wait for ready, bootstrap
- [ ] 9.5 Hetzner integration: create server, wait for ready, bootstrap
- [ ] 9.6 Provider server list: show provider-managed servers with provider metadata
- [ ] 9.7 Delete/destroy provider server action (with strong confirmation)
- [ ] 9.8 Verify: provision a server on each provider, auto-bootstrap completes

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
