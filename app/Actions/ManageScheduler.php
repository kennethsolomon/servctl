<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use phpseclib3\Net\SSH2;

final readonly class ManageScheduler
{
    public function __construct(
        private SshService $sshService,
    ) {}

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
        /** @var Server $server */
        $server = $site->server;

        return $this->sshService->connectToServer($server, 10);
    }
}
