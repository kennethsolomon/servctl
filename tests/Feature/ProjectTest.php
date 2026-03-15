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

final class ProjectTest extends TestCase
{
    use RefreshDatabase;

    // ── Authentication ──────────────────────────────────────────

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get(route('projects.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_cannot_access_create(): void
    {
        $response = $this->get(route('projects.create'));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_cannot_store(): void
    {
        $response = $this->post(route('projects.store'), ['name' => 'Test']);

        $response->assertRedirect(route('login'));
    }

    // ── Index ───────────────────────────────────────────────────

    public function test_it_renders_projects_index_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/index')
            ->has('projects')
        );
    }

    public function test_index_shows_only_own_projects(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Project::factory()->create(['user_id' => $user->id, 'name' => 'My Project']);
        Project::factory()->create(['user_id' => $otherUser->id, 'name' => 'Other Project']);

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/index')
            ->has('projects', 1)
            ->where('projects.0.name', 'My Project')
        );
    }

    public function test_index_includes_sites_and_databases_counts(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        Site::factory()->count(2)->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.sites_count', 2)
            ->where('projects.0.databases_count', 0)
        );
    }

    public function test_index_includes_latest_deployment(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'success',
        ]);

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.latest_deployment.status', 'success')
        );
    }

    public function test_index_returns_null_latest_deployment_when_none(): void
    {
        $user = User::factory()->create();
        Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.latest_deployment', null)
        );
    }

    // ── Create ──────────────────────────────────────────────────

    public function test_it_renders_create_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('projects.create'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/create')
        );
    }

    // ── Store ───────────────────────────────────────────────────

    public function test_it_can_create_a_project(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'My New Project',
            'description' => 'A test project',
            'repository' => 'https://github.com/user/repo',
            'default_branch' => 'main',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('projects', [
            'user_id' => $user->id,
            'name' => 'My New Project',
            'description' => 'A test project',
            'repository' => 'https://github.com/user/repo',
            'default_branch' => 'main',
        ]);
    }

    public function test_it_can_create_project_with_only_name(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Minimal Project',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('projects', [
            'user_id' => $user->id,
            'name' => 'Minimal Project',
        ]);
    }

    public function test_store_redirects_to_project_show_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Redirect Test',
        ]);

        $project = Project::where('name', 'Redirect Test')->first();
        $response->assertRedirect(route('projects.show', $project));
    }

    public function test_store_validates_name_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), []);

        $response->assertSessionHasErrors('name');
    }

    public function test_store_validates_name_max_length(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => str_repeat('a', 256),
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_store_validates_description_max_length(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Test',
            'description' => str_repeat('a', 1001),
        ]);

        $response->assertSessionHasErrors('description');
    }

    public function test_store_validates_repository_must_be_url(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'Test',
            'repository' => 'not-a-url',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    // ── Show ────────────────────────────────────────────────────

    public function test_it_renders_project_show_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.show', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/show')
            ->has('project')
            ->has('sites')
            ->has('recentDeployments')
            ->has('databases')
            ->has('servers')
            ->where('project.id', $project->id)
        );
    }

    public function test_show_denies_access_to_other_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('projects.show', $project));

        $response->assertForbidden();
    }

    public function test_show_loads_sites_with_server_relationship(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->get(route('projects.show', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('sites', 1)
            ->has('sites.0.server')
        );
    }

    public function test_show_includes_recent_deployments(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        Deployment::factory()->count(3)->create(['site_id' => $site->id]);

        $response = $this->actingAs($user)->get(route('projects.show', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('recentDeployments', 3)
        );
    }

    public function test_show_includes_user_servers(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        Server::factory()->count(2)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.show', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('servers', 2)
        );
    }

    // ── Edit ────────────────────────────────────────────────────

    public function test_it_renders_edit_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.edit', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/edit')
            ->has('project')
            ->where('project.id', $project->id)
        );
    }

    public function test_edit_denies_access_to_other_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('projects.edit', $project));

        $response->assertForbidden();
    }

    // ── Update ──────────────────────────────────────────────────

    public function test_it_can_update_a_project(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => 'Updated Name',
            'description' => 'Updated description',
            'repository' => 'https://github.com/user/updated-repo',
            'default_branch' => 'develop',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Updated Name',
            'description' => 'Updated description',
            'repository' => 'https://github.com/user/updated-repo',
            'default_branch' => 'develop',
        ]);
    }

    public function test_update_denies_access_to_other_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => 'Hacked',
        ]);

        $response->assertForbidden();
    }

    public function test_update_validates_name_is_required(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => '',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_update_validates_name_max_length(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => str_repeat('a', 256),
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_update_validates_repository_must_be_url(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => 'Valid',
            'repository' => 'not-a-url',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_update_validates_description_max_length(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => 'Valid',
            'description' => str_repeat('a', 1001),
        ]);

        $response->assertSessionHasErrors('description');
    }

    // ── Destroy ─────────────────────────────────────────────────

    public function test_it_can_delete_a_project(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->delete(route('projects.destroy', $project));

        $response->assertRedirect(route('projects.index'));
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_destroy_denies_access_to_other_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->delete(route('projects.destroy', $project));

        $response->assertForbidden();
        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }
}
