<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\DeleteServer;
use App\Actions\TestServerConnection;
use App\Jobs\BootstrapServer;
use App\Jobs\DestroyProviderServer;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerSshKey;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class ServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_list_servers_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        // Another user's server should not appear
        Server::factory()->create();

        $response = $this->actingAs($user)->get(route('servers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/index')
            ->has('servers', 1)
            ->where('servers.0.id', $server->id)
        );
    }

    public function test_it_can_create_a_server_with_valid_data(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Test Server',
            'ip' => '192.168.1.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Test Server',
            'ip' => '192.168.1.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);
    }

    public function test_it_validates_server_creation_name_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'ip' => '192.168.1.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_it_validates_server_creation_ip_required_and_valid(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Test Server',
            'ip' => 'not-an-ip',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertSessionHasErrors('ip');

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Test Server',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $response->assertSessionHasErrors('ip');
    }

    public function test_it_validates_server_creation_ssh_port_range(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Test Server',
            'ip' => '192.168.1.1',
            'ssh_port' => 0,
            'ssh_user' => 'root',
        ]);

        $response->assertSessionHasErrors('ssh_port');

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Test Server',
            'ip' => '192.168.1.1',
            'ssh_port' => 70000,
            'ssh_user' => 'root',
        ]);

        $response->assertSessionHasErrors('ssh_port');
    }

    public function test_it_generates_ssh_key_pair_on_server_creation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Key Test Server',
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        $server = Server::where('name', 'Key Test Server')->first();
        $this->assertNotNull($server);
        $this->assertNotNull($server->sshKey);
        $this->assertNotEmpty($server->sshKey->public_key);
        $this->assertNotEmpty($server->sshKey->fingerprint);
    }

    public function test_it_can_render_create_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('servers.create'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/create')
        );
    }

    public function test_it_can_view_server_detail_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('servers.show', $server));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/show')
            ->has('server')
            ->where('server.id', $server->id)
        );
    }

    public function test_show_includes_latest_metrics_when_available(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 45.5,
            'ram_percent' => 72.3,
            'disk_percent' => 38.7,
            'load_average' => '1.2 0.8 0.5',
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('servers.show', $server));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/show')
            ->has('server')
            ->where('server.cpu_usage', 45.5)
            ->where('server.ram_usage', 72.3)
            ->where('server.disk_usage', 38.7)
        );
    }

    public function test_it_can_delete_a_byov_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'my-server']);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Server $s) => $s->id === $server->id), Mockery::on(fn (bool $cleanupSsh) => $cleanupSsh === false));
        $this->instance(DeleteServer::class, $deleteServer); // @phpstan-ignore argument.unresolvableType, method.unresolvableReturnType

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server), [
            'confirmed_name' => 'my-server',
        ]);

        $response->assertRedirect(route('servers.index'));
    }

    public function test_it_deletes_byov_server_with_ssh_cleanup(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'my-server']);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Server $s) => $s->id === $server->id), Mockery::on(fn (bool $cleanupSsh) => $cleanupSsh === true));
        $this->instance(DeleteServer::class, $deleteServer); // @phpstan-ignore argument.unresolvableType, method.unresolvableReturnType

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server), [
            'confirmed_name' => 'my-server',
            'cleanup_ssh' => true,
        ]);

        $response->assertRedirect(route('servers.index'));
    }

    public function test_it_dispatches_job_for_provider_server_destroy(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create(['user_id' => $user->id, 'name' => 'do-server']);

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server), [
            'confirmed_name' => 'do-server',
        ]);

        $response->assertRedirect(route('servers.index'));
        Queue::assertPushed(DestroyProviderServer::class, fn ($job) => $job->server->id === $server->id);

        $server->refresh();
        $this->assertEquals('deleting', $server->status);
    }

    public function test_it_rejects_wrong_confirmed_name_on_destroy(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'my-server']);

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server), [
            'confirmed_name' => 'wrong-name',
        ]);

        $response->assertSessionHasErrors('confirmed_name');
        $this->assertDatabaseHas('servers', ['id' => $server->id]);
    }

    public function test_it_rejects_missing_confirmed_name_on_destroy(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'my-server']);

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server));

        $response->assertSessionHasErrors('confirmed_name');
        $this->assertDatabaseHas('servers', ['id' => $server->id]);
    }

    public function test_retry_destroy_dispatches_job_for_destroy_failed_server(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create([
            'user_id' => $user->id,
            'status' => 'destroy_failed',
        ]);

        $response = $this->actingAs($user)->post(route('servers.retry-destroy', $server));

        $response->assertRedirect();
        Queue::assertPushed(DestroyProviderServer::class);

        $server->refresh();
        $this->assertEquals('deleting', $server->status);
    }

    public function test_retry_destroy_rejects_non_destroy_failed_server(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $response = $this->actingAs($user)->post(route('servers.retry-destroy', $server));

        $response->assertRedirect();
        Queue::assertNotPushed(DestroyProviderServer::class);
    }

    public function test_retry_destroy_forbids_other_users(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create(['status' => 'destroy_failed']);

        $response = $this->actingAs($user)->post(route('servers.retry-destroy', $otherServer));

        $response->assertForbidden();
    }

    public function test_it_prevents_unauthenticated_access_to_server_routes(): void
    {
        $server = Server::factory()->create();

        $this->get(route('servers.index'))->assertRedirect(route('login'));
        $this->get(route('servers.create'))->assertRedirect(route('login'));
        $this->post(route('servers.store'))->assertRedirect(route('login'));
        $this->get(route('servers.show', $server))->assertRedirect(route('login'));
        $this->delete(route('servers.destroy', $server))->assertRedirect(route('login'));
    }

    public function test_it_prevents_accessing_other_users_servers_in_listing(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherServer = Server::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('servers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/index')
            ->has('servers', 0)
        );
    }

    // ── Policy / Authorization Tests ─────────────────────────────

    public function test_it_forbids_viewing_another_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->get(route('servers.show', $otherServer));

        $response->assertForbidden();
    }

    public function test_it_forbids_deleting_another_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->delete(route('servers.destroy', $otherServer));

        $response->assertForbidden();
    }

    // ── testConnection ───────────────────────────────────────────

    public function test_test_connection_returns_failure_when_no_ssh_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('servers.test-connection', $server));

        $response->assertOk();
        $response->assertJson(['success' => false, 'message' => 'Connection failed. Check your server IP, port, and SSH key configuration.']);
    }

    public function test_test_connection_returns_failure_when_connection_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITestKey',
            'private_key_encrypted' => Crypt::encryptString('not-a-real-key'),
            'fingerprint' => 'SHA256:testfingerprint',
        ]);

        $response = $this->actingAs($user)->post(route('servers.test-connection', $server));

        $response->assertOk();
        $response->assertJsonStructure(['success', 'message']);
        $response->assertJson(['success' => false]);
    }

    public function test_test_connection_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.test-connection', $otherServer));

        $response->assertForbidden();
    }

    public function test_test_connection_requires_authentication(): void
    {
        $server = Server::factory()->create();

        $response = $this->post(route('servers.test-connection', $server));

        $response->assertRedirect(route('login'));
    }

    // ── bootstrap ────────────────────────────────────────────────

    public function test_bootstrap_dispatches_job_and_redirects(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('servers.bootstrap', $server));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Server bootstrap has been queued.');
        Queue::assertPushed(BootstrapServer::class, fn ($job) => true);
    }

    public function test_bootstrap_forbids_other_users_server(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.bootstrap', $otherServer));

        $response->assertForbidden();
        Queue::assertNotPushed(BootstrapServer::class);
    }

    public function test_bootstrap_requires_authentication(): void
    {
        $server = Server::factory()->create();

        $response = $this->post(route('servers.bootstrap', $server));

        $response->assertRedirect(route('login'));
    }

    // ── metrics ──────────────────────────────────────────────────

    public function test_metrics_returns_json_with_server_metrics(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 25.5,
            'ram_percent' => 60.0,
            'disk_percent' => 40.0,
            'load_average' => '0.5 0.3 0.1',
            'recorded_at' => now(),
        ]);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 30.0,
            'ram_percent' => 65.0,
            'disk_percent' => 41.0,
            'load_average' => '0.6 0.4 0.2',
            'recorded_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($user)->get(route('servers.metrics', $server));

        $response->assertOk();
        $response->assertJsonCount(2);
    }

    public function test_metrics_returns_empty_array_when_no_metrics(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('servers.metrics', $server));

        $response->assertOk();
        $response->assertJsonCount(0);
    }

    public function test_metrics_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->get(route('servers.metrics', $otherServer));

        $response->assertForbidden();
    }

    // ── refreshServices ──────────────────────────────────────────

    public function test_refresh_services_redirects_with_flash_message(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('servers.refresh-services', $server));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Service statuses refreshed.');
    }

    public function test_refresh_services_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.refresh-services', $otherServer));

        $response->assertForbidden();
    }

    // ── reboot ──────────────────────────────────────────────────

    public function test_reboot_redirects_with_flash_message(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->with('sudo reboot')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->post(route('servers.reboot', $server));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Server is rebooting.');
    }

    public function test_reboot_marks_server_offline(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $this->actingAs($user)->post(route('servers.reboot', $server));

        $this->assertDatabaseHas('servers', [
            'id' => $server->id,
            'status' => 'offline',
        ]);
    }

    public function test_reboot_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->post(route('servers.reboot', $otherServer));

        $response->assertForbidden();
    }

    public function test_reboot_requires_authentication(): void
    {
        $server = Server::factory()->create();

        $response = $this->post(route('servers.reboot', $server));

        $response->assertRedirect(route('login'));
    }

    // ── terminal ─────────────────────────────────────────────────

    public function test_terminal_renders_inertia_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('servers.terminal', $server));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('servers/terminal')
            ->has('server')
            ->where('server.id', $server->id)
        );
    }

    public function test_terminal_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->get(route('servers.terminal', $otherServer));

        $response->assertForbidden();
    }

    public function test_terminal_requires_authentication(): void
    {
        $server = Server::factory()->create();

        $response = $this->get(route('servers.terminal', $server));

        $response->assertRedirect(route('login'));
    }

    // ── executeCommand ───────────────────────────────────────────

    public function test_execute_command_validates_command_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('servers.execute-command', $server), []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('command');
    }

    public function test_execute_command_validates_command_max_length(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('servers.execute-command', $server), [
            'command' => str_repeat('a', 2001),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('command');
    }

    public function test_execute_command_returns_error_when_no_ssh_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('servers.execute-command', $server), [
            'command' => 'whoami',
        ]);

        $response->assertOk();
        $response->assertJson([
            'output' => 'SSH connection failed.',
            'exit_code' => 1,
        ]);
    }

    public function test_execute_command_forbids_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $response = $this->actingAs($user)->postJson(route('servers.execute-command', $otherServer), [
            'command' => 'whoami',
        ]);

        $response->assertForbidden();
    }

    public function test_execute_command_requires_authentication(): void
    {
        $server = Server::factory()->create();

        $response = $this->postJson(route('servers.execute-command', $server), [
            'command' => 'whoami',
        ]);

        $response->assertUnauthorized();
    }

    // ── executeCommand success path (mocked SSH) ────────────────

    public function test_execute_command_returns_output_on_success(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('setTimeout');
        $mockSsh->shouldReceive('exec')->with('whoami')->andReturn('root');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->postJson(route('servers.execute-command', $server), [
            'command' => 'whoami',
        ]);

        $response->assertOk();
        $response->assertJson([
            'output' => 'root',
            'exit_code' => 0,
        ]);
    }

    // ── store with root_password (mocked SSH) ───────────────────

    public function test_store_with_root_password_installs_key_and_bootstraps(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectWithPassword')
                ->with('10.0.0.1', 22, 'root', 'secret123')
                ->andReturn($mockSsh);
        });

        $this->mock(TestServerConnection::class, function ($mock) {
            $mock->shouldReceive('handle')->andReturn(['success' => true, 'message' => 'Connection successful.']);
        });

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Password Server',
            'ip' => '10.0.0.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'root_password' => 'secret123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Server connected! Bootstrapping in progress...');

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Password Server',
        ]);

        Queue::assertPushed(BootstrapServer::class);
    }

    public function test_store_with_root_password_but_password_login_fails_still_creates_server(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectWithPassword')->andReturn(null);
        });

        $this->mock(TestServerConnection::class, function ($mock) {
            $mock->shouldReceive('handle')->andReturn(['success' => false, 'message' => 'Connection failed.']);
        });

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Fail Password Server',
            'ip' => '10.0.0.2',
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'root_password' => 'wrong-password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Server added. Copy the public key below and add it to your server, then test the connection.');

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Fail Password Server',
        ]);

        Queue::assertNotPushed(BootstrapServer::class);
    }

    public function test_store_with_root_password_key_installed_but_test_fails_creates_server_without_bootstrap(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectWithPassword')->andReturn($mockSsh);
        });

        $this->mock(TestServerConnection::class, function ($mock) {
            $mock->shouldReceive('handle')->andReturn(['success' => false, 'message' => 'Connection failed.']);
        });

        $response = $this->actingAs($user)->post(route('servers.store'), [
            'name' => 'Key Installed No Bootstrap',
            'ip' => '10.0.0.3',
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'root_password' => 'secret123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Server added. Copy the public key below and add it to your server, then test the connection.');

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'Key Installed No Bootstrap',
        ]);

        Queue::assertNotPushed(BootstrapServer::class);
    }

    // ── SSL Certificates ─────────────────────────────────────────

    public function test_ssl_certificates_returns_json(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn("Found the following certs:\n  Certificate Name: test.com\n    Domains: test.com\n    Expiry Date: 2026-06-25 12:00:00+00:00 (VALID: 89 days)\n");
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->getJson(route('servers.ssl-certificates', $server));

        $response->assertOk();
        $response->assertJsonCount(1, 'certificates');
        $response->assertJsonPath('certificates.0.domain', 'test.com');
    }

    public function test_ssl_certificates_returns_502_on_ssh_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $response = $this->actingAs($user)->getJson(route('servers.ssl-certificates', $server));

        $response->assertStatus(502);
    }

    public function test_ssl_certificates_requires_authorization(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $this->actingAs($user)->getJson(route('servers.ssl-certificates', $otherServer))->assertForbidden();
    }

    // ── Firewall Management ──────────────────────────────────────

    public function test_firewall_rules_returns_json(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn("Status: active\n\n     To                         Action      From\n     --                         ------      ----\n[ 1] 22/tcp                     ALLOW IN    Anywhere\n");
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->getJson(route('servers.firewall', $server));

        $response->assertOk();
        $response->assertJsonPath('status', 'active');
        $response->assertJsonCount(1, 'rules');
    }

    public function test_firewall_rules_returns_502_on_ssh_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $response = $this->actingAs($user)->getJson(route('servers.firewall', $server));

        $response->assertStatus(502);
    }

    public function test_add_firewall_rule_calls_action(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Rule added');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->postJson(route('servers.firewall.add', $server), [
            'port' => 8080,
            'protocol' => 'tcp',
            'action' => 'allow',
        ]);

        $response->assertOk();
        $response->assertJsonPath('message', 'Rule added.');
    }

    public function test_add_firewall_rule_validates_port_range(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('servers.firewall.add', $server), [
            'port' => 99999,
            'protocol' => 'tcp',
            'action' => 'allow',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('port');
    }

    public function test_add_firewall_rule_validates_protocol(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->postJson(route('servers.firewall.add', $server), [
            'port' => 80,
            'protocol' => 'icmp',
            'action' => 'allow',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('protocol');
    }

    public function test_delete_firewall_rule_calls_action(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Rule deleted');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->deleteJson(route('servers.firewall.delete', $server), [
            'number' => 1,
        ]);

        $response->assertOk();
        $response->assertJsonPath('message', 'Rule deleted.');
    }

    public function test_toggle_firewall_calls_action(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Firewall is active');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->postJson(route('servers.firewall.toggle', $server), [
            'enable' => true,
        ]);

        $response->assertOk();
        $response->assertJsonPath('message', 'Firewall enabled.');
    }

    public function test_firewall_endpoints_require_authorization(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $this->actingAs($user)->getJson(route('servers.firewall', $otherServer))->assertForbidden();
        $this->actingAs($user)->postJson(route('servers.firewall.add', $otherServer), [
            'port' => 80, 'protocol' => 'tcp', 'action' => 'allow',
        ])->assertForbidden();
        $this->actingAs($user)->deleteJson(route('servers.firewall.delete', $otherServer), [
            'number' => 1,
        ])->assertForbidden();
        $this->actingAs($user)->postJson(route('servers.firewall.toggle', $otherServer), [
            'enable' => true,
        ])->assertForbidden();
    }
}
