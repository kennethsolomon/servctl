<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\GenerateSshKeyPair;
use App\Models\Server;
use App\Models\ServerSshKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class GenerateSshKeyPairTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_server_ssh_key_record(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $result = $action->handle($server);

        $this->assertInstanceOf(ServerSshKey::class, $result);
        $this->assertTrue($result->exists);
        $this->assertEquals($server->id, $result->server_id);
    }

    public function test_public_key_is_openssh_format(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $result = $action->handle($server);

        $this->assertStringStartsWith('ssh-rsa ', $result->public_key);
    }

    public function test_private_key_is_encrypted(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $result = $action->handle($server);

        $decrypted = Crypt::decryptString($result->private_key_encrypted);

        $this->assertStringContainsString('PRIVATE KEY', $decrypted);
    }

    public function test_fingerprint_is_md5_format(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $result = $action->handle($server);

        // MD5 fingerprint format: xx:xx:xx:xx:... (32 hex chars with colons)
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{2}(:[0-9a-f]{2}){15}$/',
            $result->fingerprint,
        );
    }

    public function test_key_is_persisted_to_database(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $result = $action->handle($server);

        $this->assertDatabaseHas('server_ssh_keys', [
            'id' => $result->id,
            'server_id' => $server->id,
            'fingerprint' => $result->fingerprint,
        ]);
    }

    public function test_server_ssh_key_relationship(): void
    {
        $server = Server::factory()->create();
        $action = new GenerateSshKeyPair;

        $action->handle($server);

        $server->refresh();
        $this->assertNotNull($server->sshKey);
        $this->assertInstanceOf(ServerSshKey::class, $server->sshKey);
    }
}
