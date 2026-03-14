# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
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

### Security
- 3 security audit passes: 26 findings found and fixed across Critical, High, Medium, Low
- All SSH commands use escapeshellarg() with defense-in-depth domain validation
- Mailbox passwords hashed locally (bcrypt), reversible copy nulled after provisioning
- DKIM private keys and Roundcube des_key encrypted at rest, excluded from $fillable
- Generic error messages in provisioning logs (no internal details leaked to frontend)
