<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use phpseclib3\Net\SSH2;

final readonly class ManageWorker
{
    public function __construct(
        private SshService $sshService,
    ) {}

    private const ALLOWED_CONNECTIONS = ['redis', 'database', 'sync', 'sqs', 'beanstalkd'];

    public function start(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $safeDomain = escapeshellarg($site->domain);

        $connection = $site->worker_connection ?? 'redis';
        if (! in_array($connection, self::ALLOWED_CONNECTIONS, true)) {
            $connection = 'redis';
        }

        $queue = $site->worker_queue ?? 'default';
        if (! preg_match('/^[a-zA-Z0-9_,\-]+$/', (string) $queue)) {
            $queue = 'default';
        }

        $tries = max(1, (int) ($site->worker_tries ?? 3));

        $safeConnection = escapeshellarg($connection);
        $safeQueue = escapeshellarg($queue);

        $ssh->exec("cd /home/deploy/{$safeDomain}/current && nohup php artisan queue:work {$safeConnection} --queue={$safeQueue} --tries={$tries} > /dev/null 2>&1 &");
        $ssh->disconnect();

        $site->update(['worker_enabled' => true]);
    }

    public function stop(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $safeDomain = escapeshellarg($site->domain);

        $ssh->exec('pkill -f '.escapeshellarg("queue:work.*{$site->domain}"));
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

        $output = trim($ssh->exec('pgrep -f '.escapeshellarg("queue:work.*{$site->domain}").' | head -1'));
        $ssh->disconnect();

        return $output !== '';
    }

    private function connect(Site $site): ?SSH2
    {
        /** @var Server $server */
        $server = $site->server;

        return $this->sshService->connectToServer($server, 10);
    }
}
