<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerSshKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SshKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_ssh_keys_index_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITestKey',
            'private_key_encrypted' => 'encrypted-data',
            'fingerprint' => 'SHA256:testfingerprint',
        ]);

        $response = $this->actingAs($user)->get(route('ssh-keys.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('ssh-keys/index')
            ->has('servers', 1)
            ->has('servers.0.ssh_key')
        );
    }

    public function test_it_only_shows_current_users_servers(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Server::factory()->create(['user_id' => $user->id]);
        Server::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('ssh-keys.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('ssh-keys/index')
            ->has('servers', 1)
        );
    }

    public function test_it_shows_empty_list_when_user_has_no_servers(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('ssh-keys.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('ssh-keys/index')
            ->has('servers', 0)
        );
    }

    public function test_it_requires_authentication(): void
    {
        $response = $this->get(route('ssh-keys.index'));

        $response->assertRedirect(route('login'));
    }
}
