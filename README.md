<p align="center">
  <img src="public/images/servctl-logo.png" alt="servctl" width="200">
</p>

<h1 align="center">servctl</h1>

<p align="center">A server control plane SaaS for managing VPS instances, sites, deployments, databases, workers, and email through a modern dashboard. BYOV (Bring Your Own VPS) with provider provisioning support for DigitalOcean, Vultr, and Hetzner.</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?style=flat&logo=laravel&logoColor=white" alt="Laravel">
  <img src="https://img.shields.io/badge/React-19-61DAFB?style=flat&logo=react&logoColor=black" alt="React">
  <img src="https://img.shields.io/badge/TypeScript-strict-3178C6?style=flat&logo=typescript&logoColor=white" alt="TypeScript">
  <img src="https://img.shields.io/badge/Inertia.js-v2-6C47FF?style=flat" alt="Inertia.js">
  <img src="https://img.shields.io/badge/PHPStan-level%209-blue?style=flat" alt="PHPStan">
  <img src="https://img.shields.io/badge/Tests-1224%20passing-brightgreen?style=flat" alt="Tests">
  <img src="https://img.shields.io/badge/License-MIT-green?style=flat" alt="License">
</p>

---

## Zero-Config Laravel Deployment

Connect your GitHub repo, add your env vars, and deploy. Everything else is automatic:

```
Push to GitHub
  -> git clone (authenticated via OAuth)
  -> detect PHP + Node versions -> install if missing
  -> auto-create MySQL or PostgreSQL database + user + env vars
  -> parse .env.example -> write .env
  -> composer install -> npm install -> npm run build
  -> artisan key:generate (first deploy)
  -> artisan migrate -> artisan db:seed (first deploy)
  -> artisan config:cache -> route:cache -> storage:link
  -> auto-detect QUEUE_CONNECTION -> enable worker -> install Redis if needed
  -> auto-detect scheduled tasks -> add cron entry
  -> auto-detect laravel/reverb -> setup supervisor (WebSocket + worker)
  -> zero-downtime symlink activation
  -> health check -> done
```

**Also supports:** Next.js, Nuxt.js, Node.js, WordPress, and static sites with framework-specific provisioning.

## Features

### Seamless Deployment

- **Zero-config Laravel deploys** -- connect GitHub, set env vars, everything auto-configures
- **Auto-detect queue workers** -- scans `QUEUE_CONNECTION`, enables supervisor, installs Redis if needed
- **Auto-detect scheduler** -- scans for `Schedule::` calls, adds cron entry automatically
- **Auto-provision databases** -- MySQL and PostgreSQL auto-created with user, password, and env vars
- **Auto-detect Reverb** -- if `laravel/reverb` in composer.json, sets up supervisor for WebSocket server + queue worker
- **Framework-aware builds** -- composer install, npm build, artisan commands run in correct order
- **Zero-downtime deploys** -- atomic symlink switching with release history
- **One-click rollback** -- revert to any previous deployment instantly
- **GitHub webhook auto-deploy** -- push to branch triggers deployment automatically
- **Real-time deploy logs** -- live terminal output via WebSocket (Reverb) with polling fallback
- **Deploy error diagnostics** -- pattern-matches 9 common errors with fix suggestions

### Server Management

- **Bring Your Own VPS** -- connect any Ubuntu server via SSH
- **Provider provisioning** -- create servers via DigitalOcean, Vultr, and Hetzner APIs
- **Server bootstrapping** -- automated setup: PHP, Node, Nginx, MySQL, Certbot, firewall, SSH hardening
- **Real-time monitoring** -- CPU, RAM, disk metrics with 24h historical sparkline charts
- **Service health checks** -- background monitoring with auto-detect offline/online transitions
- **Web terminal** -- interactive SSH terminal in the browser
- **Server reboot** -- one-click with offline status propagation to child resources

### Site Management

- **Multi-site per server** -- each site isolated by domain, directory, nginx config, and database
- **Dynamic port assignment** -- Node.js apps get unique ports (`3000 + site_id`), no conflicts
- **Framework-aware terminal** -- per-site command runner with quick commands (artisan, npm, pm2, composer)
- **SFTP file explorer** -- browse, edit, upload, download, rename, delete deployed files in-browser
- **Custom domains** -- DNS verification + one-click SSL via Let's Encrypt
- **Environment variables** -- encrypted storage, .env.example parsing, bulk import
- **Worker management** -- start/stop queue workers, configure connection/queue/tries/timeout
- **Scheduler management** -- enable/disable Laravel cron scheduler

### Database Management

- **phpMyAdmin-style panel** -- SQL query runner, table browser, column structure viewer
- **Import/Export** -- upload .sql/.sql.gz dumps up to 100MB, queued import with progress
- **Drop/Reset** -- type-to-confirm destructive operations
- **Automated backups** -- daily or weekly schedule with configurable retention (1-365 days)
- **Auto-cleanup** -- expired backups deleted automatically
- **Site linking** -- inject DB credentials into site env vars (Laravel .env or DATABASE_URL)

### Email System

- **Full mail server provisioning** -- Postfix + Dovecot + OpenDKIM
- **Three modes** -- None (DNS only), Standard (~50MB), Full with spam filtering (~250MB)
- **Virtual mailboxes and aliases** -- managed via SSH
- **DKIM** -- auto-generated 2048-bit keys with DNS record display
- **Optional spam filtering** -- rspamd per-domain toggle
- **Optional webmail** -- Roundcube per-domain toggle
- **TLS certificates** -- auto-requested for mail subdomains

