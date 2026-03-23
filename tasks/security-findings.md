# Security Audit — 2026-03-17 (Phase 20: Simplify Project + Fix Template Detection)

**Scope:** Changed files on branch `feature/simplify-project-fix-template-detection`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 13 (6 PHP, 4 TSX, 1 migration, 1 factory, 1 template)

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

None.

## Low / Informational

None.

## Passed Checks

- **OWASP A01 — Broken Access Control:** All ProjectController mutations (`update`, `destroy`, `edit`, `show`) call `$this->authorize()` with ProjectPolicy. TemplateController validates `server_id` ownership via `->where('user_id', ...)`. Store uses scoped `$request->user()->projects()->create()`.
- **OWASP A03 — Injection (SQL):** All database operations use Eloquent ORM with parameterized queries. No raw SQL in any changed file.
- **OWASP A03 — Injection (XSS):** No `dangerouslySetInnerHTML` in any React component. All JSX interpolation auto-escaped.
- **OWASP A03 — Injection (Command):** No shell commands in any changed file. Removed `ScanProject` call eliminates the previous temp directory creation.
- **OWASP A04 — Insecure Design:** Input validation present on all endpoints — `name` (required, max:255), `description` (nullable, max:1000), `template_slug` (in: validated list), `server_id` (exists + ownership).
- **OWASP A08 — Data Integrity:** Migration has proper `down()` method. `toDeploymentPlan()` uses only static template metadata — no external inputs, no user-controlled data.
- **OWASP A10 — SSRF:** Removed `ScanProject` from template flow eliminates temp directory I/O. `toDeploymentPlan()` is pure computation with no network calls.
- **CSRF:** All state-changing routes within Inertia middleware — CSRF handled automatically.
- **Auth:** All routes behind `['auth', 'verified']` middleware group.
- **Secrets:** No hardcoded API keys, credentials, or tokens in any changed file.
- **Frontend XSS:** No `eval()`, `document.write`, `innerHTML` assignments. React auto-escaping throughout.

## Summary

| Severity | Open | Resolved this run |
|----------|------|-------------------|
| Critical | 0    | 0                 |
| High     | 0    | 0                 |
| Medium   | 0    | 0                 |
| Low      | 0    | 0                 |
| **Total** | **0** | **0**            |

---

# Security Audit — 2026-03-17 (Hotfix: Deploy abort-on-failure + pm2 auto-install)

**Scope:** Changed files on branch `fix/deploy-abort-on-failure`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 5

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

None.

## Low / Informational

None.

## Passed Checks

- **Shell Injection (OWASP A03):** pm2 auto-install uses hardcoded commands (`command -v pm2`, `npm install -g pm2`) — no user input interpolated. All pre-existing `escapeshellarg()` usage on domain, branch, repository unchanged.
- **Exit code checking:** New `getExitStatus()` calls are a security improvement — prevents deploying broken code by aborting before symlink swap on command failure.
- **`failDeploy()` method:** Properly disconnects SSH, marks deployment as `failed`, and runs diagnostics. Log content passed to `DiagnoseDeployment::execute()` follows existing pattern from catch block.
- **Frontend (StatusDot mapping):** Static `Record<string, DotStatus>` lookup with `?? 'inactive'` fallback — no user input, no URLs, no XSS surface.
- **Type casts:** `(string)` casts on `$ssh->exec()` return values are type safety improvements only.
- **No new user input paths:** No new routes, controllers, or form inputs introduced.
- **No secrets:** No hardcoded credentials, API keys, or tokens in any changed file.

## Summary

| Severity  | Open | Resolved this run |
|-----------|------|-------------------|
| Critical  | 0    | 0                 |
| High      | 0    | 0                 |
| Medium    | 0    | 0                 |
| Low       | 0    | 0                 |
| **Total** | **0** | **0**            |

---

# Security Audit — 2026-03-16 (Phase 18: Full UI Redesign — Deep Space) — ALL FIXED

