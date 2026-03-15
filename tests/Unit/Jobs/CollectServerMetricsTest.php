<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\CollectServerMetrics;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CollectServerMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        CollectServerMetrics::dispatch($server);

        Queue::assertPushed(CollectServerMetrics::class, function (CollectServerMetrics $job) use ($server) {
            return $job->server->id === $server->id;
        });
    }

    public function test_job_has_correct_server_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $job = new CollectServerMetrics($server);

        $this->assertSame($server->id, $job->server->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $job = new CollectServerMetrics($server);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(CollectServerMetrics::class, $unserialized);
        $this->assertSame($server->id, $unserialized->server->id);
    }
}
