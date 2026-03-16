# Security Audit — 2026-03-16 (Phase 17: Delete Site with Confirmation Modal) — ALL FIXED

**Scope:** Changed files on branch `feat/delete-site-cleanup`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 18

## All Findings — Now Fixed

- **[FIXED]** Critical: `$site->domain` unescaped in 4 SSH commands → all replaced with `$safeDomain`
- **[FIXED]** High: Raw `$database->name` in MySQL DROP DATABASE → `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` applied
- **[FIXED]** High: `escapeshellarg()` misapplied for MySQL DROP USER → `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` applied
- **[FIXED]** High: IDOR — no ownership check on linked database → `->where('user_id', $site->user_id)` added
- **[FIXED]** Medium: Raw exception messages in logs → replaced with `$e::class`
- **[FIXED]** Medium: Empty `confirmText` bypasses type-to-confirm → new `isConfirmed` logic applied
- **[FIXED]** Medium: MySQL db name `str_replace` insufficient → `preg_replace('/[^a-zA-Z0-9_]/', '', ...)` applied
- **[FIXED]** Medium: PostgreSQL username/dbname `escapeshellarg()` in SQL context → `preg_replace` allowlist applied
- **[FIXED]** Medium: `handleConfirm()` not calling `onClose?.()` → added after `setOpen(false)`
- **[FIXED]** Low: `authorize()` returns `true` unconditionally → uses `SitePolicy::delete()` via `can()`
- **[FIXED]** Low: `deleteDatabase` state not reset on modal close → `onClose` prop added, called from `handleOpenChange`
- **[FIXED]** Low: `deployPath` not shell-escaped → `escapeshellarg($deployPathStr)` applied
- **[FIXED]** Low: No server-side type-to-confirm → `confirmed_name` required field validated against `$site->domain`
- **[FIXED]** Low: `isConfirmed=true` unconditionally for `variant='default'` without `confirmText` → simplified to `!isDestructive`

## Passed Checks

- All Critical/High/Medium/Low Phase 17 findings fixed
- CSRF protection: all state-changing routes protected by Inertia's CSRF middleware
- Authentication: all routes behind `auth` middleware
- SQL injection in ORM operations: Eloquent parameterized queries used throughout
- XSS: no `dangerouslySetInnerHTML` usage in new components
- Secrets in code: no hardcoded credentials or API keys
- Shell injection: `escapeshellarg()` applied to `$site->domain`, `$safeDeployPath`
- SQL injection: all MySQL/PostgreSQL identifiers sanitized with `preg_replace('/[^a-zA-Z0-9_]/', '', ...)`
- Ownership verified: `->where('user_id', $site->user_id)` on linkedDatabase query
- PHPStan level 9 passes clean
- Structured logging with `$e::class` (not raw exception message)
- `DeleteSiteRequest::authorize()` uses `SitePolicy::delete()` via `can()`
- Controller `destroy()` also enforces policy (defense-in-depth)
- Server-side `confirmed_name` validation against `$site->domain` with test coverage

## Summary

| Severity  | Count |
| --------- | ----- |
| Critical  | 0     |
| High      | 0     |
| Medium    | 0     |
| Low       | 0     |
| **Total** | **0** |

---

# Security Audit — 2026-03-15 (Phase 16: One-Click App Templates) — ALL FIXED

**Scope:** Changed files on branch `feat/one-click-app-templates`
**Stack:** Laravel 12 / React TypeScript (Inertia v2)
**Files audited:** 44 (28 PHP, 11 TSX, 5 config/test)

## Prior Findings — Status

Phase 15 audit found 0 issues. No regressions detected.

---

## Critical (must fix before deploy)

- **[app/Http/Controllers/SiteController.php:427]** IDOR — `scanGithub()` validates `server_id` with `exists:servers,id` but does NOT restrict to the authenticated user's servers. Any user can pass another user's `server_id` and clone a repo onto it.
  **Standard:** OWASP A01 — Broken Access Control (CWE-639)
  **Risk:** User A deploys arbitrary code to User B's server infrastructure.
  **Recommendation:** Apply ownership constraint: `Rule::exists('servers', 'id')->where('user_id', $this->user()?->id)` — identical to the fix already in `DeployFromPlanRequest.php:25`.

