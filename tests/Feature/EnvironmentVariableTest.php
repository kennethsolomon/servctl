<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class EnvironmentVariableTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_list_environment_variables_for_a_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $site->environmentVariables()->create([
            'key' => 'APP_ENV',
            'value_encrypted' => Crypt::encryptString('production'),
        ]);

        $response = $this->actingAs($user)->get(route('projects.sites.env.index', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/env')
            ->has('envVars', 1)
            ->where('envVars.0.key', 'APP_ENV')
            ->where('envVars.0.value', 'production')
        );
    }

    public function test_it_can_create_an_environment_variable_encrypted(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.env.store', [$project, $site]), [
            'key' => 'DB_PASSWORD',
            'value' => 'secret123',
        ]);

        $response->assertRedirect();

        $envVar = $site->environmentVariables()->where('key', 'DB_PASSWORD')->first();
        $this->assertNotNull($envVar);
        $this->assertSame('secret123', Crypt::decryptString($envVar->value_encrypted));
    }

    public function test_it_can_update_an_environment_variable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $envVar = $site->environmentVariables()->create([
            'key' => 'APP_DEBUG',
            'value_encrypted' => Crypt::encryptString('true'),
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.env.update', [$project, $site, $envVar]), [
            'value' => 'false',
        ]);

        $response->assertRedirect();

        $envVar->refresh();
        $this->assertSame('false', Crypt::decryptString($envVar->value_encrypted));
    }

    public function test_it_can_delete_an_environment_variable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $envVar = $site->environmentVariables()->create([
            'key' => 'OLD_VAR',
            'value_encrypted' => Crypt::encryptString('old_value'),
        ]);

        $response = $this->actingAs($user)->delete(route('projects.sites.env.destroy', [$project, $site, $envVar]));

        $response->assertRedirect();
        $this->assertDatabaseMissing('environment_variables', ['id' => $envVar->id]);
    }

    public function test_it_can_bulk_import_environment_variables(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $content = "APP_NAME=MyApp\nAPP_ENV=production\n# This is a comment\nDB_HOST=localhost";

        $response = $this->actingAs($user)->post(route('projects.sites.env.bulk', [$project, $site]), [
            'content' => $content,
        ]);

        $response->assertRedirect();

        $envVars = $site->environmentVariables()->pluck('key')->toArray();
        $this->assertContains('APP_NAME', $envVars);
        $this->assertContains('APP_ENV', $envVars);
        $this->assertContains('DB_HOST', $envVars);
        $this->assertCount(3, $envVars);

        $appName = $site->environmentVariables()->where('key', 'APP_NAME')->first();
        $this->assertSame('MyApp', Crypt::decryptString($appName->value_encrypted));
    }

    public function test_bulk_import_skips_empty_lines(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $content = "APP_NAME=MyApp\n\n\n  \nDB_HOST=localhost";

        $response = $this->actingAs($user)->post(route('projects.sites.env.bulk', [$project, $site]), [
            'content' => $content,
        ]);

        $response->assertRedirect();

        $envVars = $site->environmentVariables()->pluck('key')->toArray();
        $this->assertCount(2, $envVars);
        $this->assertContains('APP_NAME', $envVars);
        $this->assertContains('DB_HOST', $envVars);
    }

    public function test_bulk_import_skips_lines_without_equals_separator(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $content = "APP_NAME=MyApp\nINVALID_LINE_NO_EQUALS\nDB_HOST=localhost";

        $response = $this->actingAs($user)->post(route('projects.sites.env.bulk', [$project, $site]), [
            'content' => $content,
        ]);

        $response->assertRedirect();

        $envVars = $site->environmentVariables()->pluck('key')->toArray();
        $this->assertCount(2, $envVars);
        $this->assertContains('APP_NAME', $envVars);
        $this->assertContains('DB_HOST', $envVars);
        $this->assertNotContains('INVALID_LINE_NO_EQUALS', $envVars);
    }

    public function test_bulk_import_skips_comment_lines(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $content = "# This is a comment\nAPP_NAME=MyApp\n# Another comment\nDB_HOST=localhost";

        $response = $this->actingAs($user)->post(route('projects.sites.env.bulk', [$project, $site]), [
            'content' => $content,
        ]);

        $response->assertRedirect();

        $envVars = $site->environmentVariables()->pluck('key')->toArray();
        $this->assertCount(2, $envVars);
        $this->assertContains('APP_NAME', $envVars);
        $this->assertContains('DB_HOST', $envVars);
    }

    public function test_bulk_import_skips_lines_with_empty_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $content = "APP_NAME=MyApp\n=empty_key_value\nDB_HOST=localhost";

        $response = $this->actingAs($user)->post(route('projects.sites.env.bulk', [$project, $site]), [
            'content' => $content,
        ]);

        $response->assertRedirect();

        $envVars = $site->environmentVariables()->pluck('key')->toArray();
        $this->assertCount(2, $envVars);
        $this->assertContains('APP_NAME', $envVars);
        $this->assertContains('DB_HOST', $envVars);
    }
}