**Scope:** Changed files on branch `feature/ui-redesign-deep-space`
**Stack:** Laravel 12 / React 19 / TypeScript (frontend-only phase)
**Files audited:** 57 React/TS/CSS files
**Note:** Phase 18 was a visual/design overhaul only — no new business logic, no PHP changes. All findings below are pre-existing issues in files touched for styling; none were introduced by Phase 18.

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## All Findings — Now Fixed

- **[FIXED]** Medium: `diagnostic-card.tsx:83` — `docsUrl` used as href without protocol check → guarded with `isSafeUrl()`
- **[FIXED]** Medium: `health-check-banner.tsx:30,42,68` — `url`/`siteUrl` as href without protocol check → guarded with `isSafeUrl()`
- **[FIXED]** Medium: `sites/show.tsx:293,403` + `projects/sites/show.tsx:383,486` — `site.url` as href without protocol check → guarded with `isSafeUrl()`
- **[FIXED]** Medium: `servers/show.tsx:204-213` — XSRF-TOKEN `split('=')[1]` truncates base64 tokens → replaced with shared `getCsrfToken()` from `lib/utils.ts` using `slice(1).join('=')`
- **[FIXED]** Medium: `terminal.tsx:147-148` — server `cwd` interpolated unsanitized into shell command → shell-quoted with `'${cwd.replace(/'/g, "'\\''")}'`; `cwd` setter now rejects paths with shell metacharacters
- **[FIXED]** Low: `projects/databases/show.tsx:194` + `projects/sites/show.tsx:230` — credentials fetch without XSRF header → added `X-XSRF-TOKEN: getCsrfToken()` + `credentials: 'same-origin'`
- **[FALSE POSITIVE]** Low: `deploy-settings.tsx` webhookSecret in page props — backend already sends `'********'` not the real secret (DeploySettingsController.php:25); real secret only sent in flash on regeneration. No fix needed.
- **[ACCEPTED]** Low: `env.tsx` env values in page props — by design for an env editor; endpoint is auth + policy-gated
- **[ACCEPTED]** Low: `upload.tsx:56` — extension-only client-side check; backend validates `mimes:zip` (per prior audit). Informational.
- **[ACCEPTED]** Informational: `terminal.tsx` sessionStorage — same-origin bounded; acceptable for UX
- **[ACCEPTED]** Informational: `VITE_REVERB_APP_KEY` — public Pusher key, not a secret

## Medium (should fix)

- **[resources/js/components/diagnostic-card.tsx:83]** `diagnostic.docsUrl` (server-supplied string) rendered directly as `href` on an `<a>` tag with no protocol validation. A `javascript:` URI would execute on click.
  **Standard:** OWASP A03 — Injection (XSS via javascript: URI, CWE-79)
  **Risk:** If backend ever returns a `javascript:` URL, clicking the link executes arbitrary JS in the user's browser.
  **Recommendation:** Guard with `href.startsWith('https://') || href.startsWith('http://')` before rendering, or use a utility `isSafeUrl()` helper across all server-supplied hrefs.

- **[resources/js/components/health-check-banner.tsx:30,42,68]** `props.url` and `props.siteUrl` used directly as `href` without protocol check. Same issue as above.
  **Standard:** OWASP A03 — Injection (XSS via javascript: URI, CWE-79)
  **Risk:** Same — `javascript:` URI execution on click.
  **Recommendation:** Same protocol allowlist guard.

- **[resources/js/pages/sites/show.tsx:293,403]** and **[resources/js/pages/projects/sites/show.tsx:383,486]** `site.url` rendered as `href` with no client-side URL scheme validation. Value comes from Inertia page props.
  **Standard:** OWASP A03 — Injection (CWE-79)
  **Risk:** If `site.url` can be set to `javascript:` by a user (depends on backend validation), this is a stored XSS vector.
  **Recommendation:** Validate `site.url` starts with `https://` or `http://` client-side before rendering as `href`. Also confirm backend `ValidDomain` rule enforces safe URL format.

