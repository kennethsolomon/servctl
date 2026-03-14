<?php

declare(strict_types=1);

namespace App\Actions;

use Throwable;
use App\Models\Site;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class ManageWorker
{
    public function start(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $domain = $site->domain;
        $connection = $site->worker_connection;
        $queue = $site->worker_queue;
        $tries = $site->worker_tries;

        $ssh->exec("cd /home/deploy/{$domain}/current && nohup php artisan queue:work {$connection} --queue={$queue} --tries={$tries} > /dev/null 2>&1 &");
        $ssh->disconnect();

        $site->update(['worker_enabled' => true]);
    }

    public function stop(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $domain = $site->domain;

        $ssh->exec("pkill -f 'queue:work.*{$domain}'");
        $ssh->disconnect();

        $site->update(['worker_enabled' => false]);
    }

    public function restart(Site $site): void
    {
        $this->stop($site);
        $this->start($site);
    }

    public function status(Site $site): bool
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return false;
        }

        $domain = $site->domain;
        $output = trim($ssh->exec("pgrep -f 'queue:work.*{$domain}' | head -1"));
        $ssh->disconnect();

        return $output !== '';
    }

    private function connect(Site $site): ?SSH2
    {
        $server = $site->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return null;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(10);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return null;
            }

            return $ssh;
        } catch (Throwable) {
            return null;
        }
    }
}
