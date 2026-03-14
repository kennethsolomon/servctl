# Security Audit — 2026-03-14

**Scope:** Full project scan
**Stack:** Laravel 12 / React TypeScript (Inertia)
**Files audited:** ~50 PHP files (controllers, actions, jobs, models, routes, config)

## Critical (must fix before deploy)

- **[Multiple Controllers]** IDOR — No authorization checks on any resource controller. Any authenticated user can access/modify/delete any other user's servers, sites, databases, deployments, env vars, mail domains, provider credentials.
  **Standard:** OWASP A01 — Broken Access Control (CWE-639)
  **Risk:** Complete cross-tenant data breach, arbitrary command execution on other users' servers
  **Recommendation:** Implement Laravel Policies for each model, scope route model binding to authenticated user

- **[ProviderController:59]** Any user can use any provider credential to provision servers billed to another user
  **Standard:** OWASP A01 (CWE-639)
  **Recommendation:** Scope credential lookup to `$request->user()->providerCredentials()`

- **[StoreSiteRequest:23, StoreDatabaseRequest:23, MailController:40]** `exists:servers,id` not scoped to user — can create sites/DBs on other users' servers
  **Standard:** OWASP A01 (CWE-639)
  **Recommendation:** Use `Rule::exists('servers', 'id')->where('user_id', auth()->id())`

- **[ProvisionSite, ManageWorker, ManageScheduler, DeploySite, RollbackDeployment]** OS Command Injection via domain names, branch, repository, queue settings interpolated into SSH commands without escaping
  **Standard:** OWASP A03 — Injection (CWE-78)
  **Risk:** Full RCE on managed servers
  **Recommendation:** Validate with strict regex, use `escapeshellarg()` for all interpolated values

- **[DeploySite:77-78, DeploySettingsController:28]** Arbitrary shell execution via deploy_script (by design, but combined with IDOR = any user can execute on any server)
  **Standard:** OWASP A03 (CWE-78)
  **Recommendation:** Fix IDOR first; consider sandboxing deploy scripts

- **[DatabaseController:190-197]** SQL Injection via `addslashes()` in SSH-executed SQL commands
  **Standard:** OWASP A03 (CWE-89)
  **Recommendation:** Use `--defaults-extra-file` for MySQL, `PGPASSWORD` env var for PostgreSQL

## High (fix before production)

- **[AppServiceProvider:38]** `Model::unguard()` disables mass assignment protection globally
  **Standard:** OWASP A04 (CWE-915)
  **Recommendation:** Remove `Model::unguard()`, rely on `$fillable` arrays

- **[TestServerConnection:42, DeploySite:188]** Exception messages leaked to users
  **Standard:** OWASP A04 (CWE-209)
  **Recommendation:** Return generic errors, log details server-side

- **[DeploySettingsController:30-31, DeploySite:94-107]** Path traversal via linked_dirs/linked_files
  **Standard:** OWASP A01 (CWE-22)
  **Recommendation:** Validate no `..` or leading `/`, match safe pattern

- **[DeploySettingsController:22]** Webhook secret exposed in frontend response, bypassing $hidden
  **Standard:** OWASP A02 (CWE-200)
  **Recommendation:** Fix IDOR; show secret only once at generation time

- **[RestoreDatabase:49-52]** Filename not validated — path traversal possible
  **Standard:** OWASP A03 (CWE-22)
  **Recommendation:** Validate filename, remove from $fillable

- **[routes/web.php]** No rate limiting on test-connection, bootstrap, deploy, webhook, create-server endpoints
  **Standard:** OWASP A07 (CWE-307)
  **Recommendation:** Add `throttle` middleware

- **[routes/web.php:111]** Webhook endpoint leaks site ID existence
  **Standard:** OWASP A01 (CWE-284)
  **Recommendation:** Return same response for non-existent and unconfigured sites

- **[ProviderController:21-22]** Full API key decrypted on every index page load
  **Standard:** OWASP A02 (CWE-200)
  **Recommendation:** Store masked version at creation time

- **[Multiple Controllers]** Nested route model bindings not scoped (deployment not verified against site, env var not against site, etc.)
  **Standard:** OWASP A01 (CWE-639)
  **Recommendation:** Use `Route::scopeBindings()` or manual relationship checks

## Medium (should fix)

- **[StoreSiteRequest, SiteController, DomainController]** Domain fields accept any string — no format validation (enables command injection)
  **Recommendation:** Apply strict domain regex

- **[ManageWorker]** worker_connection/queue/tries not validated
  **Recommendation:** Whitelist allowed values

- **[DeploySettingsController:42]** Webhook secret stored as plaintext (not encrypted like API keys)
  **Recommendation:** Encrypt or store as hash

- **[DeploySite:135-138]** .env writing via echo is fragile
  **Recommendation:** Use base64 transfer or heredoc

- **[SshKeyController:15-18]** Public keys sent to frontend unnecessarily
  **Recommendation:** Select only needed fields

- **[DeployController:20-23]** No pagination on deployment list
  **Recommendation:** Use `->paginate()`

## Low / Informational

- **[GenerateSshKeyPair:22]** MD5 for SSH fingerprint (deprecated, prefer SHA-256)
- **[DeploySite:120-126]** Deployment logs may contain sensitive command output
- **[RollbackDeployment, RestoreDatabase]** Silent exception swallowing — user gets no failure feedback
- **[AppServiceProvider:46-53]** Password policy only enforced in production

## Passed Checks

- .env not committed to git
- config/servctl.php has no hardcoded secrets
- Model $hidden arrays properly defined for sensitive fields
- CSRF properly disabled for webhook with HMAC verification
- SSH keys encrypted at rest via Crypt::encryptString
- API keys encrypted at rest
- Environment variable values encrypted at rest
- GitHub webhook uses HMAC-SHA256 signature verification

## Summary

| Severity | Count |
|----------|-------|
| Critical | 6 |
| High     | 10 |
| Medium   | 6 |
| Low      | 4 |
| **Total** | **26** |
