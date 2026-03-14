<?php

declare(strict_types=1);

namespace App\Actions;

use Throwable;
use App\Models\Site;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class ManageScheduler
{
    public function enable(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $domain = $site->domain;
        $safeDomain = escapeshellarg($domain);
        $cronLine = "* * * * * cd /home/deploy/{$domain}/current && php artisan schedule:run >> /dev/null 2>&1";
        $safeCronLine = escapeshellarg($cronLine);
        $safeGrepPattern = escapeshellarg("{$domain}.*schedule:run");

        $ssh->exec("(crontab -l 2>/dev/null | grep -v {$safeGrepPattern}; echo {$safeCronLine}) | crontab -");
        $ssh->disconnect();

        $site->update(['scheduler_enabled' => true]);
    }

    public function disable(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $domain = $site->domain;
        $safeGrepPattern = escapeshellarg("{$domain}.*schedule:run");

        $ssh->exec("crontab -l 2>/dev/null | grep -v {$safeGrepPattern} | crontab -");
        $ssh->disconnect();

        $site->update(['scheduler_enabled' => false]);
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
