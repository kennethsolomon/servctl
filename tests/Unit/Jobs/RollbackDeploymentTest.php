<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RollbackDeployment;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class RollbackDeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id, 'status' => 'success']);

        RollbackDeployment::dispatch($deployment);

        Queue::assertPushed(RollbackDeployment::class, function (RollbackDeployment $job) use ($deployment) {
            return $job->deployment->id === $deployment->id;
        });
    }

    public function test_job_has_correct_deployment_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id, 'status' => 'success']);

        $job = new RollbackDeployment($deployment);

        $this->assertSame($deployment->id, $job->deployment->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id, 'status' => 'success']);

        $job = new RollbackDeployment($deployment);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(RollbackDeployment::class, $unserialized);
        $this->assertSame($deployment->id, $unserialized->deployment->id);
    }
}
