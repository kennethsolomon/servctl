<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DeploySite;
use App\Jobs\RollbackDeployment as RollbackDeploymentJob;
use App\Models\ActivityLog;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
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

    public function test_guests_cannot_access_deployments_index(): void
    {
        $response = $this->get(route('deployments.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_deploy_dispatches_deploy_site_job(): void
    {
        Bus::fake([DeploySite::class]);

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

        Bus::assertDispatched(DeploySite::class, function (DeploySite $job) use ($site) {
            return $job->deployment->site_id === $site->id;
        });
    }

    public function test_deploy_logs_activity(): void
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

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'site.deployed',
            'subject_type' => Site::class,
            'subject_id' => $site->id,
        ]);
    }

    public function test_deploy_redirects_to_deployment_show_page(): void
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

        $deployment = Deployment::where('site_id', $site->id)->first();
        $response->assertRedirect(route('projects.deployments.show', [$project, $site, $deployment]));
    }

    public function test_unauthorized_user_cannot_deploy(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $server = Server::factory()->create(['user_id' => $owner->id]);
        $project = Project::factory()->create(['user_id' => $owner->id]);
        $site = Site::factory()->create([
            'user_id' => $owner->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($stranger)->post(route('projects.sites.deploy', [$project, $site]));

        $response->assertForbidden();
    }

    public function test_show_renders_deployment_with_project_and_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->actingAs($user)->get(route('projects.deployments.show', [$project, $site, $deployment]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/deployments/show')
            ->has('project')
            ->has('site')
            ->has('deployment')
            ->where('project.id', $project->id)
            ->where('deployment.id', $deployment->id)
        );
    }

    public function test_show_returns_404_when_deployment_does_not_belong_to_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $otherSite = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $otherSite->id]);

        $response = $this->actingAs($user)->get(route('projects.deployments.show', [$project, $site, $deployment]));

        $response->assertNotFound();
    }

    public function test_unauthorized_user_cannot_view_deployment(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $server = Server::factory()->create(['user_id' => $owner->id]);
        $project = Project::factory()->create(['user_id' => $owner->id]);
        $site = Site::factory()->create([
            'user_id' => $owner->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->actingAs($stranger)->get(route('projects.deployments.show', [$project, $site, $deployment]));

        $response->assertForbidden();
    }

    public function test_rollback_dispatches_rollback_job(): void
    {
        Bus::fake([RollbackDeploymentJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id, 'status' => 'success']);

        $response = $this->actingAs($user)->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $response->assertRedirect();

        Bus::assertDispatched(RollbackDeploymentJob::class, function (RollbackDeploymentJob $job) use ($deployment) {
            return $job->deployment->id === $deployment->id;
        });
    }

    public function test_rollback_logs_activity(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id, 'status' => 'success']);

        $this->actingAs($user)->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'site.rollback',
            'subject_type' => Site::class,
            'subject_id' => $site->id,
        ]);
    }

    public function test_rollback_returns_flash_message(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->actingAs($user)->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $response->assertSessionHas('flash.message', 'Rollback has been queued.');
    }

    public function test_rollback_returns_404_when_deployment_does_not_belong_to_site(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $otherSite = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $otherSite->id]);

        $response = $this->actingAs($user)->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $response->assertNotFound();
    }

    public function test_unauthorized_user_cannot_rollback(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $server = Server::factory()->create(['user_id' => $owner->id]);
        $project = Project::factory()->create(['user_id' => $owner->id]);
        $site = Site::factory()->create([
            'user_id' => $owner->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->actingAs($stranger)->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $response->assertForbidden();
    }

    public function test_guests_cannot_deploy(): void
    {
        $server = Server::factory()->create();
        $project = Project::factory()->create(['user_id' => $server->user_id]);
        $site = Site::factory()->create([
            'user_id' => $server->user_id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->post(route('projects.sites.deploy', [$project, $site]));

        $response->assertRedirect(route('login'));
    }

    public function test_guests_cannot_view_deployment(): void
    {
        $server = Server::factory()->create();
        $project = Project::factory()->create(['user_id' => $server->user_id]);
        $site = Site::factory()->create([
            'user_id' => $server->user_id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->get(route('projects.deployments.show', [$project, $site, $deployment]));

        $response->assertRedirect(route('login'));
    }

    public function test_guests_cannot_rollback(): void
    {
        $server = Server::factory()->create();
        $project = Project::factory()->create(['user_id' => $server->user_id]);
        $site = Site::factory()->create([
            'user_id' => $server->user_id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $response = $this->post(route('projects.deployments.rollback', [$project, $site, $deployment]));

        $response->assertRedirect(route('login'));
    }
}
