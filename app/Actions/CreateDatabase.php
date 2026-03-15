<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\Server;
use App\Services\SshService;
use Throwable;

final readonly class CreateDatabase
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function handle(Database $database): void
    {
        /** @var Server $server */
        $server = $database->server;
        $ssh = $this->sshService->connectToServer($server);

        if (! $ssh) {
            $database->update(['status' => 'failed']);

            return;
        }

        try {

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', $database->name);

            if ($database->type === 'mysql') {
                $ssh->exec("mysql -e \"CREATE DATABASE IF NOT EXISTS \`{$name}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\"");
            } else {
                $ssh->exec("sudo -u postgres psql -c \"CREATE DATABASE {$name} ENCODING 'UTF8'\"");
            }

            $ssh->disconnect();

            $database->update(['status' => 'active']);
        } catch (Throwable) {
            $database->update(['status' => 'failed']);
        }
    }
}
