<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Jobs\RequestDomainSslCertificate;
use App\Models\Server;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RequestDomainSslCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sets_active_on_success(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $siteDomain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'www.example.com',
            'ssl_status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Congratulations! Your certificate has been successfully issued.');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $job = new RequestDomainSslCertificate($siteDomain);
        $job->handle(app(SshService::class));

        $siteDomain->refresh();
        $this->assertEquals('active', $siteDomain->ssl_status);
    }

    public function test_it_sets_failed_on_certbot_error(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $siteDomain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'www.example.com',
            'ssl_status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Error: DNS problem - NXDOMAIN');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $job = new RequestDomainSslCertificate($siteDomain);
        $job->handle(app(SshService::class));

        $siteDomain->refresh();
        $this->assertEquals('failed', $siteDomain->ssl_status);
    }

    public function test_it_sets_failed_on_ssh_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $siteDomain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'www.example.com',
            'ssl_status' => 'pending',
        ]);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $job = new RequestDomainSslCertificate($siteDomain);
        $job->handle(app(SshService::class));

        $siteDomain->refresh();
        $this->assertEquals('failed', $siteDomain->ssl_status);
    }
}
