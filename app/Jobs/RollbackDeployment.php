<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Deployment;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RollbackDeployment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Deployment $deployment,
    ) {}

    public function handle(SshService $sshService): void
    {
        $site = $this->deployment->site;
        $server = $site->server;

        $ssh = $sshService->connectToServer($server, 60);

        if (! $ssh) {
            $this->deployment->update(['status' => 'failed']);

            return;
        }

        try {
            $safeDomain = escapeshellarg((string) $site->domain);
            $deploymentId = (int) $this->deployment->id;

            $ssh->exec("ln -sfn /home/deploy/{$safeDomain}/releases/{$deploymentId} /home/deploy/{$safeDomain}/current");
            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::error('Rollback failed', ['deployment_id' => $this->deployment->id, 'error' => $e->getMessage()]);
            $this->deployment->update(['status' => 'failed']);
        }
    }
}
