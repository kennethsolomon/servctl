<?php

namespace App\Jobs;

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

class DeploySite implements ShouldQueue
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

        if (! $sshKey) {
            $this->deployment->update([
                'status' => 'failed',
                'log' => 'No SSH key found for server.',
                'duration' => 0,
            ]);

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

                return;
            }

            $domain = $site->domain;
            $branch = $site->branch ?? 'main';
            $repository = $site->repository;
            $deploymentId = $this->deployment->id;

            $commands = [
                "mkdir -p /home/deploy/{$domain}/releases/{$deploymentId}",
                "git clone -b {$branch} {$repository} /home/deploy/{$domain}/releases/{$deploymentId}",
                "cd /home/deploy/{$domain}/releases/{$deploymentId} && composer install --no-dev --optimize-autoloader 2>&1",
                "ln -sfn /home/deploy/{$domain}/releases/{$deploymentId} /home/deploy/{$domain}/current",
            ];

            foreach ($commands as $command) {
                $log .= "$ {$command}\n";
                $output = $ssh->exec($command);
                $log .= $output."\n";
            }

            $ssh->disconnect();

            $this->deployment->update([
                'status' => 'success',
                'log' => $log,
                'deployed_at' => Carbon::now(),
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
        } catch (\Throwable $e) {
            $log .= "\nError: {$e->getMessage()}\n";

            $this->deployment->update([
                'status' => 'failed',
                'log' => $log,
                'duration' => $startTime->diffInSeconds(Carbon::now()),
            ]);
        }
    }
}
