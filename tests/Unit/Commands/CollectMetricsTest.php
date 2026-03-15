<?php

declare(strict_types=1);

namespace Tests\Unit\Commands;

use App\Jobs\CollectServerMetrics;
use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CollectMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_dispatches_collect_server_metrics_for_active_servers(): void
    {
        Queue::fake();

        Server::factory()->create(['status' => 'active']);
        Server::factory()->create(['status' => 'active']);
        Server::factory()->create(['status' => 'pending']);

        $this->artisan('metrics:collect')
            ->expectsOutputToContain('Dispatched metric collection for 2 server(s).')
            ->assertExitCode(0);

        Queue::assertPushed(CollectServerMetrics::class, 2);
    }

    public function test_it_dispatches_nothing_when_no_active_servers(): void
    {
        Queue::fake();

        Server::factory()->create(['status' => 'pending']);

        $this->artisan('metrics:collect')
            ->expectsOutputToContain('Dispatched metric collection for 0 server(s).')
            ->assertExitCode(0);

        Queue::assertNotPushed(CollectServerMetrics::class);
    }
}
