<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\GetSslCertificates;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class GetSslCertificatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_parses_certbot_output_with_multiple_certs(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $certbotOutput = <<<'EOT'
Found the following certs:
  Certificate Name: example.com
    Domains: example.com
    Expiry Date: 2026-06-25 12:00:00+00:00 (VALID: 89 days)
    Certificate Path: /etc/letsencrypt/live/example.com/fullchain.pem
    Private Key Path: /etc/letsencrypt/live/example.com/privkey.pem
  Certificate Name: api.example.com
    Domains: api.example.com
    Expiry Date: 2026-04-01 12:00:00+00:00 (VALID: 7 days)
    Certificate Path: /etc/letsencrypt/live/api.example.com/fullchain.pem
    Private Key Path: /etc/letsencrypt/live/api.example.com/privkey.pem
EOT;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn($certbotOutput);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(GetSslCertificates::class);
        $result = $action->handle($server);

        $this->assertNotNull($result);
        $this->assertCount(2, $result);
        $this->assertEquals('example.com', $result[0]['domain']);
        $this->assertEquals('2026-06-25', $result[0]['expiry']);
        $this->assertEquals('active', $result[0]['status']);
        $this->assertEquals('api.example.com', $result[1]['domain']);
        $this->assertEquals('2026-04-01', $result[1]['expiry']);
    }

    public function test_it_handles_no_certificates(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('No certificates found.');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(GetSslCertificates::class);
        $result = $action->handle($server);

        $this->assertNotNull($result);
        $this->assertCount(0, $result);
    }

    public function test_it_returns_null_on_ssh_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $action = app(GetSslCertificates::class);
        $result = $action->handle($server);

        $this->assertNull($result);
    }
}
