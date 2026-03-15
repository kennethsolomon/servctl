<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Services\SshService;

class TestServerConnection
{
    public function __construct(
        private readonly SshService $sshService,
    ) {}

    /**
     * @return array{success: bool, message: string}
     */
    public function handle(Server $server): array
    {
        $ssh = $this->sshService->connectToServer($server, 10);

        if (! $ssh) {
            return ['success' => false, 'message' => 'Connection failed. Check your server IP, port, and SSH key configuration.'];
        }

        $ssh->disconnect();

        return ['success' => true, 'message' => 'Connection successful.'];
    }
}
