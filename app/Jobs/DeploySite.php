<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\CheckSiteHealth;
use App\Actions\DetectProjectRuntime;
use App\Actions\DiagnoseDeployment;
use App\Actions\InstallRuntime;
use App\Actions\LogActivity;
use App\Actions\ManageScheduler;
use App\Actions\ManageWorker;
use App\Actions\ProvisionSite;
use App\Actions\SetupDefaultEnvVars;
use App\Events\DeployLogUpdated;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\SourceProvider;
use App\Notifications\DeployFailed;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use phpseclib3\Net\SSH2;
use Throwable;

final class DeploySite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Deployment $deployment,
    ) {}

    private const LARAVEL_TYPES = ['laravel', 'laravel-echo'];

    private const ALLOWED_QUEUE_CONNECTIONS = ['redis', 'database', 'sqs', 'beanstalkd'];

    /**
     * @return array{connection: string, queue: string}|null
     */
    public static function detectQueueUsage(Site $site): ?array
    {
        if (! in_array($site->type, self::LARAVEL_TYPES, true)) {
            return null;
        }

        $envVar = $site->environmentVariables()->where('key', 'QUEUE_CONNECTION')->first();

        if ($envVar === null) {
            return null;
        }

        $connection = Crypt::decryptString($envVar->value_encrypted);

        if ($connection === 'sync' || $connection === '' || ! in_array($connection, self::ALLOWED_QUEUE_CONNECTIONS, true)) {
            return null;
        }

        return [
            'connection' => $connection,
            'queue' => 'default',
        ];
    }

    public function handle(SshService $sshService): void
    {
        $startTime = Carbon::now();

        /** @var Site $site */
        $site = $this->deployment->site;

        /** @var Server $server */
        $server = $site->server;
        $log = '';

        // Ensure default env vars exist (backfill for sites created before SetupDefaultEnvVars was added to deployFromPlan)
        app(SetupDefaultEnvVars::class)->execute($site);

        $this->deployment->update(['status' => 'running']);
        $this->broadcastLog('', 'running');

        $ssh = $sshService->connectToServer($server, 120);

        if (! $ssh) {
            $this->deployment->update([
                'status' => 'failed',
                'log' => 'SSH connection failed.',
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('SSH connection failed.', 'failed');

            return;
        }

        try {

            $domain = $site->domain;
            $branch = $site->branch ?? 'main';
            $repository = $site->repository;
            $deploymentId = $this->deployment->id;
            $basePath = config('servctl.deploy_path', '/home/deploy');

            $safeDomain = escapeshellarg((string) $domain);
            $safeBranch = escapeshellarg($branch);
            $safeRepository = escapeshellarg((string) $repository);
            $releaseDir = "{$basePath}/{$domain}/releases/{$deploymentId}";
            $sharedDir = "{$basePath}/{$domain}/shared";
            $safeReleaseDir = escapeshellarg($releaseDir);
            $safeSharedDir = escapeshellarg($sharedDir);

            $type = $site->type;

            // Build clone URL (authenticated if source provider is available)
            $cloneUrl = $safeRepository;
            /** @var SourceProvider|null $sourceProvider */
            $sourceProvider = $site->sourceProvider;

            // Auto-detect source provider for GitHub URLs when not explicitly set
            if ($sourceProvider === null && str_contains((string) $repository, 'github.com')) {
                $sourceProvider = SourceProvider::where('user_id', $site->user_id)
                    ->where('provider', 'github')
                    ->latest()
                    ->first();

                // Backfill the site so future deploys don't need auto-detection
                if ($sourceProvider !== null) {
                    $site->update(['source_provider_id' => $sourceProvider->id]);
                }
            }

            if ($sourceProvider !== null) {
                $authUrl = str_replace(
                    'https://github.com/',
                    "https://x-access-token:{$sourceProvider->token}@github.com/",
                    (string) $repository
                );
                $cloneUrl = escapeshellarg($authUrl);
            }

            // Phase 1: Clone the repository (abort on failure)
            $this->broadcastLog('', 'running', 'clone');
            if (! $this->runCommand($ssh, "mkdir -p {$safeReleaseDir}", $log, $startTime)) {
                return;
            }

            // Clone repo — execute with auth URL but log the clean URL (token must never appear in logs)
            if (! $this->runCommand(
                $ssh,
                "git clone -b {$safeBranch} {$cloneUrl} {$safeReleaseDir}",
                $log,
                $startTime,
                true,
                "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
            )) {
                return;
            }

            // Mark directory as safe so composer/git don't complain about ownership
            $ssh->exec("git config --global --add safe.directory {$safeReleaseDir} 2>/dev/null");

            // Strip auth token from git remote (security: token must not persist on server)
            if ($sourceProvider !== null) {
                $this->runCommand($ssh, "cd {$safeReleaseDir} && git remote set-url origin {$safeRepository}", $log, $startTime);
            }

            // Capture commit hash
            $commitHash = trim($ssh->exec("cd {$safeReleaseDir} && git rev-parse HEAD 2>/dev/null"));
            if ($commitHash !== '') {
                $this->deployment->update(['commit_hash' => $commitHash]);
            }

            // Phase 2: Detect and install required runtimes
            $this->broadcastLog('', 'running', 'runtimes');
            $detected = app(DetectProjectRuntime::class)->detect($ssh, $releaseDir);

            $detectedPhp = $detected['php_version'];
            $detectedNode = $detected['node_version'];

            if ($detectedPhp !== null || $detectedNode !== null) {
                $runtimeMsg = '$ [detecting runtimes: '
                    .($detectedPhp !== null ? "PHP {$detectedPhp}" : '')
                    .($detectedPhp !== null && $detectedNode !== null ? ', ' : '')
                    .($detectedNode !== null ? "Node {$detectedNode}" : '')
                    .']';
                $log .= $runtimeMsg."\n";
                $this->broadcastLog($runtimeMsg, 'running');
                $this->deployment->update(['log' => $log]);

                $installResult = app(InstallRuntime::class)->install($ssh, $detectedPhp, $detectedNode);

                if ($installResult['php_changed'] && $detectedPhp !== null) {
                    $installMsg = "Installed PHP {$detectedPhp}-fpm";
                    $log .= $installMsg."\n";
                    $this->broadcastLog($installMsg, 'running');

                    // Update site record and regenerate nginx config
                    $site->update(['php_version' => $detectedPhp]);
                    app(ProvisionSite::class)->execute($site);

                    $nginxMsg = "Nginx config updated for PHP {$detectedPhp}";
                    $log .= $nginxMsg."\n";
                    $this->broadcastLog($nginxMsg, 'running');
                } elseif ($detectedPhp !== null && $site->php_version !== $detectedPhp) {
                    $site->update(['php_version' => $detectedPhp]);
                    app(ProvisionSite::class)->execute($site);
                }

                if ($installResult['node_changed'] && $detectedNode !== null) {
                    $installMsg = "Switched to Node {$detectedNode}";
                    $log .= $installMsg."\n";
                    $this->broadcastLog($installMsg, 'running');
                }

                // Set detected PHP as the system default so `php` works without version suffix
                if ($detectedPhp !== null) {
                    $ssh->exec("update-alternatives --set php /usr/bin/php{$detectedPhp} 2>/dev/null");
                }

                $this->deployment->update(['log' => $log]);
            }

            // Phase 2.5: Auto-provision MySQL database for Laravel sites
            if (in_array($type, ['laravel', 'laravel-echo'], true)) {
                $mysqlRunning = str_contains((string) $ssh->exec('systemctl is-active mysql 2>/dev/null'), 'active');

                if ($mysqlRunning) {
                    // Remove invalid DATABASE_URL env var (breaks Laravel DB config)
                    $site->environmentVariables()->where('key', 'DATABASE_URL')->delete();

                    // Detect if DB_HOST points to this same server (public IP, localhost, etc.)
                    $dbHostVar = $site->environmentVariables()->where('key', 'DB_HOST')->first();
                    $dbHostValue = $dbHostVar !== null ? Crypt::decryptString($dbHostVar->value_encrypted) : '';
                    $isLocalDb = $dbHostValue === '' || in_array($dbHostValue, ['localhost', '127.0.0.1', '::1'], true);

                    // Check if DB_HOST matches the server's own IP addresses
                    if (! $isLocalDb && $dbHostValue !== '') {
                        $serverIps = preg_split('/\s+/', trim((string) $ssh->exec('hostname -I 2>/dev/null')));
                        if (is_array($serverIps) && in_array($dbHostValue, $serverIps, true)) {
                            $isLocalDb = true;
                            // Rewrite DB_HOST to localhost — TCP to public IP fails when MySQL uses socket-only
                            $site->environmentVariables()->updateOrCreate(
                                ['key' => 'DB_HOST'],
                                ['value_encrypted' => Crypt::encryptString('localhost')],
                            );
                        }
                    }

                    if ($isLocalDb) {
                        // Set DB_SOCKET for reliable local connections (bypasses TCP entirely)
                        $mysqlSocket = trim((string) $ssh->exec('mysql -N -e "SELECT @@socket" 2>/dev/null'));
                        if ($mysqlSocket !== '') {
                            $site->environmentVariables()->updateOrCreate(
                                ['key' => 'DB_SOCKET'],
                                ['value_encrypted' => Crypt::encryptString($mysqlSocket)],
                            );
                        }
                    } else {
                        // Genuinely remote DB — remove any stale DB_SOCKET
                        $site->environmentVariables()->where('key', 'DB_SOCKET')->delete();
                    }

                    if ($site->linkedDatabase === null) {
                        // First deploy: create database, user, and env vars
                        $dbName = (string) preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $domain);
                        $dbUser = Str::limit((string) preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $domain), 32, '');
                        $dbPassword = Str::random(24);

                        $this->logDeploy($log, '$ [auto-provisioning MySQL database]', 'running');

                        $this->provisionMysqlDatabase($ssh, $dbName, $dbUser, $dbPassword);

                        /** @var Database $database */
                        $database = $server->databases()->create([
                            'name' => $dbName,
                            'type' => 'mysql',
                            'status' => 'active',
                            'linked_site_id' => $site->id,
                            'user_id' => $site->user_id,
                            'project_id' => $site->project_id,
                        ]);

                        $database->databaseUsers()->create([
                            'username' => $dbUser,
                            'password_encrypted' => Crypt::encryptString($dbPassword),
                        ]);

                        // Set DB env vars on the site
                        // Use 'localhost' instead of '127.0.0.1' — localhost uses Unix socket,
                        // while 127.0.0.1 forces TCP which fails if MySQL has skip-networking
                        $dbEnvVars = [
                            'DB_CONNECTION' => 'mysql',
                            'DB_HOST' => 'localhost',
                            'DB_PORT' => '3306',
                            'DB_DATABASE' => $dbName,
                            'DB_USERNAME' => $dbUser,
                            'DB_PASSWORD' => $dbPassword,
                        ];

                        foreach ($dbEnvVars as $key => $value) {
                            $site->environmentVariables()->updateOrCreate(
                                ['key' => $key],
                                ['value_encrypted' => Crypt::encryptString((string) $value)],
                            );
                        }

                        $this->logDeploy($log, "Database '{$dbName}' created with user '{$dbUser}'.", 'running');
                    } else {
                        // Subsequent deploy: ensure grants are correct for existing database
                        $linkedDb = $site->linkedDatabase;
                        /** @var DatabaseUser|null $dbUserRecord */
                        $dbUserRecord = $linkedDb->databaseUsers()->first();

                        if ($dbUserRecord !== null) {
                            $dbName = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $linkedDb->name);
                            $dbUser = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $dbUserRecord->username);
                            $dbPassword = Crypt::decryptString($dbUserRecord->password_encrypted);

                            $this->logDeploy($log, '$ [verifying MySQL grants]', 'running');
                            $this->provisionMysqlDatabase($ssh, $dbName, $dbUser, $dbPassword);
                        }
                    }
                }

                // Also check PostgreSQL
                if ($site->linkedDatabase === null) {
                    $pgRunning = str_contains((string) $ssh->exec('systemctl is-active postgresql 2>/dev/null'), 'active');

                    if ($pgRunning && ! $mysqlRunning) {
                        $dbName = (string) preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $domain);
                        $dbUser = Str::limit((string) preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $domain), 32, '');
                        $dbPassword = Str::random(24);
                        $sqlSafePassword = str_replace("'", "''", $dbPassword);

                        $this->logDeploy($log, '$ [auto-provisioning PostgreSQL database]', 'running');

                        $ssh->exec('sudo -u postgres psql -c '.escapeshellarg("CREATE DATABASE \"{$dbName}\"").' 2>&1 || true');
                        $ssh->exec('sudo -u postgres psql -c '.escapeshellarg("CREATE USER \"{$dbUser}\" WITH PASSWORD '{$sqlSafePassword}'").' 2>&1 || true');
                        $ssh->exec('sudo -u postgres psql -c '.escapeshellarg("GRANT ALL PRIVILEGES ON DATABASE \"{$dbName}\" TO \"{$dbUser}\"").' 2>&1 || true');
                        $ssh->exec('sudo -u postgres psql -d '.escapeshellarg($dbName).' -c '.escapeshellarg("GRANT ALL ON SCHEMA public TO \"{$dbUser}\"").' 2>&1 || true');

                        /** @var Database $database */
                        $database = $server->databases()->create([
                            'name' => $dbName,
                            'type' => 'postgresql',
                            'status' => 'active',
                            'linked_site_id' => $site->id,
                            'user_id' => $site->user_id,
                            'project_id' => $site->project_id,
                        ]);

                        $database->databaseUsers()->create([
                            'username' => $dbUser,
                            'password_encrypted' => Crypt::encryptString($dbPassword),
                        ]);

                        $dbEnvVars = [
                            'DB_CONNECTION' => 'pgsql',
                            'DB_HOST' => 'localhost',
                            'DB_PORT' => '5432',
                            'DB_DATABASE' => $dbName,
                            'DB_USERNAME' => $dbUser,
                            'DB_PASSWORD' => $dbPassword,
                        ];

                        foreach ($dbEnvVars as $key => $value) {
                            $site->environmentVariables()->updateOrCreate(
                                ['key' => $key],
                                ['value_encrypted' => Crypt::encryptString((string) $value)],
                            );
                        }

                        $this->logDeploy($log, "PostgreSQL database '{$dbName}' created with user '{$dbUser}'.", 'running');
                    }
                }
            }

            // Phase 2.6: Parse .env.example from repo and backfill missing environment variables
            $this->backfillFromEnvExample($ssh, $releaseDir, $site, $log);

            // Phase 2.7: Write .env to release directory BEFORE build
            // This ensures composer post-scripts and npm build have correct env vars
            $this->writeEnvToDir($ssh, $site, $releaseDir, $log);

            // Phase 3: Build commands (abort before symlink swap on failure)
            // Use detected PHP binary so composer/artisan run under the project's required version
            $this->broadcastLog('', 'running', 'build');
            $phpBin = 'php';
            if ($detectedPhp !== null) {
                $candidatePhpBin = "php{$detectedPhp}";
                $phpCheck = trim((string) $ssh->exec("command -v {$candidatePhpBin} 2>/dev/null"));
                if ($phpCheck !== '') {
                    $phpBin = $candidatePhpBin;
                }
            }

            // Resolve composer path (may be at /usr/bin/composer, /usr/local/bin/composer, etc.)
            $composerBin = trim((string) $ssh->exec('command -v composer 2>/dev/null'));
            if ($composerBin === '') {
                $composerBin = 'composer';
            }

            if ($site->deploy_script) {
                $buildCommands = array_filter(array_map(trim(...), explode("\n", (string) $site->deploy_script)));
            } else {
                $buildCommands = match ($type) {
                    'laravel', 'laravel-echo' => [
                        "cd {$safeReleaseDir} && {$phpBin} {$composerBin} install --no-dev --optimize-autoloader 2>&1",
                        "cd {$safeReleaseDir} && (npm ci 2>&1 || npm install 2>&1) || true",
                        "cd {$safeReleaseDir} && npm run build 2>&1 || true",
                    ],
                    'nextjs', 'nuxtjs', 'nodejs' => [
                        "cd {$safeReleaseDir} && (npm ci 2>&1 || npm install 2>&1)",
                        "cd {$safeReleaseDir} && npm run build 2>&1",
                    ],
                    'static' => [
                        "cd {$safeReleaseDir} && (npm ci 2>&1 || npm install 2>&1) || true",
                        "cd {$safeReleaseDir} && npm run build 2>&1 || true",
                    ],
                    default => [],
                };
            }

            foreach ($buildCommands as $command) {
                if (! $this->runCommand($ssh, $command, $log, $startTime)) {
                    return;
                }
            }

            // Phase 4: Activate release (linked dirs/files, symlink, permissions)
            $this->broadcastLog('', 'running', 'activate');
            $activateCommands = [];

            $linkedDirs = $site->linked_dirs ?? [];
            $linkedFiles = $site->linked_files ?? [];

            if ($linkedDirs !== [] || $linkedFiles !== []) {
                $activateCommands[] = "mkdir -p {$safeSharedDir}";

                foreach ($linkedDirs as $dir) {
                    $safeDir = escapeshellarg((string) $dir);
                    $activateCommands[] = "mkdir -p {$safeSharedDir}/{$safeDir}";
                    $activateCommands[] = "rm -rf {$safeReleaseDir}/{$safeDir}";
                    $activateCommands[] = "ln -sfn {$safeSharedDir}/{$safeDir} {$safeReleaseDir}/{$safeDir}";
                }

                foreach ($linkedFiles as $file) {
                    $safeFile = escapeshellarg((string) $file);
                    $fileDir = dirname((string) $file);
                    if ($fileDir !== '.') {
                        $safeFileDir = escapeshellarg($fileDir);
                        $activateCommands[] = "mkdir -p {$safeSharedDir}/{$safeFileDir}";
                    }
                    $activateCommands[] = "test -f {$safeSharedDir}/{$safeFile} || touch {$safeSharedDir}/{$safeFile}";
                    $activateCommands[] = "ln -sfn {$safeSharedDir}/{$safeFile} {$safeReleaseDir}/{$safeFile}";
                }
            }

            // Symlink current release
            $activateCommands[] = 'rm -rf '.escapeshellarg("{$basePath}/{$domain}/current");
            $activateCommands[] = "ln -sfn {$safeReleaseDir} ".escapeshellarg("{$basePath}/{$domain}/current");

            // Fix permissions so nginx (www-data) can serve the site
            $activateCommands[] = 'chown -R www-data:www-data '.escapeshellarg("{$basePath}/{$domain}");
            $activateCommands[] = 'chmod -R 755 '.escapeshellarg("{$basePath}/{$domain}");

            // Laravel/PHP projects need writable storage and bootstrap/cache directories
            if (in_array($type, ['laravel', 'laravel-echo'], true)) {
                $storageDirs = ['storage', 'storage/logs', 'storage/framework', 'storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache', 'bootstrap/cache'];
                foreach ($storageDirs as $dir) {
                    $safeDir = escapeshellarg("{$basePath}/{$domain}/current/{$dir}");
                    $activateCommands[] = "mkdir -p {$safeDir}";
                }
                $activateCommands[] = 'chmod -R 775 '.escapeshellarg("{$basePath}/{$domain}/current/storage");
                $activateCommands[] = 'chmod -R 775 '.escapeshellarg("{$basePath}/{$domain}/current/bootstrap/cache");
            }

            foreach ($activateCommands as $command) {
                $this->runCommand($ssh, $command, $log, $startTime, abortOnFailure: false);
            }

            // Post-deploy commands vary by site type
            $safeCurrentDir = escapeshellarg("{$basePath}/{$domain}/current");
            $needsPm2 = in_array($type, ['nextjs', 'nuxtjs', 'nodejs'], true);

            // Ensure pm2 is available for Node-based site types
            if ($needsPm2) {
                $pm2Check = trim((string) $ssh->exec('command -v pm2 2>/dev/null'));
                if ($pm2Check === '') {
                    $installMsg = '$ [installing pm2 globally]';
                    $log .= $installMsg."\n";
                    $this->broadcastLog($installMsg, 'running');
                    $this->deployment->update(['log' => $log]);

                    $output = (string) $ssh->exec('npm install -g pm2 2>&1');
                    $exitCode = $ssh->getExitStatus();
                    $log .= $output."\n";

                    if ($output !== '') {
                        $this->broadcastLog($output, 'running');
                        $this->deployment->update(['log' => $log]);
                    }

                    if (is_int($exitCode) && $exitCode !== 0) {
                        $this->failDeploy($log, $ssh, $startTime);

                        return;
                    }
                }
            }

            // Determine if APP_KEY needs generation (first deploy or empty key)
            $appKeyVar = $site->environmentVariables()->where('key', 'APP_KEY')->first();
            $appKeyValue = $appKeyVar !== null ? Crypt::decryptString($appKeyVar->value_encrypted) : '';
            $needsKeyGenerate = in_array($type, ['laravel', 'laravel-echo'], true) && $appKeyValue === '';

            // Only seed on first successful deploy — subsequent deploys skip seeding
            $isFirstDeploy = $site->deployments()
                ->where('status', 'success')
                ->where('id', '!=', $this->deployment->id)
                ->count() === 0;

            $this->broadcastLog('', 'running', 'migrate');
            $postDeployCommands = match ($type) {
                'laravel', 'laravel-echo' => array_values(array_filter([
                    $needsKeyGenerate
                        ? "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan key:generate --force --no-interaction 2>&1"
                        : null,
                    "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan migrate --force --no-interaction 2>&1 || true",
                    $isFirstDeploy
                        ? "cd {$safeCurrentDir} && timeout 120 sudo -u www-data {$phpBin} artisan db:seed --force --no-interaction 2>&1 || true"
                        : null,
                    "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan storage:link --no-interaction 2>&1 || true",
                    "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan config:cache --no-interaction 2>&1 || true",
                    "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan route:cache --no-interaction 2>&1 || true",
                ])),
                'nextjs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && PORT={$site->getNodePort()} pm2 start npm --name {$safeDomain} -- start 2>&1",
                    'pm2 save 2>&1 || true',
                ],
                'nuxtjs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && PORT={$site->getNodePort()} pm2 start node --name {$safeDomain} -- .output/server/index.mjs 2>&1",
                    'pm2 save 2>&1 || true',
                ],
                'nodejs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && PORT={$site->getNodePort()} pm2 start npm --name {$safeDomain} -- start 2>&1",
                    'pm2 save 2>&1 || true',
                ],
                default => [],
            };

            foreach ($postDeployCommands as $command) {
                if (! $this->runCommand($ssh, $command, $log, $startTime)) {
                    return;
                }
            }

            // Persist generated APP_KEY back to servctl DB so future deploys reuse the same key
            if ($needsKeyGenerate) {
                $this->persistGeneratedAppKey($ssh, $site, "{$basePath}/{$domain}/current");
                // Re-write .env with persisted key so DB remains source of truth
                $this->writeEnvToDir($ssh, $site, "{$basePath}/{$domain}/current", $log);
                // Re-cache config with the final APP_KEY
                $this->runCommand($ssh, "cd {$safeCurrentDir} && sudo -u www-data {$phpBin} artisan config:cache 2>&1 || true", $log, $startTime);
            }

            // Final permission fix — .env and artisan may have created root-owned files
            $ssh->exec('chown -R www-data:www-data '.escapeshellarg("{$basePath}/{$domain}"));

            // Auto-set REDIS_PREFIX for multi-site isolation
            if (in_array($type, ['laravel', 'laravel-echo'], true)) {
                $redisPrefix = (string) preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $domain).'_';
                $site->environmentVariables()->updateOrCreate(
                    ['key' => 'REDIS_PREFIX'],
                    ['value_encrypted' => Crypt::encryptString($redisPrefix)],
                );
            }

            // Auto-detect queue worker for Laravel sites
            $this->broadcastLog('', 'running', 'services');
            if (! $site->worker_enabled) {
                $queueConfig = self::detectQueueUsage($site);

                if ($queueConfig !== null) {
                    $this->logDeploy($log, '$ [detected queue usage — auto-configuring worker]', 'running');

                    $site->update([
                        'worker_enabled' => true,
                        'worker_auto_detected' => true,
                        'worker_connection' => $queueConfig['connection'],
                        'worker_queue' => $queueConfig['queue'],
                        'worker_tries' => 3,
                        'worker_timeout' => 90,
                        'worker_sleep' => 3,
                    ]);

                    app(ManageWorker::class)->start($site);
                    $this->logDeploy($log, "Queue worker started (connection: {$queueConfig['connection']}).", 'running');
                }
            }

            // Auto-detect scheduler for Laravel sites
            if (! $site->scheduler_enabled && in_array($type, ['laravel', 'laravel-echo'], true)) {
                $hasSchedule = str_contains(
                    (string) $ssh->exec("cat {$safeReleaseDir}/routes/console.php 2>/dev/null"),
                    'Schedule::'
                ) || str_contains(
                    (string) $ssh->exec("grep -r 'schedule(' {$safeReleaseDir}/app/Console/Kernel.php 2>/dev/null"),
                    'schedule('
                );

                if ($hasSchedule) {
                    $this->logDeploy($log, '$ [detected scheduled tasks — enabling scheduler]', 'running');
                    app(ManageScheduler::class)->enable($site);
                    $this->logDeploy($log, 'Scheduler cron entry added.', 'running');
                }
            }

            // Auto-install Redis if queue worker uses it
            if ($site->worker_enabled && ($site->worker_connection === 'redis')) {
                $redisRunning = str_contains((string) $ssh->exec('systemctl is-active redis-server 2>/dev/null || systemctl is-active redis 2>/dev/null'), 'active');

                if (! $redisRunning) {
                    $this->logDeploy($log, '$ [installing Redis for queue worker]', 'running');
                    $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y redis-server 2>&1 || true');
                    $ssh->exec('systemctl enable redis-server 2>&1 || systemctl enable redis 2>&1 || true');
                    $ssh->exec('systemctl start redis-server 2>&1 || systemctl start redis 2>&1 || true');
                    $this->logDeploy($log, 'Redis installed and started.', 'running');
                }
            }

            // Auto-detect Reverb: check if laravel/reverb is in composer.json
            $hasReverb = str_contains(
                $ssh->exec("cat {$safeReleaseDir}/composer.json 2>/dev/null"),
                'laravel/reverb'
            );

            if ($hasReverb) {
                $this->logDeploy($log, '$ [detected laravel/reverb — setting up WebSocket server]', 'running');

                // Set Reverb env vars if not already configured
                $existingKeys = $site->environmentVariables()->pluck('key')->toArray();
                $reverbVars = [
                    'BROADCAST_CONNECTION' => 'reverb',
                    'REVERB_APP_ID' => (string) random_int(100000, 999999),
                    'REVERB_APP_KEY' => bin2hex(random_bytes(16)),
                    'REVERB_APP_SECRET' => bin2hex(random_bytes(16)),
                    'REVERB_HOST' => $domain,
                    'REVERB_PORT' => (string) $site->getReverbPort(),
                    'REVERB_SCHEME' => 'https',
                    'VITE_REVERB_APP_KEY' => 'placeholder',
                    'VITE_REVERB_HOST' => $domain,
                    'VITE_REVERB_PORT' => '443',
                    'VITE_REVERB_SCHEME' => 'https',
                ];

                foreach ($reverbVars as $key => $value) {
                    if (! in_array($key, $existingKeys, true)) {
                        $site->environmentVariables()->create([
                            'key' => $key,
                            'value_encrypted' => Crypt::encryptString($value),
                        ]);
                    }
                }

                // Set VITE_REVERB_APP_KEY to match REVERB_APP_KEY
                $appKeyVar = $site->environmentVariables()->where('key', 'REVERB_APP_KEY')->first();
                if ($appKeyVar) {
                    $site->environmentVariables()->updateOrCreate(
                        ['key' => 'VITE_REVERB_APP_KEY'],
                        ['value_encrypted' => $appKeyVar->value_encrypted]
                    );
                }

                $safeReverbConf = escapeshellarg("/etc/supervisor/conf.d/reverb-{$domain}.conf");
                $safeWorkerConf = escapeshellarg("/etc/supervisor/conf.d/worker-{$domain}.conf");
                $safeReverbName = escapeshellarg("reverb-{$domain}");
                $safeWorkerName = escapeshellarg("worker-{$domain}");

                $supervisorCommands = [
                    'DEBIAN_FRONTEND=noninteractive apt-get install -y supervisor 2>&1 || true',
                    'echo '.escapeshellarg("[program:reverb-{$domain}]\ncommand={$phpBin} {$basePath}/{$domain}/current/artisan reverb:start --host=0.0.0.0 --port={$site->getReverbPort()}\nautostart=true\nautorestart=true\nuser=www-data\nredirect_stderr=true\nstdout_logfile=/var/log/supervisor/reverb-{$domain}.log\nstopwaitsecs=3600")." | tee {$safeReverbConf} 2>&1",
                    'echo '.escapeshellarg("[program:worker-{$domain}]\ncommand={$phpBin} {$basePath}/{$domain}/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600\nautostart=true\nautorestart=true\nuser=www-data\nredirect_stderr=true\nstdout_logfile=/var/log/supervisor/worker-{$domain}.log\nstopwaitsecs=3600")." | tee {$safeWorkerConf} 2>&1",
                    'supervisorctl reread 2>&1 || true',
                    'supervisorctl update 2>&1 || true',
                    "supervisorctl restart {$safeReverbName} 2>&1 || true",
                    "supervisorctl restart {$safeWorkerName} 2>&1 || true",
                ];

                foreach ($supervisorCommands as $command) {
                    $ssh->exec($command);
                }

                $this->logDeploy($log, 'Reverb WebSocket server and queue worker started via supervisor.', 'running');
            }

            // Post-deploy health check
            $this->broadcastLog('', 'running', 'health');
            $healthResult = app(CheckSiteHealth::class)->execute($site);
            $diagnostics = $healthResult !== null ? [$healthResult->toArray()] : null;

            $ssh->disconnect();

            $this->deployment->update([
                'status' => 'success',
                'log' => $log,
                'diagnostics' => $diagnostics,
                'deployed_at' => Carbon::now(),
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('Deploy complete.', 'success');
        } catch (Throwable $e) {
            Log::error('Deploy failed', ['deployment_id' => $this->deployment->id, 'error' => $e->getMessage()]);
            $log .= "\nDeployment failed. Check server connectivity and configuration.\n";

            // Diagnose the error
            $diagnostics = null;
            try {
                $results = app(DiagnoseDeployment::class)->execute($e->getMessage());
                $diagnostics = array_map(fn ($r) => $r->toArray(), $results);
            } catch (Throwable) {
                // Ignore diagnosis errors
            }

            $this->deployment->update([
                'status' => 'failed',
                'log' => $log,
                'diagnostics' => $diagnostics,
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('Deployment failed. Check server connectivity and configuration.', 'failed');
        }
    }

    private function runCommand(SSH2 $ssh, string $command, string &$log, Carbon $startTime, bool $abortOnFailure = true, ?string $logAs = null): bool
    {
        $logLine = '$ '.($logAs ?? $command);
        $log .= $logLine."\n";
        $this->broadcastLog($logLine, 'running');
        $this->deployment->update(['log' => $log]);

        $output = (string) $ssh->exec($command);
        $exitCode = $ssh->getExitStatus();
        $log .= $output."\n";

        if ($output !== '') {
            $this->broadcastLog($output, 'running');
            $this->deployment->update(['log' => $log]);
        }

        if ($abortOnFailure && is_int($exitCode) && $exitCode !== 0) {
            $this->failDeploy($log, $ssh, $startTime);

            return false;
        }

        return true;
    }

    private function failDeploy(string $log, SSH2 $ssh, Carbon $startTime): void
    {
        $failMessage = 'Deployment aborted — a command returned a non-zero exit code.';
        $log .= $failMessage."\n";
        $this->broadcastLog($failMessage, 'failed');

        $diagnostics = null;
        try {
            $results = app(DiagnoseDeployment::class)->execute($log);
            $diagnostics = array_map(fn ($r) => $r->toArray(), $results);
        } catch (Throwable) {
            // Ignore diagnosis errors
        }

        $ssh->disconnect();

        $this->deployment->update([
            'status' => 'failed',
            'log' => $log,
            'diagnostics' => $diagnostics,
            'duration' => $startTime->diffInSeconds(Carbon::now()),
        ]);
    }

    private function logDeploy(string &$log, string $message, string $status): void
    {
        $log .= $message."\n";
        $this->broadcastLog($message, $status);
        $this->deployment->update(['log' => $log]);
    }

    private function broadcastLog(string $logLine, string $status, ?string $phase = null): void
    {
        try {
            broadcast(new DeployLogUpdated(
                deployment_id: $this->deployment->id,
                log_line: $logLine,
                status: $status,
                phase: $phase,
            ));
        } catch (Throwable) {
            // Broadcast is non-critical — don't let it crash the deployment
        }
    }

    /**
     * Parse .env.example from the cloned repo and backfill any missing env vars into servctl DB.
     * This ensures the app has ALL env vars it needs (SESSION_DRIVER, CACHE_DRIVER, etc.),
     * not just the handful that SetupDefaultEnvVars provides.
     */
    private function backfillFromEnvExample(SSH2 $ssh, string $releaseDir, Site $site, string &$log): void
    {
        $content = trim((string) $ssh->exec('cat '.escapeshellarg("{$releaseDir}/.env.example").' 2>/dev/null'));
        if ($content === '') {
            return;
        }

        $exampleVars = $this->parseEnvFile($content);
        $existingKeys = $site->environmentVariables()->pluck('key')->toArray();

        $created = 0;
        foreach ($exampleVars as $key => $value) {
            if (in_array($key, $existingKeys, true)) {
                continue;
            }

            $site->environmentVariables()->create([
                'key' => $key,
                'value_encrypted' => Crypt::encryptString($value),
            ]);
            $created++;
        }

        if ($created > 0) {
            $this->logDeploy($log, "$ [imported {$created} environment variables from .env.example]", 'running');
        }
    }

    /**
     * Parse a .env file content string into key => value pairs.
     *
     * @return array<string, string>
     */
    private function parseEnvFile(string $content): array
    {
        $vars = [];
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            // Strip surrounding quotes
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '') {
                $vars[$key] = $value;
            }
        }

        return $vars;
    }

    /**
     * Write all env vars from servctl DB to a .env file in the given directory.
     */
    private function writeEnvToDir(SSH2 $ssh, Site $site, string $dir, string &$log): void
    {
        $envVars = $site->environmentVariables()->get();
        if ($envVars->isEmpty()) {
            return;
        }

        $envContent = '';
        foreach ($envVars as $var) {
            $value = Crypt::decryptString($var->value_encrypted);

            // Only quote values that need it (spaces, #, or quotes)
            // Writing APP_KEY="" breaks key:generate — it replaces APP_KEY= but leaves ""
            $needsQuoting = $value !== '' && (str_contains($value, ' ') || str_contains($value, '#') || str_contains($value, '"'));

            if ($needsQuoting) {
                $escapedValue = str_replace('"', '\\"', $value);
                $envContent .= "{$var->key}=\"{$escapedValue}\"\n";
            } else {
                $envContent .= "{$var->key}={$value}\n";
            }
        }

        $envCommand = 'echo '.escapeshellarg($envContent).' > '.escapeshellarg("{$dir}/.env");

        $logLine = '$ [writing .env from servctl environment variables]';
        $log .= $logLine."\n";
        $this->broadcastLog($logLine, 'running');
        $this->deployment->update(['log' => $log]);

        $output = (string) $ssh->exec($envCommand);
        if ($output !== '') {
            $log .= $output."\n";
            $this->broadcastLog($output, 'running');
            $this->deployment->update(['log' => $log]);
        }
    }

    /**
     * Read the generated APP_KEY from the server's .env and persist it to servctl DB.
     * This prevents APP_KEY rotation on every deploy.
     */
    private function persistGeneratedAppKey(SSH2 $ssh, Site $site, string $dir): void
    {
        $envContent = trim((string) $ssh->exec('cat '.escapeshellarg("{$dir}/.env").' 2>/dev/null'));
        foreach (explode("\n", $envContent) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, 'APP_KEY=')) {
                continue;
            }

            $value = trim(substr($line, 8));

            // Strip surrounding quotes
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            // Clean corrupted keys — key:generate on APP_KEY="" leaves trailing ""
            $value = rtrim($value, '"');

            if ($value !== '') {
                $site->environmentVariables()->updateOrCreate(
                    ['key' => 'APP_KEY'],
                    ['value_encrypted' => Crypt::encryptString($value)],
                );
            }

            break;
        }
    }

    private function provisionMysqlDatabase(SSH2 $ssh, string $dbName, string $dbUser, string $dbPassword): void
    {
        $sqlSafePassword = str_replace("'", "''", $dbPassword);

        $ssh->exec("mysql -e \"CREATE DATABASE IF NOT EXISTS \`{$dbName}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\"");
        $ssh->exec('mysql -e '.escapeshellarg("CREATE USER IF NOT EXISTS '{$dbUser}'@'localhost' IDENTIFIED BY '{$sqlSafePassword}'"));
        $ssh->exec('mysql -e '.escapeshellarg("CREATE USER IF NOT EXISTS '{$dbUser}'@'127.0.0.1' IDENTIFIED BY '{$sqlSafePassword}'"));
        $ssh->exec('mysql -e '.escapeshellarg("ALTER USER '{$dbUser}'@'localhost' IDENTIFIED BY '{$sqlSafePassword}'"));
        $ssh->exec('mysql -e '.escapeshellarg("ALTER USER '{$dbUser}'@'127.0.0.1' IDENTIFIED BY '{$sqlSafePassword}'"));
        $ssh->exec('mysql -e '.escapeshellarg("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'localhost'"));
        $ssh->exec('mysql -e '.escapeshellarg("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'127.0.0.1'"));
        $ssh->exec('mysql -e "FLUSH PRIVILEGES"');
    }

    public function failed(Throwable $exception): void
    {
        $this->deployment->update(['status' => 'failed']);

        $error = mb_substr($exception->getMessage(), 0, 500);

        LogActivity::log(
            'deployment.failed',
            $this->deployment->site,
            ['error' => $error]
        );

        $user = $this->deployment->site->user;
        $user?->notify(new DeployFailed($this->deployment, $error));
    }
}