- **[resources/js/pages/servers/show.tsx:204-213]** XSRF-TOKEN cookie parsed with `.split('=')[1]` — tokens containing `=` (base64 characters) are silently truncated, potentially producing a malformed CSRF header.
  **Standard:** OWASP A05 — Security Misconfiguration (CWE-352)
  **Risk:** Malformed CSRF token causes CSRF protection to fail for the affected XHR requests on the server details page.
  **Recommendation:** Replace `split('=')[1]` with `split('=').slice(1).join('=')` to correctly handle base64-encoded tokens with `=` padding.

- **[resources/js/pages/servers/terminal.tsx:147-148]** Server-returned `cwd` value (from command output) interpolated unsanitized into shell command string: `` `cd ${cwd} && ${cmd} && pwd` ``. This string is sent to the backend terminal endpoint.
  **Standard:** OWASP A03 — Injection (Command Injection, CWE-77)
  **Risk:** A compromised backend or MITM response could return a crafted `cwd` containing shell metacharacters (`;`, `&&`, `$(...)`) that are sent verbatim as part of the next command. The actual execution risk is server-side.
  **Recommendation:** Sanitize `cwd` received from server output before interpolation — reject values containing shell metacharacters, or pass `cwd` and `cmd` as separate parameters to the backend instead of concatenating them client-side.

## Low / Informational

- **[resources/js/pages/projects/databases/show.tsx:194]** and **[resources/js/pages/projects/sites/show.tsx:230]** Credentials fetch (`revealCredentials`) uses bare `fetch()` without `credentials: 'same-origin'` or `X-XSRF-TOKEN` header. GET requests don't require CSRF, but the response contains sensitive cleartext credentials — consistent cookie handling prevents edge cases.
  **Standard:** OWASP A02 (defensive hygiene)
  **Recommendation:** Follow the pattern in `logs.tsx:99` — add `credentials: 'same-origin'` and the XSRF header.

- **[resources/js/pages/sites/deploy-settings.tsx:42-47]** `webhookSecret` included in Inertia page props on every page load rather than fetched on explicit reveal action.
  **Standard:** OWASP A02 — Cryptographic Failures (unnecessary secret exposure)
  **Recommendation:** Return `webhookSecret: null` by default; add a separate endpoint to fetch it on demand (like the credentials reveal pattern used elsewhere).

- **[resources/js/pages/sites/env.tsx:45]** All env var plaintext values (including `APP_KEY`, `DB_PASSWORD`, etc.) included in Inertia page props on page load. This is by design for an env editor, but means secrets are in the initial HTML response.
  **Standard:** OWASP A02 — Cryptographic Failures (informational)
  **Recommendation:** Confirm this route is properly auth/policy-gated. Consider lazy-loading env values on first edit rather than at page load.

- **[resources/js/pages/sites/new/upload.tsx:56]** File type validated by `.zip` filename extension only (client-side). Trivially bypassable.
  **Standard:** OWASP A04 — Insecure Design (CWE-434)
  **Recommendation:** Backend already validates `mimes:zip` per prior audit — this is consistent. Frontend check is informational only.

- **[resources/js/pages/servers/terminal.tsx:63-76]** Command history and `cwd` persisted to `sessionStorage` keyed by `server.id`. Same-origin bounded — no cross-site access.
  **Standard:** Informational
  **Recommendation:** Consider clearing on logout.

- **[resources/js/pages/deployments/show.tsx:102]** and **[resources/js/pages/projects/deployments/show.tsx:107]** `VITE_REVERB_APP_KEY` in client bundle — this is the public Pusher/Reverb app key, intended to be public. Not a secret.
  **Standard:** Informational — ensure no `VITE_`-prefixed secrets are ever added to `.env`.

## Passed Checks

- No `dangerouslySetInnerHTML` usage anywhere in 57 audited files
- No `eval()`, `document.write`, or `innerHTML` assignments
- No hardcoded API keys, tokens, or secrets in source code
- No prototype pollution patterns
- CSRF: Inertia forms use built-in CSRF protection automatically
- React JSX auto-escapes all interpolated values (no stored XSS via text nodes)
- Integer IDs used in URL construction throughout — no string injection risk
- `package.json`: `private: true`, no suspicious install scripts, all deps well-known

