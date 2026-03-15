<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\CreateDatabaseJob;
use App\Models\Database;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CreateDatabaseJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        CreateDatabaseJob::dispatch($database);

        Queue::assertPushed(CreateDatabaseJob::class, function (CreateDatabaseJob $job) use ($database) {
            return $job->database->id === $database->id;
        });
    }

    public function test_job_has_correct_database_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $job = new CreateDatabaseJob($database);

        $this->assertSame($database->id, $job->database->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $job = new CreateDatabaseJob($database);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(CreateDatabaseJob::class, $unserialized);
        $this->assertSame($database->id, $unserialized->database->id);
    }
}
