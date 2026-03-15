<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\ServerMetricsUpdated;
use App\Models\Server;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class CollectServerMetrics implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Server $server,
    ) {}

    public function handle(SshService $sshService): void
    {
        $ssh = $sshService->connectToServer($this->server, 10);

        if (! $ssh) {
            return;
        }

        try {
            $cpu = (float) trim($ssh->exec("top -bn1 | grep 'Cpu(s)' | awk '{print \$2}'"));
            $ram = (float) trim($ssh->exec("free | awk '/^Mem:/{printf(\"%.1f\", \$3/\$2*100)}'"));
            $disk = (float) trim($ssh->exec("df / | awk 'NR==2{printf(\"%.1f\", \$3/\$2*100)}'"));
            $load = trim($ssh->exec("uptime | awk -F'load average:' '{print \$2}'"));

            $ssh->disconnect();

            $metric = $this->server->metrics()->create([
                'cpu_percent' => $cpu,
                'ram_percent' => $ram,
                'disk_percent' => $disk,
                'load_average' => $load,
                'recorded_at' => Carbon::now(),
            ]);

            ServerMetricsUpdated::dispatch($metric);
        } catch (Throwable) {
            // Metric collection failed silently
        }
    }
}