## Summary

| Severity      | Count  |
| ------------- | ------ |
| Critical      | 0      |
| High          | 0      |
| Medium        | 5      |
| Low           | 4      |
| Informational | 3      |
| **Total**     | **12** |

---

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

---

# Security Audit — 2026-03-16 (Phase 19: Landing Page + Waitlist + Roadmap)

**Scope:** Changed files on branch `feature/landing-page-waitlist-roadmap`
**Stack:** Laravel 12 / React 19 / TypeScript
**Files audited:** 13 PHP + 5 TSX/CSS files (new Phase 19 code only)

## Critical (must fix before deploy)

None.

## High (fix before production)

- [x] **[routes/web.php:34]** No rate limiting on `POST /waitlist` *(resolved — throttle:5,1 added)*
  **Standard:** OWASP A04 — Insecure Design / CWE-770
  **Risk:** Attacker can flood the waitlist table, enumerate emails at speed, and abuse the email confirmation pipeline to spam third-party addresses using the application's sending reputation.
  **Recommendation:** Add `->middleware('throttle:5,1')` (5 requests/min/IP) to the waitlist store route.

## Medium (should fix)

- [x] **[app/Http/Requests/StoreWaitlistRequest.php:20]** Email enumeration via `unique` validation error *(resolved — unique rule removed; duplicate handled silently in JoinWaitlist)*
  **Standard:** OWASP A07 — Identification and Authentication Failures / CWE-204
  **Risk:** The `"The email has already been taken."` error reveals whether a given email is on the waitlist — a pre-auth endpoint that leaks signup status.
  **Recommendation:** Move the uniqueness check into `JoinWaitlist::handle()`, use `firstOrCreate`, and return the same success response for duplicates without revealing the status.

- [x] **[app/Actions/JoinWaitlist.php:25]** Race condition in position assignment *(resolved — DB::transaction + lockForUpdate + max(position)+1)*
  **Standard:** CWE-362 — Concurrent Execution Using Shared Resource
  **Risk:** `Waitlist::count() + 1` is non-atomic. Concurrent signups can receive the same position number.
  **Recommendation:** Use `DB::table('waitlists')->lockForUpdate()->max('position') + 1` inside a transaction, or convert `position` to a DB-level auto-increment default.

- [x] **[app/Actions/InviteFromWaitlist.php:19, resources/js/pages/join.tsx:45]** Invite URL uses public `referral_token` as secret credential *(resolved — separate invite_token Str::random(32) generated and stored)*
  **Standard:** OWASP A07 — Identification and Authentication Failures / CWE-598
  **Risk:** The `referral_token` is a public referral key (shared on social media) AND the signed invite URL path parameter. Once a user shares their referral link, their invite URL path is no longer secret. The token also appears as a plain query param in the browser URL bar, server logs, and Referer headers when the user navigates to `/register`.
  **Recommendation:** Generate a separate private `invite_token` (`Str::random(32)`) stored on the waitlist row. Use it for the signed URL and pass it to registration via session flash rather than query parameter.

- [x] **[resources/js/pages/join.tsx:45, app/Http/Controllers/WaitlistController.php]** Invite gate not enforced on registration *(resolved — CreateNewUser validates session invite token, marks redeemed_at on success)*
  **Standard:** OWASP A01 — Broken Access Control / CWE-284
  **Risk:** `/register` is fully accessible without an invite token — the gated waitlist flow is bypassed by navigating directly to the registration page.
  **Recommendation:** Validate the invite token in the `CreateNewUser` Fortify action: confirm the token exists, corresponds to an invited record, and has not been redeemed. Mark it consumed on successful registration.

## Low / Informational

