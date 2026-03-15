<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ProvisionSiteJob;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProvisionSiteJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        ProvisionSiteJob::dispatch($site);

        Queue::assertPushed(ProvisionSiteJob::class, function (ProvisionSiteJob $job) use ($site) {
            return $job->site->id === $site->id;
        });
    }

    public function test_job_has_correct_site_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new ProvisionSiteJob($site);

        $this->assertSame($site->id, $job->site->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new ProvisionSiteJob($site);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(ProvisionSiteJob::class, $unserialized);
        $this->assertSame($site->id, $unserialized->site->id);
    }
}
