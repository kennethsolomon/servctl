# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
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

### Fixed
- SQL injection in `sshChangePassword` — password now SQL-escaped before interpolation in SSH-exec'd SQL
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

### Security
- 3 security audit passes: 26 findings found and fixed across Critical, High, Medium, Low
- All SSH commands use escapeshellarg() with defense-in-depth domain validation
- Mailbox passwords hashed locally (bcrypt), reversible copy nulled after provisioning
- DKIM private keys and Roundcube des_key encrypted at rest, excluded from $fillable
- Generic error messages in provisioning logs (no internal details leaked to frontend)
