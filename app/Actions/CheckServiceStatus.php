<?php

declare(strict_types=1);

namespace App\Actions;

use App\Events\ServiceStatusUpdated;
use App\Models\Server;
use App\Notifications\ServerWentOffline;
use App\Services\SshService;
use phpseclib3\Net\SSH2;
use Throwable;

final readonly class CheckServiceStatus
{
    public function __construct(
        private SshService $sshService,
    ) {}

    /**
     * @return array<string, string>
     */
    public function handle(Server $server): array
    {
        $ssh = $this->sshService->connectToServer($server, 15);

        if (! $ssh) {
            if ($server->status === 'active') {
                $server->update(['status' => 'offline']);
                $server->user?->notify(new ServerWentOffline($server));
            }

            return [];
        }

        try {
            if ($server->status === 'offline') {
                $server->update(['status' => 'active']);
            }

            $services = [];

            $services['nginx'] = $this->checkService($ssh, 'nginx');
            $services['mysql'] = $this->checkServiceAlt($ssh, 'mysql', 'mariadb');
            $services['postgresql'] = $this->checkService($ssh, 'postgresql');
            $services['redis'] = $this->checkServiceAlt($ssh, 'redis-server', 'redis');
            $services['docker'] = $this->checkService($ssh, 'docker');

            $ssh->disconnect();

            foreach ($services as $name => $status) {
                $server->services()->updateOrCreate(
                    ['name' => $name],
                    ['type' => $name, 'status' => $status]
                );
            }

            ServiceStatusUpdated::dispatch(
                $server->id,
                collect($services)->map(fn (string $status, string $name): array => [
                    'name' => $name,
                    'type' => $name,
                    'status' => $status,
                ])->values()->all(),
            );

            return $services;
        } catch (Throwable) {
            if ($server->status === 'active') {
                $server->update(['status' => 'offline']);
            }

            return [];
        }
    }

    private function checkService(SSH2 $ssh, string $service): string
    {
        $result = trim($ssh->exec("systemctl is-active {$service} 2>/dev/null"));

        if ($result === 'active') {
            return 'active';
        }

        if ($result === 'inactive' || $result === 'failed') {
            return 'inactive';
        }

        return 'not-installed';
    }

    private function checkServiceAlt(SSH2 $ssh, string $primary, string $fallback): string
    {
        $result = $this->checkService($ssh, $primary);

        if ($result === 'not-installed') {
            return $this->checkService($ssh, $fallback);
        }

        return $result;
    }
}
