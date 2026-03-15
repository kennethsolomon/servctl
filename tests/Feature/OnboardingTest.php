<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\TestServerConnection;
use App\Jobs\BootstrapServer;
use App\Jobs\DeploySite;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    // ── index ────────────────────────────────────────────────────

    public function test_index_renders_onboarding_page_for_new_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('onboarding'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('onboarding/index')
        );
    }

    public function test_index_redirects_to_dashboard_when_user_has_servers(): void
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('onboarding'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_index_requires_authentication(): void
    {
        $response = $this->get(route('onboarding'));

        $response->assertRedirect(route('login'));
    }

    // ── storeServer ──────────────────────────────────────────────

    public function test_store_server_creates_server_and_ssh_key(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Onboarding Server',
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['server', 'connection']);

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Onboarding Server',
            'ip' => '10.0.0.1',
        ]);

        $server = Server::where('name', 'Onboarding Server')->first();
        $this->assertNotNull($server);
        $this->assertNotNull($server->sshKey);
        $this->assertNotEmpty($server->sshKey->public_key);
    }

    public function test_store_server_returns_connection_result(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Test Server',
            'ip' => '10.0.0.99',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'server' => ['id', 'name', 'ip'],
            'connection' => ['success', 'message'],
        ]);
    }

    public function test_store_server_validates_name_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_store_server_validates_ip_required_and_valid(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Test',
            'ip' => 'not-an-ip',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('ip');
    }

    public function test_store_server_validates_ssh_port_range(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Test',
            'ip' => '10.0.0.1',
            'ssh_port' => 0,
            'ssh_user' => 'root',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('ssh_port');

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Test',
            'ip' => '10.0.0.1',
            'ssh_port' => 70000,
            'ssh_user' => 'root',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('ssh_port');
    }

    public function test_store_server_validates_ssh_user_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Test',
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('ssh_user');
    }

    public function test_store_server_requires_authentication(): void
    {
        $response = $this->postJson(route('onboarding.server'), [
            'name' => 'Test',
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertUnauthorized();
    }

    public function test_store_server_with_root_password_installs_key_and_bootstraps(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectWithPassword')
                ->with('10.0.0.50', 22, 'root', 'onboard-pass')
                ->andReturn($mockSsh);
        });

        $this->mock(TestServerConnection::class, function ($mock) {
            $mock->shouldReceive('handle')->andReturn(['success' => true, 'message' => 'Connection successful.']);
        });

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Onboard With Password',
            'ip' => '10.0.0.50',
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'root_password' => 'onboard-pass',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['server', 'connection']);
        $response->assertJsonPath('connection.success', true);

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Onboard With Password',
            'ip' => '10.0.0.50',
        ]);

        Queue::assertPushed(BootstrapServer::class);
    }

    public function test_store_server_with_root_password_but_login_fails_still_creates_server(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectWithPassword')->andReturn(null);
        });

        $this->mock(TestServerConnection::class, function ($mock) {
            $mock->shouldReceive('handle')->andReturn(['success' => false, 'message' => 'Connection failed.']);
        });

        $response = $this->actingAs($user)->postJson(route('onboarding.server'), [
            'name' => 'Fail Onboard',
            'ip' => '10.0.0.51',
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'root_password' => 'wrong-password',
        ]);

        $response->assertOk();
        $response->assertJsonPath('connection.success', false);

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Fail Onboard',
        ]);

        Queue::assertNotPushed(BootstrapServer::class);
    }

    // ── storeSite ────────────────────────────────────────────────

    public function test_store_site_creates_site_without_repository(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
            'domain' => null,
            'type' => 'laravel',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['site', 'deployment']);
        $response->assertJsonPath('deployment', null);

        $this->assertDatabaseHas('sites', [
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => $server->ip,
            'type' => 'laravel',
        ]);

        Queue::assertNotPushed(DeploySite::class);
    }

    public function test_store_site_creates_site_with_repository_and_dispatches_deploy(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
            'domain' => 'example.com',
            'type' => 'laravel',
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['site', 'deployment']);

        $this->assertDatabaseHas('sites', [
            'server_id' => $server->id,
            'domain' => 'example.com',
            'type' => 'laravel',
            'repository' => 'https://github.com/user/repo',
            'branch' => 'main',
        ]);

        Queue::assertPushed(DeploySite::class);
    }

    public function test_store_site_uses_server_ip_when_domain_is_empty(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '192.168.1.50']);

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
            'domain' => '',
            'type' => 'static',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('sites', [
            'server_id' => $server->id,
            'domain' => '192.168.1.50',
        ]);
    }

    public function test_store_site_validates_server_id_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'type' => 'laravel',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('server_id');
    }

    public function test_store_site_validates_server_id_exists(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => 99999,
            'type' => 'laravel',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('server_id');
    }

    public function test_store_site_validates_type_required_and_valid(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('type');

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
            'type' => 'invalid-type',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('type');
    }

    public function test_store_site_validates_repository_must_be_url(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $server->id,
            'type' => 'laravel',
            'repository' => 'not-a-url',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('repository');
    }

    public function test_store_site_requires_authentication(): void
    {
        $response = $this->postJson(route('onboarding.site'), [
            'server_id' => 1,
            'type' => 'laravel',
        ]);

        $response->assertUnauthorized();
    }

    public function test_store_site_rejects_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.site'), [
            'server_id' => $otherServer->id,
            'type' => 'laravel',
            'domain' => null,
        ]);

        $response->assertNotFound();
    }

    // ── skip ─────────────────────────────────────────────────────

    public function test_skip_redirects_to_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('onboarding.skip'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_skip_requires_authentication(): void
    {
        $response = $this->post(route('onboarding.skip'));

        $response->assertRedirect(route('login'));
    }

    // ── complete ─────────────────────────────────────────────────

    public function test_complete_redirects_to_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('onboarding.complete'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_complete_requires_authentication(): void
    {
        $response = $this->post(route('onboarding.complete'));

        $response->assertRedirect(route('login'));
    }
}
