<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\ScanProject;
use App\DTOs\DeploymentPlan;
use App\Models\Project;
use App\Models\Server;
use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

final class GithubScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_scans_a_github_repo_with_source_provider_auth(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create([
            'user_id' => $user->id,
            'token' => 'test-github-token',
        ]);

        $mockScanProject = Mockery::mock(ScanProject::class);
        $mockScanProject->shouldReceive('execute')
            ->andReturn(new DeploymentPlan(framework: 'Laravel', siteType: 'laravel'));
        $this->instance(ScanProject::class, $mockScanProject);

        $response = $this->actingAs($user)->post(route('projects.sites.github.scan', $project), [
            'server_id' => $server->id,
            'source_provider_id' => $provider->id,
            'repository' => 'johndoe/my-laravel-app',
            'branch' => 'main',
        ]);

        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/plan')
            ->has('plan')
            ->where('source.type', 'github')
            ->where('source.source_provider_id', $provider->id)
        );
    }

    public function test_it_requires_source_provider_id(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.github.scan', $project), [
            'server_id' => $server->id,
            'repository' => 'johndoe/my-repo',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('source_provider_id');
    }

    public function test_it_rejects_another_users_source_provider(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $otherProvider = SourceProvider::factory()->create(['user_id' => $other->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.github.scan', $project), [
            'server_id' => $server->id,
            'source_provider_id' => $otherProvider->id,
            'repository' => 'johndoe/my-repo',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('source_provider_id');
    }

    public function test_it_validates_repository_owner_slash_repo_format(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.github.scan', $project), [
            'server_id' => $server->id,
            'source_provider_id' => $provider->id,
            'repository' => 'https://github.com/johndoe/my-repo',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_requires_auth_to_scan_github(): void
    {
        $project = Project::factory()->create();

        $response = $this->post(route('projects.sites.github.scan', $project), [
            'repository' => 'johndoe/my-repo',
        ]);

        $response->assertRedirect(route('login'));
    }
}
