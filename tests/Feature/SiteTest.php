<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_create_a_site_with_valid_data(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'example.com',
            'type' => 'laravel',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
            'type' => 'laravel',
        ]);
    }

    public function test_it_auto_deploys_when_repository_is_provided_on_creation(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'deploy-test.com',
            'type' => 'laravel',
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        $site = Site::where('domain', 'deploy-test.com')->first();
        $this->assertNotNull($site);

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'branch' => 'main',
            'status' => 'pending',
        ]);

        $response->assertRedirect();
    }

    public function test_it_creates_site_with_server_ip_when_domain_omitted(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '192.168.1.100']);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'domain' => '192.168.1.100',
        ]);
    }

    public function test_it_validates_site_creation_server_id_must_exist(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => 99999,
            'domain' => 'example.com',
            'type' => 'laravel',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_validates_site_creation_type_must_be_valid(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'example.com',
            'type' => 'invalid-type',
        ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_it_can_view_site_detail_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.show', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/show')
            ->has('site')
            ->where('site.id', $site->id)
        );
    }

    public function test_it_can_delete_a_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->delete(route('projects.sites.destroy', [$project, $site]));

        $response->assertRedirect(route('projects.show', $project));
        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_sets_up_default_environment_variables_on_creation(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'env-test.com',
            'type' => 'laravel',
        ]);

        $site = Site::where('domain', 'env-test.com')->first();
        $this->assertNotNull($site);

        $envKeys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertContains('APP_NAME', $envKeys);
        $this->assertContains('APP_ENV', $envKeys);
        $this->assertContains('APP_DEBUG', $envKeys);
        $this->assertContains('APP_URL', $envKeys);
        $this->assertContains('APP_KEY', $envKeys);
    }
}
