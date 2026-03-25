<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\SyncServerStatus;
use App\Models\Server;
use Illuminate\Console\Command;

final class SyncAllServerStatuses extends Command
{
    protected $signature = 'servers:sync-status';

    protected $description = 'Sync server status from cloud providers (Vultr, DigitalOcean, Hetzner)';

    public function handle(SyncServerStatus $syncServerStatus): void
    {
        $servers = Server::whereNotNull('provider')
            ->whereNotNull('provider_id')
            ->whereNotIn('status', ['provisioning', 'failed', 'deleting', 'destroy_failed'])
            ->get();

        $synced = 0;

        foreach ($servers as $server) {
            $result = $syncServerStatus->handle($server);

            if ($result !== null) {
                $synced++;
            }
        }

        $this->info("Synced status for {$synced} of {$servers->count()} provider server(s).");
    }
}
