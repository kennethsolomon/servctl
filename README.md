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
  <img src="https://img.shields.io/badge/License-MIT-green?style=flat" alt="License">
</p>

---

## Features

**Server Management**

- Connect any VPS via SSH (BYOV) or provision directly through DigitalOcean, Vultr, and Hetzner
- Real-time server metrics collection and monitoring
- Service status checks and server bootstrapping
- Web-based terminal for remote command execution

**Site & Deployment**

- Multi-site hosting per server with automatic runtime detection
- One-click deployments with rollback support and deploy logs
- Worker and scheduler management (start/stop/enable/disable)
- Environment variable management with bulk import
- Custom domain management with DNS verification and SSL certificates
- Deploy settings with GitHub webhook integration and auto-deploy
- Real-time deploy logs via WebSocket

**Database**

- One-step database creation with auto-generated credentials
- Database user management with password reset
- Backup and restore with job queuing
- Site linking with framework-aware env var injection (Laravel `.env`, `DATABASE_URL` for Node/Nuxt)
- On-demand credential reveal via rate-limited endpoint

**Email**

- Full mail server provisioning: Postfix + Dovecot + OpenDKIM
- Three mail modes: None (0 RAM), Standard (~50MB), Full with spam filtering (~250MB)
- Virtual mailboxes and aliases with server-side config management
- Auto-generated 2048-bit DKIM keys with DNS record display (MX, SPF, DKIM, DMARC)
- Optional rspamd spam filtering and Roundcube webmail (per-domain toggles)
- TLS certificates for mail subdomains via certbot

**Platform**

- Project-centric architecture — organize servers, sites, and databases under projects
- GitHub/GitLab OAuth source provider connections
- Cloud provider credential management (encrypted API keys)
- Polymorphic activity log with filtering across all resources
- Guided onboarding wizard for first-time setup
- Dark theme UI with real-time updates via Laravel Reverb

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
| Testing      | Pest v4                                        |
| Code Quality | PHPStan (level 9), Pint, Rector                |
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
| `REVERB_APP_ID`        | Reverb WebSocket app ID     | —        |
| `REVERB_APP_KEY`       | Reverb WebSocket app key    | —        |
| `REVERB_APP_SECRET`    | Reverb WebSocket app secret | —        |
| `GITHUB_CLIENT_ID`     | GitHub OAuth client ID      | —        |
| `GITHUB_CLIENT_SECRET` | GitHub OAuth client secret  | —        |

## Architecture

Business logic lives in **Action classes** (`app/Actions/`), keeping controllers thin:

```
app/Actions/
├── CheckServiceStatus         # Check server service health
├── CreateDatabase              # Create DB + auto-generate user
├── CreateDatabaseUser          # Provision database user on server
├── ConfigureMailDomain         # Mail domain Postfix/Dovecot config
├── DeploySiteAction            # Orchestrate site deployment
├── DetectProjectRuntime        # Auto-detect PHP/Node/Python runtime
├── GenerateDkimKeyPair         # 2048-bit DKIM key generation
├── GenerateSshKeyPair          # Ed25519 SSH key generation
├── InstallRuntime              # Install detected runtime on server
├── LinkDatabaseToSite          # Inject DB credentials into site env
├── LogActivity                 # Polymorphic audit trail logging
├── ManageScheduler             # Enable/disable cron scheduler
├── ManageWorker                # Start/stop queue workers
├── ProvisionMailServer         # Full mail stack provisioning
├── ProvisionMailbox            # Virtual mailbox setup
├── ProvisionMailAlias          # Virtual alias setup
├── ProvisionSite               # Nginx + directory + permissions
├── SetupDefaultEnvVars         # Framework-aware env scaffolding
├── TestServerConnection        # SSH connectivity test
└── Fortify/                    # Auth actions (register, password, profile)
```

### Routes

| Section          | Prefix                          | Description                                      |
| ---------------- | ------------------------------- | ------------------------------------------------ |
| Projects         | `/projects`                     | CRUD, nested sites and databases                 |
| Sites            | `/projects/{project}/sites`     | Deploy, env vars, domains, workers, logs         |
| Databases        | `/projects/{project}/databases` | Create, users, backup/restore, link/unlink       |
| Servers          | `/servers`                      | Connect, bootstrap, terminal, metrics            |
| Providers        | `/providers`                    | Cloud provider credentials, server provisioning  |
| Mail             | `/mail`                         | Domains, mailboxes, aliases, DKIM, spam, webmail |
| Activity         | `/activity`                     | Global audit log with type/action filters        |
| Source Providers | `/source-providers`             | GitHub/GitLab OAuth connections                  |

## Development

```bash
# Format PHP
vendor/bin/pint

# Static analysis
vendor/bin/phpstan analyse --memory-limit=512M

# Refactoring suggestions
vendor/bin/rector --dry-run

# Run tests
./vendor/bin/pest --coverage --compact

# TypeScript check
npx tsc --noEmit

# ESLint
npm run lint

# Prettier
npm run format

# Build frontend for production
npm run build
```

## License

[MIT](LICENSE)