- **[app/Http/Controllers/TemplateController.php:34]** IDOR — `scan()` validates `server_id` with `exists:servers,id` only. Same ownership gap as above.
  **Standard:** OWASP A01 — Broken Access Control (CWE-639)
  **Risk:** User A deploys a template to User B's server.
  **Recommendation:** Same fix — add `->where('user_id', $this->user()?->id)`.

- **[app/Http/Controllers/UploadController.php:32]** IDOR — `scan()` validates `server_id` with `exists:servers,id` only. Same ownership gap.
  **Standard:** OWASP A01 — Broken Access Control (CWE-639)
  **Risk:** User A deploys an uploaded ZIP to User B's server.
  **Recommendation:** Same fix.

---

## High (fix before production)

- **[app/Actions/CheckSiteHealth.php:17]** SSRF — Makes `Http::get($site->url)` with no IP/network filtering. `ValidDomain` (line 22) explicitly allows IP addresses via `filter_var($value, FILTER_VALIDATE_IP)`, so `domain` can be `127.0.0.1`, `169.254.169.254`, or any RFC 1918 address. The `Site::url` accessor (Site.php:71-79) builds `http://{$domain}` directly.
  **Standard:** OWASP A10 — SSRF (CWE-918)
  **Risk:** Attacker sets site domain to `169.254.169.254` (AWS metadata) or `127.0.0.1:6379` (Redis) and triggers a health check to probe internal services. This is called post-deploy, but could also be triggered via diagnostics.
  **Recommendation:** Before the HTTP request, resolve the URL and reject private/loopback/metadata IP ranges (RFC 1918: 10.x, 172.16-31.x, 192.168.x; loopback: 127.x; link-local: 169.254.x).

- **[app/Http/Controllers/UploadController.php:43-46]** ZIP Slip — `ZipArchive::extractTo($tempDir)` extracts all entries without validating entry paths. A malicious ZIP with entries like `../../../etc/cron.d/shell` or `../../.bashrc` can write files outside `$tempDir`.
  **Standard:** CWE-22 — Path Traversal (OWASP A01)
  **Risk:** Arbitrary file write to the filesystem under the web server user. Could overwrite cron jobs, SSH authorized_keys, or application files.
  **Recommendation:** Enumerate ZIP entries before extraction; reject any entry whose resolved path does not start with `realpath($tempDir)`.

- **[app/Actions/GenerateWpConfig.php:37]** Empty database password — `str_replace('password_here', '', $config)` sets the WordPress database password to an empty string.
  **Standard:** OWASP A07 — Authentication Failures / CWE-521 (Weak Password Requirements)
  **Risk:** WordPress MySQL account has no password. Any process that can connect to MySQL (same server) can access the WordPress database without authentication.
  **Recommendation:** Generate a strong random password, store it in the site's environment variables (encrypted), and write it to wp-config.php.

- **[app/Http/Requests/DeployFromPlanRequest.php:32 / app/Http/Controllers/SiteController.php:484]** env*vars key injection — `'env_vars' => ['nullable', 'array']` allows any string keys. The controller stores all keys without pattern validation (SiteController.php:484-492). An attacker can inject keys like `APP_KEY`, `DB_PASSWORD`, `MAIL_PASSWORD`, overriding the deployed app's security-critical config.
  **Standard:** OWASP A03 — Injection (CWE-74)
  **Risk:** Overwrite sensitive env vars of the deployed application, leading to authentication bypass, data exfiltration, or full app takeover.
  **Recommendation:** Validate env var keys: `'env_vars.\*' => ['string', 'regex:/^[A-Z]A-Z0-9*]\*$/']` to enforce uppercase-only, alphanumeric+underscore pattern.

---

## Medium (should fix)

- **[app/Jobs/DeployWordPress.php:125]** Exception message written directly to user-visible deployment log: `$log .= "\nDeployment failed: {$e->getMessage()}\n"`. Exception messages can contain database errors, SSH stderr, file paths, or credentials.
  **Standard:** OWASP A09 — Security Logging Failures / CWE-209 (Information Exposure Through Error Messages)
  **Risk:** Leaks internal infrastructure details (server paths, DB names, API responses) to any user who can view deployment logs.
  **Recommendation:** Use a generic message for users: `"Deployment failed. Check server connectivity."` Log the full exception server-side only via `Log::error()`.

- **[app/Jobs/DeploySite.php:380]** Same pattern — raw exception message appended to user-visible log.
  **Standard:** OWASP A09 — CWE-209
  **Risk:** Same as above.
  **Recommendation:** Same fix.