### Notifications & Monitoring

- **In-app notification bell** -- unread badge, popover list, mark-as-read
- **Deploy failure alerts** -- notification when deployment job fails
- **Server offline alerts** -- notification when server becomes unreachable
- **Backup completion alerts** -- notification when scheduled backup completes
- **Deploy failure banner** -- persistent warning on site page with diagnostic link
- **WebSocket disconnect banner** -- amber warning when real-time connection drops
- **Activity log** -- per-site and global audit trail with resource/action filtering

### Platform

- **Project-centric architecture** -- organize servers, sites, databases under projects
- **GitHub OAuth** -- searchable repo picker, branch selector, authenticated clones (private repos)
- **One-click app templates** -- Laravel, Next.js, Nuxt.js, WordPress, Static
- **Provider credentials** -- encrypted API keys for DigitalOcean, Vultr, Hetzner
- **Guided onboarding** -- step-by-step wizard for first-time setup
- **Dark theme** -- built with shadcn/ui, real-time updates via Laravel Reverb

## Tech Stack

| Layer        | Technology                                     |
| ------------ | ---------------------------------------------- |
| Backend      | Laravel 12, PHP 8.4                            |
| Frontend     | React 19, TypeScript (strict), Tailwind CSS 4  |
| Bridge       | Inertia.js v2                                  |
| Real-time    | Laravel Reverb + Echo                          |
| Auth         | Laravel Fortify (custom shadcn UI)             |
| Components   | shadcn/ui (Radix UI + CVA)                     |
| Routing      | Laravel Wayfinder (type-safe route generation) |
| SSH          | phpseclib3 (SFTP + SSH2)                       |
| Testing      | Pest v3 (1224 tests, 3604 assertions)          |
| Code Quality | PHPStan (level 9), Pint, Rector, ESLint        |
| CI           | GitHub Actions (lint + tests on PHP 8.4 & 8.5) |

## Requirements

- PHP 8.4+
- Composer
- Node.js 20+
- [Laravel Herd](https://herd.laravel.com/) (recommended) or `php artisan serve`

## Setup

```bash
# Clone the repository
git clone https://github.com/kennethsolomon/servctl.git
cd servctl

# Install dependencies
composer install
npm install

# Environment
cp .env.example .env
php artisan key:generate

# Database
php artisan migrate

# Generate type-safe routes
php artisan wayfinder:generate

# Development server
composer run dev
```

Visit `http://servctl.test` (Herd) or `http://localhost:8000`.

## Environment Variables

| Variable               | Description                 | Default  |
| ---------------------- | --------------------------- | -------- |
| `DB_CONNECTION`        | Database driver             | `sqlite` |
| `REVERB_APP_ID`        | Reverb WebSocket app ID     | --       |
| `REVERB_APP_KEY`       | Reverb WebSocket app key    | --       |
| `REVERB_APP_SECRET`    | Reverb WebSocket app secret | --       |
| `GITHUB_CLIENT_ID`     | GitHub OAuth client ID      | --       |
| `GITHUB_CLIENT_SECRET` | GitHub OAuth client secret  | --       |
| `SERVCTL_DEPLOY_PATH`  | Deploy base path on servers | `/home/deploy` |

## Architecture

Business logic lives in **Action classes** (`app/Actions/`), keeping controllers thin:

```
app/Actions/
├── CheckServiceStatus         # Check server service health
├── CheckSiteHealth            # Post-deploy health diagnostics
├── CreateDatabase             # Create DB + auto-generate user
├── CreateDatabaseUser         # Provision database user on server
├── ConfigureMailDomain        # Mail domain Postfix/Dovecot config
├── DeleteSite                 # Full cleanup: nginx, files, workers, database
├── DetectProjectRuntime       # Auto-detect PHP/Node/Python runtime
├── DiagnoseDeployment         # Pattern-match 9 common deploy errors
├── GenerateDkimKeyPair        # 2048-bit DKIM key generation
├── GenerateSshKeyPair         # Ed25519 SSH key generation
├── InstallRuntime             # Install detected runtime on server
├── LinkDatabaseToSite         # Inject DB credentials into site env
├── LogActivity                # Polymorphic audit trail logging
├── ManageScheduler            # Enable/disable cron scheduler
├── ManageWorker               # Start/stop queue workers (Laravel + Node/pm2)
├── ProvisionMailServer        # Full mail stack provisioning
├── ProvisionSite              # Nginx config + directory + permissions
├── RebootServer               # SSH reboot + offline status propagation
├── ScanProject                # Detect framework from repo contents
├── SetupDefaultEnvVars        # Framework-aware env scaffolding
├── SyncServerStatus           # Provider API status sync
├── TestServerConnection       # SSH connectivity test
└── Fortify/                   # Auth actions (register, password, profile)
```

## Development

```bash
# Format PHP
vendor/bin/pint

# Static analysis
vendor/bin/phpstan analyse --memory-limit=512M

# Run tests
./vendor/bin/pest --coverage --compact

# TypeScript check
npx tsc --noEmit

# ESLint + Prettier
npm run lint
npm run format

# Build frontend
npm run build
```

## License

[MIT](LICENSE)