- [x] **[app/Models/Waitlist.php:21-22]** `invited_at` and `referral_token` in `$fillable` *(resolved — invited_at removed from fillable)*
  **Standard:** CWE-915 — Improper Mass Assignment
  **Risk:** Latent risk if future code paths pass user-controlled arrays into `Waitlist::create()` or `->fill()`.
  **Recommendation:** Remove `invited_at` from `$fillable`; assign it only via `$entry->update()` inside `InviteFromWaitlist`. Consider also removing `referral_token` from `$fillable`.

- [x] **[app/Console/Commands/WaitlistInvite.php:19]** No upper bound on `--batch` option *(resolved — min($batch, 500) cap added)*
  **Standard:** OWASP A04 — Insecure Design / CWE-770
  **Risk:** `--batch=100000` loads 100k Eloquent models and fires 100k synchronous `Mail::send()` calls, risking OOM and email provider rate-limit exhaustion.
  **Recommendation:** Cap at a safe maximum: `$batch = min((int) $this->option('batch'), 500)`. Also consider dispatching mail to queue rather than sending synchronously.

- [x] **[app/Actions/JoinWaitlist.php:23, routes/web.php:35]** No throttle on `/join/{token}` and low token entropy *(resolved — throttle:20,1 on join route; invite_token now Str::random(32))*
  **Standard:** OWASP A04 / CWE-330
  **Risk:** `Str::random(12)` = ~71 bits of entropy; the signed join route has no `throttle` middleware, allowing enumeration attempts against the token space.
  **Recommendation:** Add `->middleware(['signed', 'throttle:20,1'])` to the join route. Increase invite token to `Str::random(32)` when separating it from the referral token (see Medium finding above).

- [x] **[app/Http/Controllers/WaitlistController.php:26]** Invite token is not single-use *(resolved — redeemed_at set on registration; controller returns 410 for already-redeemed)*
  **Standard:** OWASP A07 / CWE-613
  **Risk:** A leaked or forwarded invite token can be reused by multiple people within the 7-day signed URL window.
  **Recommendation:** Set `redeemed_at` on the waitlist record when registration completes. Reject already-redeemed tokens in the registration flow.

## Passed Checks

- **OWASP A03 — SQL Injection:** All DB queries use Eloquent parameterized bindings. No raw SQL.
- **OWASP A03 — Command Injection:** No shell commands in any audited file.
- **OWASP A03 — XSS (Blade):** Mail views use `{{ }}` escaped output throughout. No `{!! !!}`.
- **OWASP A03 — XSS (React):** No `dangerouslySetInnerHTML`. All JSX interpolation auto-escaped.
- **CSRF:** Inertia v2 `useForm` automatically includes XSRF-TOKEN on all state-changing requests.
- **Auth on app routes:** Waitlist/roadmap routes are correctly public; all app routes behind `['auth', 'verified']`.
- **Signed URL implementation:** `abort_unless($request->hasValidSignature(), 403)` + `signed` middleware — belt-and-suspenders.
- **Client-side secrets:** No API keys or credentials in any frontend file.
- **Information disclosure:** No stack traces, SQL errors, or internal paths exposed to users.
- **RoadmapController:** Returns only static hardcoded data — zero user input, zero queries.
- **Input validation:** `required|email|max:255|unique` on email; `nullable|string|max:255` on name — both sound.
- **Open redirect:** No user-controlled redirect targets. `back()` used unconditionally in WaitlistController::store.

## Summary

| Severity | Open | Resolved this run |
|----------|------|-------------------|
| Critical | 0    | 0                 |
| High     | 0    | 1                 |
| Medium   | 0    | 4                 |
| Low      | 0    | 4                 |
| **Total** | **0** | **9**            |

---

# Security Audit — 2026-03-17 (Phase 21: GitHub OAuth Repo Flow)

**Scope:** Changed files on branch `feature/github-oauth-repo-flow`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 15 (4 PHP, 1 migration, 1 routes, 3 TSX/TS, 3 test, 3 tasks)

## Critical (must fix before deploy)

None.

## High (fix before production)