- **[app/Actions/DownloadWordPress.php:17]** WordPress downloaded with `wget` but no checksum verification: `wget -q https://wordpress.org/latest.zip`. The zip is extracted directly without SHA256 validation.
  **Standard:** OWASP A08 — Software and Data Integrity Failures (CWE-494)
  **Risk:** Compromised download (MITM, CDN hijack, wordpress.org breach) installs malicious WordPress on customer servers.
  **Recommendation:** Fetch `https://wordpress.org/latest.zip.sha256` and verify with `sha256sum` before extracting.

- **[app/Http/Controllers/SiteController.php:438]** Git repository URL validated with Laravel's `url` rule, which allows `file://` and `git://` schemes. `file:///etc/shadow` is a valid URL under this rule.
  **Standard:** OWASP A10 — SSRF-adjacent (CWE-73)
  **Risk:** User passes `file:///etc/passwd` as repository URL; `git clone` reads local files. The cloned content is then scanned by `ScanProject`, which reads `composer.json`, `package.json`, `.env.example` — potentially exfiltrating local file contents into the deployment plan response.
  **Recommendation:** Validate that `repository` URL uses `https://` or `http://` scheme only: `'repository' => ['required_if:source_type,github', 'nullable', 'url', 'starts_with:https://,http://']`.

---

## Low / Informational

- **[app/Actions/DiagnoseDeployment.php:157]** Error preview sends first 200 characters of raw error output to frontend: `"Error preview: {$preview}"`. If the error contains credentials (e.g., a failed DB connection string), they appear in the diagnostics panel.
  **Recommendation:** Strip common credential patterns from previews before sending (or omit the raw preview entirely).

- **[app/Actions/GenerateWpConfig.php:72]** Fallback salt generation embeds `Str::random(64)` values into PHP string literals with single quotes. `Str::random()` uses alphanumeric characters only — no risk of breaking the PHP string syntax. No action required, informational only.

- **[app/Http/Controllers/SiteController.php:434 / app/Http/Controllers/TemplateController.php:42 / app/Http/Controllers/UploadController.php:40]** Temp directories created with `uniqid()` but cleanup is delegated entirely to `ScanProject::execute()` finally block. If the controller throws before calling `ScanProject`, temp dirs accumulate silently.
  **Recommendation:** Wrap temp dir creation in a try/finally in each controller method to guarantee cleanup.

---

## Passed Checks

**CSRF (OWASP A08):** All mutation routes within Inertia middleware — CSRF handled automatically. No exemptions for new Phase 16 routes.

**SQL Injection (OWASP A03):** All database operations use Eloquent ORM with parameterized queries. No raw SQL in changed files.

**Shell Injection (OWASP A03):** `DeploySite.php`, `DeployWordPress.php`, `ProvisionSite.php`, `DownloadWordPress.php` — all user-controlled values (domain, branch, repo, paths) passed through `escapeshellarg()` before SSH `exec()` calls. Double protection with validation layer.

**Template Slug Injection:** `TemplateRegistry::find()` validates slugs against a hardcoded `in:` list derived from `TemplateRegistry::all()` — no user-controlled slug can reference arbitrary functionality.

**Route Authorization:** All 4 new Phase 16 routes (`newMethod`, `github`, `upload`, `templates`) are within the `middleware(['auth', 'verified'])` group and use project-level `SitePolicy`/`ProjectPolicy` authorization. No unauthenticated access possible.

**Frontend XSS:** No `dangerouslySetInnerHTML` in any of the 5 new TSX pages or 2 new components. React JSX auto-escapes all interpolated values.

**Input Validation — File Upload:** `UploadController` validates `mimes:zip` and `max:512000` (500MB limit). MIME type checked by server, not client extension.

**Nginx Config Injection:** `ValidDomain` restricts hostnames to `[a-zA-Z0-9\-\.]` and IPs to digit/dot format. None of these characters are special in nginx config syntax — no config injection risk.

**Migration Safety:** 3 additive nullable columns with defaults — no breaking schema changes.

**Secrets:** No hardcoded API keys, database passwords, or credentials in any changed file.

---

## Summary

| Severity  | Count  |
| --------- | ------ |
| Critical  | 3      |
| High      | 4      |
| Medium    | 4      |
| Low       | 3      |
| **Total** | **14** |
