<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_create_a_deployment_for_a_site(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'branch' => 'main',
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy', [$project, $site]));

        $response->assertRedirect();

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'branch' => 'main',
            'status' => 'pending',
        ]);
    }

    public function test_it_can_view_deployment_detail_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->actingAs($user)->get(route('projects.deployments.show', [$project, $site, $deployment]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/deployments/show')
            ->has('deployment')
            ->where('deployment.id', $deployment->id)
            ->has('site')
        );
    }

    public function test_it_shows_pending_status_for_new_deployment(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'branch' => 'main',
        ]);

        $this->actingAs($user)->post(route('projects.sites.deploy', [$project, $site]));

        $deployment = Deployment::where('site_id', $site->id)->first();
        $this->assertNotNull($deployment);
        $this->assertSame('pending', $deployment->status);
    }

    public function test_it_can_list_all_deployments_across_sites(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $site1 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);
        $site2 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $deployment1 = Deployment::factory()->create(['site_id' => $site1->id]);
        $deployment2 = Deployment::factory()->create(['site_id' => $site2->id]);

        // Another user's deployment
        $otherSite = Site::factory()->create();
        Deployment::factory()->create(['site_id' => $otherSite->id]);

        $response = $this->actingAs($user)->get(route('deployments.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('deployments/index')
            ->has('deployments.data', 2)
        );
    }
}
