<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Deployment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class RollbackDeployment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Deployment $deployment,
    ) {}

    public function handle(): void
    {
        $site = $this->deployment->site;
        $server = $site->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            $this->deployment->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(60);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $this->deployment->update(['status' => 'failed']);

                return;
            }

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
