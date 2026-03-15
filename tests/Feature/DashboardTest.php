<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_new_users_are_redirected_to_onboarding()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect('/onboarding');
    }

    public function test_it_shows_correct_server_site_deployment_counts(): void
    {
        $user = User::factory()->create();

        $server1 = Server::factory()->create(['user_id' => $user->id]);
        $server2 = Server::factory()->create(['user_id' => $user->id]);

        $site1 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server1->id]);
        $site2 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server2->id]);
        $site3 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server1->id]);

        Deployment::factory()->create(['site_id' => $site1->id]);
        Deployment::factory()->create(['site_id' => $site2->id]);
        Deployment::factory()->create(['site_id' => $site3->id]);
        Deployment::factory()->create(['site_id' => $site1->id]);

        // Another user's data should not be counted
        $otherServer = Server::factory()->create();
        $otherSite = Site::factory()->create(['server_id' => $otherServer->id, 'user_id' => $otherServer->user_id]);
        Deployment::factory()->create(['site_id' => $otherSite->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('serverCount', 2)
            ->where('siteCount', 3)
            ->where('deploymentCount', 4)
        );
    }

    public function test_it_redirects_to_onboarding_when_no_servers_and_no_projects(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect('/onboarding');
    }

    public function test_it_does_not_redirect_to_onboarding_when_user_has_projects_but_no_servers(): void
    {
        $user = User::factory()->create();
        Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_it_does_not_redirect_to_onboarding_when_session_has_onboarding_completed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['onboarding_completed' => true])
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_it_calculates_uptime_correctly(): void
    {
        $user = User::factory()->create();

        Server::factory()->create(['user_id' => $user->id, 'status' => 'online']);
        Server::factory()->create(['user_id' => $user->id, 'status' => 'online']);
        Server::factory()->create(['user_id' => $user->id, 'status' => 'offline']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('uptime', 66.7)
        );
    }

    public function test_uptime_is_null_when_no_servers(): void
    {
        $user = User::factory()->create();
        Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('uptime', null)
        );
    }

    public function test_uptime_is_100_when_all_servers_online(): void
    {
        $user = User::factory()->create();

        Server::factory()->create(['user_id' => $user->id, 'status' => 'online']);
        Server::factory()->create(['user_id' => $user->id, 'status' => 'online']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('uptime', 100)
        );
    }

    public function test_it_shows_recent_projects_with_site_counts(): void
    {
        $user = User::factory()->create();

        $server = Server::factory()->create(['user_id' => $user->id]);

        $project1 = Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Project Alpha',
            'created_at' => now()->subDay(),
        ]);
        $project2 = Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Project Beta',
            'created_at' => now(),
        ]);

        Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project1->id]);
        Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project1->id]);
        Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project2->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentProjects', 2)
            ->where('recentProjects.0.name', 'Project Beta')
            ->where('recentProjects.0.sites_count', 1)
            ->where('recentProjects.1.name', 'Project Alpha')
            ->where('recentProjects.1.sites_count', 2)
        );
    }

    public function test_it_shows_recent_projects_with_latest_deployment(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'success',
            'created_at' => now()->subHour(),
        ]);
        Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentProjects', 1)
            ->where('recentProjects.0.latest_deployment.status', 'pending')
        );
    }

    public function test_it_shows_recent_servers_with_latest_metrics(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'web-1', 'cpu' => 4, 'ram' => 8192]);

        $server->metrics()->create([
            'cpu_percent' => 25.5,
            'ram_percent' => 60.0,
            'disk_percent' => 40.0,
            'load_average' => '1.0, 0.8, 0.5',
            'recorded_at' => now()->subMinutes(10),
        ]);

        $server->metrics()->create([
            'cpu_percent' => 45.2,
            'ram_percent' => 72.3,
            'disk_percent' => 41.0,
            'load_average' => '2.0, 1.5, 1.0',
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentServers', 1)
            ->where('recentServers.0.name', 'web-1')
            ->where('recentServers.0.cpu', 4)
            ->where('recentServers.0.ram', 8192)
            ->where('recentServers.0.cpu_usage', 45.2)
            ->where('recentServers.0.ram_usage', 72.3)
        );
    }

    public function test_it_shows_null_metrics_when_server_has_no_metrics(): void
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id, 'name' => 'fresh-server']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentServers', 1)
            ->where('recentServers.0.cpu_usage', null)
            ->where('recentServers.0.ram_usage', null)
        );
    }

    public function test_it_limits_recent_projects_to_five(): void
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id]);
        Project::factory()->count(7)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentProjects', 5)
        );
    }

    public function test_it_limits_recent_servers_to_five(): void
    {
        $user = User::factory()->create();
        Server::factory()->count(7)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentServers', 5)
        );
    }

    public function test_it_shows_recent_deployments(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        Deployment::factory()->count(3)->create(['site_id' => $site->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('recentDeployments', 3)
        );
    }

    public function test_it_shows_project_count(): void
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id]);
        Project::factory()->count(3)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('projectCount', 3)
        );
    }
}
