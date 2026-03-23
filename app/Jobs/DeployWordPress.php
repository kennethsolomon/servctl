<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\CheckSiteHealth;
use App\Actions\DownloadWordPress;
use App\Actions\InstallRuntime;
use App\Actions\ProvisionSite;
use App\Actions\ProvisionWordPressDatabase;
use App\Events\DeployLogUpdated;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DeployWordPress implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Deployment $deployment,
    ) {}

    public function handle(SshService $sshService): void
    {
        $startTime = Carbon::now();

        /** @var Site $site */
        $site = $this->deployment->site;

        /** @var Server $server */
        $server = $site->server;
        $log = '';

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
            $deploymentId = $this->deployment->id;
            $basePath = config('servctl.deploy_path', '/home/deploy');

            $releaseDir = "{$basePath}/{$domain}/releases/{$deploymentId}";
            $sharedDir = "{$basePath}/{$domain}/shared";
            $safeReleaseDir = escapeshellarg($releaseDir);
            $safeSharedDir = escapeshellarg($sharedDir);

            // Step 1: Create directories
            $this->logStep($log, '$ [creating release directory]', 'running');
            $ssh->exec("mkdir -p {$safeReleaseDir}");
            $ssh->exec("mkdir -p {$safeSharedDir}/wp-content/uploads");

            // Step 2: Ensure PHP is installed
            $this->logStep($log, '$ [checking PHP runtime]', 'running');
            app(InstallRuntime::class)->install($ssh, '8.4', null);

            // Step 3: Download and extract WordPress
            $this->logStep($log, '$ [downloading WordPress from wordpress.org]', 'running');
            app(DownloadWordPress::class)->execute($ssh, $releaseDir);

            // Step 3.5: Create MySQL database and generate wp-config.php
            $this->logStep($log, '$ [creating WordPress database and configuration]', 'running');
            app(ProvisionWordPressDatabase::class)->execute($ssh, $site, $server, $releaseDir);

            // Step 4: Symlink shared wp-content/uploads
            $safeUploadsShared = escapeshellarg("{$sharedDir}/wp-content/uploads");
            $safeUploadsRelease = escapeshellarg("{$releaseDir}/wp-content/uploads");
            $ssh->exec("rm -rf {$safeUploadsRelease}");
            $ssh->exec("ln -sfn {$safeUploadsShared} {$safeUploadsRelease}");

            // Step 5: Set up nginx via ProvisionSite
            $this->logStep($log, '$ [configuring nginx for WordPress]', 'running');
            app(ProvisionSite::class)->execute($site);

            // Step 6: Symlink current → release
            $safeCurrentDir = escapeshellarg("{$basePath}/{$domain}/current");
            $ssh->exec("rm -rf {$safeCurrentDir}");
            $ssh->exec("ln -sfn {$safeReleaseDir} {$safeCurrentDir}");

            // Step 7: Fix permissions
            $this->logStep($log, '$ [setting permissions]', 'running');
            $ssh->exec('chown -R www-data:www-data '.escapeshellarg("{$basePath}/{$domain}"));
            $ssh->exec('chmod -R 755 '.escapeshellarg("{$basePath}/{$domain}"));

            // Step 8: Post-deploy health check
            $this->logStep($log, '$ [running health check]', 'running');
            $healthResult = app(CheckSiteHealth::class)->execute($site);

            $diagnostics = [];
            if ($healthResult !== null) {
                $diagnostics[] = $healthResult->toArray();
            }

            $ssh->disconnect();

            $this->deployment->update([
                'status' => 'success',
                'log' => $log,
                'diagnostics' => $diagnostics ?: null,
                'deployed_at' => Carbon::now(),
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);

            $this->broadcastLog('WordPress deployed. Visit your site to complete setup.', 'success');
        } catch (Throwable $e) {
            Log::error('WordPress deploy failed', ['deployment_id' => $this->deployment->id, 'error' => $e->getMessage()]);
            $log .= "\nDeployment failed. Check server connectivity and configuration.\n";

            $this->deployment->update([
                'status' => 'failed',
                'log' => $log,
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
            $this->broadcastLog('WordPress deployment failed.', 'failed');
        }
    }

    private function logStep(string &$log, string $message, string $status): void
    {
        $log .= $message."\n";
        $this->broadcastLog($message, $status);
        $this->deployment->update(['log' => $log]);
    }

    private function broadcastLog(string $logLine, string $status): void
    {
        try {
            broadcast(new DeployLogUpdated(
                deployment_id: $this->deployment->id,
                log_line: $logLine,
                status: $status,
            ));
        } catch (Throwable) {
            // Broadcast is non-critical — don't let it crash the deployment
        }
    }
}
