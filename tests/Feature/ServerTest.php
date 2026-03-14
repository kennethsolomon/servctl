<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_it_can_delete_a_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->delete(route('servers.destroy', $server));

        $response->assertRedirect(route('servers.index'));
        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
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
}
