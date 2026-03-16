# Architectural Change: Functional Email System

**Date:** 2026-03-14
**Type:** New Subsystem
**Commit:** 818215c

## Summary

Added a complete mail server provisioning subsystem to servctl. Users can now provision Postfix + Dovecot + OpenDKIM (and optionally rspamd) on their VPS via SSH, manage virtual mailboxes and aliases, and optionally enable Roundcube webmail — all from the servctl dashboard.

## What Changed

### New Layers

| Layer            | Files                                                                                                         | Purpose                                                                                                                                                                              |
| ---------------- | ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Enum**         | `app/Enums/MailMode.php`                                                                                      | Backed string enum: `none`, `standard`, `full`                                                                                                                                       |
| **DTO**          | `app/DTOs/DkimKeyPair.php`                                                                                    | Readonly value object for DKIM key pairs                                                                                                                                             |
| **Actions (13)** | `app/Actions/{Provision,Configure,Remove,Enable,Disable,Request,Generate}*`                                   | SSH provisioning logic — each action handles one concern                                                                                                                             |
| **Jobs (5)**     | `app/Jobs/{ProvisionMailServer,ProvisionMailbox,ProvisionMailAlias,ToggleSpamFiltering,ToggleWebmail}Job.php` | Queued wrappers around actions for non-blocking execution                                                                                                                            |
| **Schema**       | 2 new migrations                                                                                              | `mail_mode`, `dkim_private_key_encrypted`, `mail_server_provisioned`, `webmail_enabled`, `spam_filtering_enabled`, `provisioning_log`, `webmail_des_key_encrypted` on `mail_domains` |

### Before & After

**Before:**

- Email page was UI-only — CRUD saved to DB but nothing happened on the server
- No mail software installed, no DKIM, no provisioning

**After:**

- Creating a mail domain in Standard/Full mode triggers `ProvisionMailServerJob` → installs Postfix, Dovecot, OpenDKIM on the VPS via SSH
- Creating a mailbox dispatches `ProvisionMailboxJob` → creates virtual user in Dovecot + Postfix maps
- Creating an alias dispatches `ProvisionMailAliasJob` → updates Postfix virtual alias maps
- Toggling spam/webmail dispatches queued jobs → installs/configures rspamd or Roundcube
- Deleting resources runs cleanup actions (remove configs + maildir)

### Architecture Pattern

```
Controller → validate + authorize → dispatch Job (queued)
                                         ↓
                                    Action (SSH logic)
                                         ↓
                                    Server via phpseclib3
```

All SSH operations are in Action classes. Jobs are thin wrappers that dispatch Actions asynchronously. The controller never does synchronous SSH — all provisioning is non-blocking.

## Affected Components

- **MailController** — expanded from 6 to 15 endpoints
- **MailDomain model** — 7 new columns, MailMode enum cast, `$hidden` for encrypted fields
- **routes/web.php** — 5 new mail routes with rate limiting
- **Frontend** — 3 React pages updated (create-domain mode selector, show-domain complete redesign, index mode column)
- **Queue worker** — must be running to process mail provisioning jobs

## Migration / Compatibility

- **Non-breaking** — existing mail domains default to `mail_mode = 'none'` (no services provisioned)
- **Queue dependency** — mail provisioning requires a running queue worker (`php artisan queue:work`)
- **Server requirements** — target VPS must be Ubuntu with `apt-get` available
- **Firewall** — provisioning opens ports 25, 587, 465, 993 via UFW

## Impact

- **Low risk** — no changes to existing site/deployment/database functionality
- **Isolated** — all new code is in mail-specific files, no modifications to non-mail actions/jobs
- **Reversible** — `mail_mode = 'none'` disables all mail features without uninstalling
