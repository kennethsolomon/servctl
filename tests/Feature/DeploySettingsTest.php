<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DeploySettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createSiteForUser(User $user): array
    {
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        return [$project, $site];
    }

    // ── Authentication ──────────────────────────────────────────

    public function test_unauthenticated_user_cannot_view_deploy_settings(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_cannot_update_deploy_settings(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'deploy_script' => 'echo hello',
        ]);

        $response->assertRedirect(route('login'));
    }

    // ── Authorization ───────────────────────────────────────────

    public function test_user_cannot_view_deploy_settings_for_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);

        $response = $this->actingAs($intruder)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertForbidden();
    }

    public function test_user_cannot_update_deploy_settings_for_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);

        $response = $this->actingAs($intruder)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'deploy_script' => 'rm -rf /',
        ]);

        $response->assertForbidden();
    }

    public function test_user_cannot_regenerate_webhook_secret_for_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);

        $response = $this->actingAs($intruder)->post(route('projects.sites.deploy-settings.regenerate-secret', [$project, $site]));

        $response->assertForbidden();
    }

    // ── Show ────────────────────────────────────────────────────

    public function test_it_renders_deploy_settings_page(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/deploy-settings')
            ->has('project')
            ->has('site')
            ->has('webhookUrl')
            ->has('webhookSecret')
        );
    }

    public function test_show_loads_server_relationship(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('site.server')
        );
    }

    public function test_show_masks_webhook_secret_when_set(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $site->update(['webhook_secret' => 'actual-secret-value']);

        $response = $this->actingAs($user)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('webhookSecret', '********')
        );
    }

    public function test_show_returns_null_webhook_secret_when_not_set(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $site->update(['webhook_secret' => null]);

        $response = $this->actingAs($user)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('webhookSecret', null)
        );
    }

    public function test_show_includes_correct_webhook_url(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->get(route('projects.sites.deploy-settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('webhookUrl', url("/api/webhooks/github/{$site->id}"))
        );
    }

    // ── Update ──────────────────────────────────────────────────

    public function test_it_can_update_deploy_script(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'deploy_script' => 'cd /var/www && php artisan migrate --force',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'deploy_script' => 'cd /var/www && php artisan migrate --force',
        ]);
    }

    public function test_it_can_update_linked_dirs(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_dirs' => ['storage', 'node_modules'],
        ]);

        $response->assertRedirect();

        $site->refresh();
        $this->assertSame(['storage', 'node_modules'], $site->linked_dirs);
    }

    public function test_it_can_update_linked_files(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_files' => ['.env', 'storage/oauth-public.key'],
        ]);

        $response->assertRedirect();

        $site->refresh();
        $this->assertSame(['.env', 'storage/oauth-public.key'], $site->linked_files);
    }

    public function test_update_validates_deploy_script_max_length(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'deploy_script' => str_repeat('a', 10001),
        ]);

        $response->assertSessionHasErrors('deploy_script');
    }

    public function test_update_validates_linked_dirs_must_be_array(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_dirs' => 'not-an-array',
        ]);

        $response->assertSessionHasErrors('linked_dirs');
    }

    public function test_update_validates_linked_dirs_format(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_dirs' => ['valid-dir', '../../etc/passwd'],
        ]);

        $response->assertSessionHasErrors('linked_dirs.1');
    }

    public function test_update_validates_linked_files_format(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_files' => ['.env', '../../../etc/shadow'],
        ]);

        $response->assertSessionHasErrors('linked_files.1');
    }

    public function test_update_validates_linked_dirs_no_special_chars(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'linked_dirs' => ['storage; rm -rf /'],
        ]);

        $response->assertSessionHasErrors('linked_dirs.0');
    }

    public function test_update_accepts_null_deploy_script(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $site->update(['deploy_script' => 'old script']);

        $response = $this->actingAs($user)->put(route('projects.sites.deploy-settings.update', [$project, $site]), [
            'deploy_script' => null,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'deploy_script' => null,
        ]);
    }

    // ── Regenerate Webhook Secret ───────────────────────────────

    public function test_it_can_regenerate_webhook_secret(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $site->update(['webhook_secret' => 'old-secret']);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-settings.regenerate-secret', [$project, $site]));

        $response->assertRedirect();

        $site->refresh();
        $this->assertNotNull($site->webhook_secret);
        $this->assertNotEquals('old-secret', $site->webhook_secret);
        $this->assertEquals(40, strlen($site->webhook_secret));
    }

    public function test_regenerate_creates_secret_when_none_exists(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $site->update(['webhook_secret' => null]);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-settings.regenerate-secret', [$project, $site]));

        $response->assertRedirect();

        $site->refresh();
        $this->assertNotNull($site->webhook_secret);
        $this->assertEquals(40, strlen($site->webhook_secret));
    }

    public function test_regenerate_returns_new_secret_in_flash(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.deploy-settings.regenerate-secret', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.webhookSecret');

        $site->refresh();
        $this->assertEquals(
            session('flash.webhookSecret'),
            $site->webhook_secret,
        );
    }
}
