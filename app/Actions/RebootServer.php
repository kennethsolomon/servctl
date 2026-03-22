<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Services\SshService;
use Throwable;

final readonly class RebootServer
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function handle(Server $server): void
    {
        $ssh = $this->sshService->connectToServer($server, 10);

        if ($ssh) {
            try {
                $ssh->exec('sudo reboot');
            } catch (Throwable) {
                // SSH disconnect during reboot is expected
            }

            try {
                $ssh->disconnect();
            } catch (Throwable) {
                // Connection may already be closed
            }
        }

        $server->update(['status' => 'offline']);

        LogActivity::log('server.rebooted', $server);
    }
}