- [x] **[app/Jobs/DeploySite.php:98]** GitHub OAuth token logged to deployment database and broadcast over WebSocket. *(resolved)*
  **Fix:** Added optional `$logAs` parameter to `runCommand()`. The git clone is now called with the auth URL as the executed command but the clean URL (no token) as the logged display string. Both the `deployments.log` DB column and all WebSocket broadcasts are now token-free.

## Medium (should fix)

- [x] **[app/Http/Controllers/SourceProviderController.php:110]** Route parameters `$owner` and `$repo` interpolated into GitHub API URL without validation. *(resolved)*
  **Fix:** Added `abort_unless(preg_match(...) === 1 && preg_match(...) === 1, 422)` at the top of `branches()`. Both params must match `[a-zA-Z0-9_.\-]+` or the request is rejected with 422.

## Low / Informational

- [ ] **[app/Http/Controllers/SiteController.php:457]** `exec()` return value not checked in `scanGithub()`. *(deferred)*
  `exec("git clone ... 2>/dev/null")` suppresses all output and ignores exit code. If the clone fails (bad token, repo not found), `$scanProject->execute($tempDir)` runs on an empty directory.
  **Deferred reason:** Fixing this requires extracting `exec()` to an injectable service (e.g., `GitService`) so the failure path can be unit-tested. The fix itself is trivial (`exec(..., $out, $exitCode); abort_if($exitCode !== 0, 422, '...')`) but applying it without a testable abstraction would break the existing feature test that mocks `ScanProject` but cannot mock `exec()`. This is a reliability issue, not a direct credential exposure, and is Low severity.
  **Recommended fix in follow-up:** Extract to `app/Services/GitService.php` with an `clone()` method, bind in `AppServiceProvider`, and inject into `scanGithub()`. This also benefits `DeploySite.php` where SSH git clone is similarly hard to unit-test.

## Passed Checks

- **OWASP A01 — Broken Access Control:** `scanGithub()` validates both `server_id` and `source_provider_id` with `Rule::exists(...)->where('user_id', ...)` ownership constraints. `repositories()` and `branches()` use `$this->authorize('view', $sourceProvider)`. `deployFromPlan()` validates `source_provider_id` with ownership constraint in `DeployFromPlanRequest`. All routes are within the `['auth', 'verified']` middleware group.
- **OWASP A02 — Token Storage:** `SourceProvider` model casts `token` and `refresh_token` as `encrypted` — stored encrypted at rest in the database. Token only decrypted in memory when needed.
- **OWASP A03 — SQL Injection:** All DB operations use Eloquent parameterized queries. No raw SQL.
- **OWASP A03 — Shell Injection:** All user-supplied values in `scanGithub()` and `DeploySite.php` are passed through `escapeshellarg()` before use in `exec()` or SSH commands. Repository validated to `owner/repo` format by strict regex before any shell use.
- **OWASP A03 — XSS:** No `dangerouslySetInnerHTML` in `github.tsx`. All JSX interpolation auto-escaped by React.
- **OWASP A04 — Insecure Design:** `repository` field in `scanGithub()` validated to exact `owner/repo` format only (`/^[a-zA-Z0-9_.\-]+\/[a-zA-Z0-9_.\-]+$/`) — prevents `file://`, `git://`, or arbitrary URL input. `DeployFromPlanRequest` regex also blocks non-http schemes.
- **OWASP A10 — SSRF:** GitHub API calls use hardcoded `https://api.github.com` base — no user-controlled host. Repository format validation prevents `file://` local path clones. `resolveRepositoryUrl()` only converts `owner/repo` to `https://github.com/` — does not accept arbitrary URLs.
- **Token cleanup post-clone:** After git clone, `git remote set-url origin {$safeRepository}` strips the auth token from the git remote on the server. The server filesystem never persists the token. *(Note: the token is still in the deployment log — see High finding above.)*
- **CSRF:** All routes within Inertia CSRF middleware. State-changing routes use POST.
- **Migration:** Additive nullable FK with `nullOnDelete()`. Proper `down()` implemented.
- **Frontend secrets:** No API keys, tokens, or credentials in `github.tsx`. `source_provider_id` (integer ID) passed as form field — token never sent to frontend.
- **Provider allowlist:** `redirect()` and `callback()` validate provider against `SUPPORTED_PROVIDERS = ['github']` — no arbitrary OAuth provider injection.

