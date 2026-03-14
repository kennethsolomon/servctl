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
            $releaseDir = "{$basePath}/{$domain}/releases/{$deploymentId}";
            $sharedDir = "{$basePath}/{$domain}/shared";

            if ($site->deploy_script) {
                $commands = array_filter(array_map(trim(...), explode("\n", (string) $site->deploy_script)));
            } else {
                $commands = [
                    "mkdir -p {$releaseDir}",
                    "git clone -b {$branch} {$repository} {$releaseDir}",
                    "cd {$releaseDir} && composer install --no-dev --optimize-autoloader 2>&1",
                    "cd {$releaseDir} && cp .env.example .env 2>/dev/null || true",
                ];
            }

            $linkedDirs = $site->linked_dirs ?? [];
            $linkedFiles = $site->linked_files ?? [];

            if ($linkedDirs !== [] || $linkedFiles !== []) {
                $commands[] = "mkdir -p {$sharedDir}";

                foreach ($linkedDirs as $dir) {
                    $commands[] = "mkdir -p {$sharedDir}/{$dir}";
                    $commands[] = "rm -rf {$releaseDir}/{$dir}";
                    $commands[] = "ln -sfn {$sharedDir}/{$dir} {$releaseDir}/{$dir}";
                }

                foreach ($linkedFiles as $file) {
                    $fileDir = dirname((string) $file);
                    if ($fileDir !== '.') {
                        $commands[] = "mkdir -p {$sharedDir}/{$fileDir}";
                    }
                    $commands[] = "test -f {$sharedDir}/{$file} || touch {$sharedDir}/{$file}";
                    $commands[] = "ln -sfn {$sharedDir}/{$file} {$releaseDir}/{$file}";
                }
            }

            // Symlink current release
            $commands[] = "ln -sfn {$releaseDir} {$basePath}/{$domain}/current";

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
                $escapedContent = str_replace("'", "'\\''", $envContent);
                $envCommand = "echo '{$escapedContent}' > {$basePath}/{$domain}/current/.env";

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

            // Post-deploy Laravel commands
            $postDeployCommands = [
                "cd {$basePath}/{$domain}/current && php artisan key:generate --force 2>&1 || true",
                "cd {$basePath}/{$domain}/current && php artisan migrate --force 2>&1 || true",
                "cd {$basePath}/{$domain}/current && php artisan storage:link 2>&1 || true",
                "cd {$basePath}/{$domain}/current && php artisan config:cache 2>&1 || true",
                "cd {$basePath}/{$domain}/current && php artisan route:cache 2>&1 || true",
            ];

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
            $log .= "\nError: {$e->getMessage()}\n";

            $this->deployment->update([
                'status' => 'failed',
                'log' => $log,
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog("Error: {$e->getMessage()}", 'failed');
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
