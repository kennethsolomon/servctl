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

final class ProvisionSiteDynamicPortTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_nextjs_nginx_config_uses_dynamic_port(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nextjs',
            'status' => 'pending',
        ]);

        $expectedPort = 3000 + $site->id;
        $capturedNginxConfig = '';

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd) use (&$capturedNginxConfig): bool {
                if (str_contains($cmd, 'tee /etc/nginx')) {
                    $capturedNginxConfig = $cmd;
                }

                return true;
            }))
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(ProvisionSite::class)->execute($site);

        $this->assertStringContainsString(
            "proxy_pass http://127.0.0.1:{$expectedPort}",
            $capturedNginxConfig
        );
        $this->assertStringNotContainsString(
            'proxy_pass http://127.0.0.1:3000;',
            $capturedNginxConfig
        );
    }

    public function test_nuxtjs_nginx_config_uses_dynamic_port(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nuxtjs',
            'status' => 'pending',
        ]);

        $expectedPort = 3000 + $site->id;
        $capturedNginxConfig = '';

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd) use (&$capturedNginxConfig): bool {
                if (str_contains($cmd, 'tee /etc/nginx')) {
                    $capturedNginxConfig = $cmd;
                }

                return true;
            }))
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(ProvisionSite::class)->execute($site);

        $this->assertStringContainsString(
            "proxy_pass http://127.0.0.1:{$expectedPort}",
            $capturedNginxConfig
        );
    }

    public function test_laravel_echo_nginx_config_uses_dynamic_reverb_port(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel-echo',
            'php_version' => '8.4',
            'status' => 'pending',
        ]);

        $expectedReverbPort = 8080 + $site->id;
        $capturedNginxConfig = '';

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::on(function (string $cmd) use (&$capturedNginxConfig): bool {
                if (str_contains($cmd, 'tee /etc/nginx')) {
                    $capturedNginxConfig = $cmd;
                }

                return true;
            }))
            ->andReturn('syntax is ok');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(ProvisionSite::class)->execute($site);

        $this->assertStringContainsString(
            "proxy_pass http://127.0.0.1:{$expectedReverbPort}",
            $capturedNginxConfig
        );
        $this->assertStringNotContainsString(
            'proxy_pass http://127.0.0.1:8080;',
            $capturedNginxConfig
        );
    }
}
