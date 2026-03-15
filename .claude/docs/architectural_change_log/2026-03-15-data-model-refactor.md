# SSH Service Extraction + Comprehensive Test Coverage (March 15, 2026)

## Summary

Extracted all SSH connection logic into a centralized `App\Services\SshService`, replacing duplicated boilerplate across 32 files. Added 788 tests to achieve 99.3% code coverage.

## Type of Architectural Change

**Subsystem + Control Flow**

## What Changed

**New Subsystem:**
- `app/Services/SshService.php` — centralized SSH key-based and password-based connections

**Refactored Files (32):**
- 20 Actions in `app/Actions/` — now receive SshService via constructor DI
- 7 Jobs in `app/Jobs/` — now receive SshService via handle() method DI
- 4 Controllers — use SshService via method injection
- 1 Model alias (`Database::databaseBackups()`, `Site::siteDomains()`) for scoped route binding

**Test Infrastructure:**
- `tests/bootstrap.php` — enables `dg/bypass-finals` for mocking final/readonly classes
- `tests/Feature/DnsVerificationTest.php` — namespace function override for dns_get_record
- 60+ new test files across Unit and Feature directories

**Statistics:**
- Lines added: 20,258
- Lines removed: 1,390
- Files modified: 165

## Impact

- All SSH-dependent code is now testable via mocking SshService
- 18 action classes converted to `readonly class` (PHP 8.2)
- No database schema changes
- No API contract changes

## Detailed Changes

SSH connections were previously created inline in every action, job, and controller that needed SSH access. Each file duplicated ~15 lines of boilerplate: load SSH key from encrypted storage, create SSH2 connection, authenticate, handle failures. This was extracted into `SshService::connectToServer()` and `SshService::connectWithPassword()`, reducing code by 374 lines and making all SSH-dependent code testable.

## Before & After

**Before:**
```php
final class CreateDatabase {
    public function handle(Database $database): void {
        $sshKey = $server->sshKey;
        if (!$sshKey) { return; }
        $privateKey = PublicKeyLoader::load(Crypt::decryptString($sshKey->private_key_encrypted));
        $ssh = new SSH2($server->ip, $server->ssh_port);
        $ssh->setTimeout(30);
        if (!$ssh->login($server->ssh_user, $privateKey)) { return; }
        // ... actual work
    }
}
```

**After:**
```php
final readonly class CreateDatabase {
    public function __construct(private SshService $sshService) {}

    public function handle(Database $database): void {
        $ssh = $this->sshService->connectToServer($server);
        if (!$ssh) { return; }
        // ... actual work
    }
}
```

## Affected Components

- All 20 SSH-dependent Actions
- All 7 SSH-dependent Jobs
- ServerController, OnboardingController, DatabaseController, SiteController
- Test bootstrap configuration (phpunit.xml)

## Migration/Compatibility

Backward compatibility confirmed. No public API changes. SshService is resolved from the Laravel container via dependency injection — no manual instantiation required.

## Verification

- [x] All affected code paths tested (895 tests, 99.3% coverage)
- [x] Related documentation updated (CHANGELOG.md)
- [x] No breaking changes
- [x] PHPStan level 9 passes, Pint clean, Rector clean
