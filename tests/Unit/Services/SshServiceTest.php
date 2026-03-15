<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Server;
use App\Models\ServerSshKey;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class SshServiceTest extends TestCase
{
    use RefreshDatabase;

    private SshService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new SshService;
    }

    // --- connectWithPassword ---

    public function test_connect_with_password_returns_null_on_unreachable_host(): void
    {
        // RFC 5737: 192.0.2.0/24 is reserved for documentation — guaranteed unreachable
        $result = $this->service->connectWithPassword('192.0.2.1', 22, 'root', 'password', 1);

        $this->assertNull($result);
    }

    public function test_connect_with_password_returns_null_on_invalid_port(): void
    {
        $result = $this->service->connectWithPassword('127.0.0.1', 1, 'root', 'password', 1);

        $this->assertNull($result);
    }

    // --- connectToServer ---

    public function test_connect_to_server_returns_null_when_no_ssh_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        // Server has no associated SSH key
        $result = $this->service->connectToServer($server, 1);

        $this->assertNull($result);
    }

    public function test_connect_to_server_returns_null_on_connection_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $user->id,
            'ip' => '192.0.2.1',
            'ssh_port' => 22,
            'ssh_user' => 'root',
        ]);

        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITestKey',
            'private_key_encrypted' => Crypt::encryptString('not-a-real-key'),
            'fingerprint' => 'SHA256:testfingerprint',
        ]);

        // Unreachable host with invalid key — should catch the exception and return null
        $result = $this->service->connectToServer($server, 1);

        $this->assertNull($result);
    }
}
