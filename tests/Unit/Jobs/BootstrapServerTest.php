<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\BootstrapServer;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class BootstrapServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        BootstrapServer::dispatch($server);

        Queue::assertPushed(BootstrapServer::class, function (BootstrapServer $job) use ($server) {
            return $job->server->id === $server->id;
        });
    }

    public function test_job_has_correct_properties(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $job = new BootstrapServer($server);

        $this->assertSame($server->id, $job->server->id);
        $this->assertSame(600, $job->timeout);
        $this->assertSame(1, $job->tries);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $job = new BootstrapServer($server);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(BootstrapServer::class, $unserialized);
        $this->assertSame($server->id, $unserialized->server->id);
    }
}
