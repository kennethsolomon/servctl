<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\CreateDatabaseJob;
use App\Jobs\LinkDatabaseToSiteJob;
use App\Jobs\ProvisionSiteJob;
use App\Jobs\RequestSslCertificate;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use phpseclib3\Net\SSH2;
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
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.sites.destroy', [$project, $site]), [
            'confirmed_name' => $site->domain,
        ]);

        $response->assertRedirect(route('projects.show', $project));
        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_passes_delete_database_true_flag_on_destroy(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'linked_site_id' => $site->id,
        ]);

        $response = $this->actingAs($user)->delete(
            route('projects.sites.destroy', [$project, $site]),
            ['delete_database' => true, 'confirmed_name' => $site->domain]
        );

        $response->assertRedirect(route('projects.show', $project));
        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }

    public function test_it_rejects_non_boolean_delete_database_value(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->delete(
            route('projects.sites.destroy', [$project, $site]),
            ['delete_database' => 'not-a-boolean', 'confirmed_name' => $site->domain]
        );

        $response->assertSessionHasErrors('delete_database');
    }

    public function test_it_rejects_wrong_confirmed_name_on_destroy(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->delete(
            route('projects.sites.destroy', [$project, $site]),
            ['confirmed_name' => 'wrong-domain.com']
        );

        $response->assertSessionHasErrors('confirmed_name');
        $this->assertDatabaseHas('sites', ['id' => $site->id]);
    }

    public function test_it_rejects_missing_confirmed_name_on_destroy(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->delete(
            route('projects.sites.destroy', [$project, $site])
        );

        $response->assertSessionHasErrors('confirmed_name');
        $this->assertDatabaseHas('sites', ['id' => $site->id]);
    }

    public function test_it_prevents_other_users_from_deleting_a_site(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $owner->id]);
        $project = Project::factory()->create(['user_id' => $owner->id]);
        $site = Site::factory()->create([
            'user_id' => $owner->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($other)->delete(route('projects.sites.destroy', [$project, $site]));

        $response->assertForbidden();
        $this->assertDatabaseHas('sites', ['id' => $site->id]);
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

    // --- create ---

    public function test_create_renders_the_create_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.create', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/create')
            ->has('project')
            ->has('servers')
            ->has('sourceProviders')
        );
    }

    public function test_create_is_forbidden_for_another_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.create', $project));

        $response->assertForbidden();
    }

    // --- store with database ---

    public function test_store_creates_site_with_database_when_requested(): void
    {
        Queue::fake();
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'with-db.com',
            'type' => 'laravel',
            'create_database' => true,
            'database_name' => 'app_db',
            'database_type' => 'mysql',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', ['domain' => 'with-db.com']);
        $this->assertDatabaseHas('databases', [
            'name' => 'app_db',
            'type' => 'mysql',
            'status' => 'pending',
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        Bus::assertChained([
            CreateDatabaseJob::class,
            LinkDatabaseToSiteJob::class,
        ]);
    }

    public function test_store_validates_database_name_when_create_database_is_true(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
            'create_database' => true,
            'database_name' => '',
            'database_type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('database_name');
    }

    public function test_store_is_forbidden_for_another_users_project(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.store', $project), [
            'server_id' => $server->id,
            'domain' => 'test.com',
            'type' => 'laravel',
        ]);

        $response->assertForbidden();
    }

    // --- show authorization ---

    public function test_show_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.show', [$project, $site]));

        $response->assertForbidden();
    }

    // --- destroy authorization ---

    public function test_destroy_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->delete(route('projects.sites.destroy', [$project, $site]));

        $response->assertForbidden();
    }

    // --- startWorker ---

    public function test_start_worker_calls_manage_worker_start(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        // ManageWorker is a final class — no SSH key exists so the action returns early,
        // but the controller still returns the flash message regardless.
        $response = $this->actingAs($user)->post(route('projects.sites.worker.start', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Queue worker started.');
    }

    public function test_start_worker_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.worker.start', [$project, $site]));

        $response->assertForbidden();
    }

    // --- stopWorker ---

    public function test_stop_worker_calls_manage_worker_stop(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.worker.stop', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Queue worker stopped.');
    }

    public function test_stop_worker_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.worker.stop', [$project, $site]));

        $response->assertForbidden();
    }

    // --- enableScheduler ---

    public function test_enable_scheduler_calls_manage_scheduler_enable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.scheduler.enable', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Scheduler enabled.');
    }

    public function test_enable_scheduler_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.scheduler.enable', [$project, $site]));

        $response->assertForbidden();
    }

    // --- disableScheduler ---

    public function test_disable_scheduler_calls_manage_scheduler_disable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.scheduler.disable', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Scheduler disabled.');
    }

    public function test_disable_scheduler_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.scheduler.disable', [$project, $site]));

        $response->assertForbidden();
    }

    // --- checkDns ---

    public function test_check_dns_auto_verifies_ip_based_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.1']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => '10.0.0.1',
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.check-dns', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'IP-based site — DNS verification not required.');
        $this->assertDatabaseHas('sites', ['id' => $site->id, 'dns_verified' => true]);
    }

    public function test_check_dns_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.check-dns', [$project, $site]));

        $response->assertForbidden();
    }

    // --- requestSsl ---

    public function test_request_ssl_dispatches_job_when_dns_verified(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'secure.example.com',
            'dns_verified' => true,
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.request-ssl', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'SSL certificate request started.');
        $this->assertDatabaseHas('sites', ['id' => $site->id, 'ssl_status' => 'pending']);
        Queue::assertPushed(RequestSslCertificate::class);
    }

    public function test_request_ssl_rejects_when_dns_not_verified(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'nossl.example.com',
            'dns_verified' => false,
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.request-ssl', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'DNS must be verified before requesting SSL.');
    }

    public function test_request_ssl_rejects_ip_based_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.1']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => '10.0.0.1',
            'dns_verified' => true,
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.request-ssl', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'SSL is not available for IP-based sites.');
    }

    public function test_request_ssl_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.request-ssl', [$project, $site]));

        $response->assertForbidden();
    }

    // --- provision ---

    public function test_provision_dispatches_provision_site_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.provision', [$project, $site]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Site provisioning started.');
        Queue::assertPushed(ProvisionSiteJob::class);
    }

    public function test_provision_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('projects.sites.provision', [$project, $site]));

        $response->assertForbidden();
    }

    // --- settings ---

    public function test_settings_renders_settings_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/settings')
            ->has('project')
            ->has('site')
            ->has('linkedDatabase')
        );
    }

    public function test_settings_passes_linked_database_to_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id, 'linked_site_id' => $site->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.settings', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/settings')
            ->where('linkedDatabase.id', $database->id)
            ->where('linkedDatabase.name', $database->name)
        );
    }

    public function test_settings_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.settings', [$project, $site]));

        $response->assertForbidden();
    }

    // --- updateSettings ---

    public function test_update_settings_updates_site_fields(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'old.example.com',
            'type' => 'laravel',
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.settings.update', [$project, $site]), [
            'domain' => 'old.example.com',
            'type' => 'static',
            'php_version' => '8.3',
            'web_root' => '/dist',
            'branch' => 'develop',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Site settings updated.');
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'type' => 'static',
            'php_version' => '8.3',
            'web_root' => '/dist',
            'branch' => 'develop',
        ]);
    }

    public function test_update_settings_resets_dns_when_domain_changes(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'old.example.com',
            'type' => 'laravel',
            'dns_verified' => true,
            'ssl_status' => 'active',
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.settings.update', [$project, $site]), [
            'domain' => 'new.example.com',
            'type' => 'laravel',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'domain' => 'new.example.com',
            'dns_verified' => false,
            'ssl_status' => 'none',
        ]);
    }

    public function test_update_settings_uses_server_ip_when_domain_is_empty(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '203.0.113.5']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'old.example.com',
            'type' => 'laravel',
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.settings.update', [$project, $site]), [
            'domain' => '',
            'type' => 'laravel',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'domain' => '203.0.113.5',
        ]);
    }

    public function test_update_settings_validates_type_is_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.settings.update', [$project, $site]), [
            'type' => 'invalid-type',
        ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_update_settings_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.settings.update', [$project, $site]), [
            'type' => 'laravel',
        ]);

        $response->assertForbidden();
    }

    // --- logs ---

    public function test_logs_renders_logs_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.logs', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/logs')
            ->has('project')
            ->has('site')
        );
    }

    public function test_logs_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.logs', [$project, $site]));

        $response->assertForbidden();
    }

    // --- tailLog ---

    public function test_tail_log_validates_file_parameter(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [$project, $site]), [
            'file' => 'invalid-log',
        ]);

        $response->assertUnprocessable();
    }

    public function test_tail_log_validates_file_is_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [$project, $site]));

        $response->assertUnprocessable();
    }

    public function test_tail_log_validates_lines_range(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [$project, $site, 'file' => 'laravel', 'lines' => 9999]));

        $response->assertUnprocessable();
    }

    public function test_tail_log_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [$project, $site, 'file' => 'laravel']));

        $response->assertForbidden();
    }

    // --- createDatabase ---

    public function test_create_database_dispatches_chained_jobs(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)
            ->withoutMiddleware(ThrottleRequests::class)
            ->post(route('projects.sites.database.create', [$project, $site]), [
                'name' => 'my_database',
                'type' => 'postgresql',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Database creation started. Credentials will be available shortly.');

        $this->assertDatabaseHas('databases', [
            'server_id' => $server->id,
            'project_id' => $project->id,
            'name' => 'my_database',
            'type' => 'postgresql',
            'status' => 'pending',
        ]);

        Bus::assertChained([
            CreateDatabaseJob::class,
            LinkDatabaseToSiteJob::class,
        ]);
    }

    public function test_create_database_validates_name_format(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)
            ->withoutMiddleware(ThrottleRequests::class)
            ->post(route('projects.sites.database.create', [$project, $site]), [
                'name' => '123invalid',
                'type' => 'mysql',
            ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_create_database_validates_name_is_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)
            ->withoutMiddleware(ThrottleRequests::class)
            ->post(route('projects.sites.database.create', [$project, $site]), [
                'name' => '',
                'type' => 'mysql',
            ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_create_database_validates_type_must_be_valid(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)
            ->withoutMiddleware(ThrottleRequests::class)
            ->post(route('projects.sites.database.create', [$project, $site]), [
                'name' => 'valid_name',
                'type' => 'sqlite',
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_create_database_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)
            ->withoutMiddleware(ThrottleRequests::class)
            ->post(route('projects.sites.database.create', [$project, $site]), [
                'name' => 'hacked_db',
                'type' => 'mysql',
            ]);

        $response->assertForbidden();
    }

    // --- updateRepository ---

    public function test_update_repository_updates_repo_and_branch(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.repository.update', [$project, $site]), [
            'repository' => 'https://github.com/user/new-repo',
            'branch' => 'develop',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Repository settings updated.');
        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'repository' => 'https://github.com/user/new-repo',
            'branch' => 'develop',
        ]);
    }

    public function test_update_repository_validates_repository_is_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.repository.update', [$project, $site]), [
            'repository' => '',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_update_repository_validates_repository_must_be_url(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.repository.update', [$project, $site]), [
            'repository' => 'not-a-url',
            'branch' => 'main',
        ]);

        $response->assertSessionHasErrors('repository');
    }

    public function test_update_repository_validates_branch_is_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.repository.update', [$project, $site]), [
            'repository' => 'https://github.com/user/repo',
            'branch' => '',
        ]);

        $response->assertSessionHasErrors('branch');
    }

    public function test_update_repository_is_forbidden_for_another_users_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $site = Site::factory()->create(['user_id' => $otherUser->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->put(route('projects.sites.repository.update', [$project, $site]), [
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        $response->assertForbidden();
    }

    // --- show with linked database ---

    public function test_show_includes_connection_info_when_site_has_linked_database_with_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.5']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'linked_site_id' => $site->id,
            'name' => 'app_db',
            'type' => 'mysql',
            'status' => 'active',
        ]);

        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'app_user',
        ]);

        $response = $this->actingAs($user)->get(route('projects.sites.show', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/show')
            ->has('site')
            ->has('linkedDatabase')
            ->has('connectionInfo')
            ->where('connectionInfo.host', '10.0.0.5')
            ->where('connectionInfo.port', '3306')
            ->where('connectionInfo.database', 'app_db')
            ->where('connectionInfo.username', 'app_user')
        );
    }

    public function test_show_includes_postgresql_port_in_connection_info(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.5']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'linked_site_id' => $site->id,
            'name' => 'app_db',
            'type' => 'postgresql',
            'status' => 'active',
        ]);

        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_user',
        ]);

        $response = $this->actingAs($user)->get(route('projects.sites.show', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/show')
            ->where('connectionInfo.port', '5432')
        );
    }

    public function test_show_returns_null_connection_info_when_no_linked_database(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.show', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/show')
            ->where('connectionInfo', null)
        );
    }

    // --- checkDns with custom domain ---

    public function test_check_dns_sets_verified_false_when_dns_does_not_resolve(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.1']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'nonexistent-domain-test-12345.example.invalid',
            'dns_verified' => false,
        ]);

        $response = $this->actingAs($user)->post(route('projects.sites.check-dns', [$project, $site]));

        $response->assertRedirect();
        $this->assertDatabaseHas('sites', ['id' => $site->id, 'dns_verified' => false]);
        $response->assertSessionHas('flash.message');
    }

    // --- tailLog success path (mocked SSH) ---

    public function test_tail_log_returns_log_output_on_success(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'app.example.com',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('2024-01-01 12:00:00 Log line 1');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [
            $project,
            $site,
            'file' => 'laravel',
        ]));

        $response->assertOk();
        $response->assertJson([
            'file' => 'laravel',
            'output' => '2024-01-01 12:00:00 Log line 1',
        ]);
        $response->assertJsonStructure(['file', 'path', 'output']);
    }

    public function test_tail_log_returns_ssh_failure_message_when_connection_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'app.example.com',
        ]);

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [
            $project,
            $site,
            'file' => 'laravel',
        ]));

        $response->assertOk();
        $response->assertJson([
            'output' => 'SSH connection failed.',
        ]);
    }

    public function test_tail_log_supports_nginx_access_log_file(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'app.example.com',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('GET /index.html 200');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->getJson(route('projects.sites.logs.tail', [
            $project,
            $site,
            'file' => 'nginx-access',
        ]));

        $response->assertOk();
        $response->assertJson([
            'file' => 'nginx-access',
            'path' => '/var/log/nginx/access.log',
            'output' => 'GET /index.html 200',
        ]);
    }

    // --- guest access ---

    public function test_unauthenticated_user_cannot_access_site_routes(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $this->get(route('projects.sites.create', $project))->assertRedirect(route('login'));
        $this->post(route('projects.sites.store', $project))->assertRedirect(route('login'));
        $this->get(route('projects.sites.show', [$project, $site]))->assertRedirect(route('login'));
        $this->delete(route('projects.sites.destroy', [$project, $site]))->assertRedirect(route('login'));
        $this->get(route('projects.sites.settings', [$project, $site]))->assertRedirect(route('login'));
        $this->get(route('projects.sites.logs', [$project, $site]))->assertRedirect(route('login'));
    }

    // --- Worker Settings ---

    public function test_it_can_save_laravel_worker_settings(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.worker.settings', [$project, $site]), [
            'worker_connection' => 'database',
            'worker_queue' => 'emails,notifications',
            'worker_tries' => 5,
            'worker_timeout' => 120,
            'worker_sleep' => 5,
        ]);

        $response->assertRedirect();
        $site->refresh();
        $this->assertEquals('database', $site->worker_connection);
        $this->assertEquals('emails,notifications', $site->worker_queue);
        $this->assertEquals(5, $site->worker_tries);
        $this->assertEquals(120, $site->worker_timeout);
        $this->assertEquals(5, $site->worker_sleep);
    }

    public function test_it_can_save_node_worker_settings(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'nodejs',
            'worker_enabled' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.worker.settings', [$project, $site]), [
            'worker_command' => 'node worker.js',
        ]);

        $response->assertRedirect();
        $site->refresh();
        $this->assertEquals('node worker.js', $site->worker_command);
    }

    public function test_it_rejects_worker_settings_while_running(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'laravel',
            'worker_enabled' => true,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.worker.settings', [$project, $site]), [
            'worker_connection' => 'redis',
            'worker_queue' => 'default',
            'worker_tries' => 3,
            'worker_timeout' => 90,
            'worker_sleep' => 3,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Stop the worker before changing settings.');
    }

    public function test_it_rejects_node_command_with_shell_metacharacters(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'nodejs',
            'worker_enabled' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.worker.settings', [$project, $site]), [
            'worker_command' => 'node worker.js && rm -rf /',
        ]);

        $response->assertSessionHasErrors('worker_command');
    }

    public function test_it_rejects_invalid_laravel_connection(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.worker.settings', [$project, $site]), [
            'worker_connection' => 'invalid',
            'worker_queue' => 'default',
            'worker_tries' => 3,
            'worker_timeout' => 90,
            'worker_sleep' => 3,
        ]);

        $response->assertSessionHasErrors('worker_connection');
    }
}
