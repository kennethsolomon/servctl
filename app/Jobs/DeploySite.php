<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Events\DeployLogUpdated;
use App\Models\Deployment;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class DeploySite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Deployment $deployment,
    ) {}

    public function handle(): void
    {
        $startTime = Carbon::now();
        $site = $this->deployment->site;
        $server = $site->server;
        $sshKey = $server->sshKey;
        $log = '';

        $this->deployment->update(['status' => 'running']);
        $this->broadcastLog('', 'running');

        if (! $sshKey) {
            $this->deployment->update([
                'status' => 'failed',
                'log' => 'No SSH key found for server.',
                'duration' => 0,
            ]);
            $this->broadcastLog('No SSH key found for server.', 'failed');

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(120);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $this->deployment->update([
                    'status' => 'failed',
                    'log' => 'SSH authentication failed.',
                    'duration' => $startTime->diffInSeconds(Carbon::now()),
                ]);
                $this->broadcastLog('SSH authentication failed.', 'failed');

                return;
            }

            $domain = $site->domain;
            $branch = $site->branch ?? 'main';
            $repository = $site->repository;
            $deploymentId = $this->deployment->id;
            $basePath = config('servctl.deploy_path', '/home/deploy');

            $safeDomain = escapeshellarg($domain);
            $safeBranch = escapeshellarg($branch);
            $safeRepository = escapeshellarg($repository);
            $safeBasePath = escapeshellarg($basePath);

            $releaseDir = "{$basePath}/{$domain}/releases/{$deploymentId}";
            $sharedDir = "{$basePath}/{$domain}/shared";
            $safeReleaseDir = escapeshellarg($releaseDir);
            $safeSharedDir = escapeshellarg($sharedDir);

            $type = $site->type;

            if ($site->deploy_script) {
                $commands = array_filter(array_map(trim(...), explode("\n", (string) $site->deploy_script)));
            } else {
                $commands = match ($type) {
                    'laravel', 'laravel-echo' => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                        "cd {$safeReleaseDir} && composer install --no-dev --optimize-autoloader 2>&1",
                        "cd {$safeReleaseDir} && npm ci --production 2>&1 || true",
                        "cd {$safeReleaseDir} && npm run build 2>&1 || true",
                        "cd {$safeReleaseDir} && cp .env.example .env 2>/dev/null || true",
                    ],
                    'nextjs' => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                        "cd {$safeReleaseDir} && npm ci 2>&1",
                        "cd {$safeReleaseDir} && npm run build 2>&1",
                    ],
                    'nuxtjs' => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                        "cd {$safeReleaseDir} && npm ci 2>&1",
                        "cd {$safeReleaseDir} && npm run build 2>&1",
                    ],
                    'nodejs' => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                        "cd {$safeReleaseDir} && npm ci 2>&1",
                        "cd {$safeReleaseDir} && npm run build 2>&1 || true",
                    ],
                    'static' => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                        "cd {$safeReleaseDir} && npm ci 2>&1 || true",
                        "cd {$safeReleaseDir} && npm run build 2>&1 || true",
                    ],
                    default => [
                        "mkdir -p {$safeReleaseDir}",
                        "git clone -b {$safeBranch} {$safeRepository} {$safeReleaseDir}",
                    ],
                };
            }

            $linkedDirs = $site->linked_dirs ?? [];
            $linkedFiles = $site->linked_files ?? [];

            if ($linkedDirs !== [] || $linkedFiles !== []) {
                $commands[] = "mkdir -p {$safeSharedDir}";

                foreach ($linkedDirs as $dir) {
                    $safeDir = escapeshellarg($dir);
                    $commands[] = "mkdir -p {$safeSharedDir}/{$safeDir}";
                    $commands[] = "rm -rf {$safeReleaseDir}/{$safeDir}";
                    $commands[] = "ln -sfn {$safeSharedDir}/{$safeDir} {$safeReleaseDir}/{$safeDir}";
                }

                foreach ($linkedFiles as $file) {
                    $safeFile = escapeshellarg($file);
                    $fileDir = dirname((string) $file);
                    if ($fileDir !== '.') {
                        $safeFileDir = escapeshellarg($fileDir);
                        $commands[] = "mkdir -p {$safeSharedDir}/{$safeFileDir}";
                    }
                    $commands[] = "test -f {$safeSharedDir}/{$safeFile} || touch {$safeSharedDir}/{$safeFile}";
                    $commands[] = "ln -sfn {$safeSharedDir}/{$safeFile} {$safeReleaseDir}/{$safeFile}";
                }
            }

            // Symlink current release
            $commands[] = "ln -sfn {$safeReleaseDir} " . escapeshellarg("{$basePath}/{$domain}/current");

            foreach ($commands as $command) {
                $logLine = "$ {$command}";
                $log .= $logLine."\n";
                $this->broadcastLog($logLine, 'running');

                $this->deployment->update(['log' => $log]);

                $output = $ssh->exec($command);
                $log .= $output."\n";

                if ($output !== '') {
                    $this->broadcastLog($output, 'running');
                    $this->deployment->update(['log' => $log]);
                }
            }

            // Write environment variables from DB to .env on server
            $envVars = $site->environmentVariables()->get();
            if ($envVars->isNotEmpty()) {
                $envContent = '';
                foreach ($envVars as $var) {
                    $value = Crypt::decryptString($var->value_encrypted);
                    $envContent .= "{$var->key}={$value}\n";
                }
                $envCommand = "echo " . escapeshellarg($envContent) . " > " . escapeshellarg("{$basePath}/{$domain}/current/.env");

                $logLine = '$ [writing .env from servctl environment variables]';
                $log .= $logLine."\n";
                $this->broadcastLog($logLine, 'running');
                $this->deployment->update(['log' => $log]);

                $output = $ssh->exec($envCommand);
                if ($output !== '') {
                    $log .= $output."\n";
                    $this->broadcastLog($output, 'running');
                    $this->deployment->update(['log' => $log]);
                }
            }

            // Post-deploy commands vary by site type
            $safeCurrentDir = escapeshellarg("{$basePath}/{$domain}/current");
            $postDeployCommands = match ($type) {
                'laravel', 'laravel-echo' => [
                    "cd {$safeCurrentDir} && php artisan key:generate --force 2>&1 || true",
                    "cd {$safeCurrentDir} && php artisan migrate --force 2>&1 || true",
                    "cd {$safeCurrentDir} && php artisan storage:link 2>&1 || true",
                    "cd {$safeCurrentDir} && php artisan config:cache 2>&1 || true",
                    "cd {$safeCurrentDir} && php artisan route:cache 2>&1 || true",
                ],
                'nextjs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && pm2 start npm --name {$safeDomain} -- start 2>&1",
                    "pm2 save 2>&1 || true",
                ],
                'nuxtjs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && pm2 start node --name {$safeDomain} -- .output/server/index.mjs 2>&1",
                    "pm2 save 2>&1 || true",
                ],
                'nodejs' => [
                    "cd {$safeCurrentDir} && pm2 delete {$safeDomain} 2>/dev/null || true",
                    "cd {$safeCurrentDir} && pm2 start npm --name {$safeDomain} -- start 2>&1",
                    "pm2 save 2>&1 || true",
                ],
                default => [],
            };

            foreach ($postDeployCommands as $command) {
                $logLine = "$ {$command}";
                $log .= $logLine."\n";
                $this->broadcastLog($logLine, 'running');

                $this->deployment->update(['log' => $log]);

                $output = $ssh->exec($command);
                $log .= $output."\n";

                if ($output !== '') {
                    $this->broadcastLog($output, 'running');
                    $this->deployment->update(['log' => $log]);
                }
            }

            $ssh->disconnect();

            $this->deployment->update([
                'status' => 'success',
                'log' => $log,
                'deployed_at' => Carbon::now(),
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('Deploy complete.', 'success');
        } catch (Throwable $e) {
            Log::error('Deploy failed', ['deployment_id' => $this->deployment->id, 'error' => $e->getMessage()]);
            $log .= "\nDeployment failed. Check server connectivity and configuration.\n";

            $this->deployment->update([
                'status' => 'failed',
                'log' => $log,
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('Deployment failed. Check server connectivity and configuration.', 'failed');
        }
    }

    private function broadcastLog(string $logLine, string $status): void
    {
        broadcast(new DeployLogUpdated(
            deployment_id: $this->deployment->id,
            log_line: $logLine,
            status: $status,
        ));
    }
}
