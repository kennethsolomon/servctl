# Tech Debt

### [2026-03-23] Found during: sk:lint
File: app/Actions/SyncServerStatus.php:71
Issue: fetchDigitalOceanStatus() returns mixed instead of string|null (PHPStan)
Severity: low

### [2026-03-23] Found during: sk:lint
File: app/Actions/SyncServerStatus.php:83
Issue: fetchVultrStatus() returns mixed instead of string|null (PHPStan)
Severity: low

### [2026-03-23] Found during: sk:lint
File: app/Actions/SyncServerStatus.php:95
Issue: fetchHetznerStatus() returns mixed instead of string|null (PHPStan)
Severity: low

### [2026-03-23] Found during: sk:lint
File: composer.lock (phpseclib3)
Issue: AES-CBC unpadding susceptible to padding oracle timing attack (GHSA-94g3-g5v7-q4jg), affects <=3.0.49
Severity: medium

### [2026-03-23] Found during: sk:lint
File: package-lock.json (socket.io-parser)
Issue: socket.io allows unbounded binary attachments (GHSA-677m-j7p3-52f9), fix available via npm audit fix
Severity: high