## Summary

| Severity | Open | Resolved this run |
|----------|------|-------------------|
| Critical | 0    | 0                 |
| High     | 0    | 1                 |
| Medium   | 0    | 1                 |
| Low      | 1    | 0                 |
| **Total** | **1** | **2**            |

---

# Security Audit — 2026-03-23 (Phase 22: Server Reboot + Offline Status Propagation)

**Scope:** Changed files on branch `feature/server-reboot-offline-propagation`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 8 (3 PHP, 4 TSX, 1 route)

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

None.

## Low / Informational

None.

## Passed Checks

- **OWASP A01 — Broken Access Control:** `ServerController::reboot()` calls `$this->authorize('update', $server)` via `ServerPolicy`, which validates `$user->id === $server->user_id`. Route model binding ensures server exists. Feature test confirms `assertForbidden()` for other users.
- **OWASP A03 — Injection (Command):** `RebootServer::handle()` executes a hardcoded `sudo reboot` command — no user input is interpolated into the SSH command. No `escapeshellarg()` needed since the command string is static.
- **OWASP A03 — Injection (XSS):** Frontend changes only add `disabled` props and a static banner string. No `dangerouslySetInnerHTML`. All JSX interpolation auto-escaped by React.
- **OWASP A04 — Insecure Design:** Route has `throttle:5,1` middleware (5 requests/minute) preventing reboot abuse. UI requires ConfirmModal confirmation before executing. Server must be `active` to accept SSH connection.
- **OWASP A05 — Security Misconfiguration:** No new environment variables, configs, or debug outputs added.
- **OWASP A09 — Logging:** `LogActivity::log('server.rebooted', $server)` creates an audit trail for every reboot action with user ID, server ID, and timestamp.
- **Data Protection:** No new PII handling, no new secrets, no new database fields. Status is computed at read time (no stored state changes on child resources).
- **Error Handling:** SSH disconnect exceptions during reboot are caught gracefully — no stack traces leaked. Connection failures are handled without exposing internal details.

## Summary

| Severity | Open | Resolved this run |
|----------|------|-------------------|
| Critical | 0    | 0                 |
| High     | 0    | 0                 |
| Medium   | 0    | 0                 |
| Low      | 0    | 0                 |
| **Total** | **0** | **0**            |

---

# Security Audit — 2026-03-23 (Hotfix: Project Status Offline Propagation)

**Scope:** Changed files on branch `hotfix/project-status-offline-propagation`
**Stack:** Laravel 12 / PHP 8.4 / React 19 / TypeScript
**Files audited:** 3

## Critical (must fix before deploy)

None.

## High (fix before production)

None.

## Medium (should fix)

None.

## Low / Informational

None.

## Passed Checks

- OWASP A01 Broken Access Control — all queries scoped to authenticated user, authorization policies enforced
- OWASP A02 Cryptographic Failures — no crypto/secrets in changes
- OWASP A03 Injection — Eloquent parameterized queries, no raw SQL, no dangerouslySetInnerHTML
- OWASP A04 Insecure Design — read-only status propagation, no new endpoints
- OWASP A05 Security Misconfiguration — no configuration changes
- Laravel-specific — no include/require with user paths, no extract(), CSRF via Inertia
- React-specific — no dangerouslySetInnerHTML, no client-side secrets, safe null handling
- Data Protection — boolean flag derived from DB state, no PII exposure

## Summary

| Severity | Open | Resolved this run |
|----------|------|-------------------|
| Critical | 0    | 0                 |
| High     | 0    | 0                 |
| Medium   | 0    | 0                 |
| Low      | 0    | 0                 |
| **Total** | **0** | **0**            |
