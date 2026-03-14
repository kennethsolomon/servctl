<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\CollectServerMetrics;
use App\Models\Server;
use Illuminate\Console\Command;

final class CollectMetrics extends Command
{
    protected $signature = 'metrics:collect';

    protected $description = 'Collect metrics from all active servers';

    public function handle(): void
    {
        $servers = Server::where('status', 'active')->get();

        foreach ($servers as $server) {
            CollectServerMetrics::dispatch($server);
        }

        $this->info("Dispatched metric collection for {$servers->count()} server(s).");
    }
}
