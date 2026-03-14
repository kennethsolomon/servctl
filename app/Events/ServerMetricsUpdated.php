<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\ServerMetric;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class ServerMetricsUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ServerMetric $metric,
    ) {}

    public function broadcastOn(): Channel
    {
        return new PrivateChannel('server.'.$this->metric->server_id);
    }

    public function broadcastWith(): array
    {
        return [
            'cpu_percent' => $this->metric->cpu_percent,
            'ram_percent' => $this->metric->ram_percent,
            'disk_percent' => $this->metric->disk_percent,
            'load_average' => $this->metric->load_average,
            'recorded_at' => $this->metric->recorded_at->toISOString(),
        ];
    }
}
