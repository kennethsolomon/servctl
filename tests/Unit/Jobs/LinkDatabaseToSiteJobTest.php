<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\LinkDatabaseToSiteJob;
use App\Models\Database;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class LinkDatabaseToSiteJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        LinkDatabaseToSiteJob::dispatch($database, $site);

        Queue::assertPushed(LinkDatabaseToSiteJob::class, function (LinkDatabaseToSiteJob $job) use ($database, $site) {
            return $job->database->id === $database->id && $job->site->id === $site->id;
        });
    }

    public function test_job_has_correct_properties(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new LinkDatabaseToSiteJob($database, $site);

        $this->assertSame($database->id, $job->database->id);
        $this->assertSame($site->id, $job->site->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new LinkDatabaseToSiteJob($database, $site);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(LinkDatabaseToSiteJob::class, $unserialized);
        $this->assertSame($database->id, $unserialized->database->id);
        $this->assertSame($site->id, $unserialized->site->id);
    }
}
