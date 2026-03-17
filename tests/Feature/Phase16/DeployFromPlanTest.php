<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Jobs\DeployWordPress;
use App\Jobs\ProvisionSiteJob;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DeployFromPlanTest extends TestCase
{
    use RefreshDatabase;

    // ── Schema: Site model ────────────────────────────────────────

    public function test_site_model_has_source_type_fillable(): void
    {
        $site = new Site;
        $this->assertContains('source_type', $site->getFillable());
    }

    public function test_site_model_has_template_slug_fillable(): void
    {
        $site = new Site;
        $this->assertContains('template_slug', $site->getFillable());
    }

    // ── Schema: Deployment model ──────────────────────────────────

    public function test_deployment_model_has_diagnostics_fillable(): void
    {
        $deployment = new Deployment;
        $this->assertContains('diagnostics', $deployment->getFillable());
    }

    public function test_deployment_model_casts_diagnostics_as_array(): void
    {
        $deployment = new Deployment;
        $casts = $deployment->getCasts();
        $this->assertArrayHasKey('diagnostics', $casts);
        $this->assertSame('array', $casts['diagnostics']);
    }

    // ── Schema: WordPress site type ───────────────────────────────

    public function test_wordpress_is_valid_site_type(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'wp-test.com',
            'type' => 'wordpress',
        ]);

        $response->assertSessionDoesntHaveErrors('type');
    }

    public function test_site_stores_source_type(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'source-type-test.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        $this->assertDatabaseHas('sites', [
            'domain' => 'source-type-test.com',
            'source_type' => 'github',
        ]);
    }

    public function test_site_stores_template_slug(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'template-slug-test.com',
            'type' => 'wordpress',
            'source_type' => 'template',
            'template_slug' => 'wordpress',
        ]);

        $this->assertDatabaseHas('sites', [
            'domain' => 'template-slug-test.com',
            'template_slug' => 'wordpress',
        ]);
    }

    // ── deployFromPlan ────────────────────────────────────────────

    public function test_it_can_deploy_from_template_plan(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'wordpress-app.com',
            'type' => 'wordpress',
            'source_type' => 'template',
            'template_slug' => 'wordpress',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'domain' => 'wordpress-app.com',
            'type' => 'wordpress',
            'source_type' => 'template',
            'template_slug' => 'wordpress',
        ]);

        Bus::assertDispatched(DeployWordPress::class);
    }

    public function test_it_can_deploy_from_github_plan(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'github-app.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/my-laravel-app',
            'branch' => 'main',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'domain' => 'github-app.com',
            'source_type' => 'github',
        ]);

        Bus::assertDispatched(ProvisionSiteJob::class);
    }

    public function test_it_requires_server_id_to_deploy_from_plan(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'domain' => 'no-server.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/repo',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_requires_source_type_to_deploy_from_plan(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'no-source.com',
            'type' => 'laravel',
        ]);

        $response->assertSessionHasErrors('source_type');
    }

    public function test_it_requires_template_slug_when_source_is_template(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'no-slug.com',
            'type' => 'wordpress',
            'source_type' => 'template',
        ]);

        $response->assertSessionHasErrors('template_slug');
    }

    public function test_it_requires_repository_when_source_is_github(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'no-repo.com',
            'type' => 'laravel',
            'source_type' => 'github',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_cannot_deploy_to_another_users_project(): void
    {
        Bus::fake();

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $other->id]);
        $project = Project::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'hijack.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/repo',
        ]);

        $response->assertForbidden();
    }

    // ── scanGithub ────────────────────────────────────────────────

    public function test_it_requires_auth_to_scan_github(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->post(route('projects.sites.github.scan', $project), [
            'repository' => 'https://github.com/user/repo',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_it_requires_repository_url(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.github.scan', $project), [
            'server_id' => $server->id,
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_rejects_lowercase_env_var_keys(): void
    {
        Carbon::setTestNow(now());
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/repo',
            'env_vars' => ['invalid_key' => 'value'],
        ]);

        $response->assertSessionHasErrors('env_vars');
    }

    public function test_it_accepts_valid_uppercase_env_var_keys(): void
    {
        Carbon::setTestNow(now());
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'https://github.com/user/repo',
            'env_vars' => ['APP_KEY' => 'value', 'DB_PASSWORD' => 'secret'],
        ]);

        $response->assertSessionDoesntHaveErrors('env_vars');
    }

    public function test_it_rejects_file_scheme_repository_url(): void
    {
        Carbon::setTestNow(now());

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'file:///etc/passwd',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_rejects_git_scheme_repository_url(): void
    {
        Carbon::setTestNow(now());

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'repository' => 'git://github.com/user/repo',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_can_view_github_repo_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.github', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/github')
        );
    }

    // ── Phase 21: source_provider_id on Site ─────────────────────

    public function test_sites_table_has_source_provider_id_column(): void
    {
        $this->assertTrue(Schema::hasColumn('sites', 'source_provider_id'));
    }

    public function test_site_model_has_source_provider_id_fillable(): void
    {
        $site = new Site;
        $this->assertContains('source_provider_id', $site->getFillable());
    }

    public function test_it_stores_source_provider_id_on_site(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'github-auth-app.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'source_provider_id' => $provider->id,
            'repository' => 'https://github.com/user/my-laravel-app',
            'branch' => 'main',
        ]);

        $this->assertDatabaseHas('sites', [
            'domain' => 'github-auth-app.com',
            'source_provider_id' => $provider->id,
        ]);
    }

    public function test_it_rejects_another_users_source_provider_id(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $otherProvider = SourceProvider::factory()->create(['user_id' => $other->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'hijack-provider.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'source_provider_id' => $otherProvider->id,
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('source_provider_id');
    }

    public function test_it_rejects_non_github_https_repository_url(): void
    {
        Bus::fake();

        /** @var User $user */
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'evil.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'source_provider_id' => $provider->id,
            'repository' => 'https://evil.com/user/repo',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_it_accepts_github_https_repository_url(): void
    {
        Bus::fake();

        /** @var User $user */
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'valid-repo.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'source_provider_id' => $provider->id,
            'repository' => 'https://github.com/user/my-repo',
            'branch' => 'main',
        ]);

        $response->assertSessionDoesntHaveErrors('repository');
    }

    public function test_it_converts_owner_repo_format_to_full_url(): void
    {
        Bus::fake();

        /** @var User $user */
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('projects.sites.deploy-from-plan', $project), [
            'server_id' => $server->id,
            'domain' => 'short-format.com',
            'type' => 'laravel',
            'source_type' => 'github',
            'source_provider_id' => $provider->id,
            'repository' => 'johndoe/my-laravel-app',
            'branch' => 'main',
        ]);

        $this->assertDatabaseHas('sites', [
            'domain' => 'short-format.com',
            'repository' => 'https://github.com/johndoe/my-laravel-app.git',
        ]);
    }
}
