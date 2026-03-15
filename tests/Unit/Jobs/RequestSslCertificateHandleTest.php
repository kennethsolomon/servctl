<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RequestSslCertificate;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RequestSslCertificateHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->site = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'example.com',
            'ssl_status' => 'pending',
        ]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_ssl_certificate_active_on_congratulations_output(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/certbot/'))
            ->once()
            ->andReturn('Congratulations! Your certificate has been saved.');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);

        $this->site->refresh();
        $this->assertSame('active', $this->site->ssl_status);
    }

    public function test_ssl_certificate_active_on_successfully_output(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/certbot/'))
            ->once()
            ->andReturn('Certificate successfully deployed');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);

        $this->site->refresh();
        $this->assertSame('active', $this->site->ssl_status);
    }

    public function test_ssl_fails_on_certbot_error_output(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/certbot/'))
            ->once()
            ->andReturn('Error: The requested domain name is not valid');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);

        $this->site->refresh();
        $this->assertSame('failed', $this->site->ssl_status);
    }

    public function test_ssl_fails_when_ssh_returns_null(): void
    {
        $this->mockSshService(null);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);

        $this->site->refresh();
        $this->assertSame('failed', $this->site->ssl_status);
    }

    public function test_ssl_fails_on_exception(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('Connection timeout'));

        $this->mockSshService($mockSsh);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);

        $this->site->refresh();
        $this->assertSame('failed', $this->site->ssl_status);
    }

    public function test_certbot_command_includes_domain(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $command): bool {
                return str_contains($command, "'example.com'")
                    && str_contains($command, '--nginx')
                    && str_contains($command, '--non-interactive')
                    && str_contains($command, '--agree-tos')
                    && str_contains($command, 'admin@example.com');
            }))
            ->once()
            ->andReturn('Congratulations!');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RequestSslCertificate($this->site);
        app()->call([$job, 'handle']);
    }
}
