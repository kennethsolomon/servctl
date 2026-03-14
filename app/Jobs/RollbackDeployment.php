<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Models\Deployment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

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
            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(60);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return;
            }

            $domain = $site->domain;
            $deploymentId = $this->deployment->id;

            $ssh->exec("ln -sfn /home/deploy/{$domain}/releases/{$deploymentId} /home/deploy/{$domain}/current");
            $ssh->disconnect();
        } catch (Throwable) {
            // Rollback failed silently
        }
    }
}
