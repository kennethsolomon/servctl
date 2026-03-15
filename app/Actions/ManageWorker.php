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

    private const ALLOWED_CONNECTIONS = ['redis', 'database', 'sqs', 'beanstalkd'];

    private const LARAVEL_TYPES = ['laravel', 'laravel-echo'];

    private const NODE_TYPES = ['nextjs', 'nuxtjs', 'nodejs'];

    public function start(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        $started = false;

        if (in_array($site->type, self::LARAVEL_TYPES, true)) {
            $this->startLaravel($ssh, $site);
            $started = true;
        } elseif (in_array($site->type, self::NODE_TYPES, true)) {
            $started = $this->startNode($ssh, $site);
        }

        $ssh->disconnect();

        if ($started) {
            $site->update(['worker_enabled' => true]);
        }
    }

    public function stop(Site $site): void
    {
        $ssh = $this->connect($site);

        if (! $ssh) {
            return;
        }

        if (in_array($site->type, self::NODE_TYPES, true)) {
            $this->stopNode($ssh, $site);
        } else {
            $ssh->exec('pkill -f '.escapeshellarg("queue:work.*{$site->domain}"));
        }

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

        if (in_array($site->type, self::NODE_TYPES, true)) {
            $workerName = escapeshellarg("{$site->domain}-worker");
            $output = trim((string) $ssh->exec("pm2 show {$workerName} 2>/dev/null | grep -c 'online'"));
        } else {
            $output = trim((string) $ssh->exec('pgrep -f '.escapeshellarg("queue:work.*{$site->domain}").' | head -1'));
        }

        $ssh->disconnect();

        return $output !== '' && $output !== '0';
    }

    private function startLaravel(SSH2 $ssh, Site $site): void
    {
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
        $timeout = max(0, (int) ($site->worker_timeout ?? 90));
        $sleep = max(0, (int) ($site->worker_sleep ?? 3));

        $safeConnection = escapeshellarg($connection);
        $safeQueue = escapeshellarg($queue);

        $ssh->exec("cd /home/deploy/{$safeDomain}/current && nohup php artisan queue:work {$safeConnection} --queue={$safeQueue} --tries={$tries} --timeout={$timeout} --sleep={$sleep} > /dev/null 2>&1 &");
    }

    private function startNode(SSH2 $ssh, Site $site): bool
    {
        $command = $site->worker_command;

        if (empty($command)) {
            return false;
        }

        $workerName = escapeshellarg("{$site->domain}-worker");
        $safeCommand = escapeshellarg($command);
        $cwd = "/home/deploy/{$site->domain}/current";
        $safeCwd = escapeshellarg($cwd);

        $ssh->exec("cd {$safeCwd} && pm2 start {$safeCommand} --name {$workerName} --cwd {$safeCwd} 2>/dev/null");

        return true;
    }

    private function stopNode(SSH2 $ssh, Site $site): void
    {
        $workerName = escapeshellarg("{$site->domain}-worker");
        $ssh->exec("pm2 delete {$workerName} 2>/dev/null");
    }

    private function connect(Site $site): ?SSH2
    {
        /** @var Server $server */
        $server = $site->server;

        return $this->sshService->connectToServer($server, 10);
    }
}
