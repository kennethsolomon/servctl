<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ProvisionSite;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class ProvisionSiteTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    private function createProvisionMockSsh(string $nginxTestResult = 'syntax is ok'): SSH2&Mockery\MockInterface
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/tee \/etc\/nginx/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn($nginxTestResult);
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        return $mockSsh;
    }

    public function test_it_provisions_laravel_site_successfully(): void
    {
        $mockSsh = $this->createProvisionMockSsh();
        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'domain' => 'myapp.example.com',
            'type' => 'laravel',
            'php_version' => '8.4',
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }

    public function test_it_sets_status_to_failed_when_ssh_connection_fails(): void
    {
        $this->mockSshService(null);

        $site = Site::factory()->create(['status' => 'pending']);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('failed', $site->fresh()->status);
    }

    public function test_it_sets_status_to_failed_when_nginx_test_fails(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/tee \/etc\/nginx/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('nginx: configuration file test failed');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('failed', $site->fresh()->status);
    }

    public function test_it_sets_status_to_failed_when_exec_throws(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('SSH error'));

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('failed', $site->fresh()->status);
    }

    public function test_it_generates_laravel_nginx_config_with_php_fpm(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd): bool {
                if (! str_contains($cmd, 'tee /etc/nginx')) {
                    return false;
                }

                return str_contains($cmd, 'php8.4-fpm.sock') && str_contains($cmd, 'fastcgi_pass');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'php_version' => '8.4',
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }

    public function test_it_generates_reverse_proxy_config_for_nextjs(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd): bool {
                if (! str_contains($cmd, 'tee /etc/nginx')) {
                    return false;
                }

                return preg_match('/proxy_pass http:\/\/127\.0\.0\.1:\d+/', $cmd) === 1
                    && ! str_contains($cmd, 'fastcgi_pass');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nextjs',
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }

    public function test_it_generates_static_config(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd): bool {
                if (! str_contains($cmd, 'tee /etc/nginx')) {
                    return false;
                }

                return str_contains($cmd, 'index.html')
                    && ! str_contains($cmd, 'fastcgi_pass')
                    && ! str_contains($cmd, 'proxy_pass');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'static',
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }

    public function test_it_generates_laravel_echo_config_with_websocket_proxy(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd): bool {
                if (! str_contains($cmd, 'tee /etc/nginx')) {
                    return false;
                }

                return str_contains($cmd, 'fastcgi_pass')
                    && preg_match('/proxy_pass http:\/\/127\.0\.0\.1:\d+/', $cmd) === 1
                    && str_contains($cmd, 'upgrade');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel-echo',
            'php_version' => '8.4',
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }

    public function test_it_sets_dns_verified_true_for_ip_based_site(): void
    {
        $mockSsh = $this->createProvisionMockSsh();
        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'domain' => '192.168.1.100',
            'type' => 'laravel',
            'status' => 'pending',
            'dns_verified' => false,
        ]);

        app(ProvisionSite::class)->execute($site);

        $fresh = $site->fresh();
        $this->assertEquals('active', $fresh->status);
        $this->assertTrue($fresh->dns_verified);
    }

    public function test_it_does_not_set_dns_verified_for_domain_based_site(): void
    {
        $mockSsh = $this->createProvisionMockSsh();
        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'domain' => 'myapp.example.com',
            'type' => 'laravel',
            'status' => 'pending',
            'dns_verified' => false,
        ]);

        app(ProvisionSite::class)->execute($site);

        $fresh = $site->fresh();
        $this->assertEquals('active', $fresh->status);
        $this->assertFalse($fresh->dns_verified);
    }

    public function test_it_creates_directory_structure(): void
    {
        $mkdirCalls = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd) use (&$mkdirCalls): bool {
                if (str_starts_with($cmd, 'mkdir -p')) {
                    $mkdirCalls[] = $cmd;
                }

                return true;
            }))
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        // Should create releases/shared, shared/storage+bootstrap/cache, and current/public
        $this->assertCount(3, $mkdirCalls);
        $this->assertStringContainsString('releases', $mkdirCalls[0]);
        $this->assertStringContainsString('shared', $mkdirCalls[0]);
        $this->assertStringContainsString('storage', $mkdirCalls[1]);
        $this->assertStringContainsString('current/public', $mkdirCalls[2]);
    }

    public function test_it_uses_default_php_version_for_unknown_type(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mkdir -p/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/chown -R/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('chmod 755 /home/deploy')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd): bool {
                if (! str_contains($cmd, 'tee /etc/nginx')) {
                    return false;
                }

                return str_contains($cmd, 'php8.4-fpm.sock');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sf/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('sudo nginx -t 2>&1')
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('exec')
            ->with('sudo systemctl reload nginx')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'unknown-type',
            'php_version' => null,
            'status' => 'pending',
        ]);

        app(ProvisionSite::class)->execute($site);

        $this->assertEquals('active', $site->fresh()->status);
    }
}
