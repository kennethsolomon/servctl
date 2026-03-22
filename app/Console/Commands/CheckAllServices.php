<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\CheckServiceStatus;
use App\Models\Server;
use Illuminate\Console\Command;

final class CheckAllServices extends Command
{
    protected $signature = 'services:check';

    protected $description = 'Check service status on all active servers';

    public function handle(CheckServiceStatus $checkServiceStatus): void
    {
        $servers = Server::whereIn('status', ['active', 'offline'])->get();

        foreach ($servers as $server) {
            $checkServiceStatus->handle($server);
        }

        $this->info("Checked services on {$servers->count()} server(s).");
    }
}
