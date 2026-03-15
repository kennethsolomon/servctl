<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\TestServerConnection;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class TestServerConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_it_returns_success_when_connection_succeeds(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        $result = app(TestServerConnection::class)->handle($server);

        $this->assertTrue($result['success']);
        $this->assertEquals('Connection successful.', $result['message']);
    }

    public function test_it_returns_failure_when_connection_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();

        $result = app(TestServerConnection::class)->handle($server);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Connection failed', $result['message']);
    }

    public function test_it_uses_10_second_timeout(): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')
            ->once()
            ->with(Mockery::any(), 10)
            ->andReturn(null);
        $this->instance(SshService::class, $mock);

        $server = Server::factory()->create();

        app(TestServerConnection::class)->handle($server);
    }

    public function test_it_passes_correct_server_to_ssh_service(): void
    {
        $server = Server::factory()->create();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('disconnect');

        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')
            ->once()
            ->with(Mockery::on(fn ($s) => $s->id === $server->id), 10)
            ->andReturn($mockSsh);
        $this->instance(SshService::class, $mock);

        app(TestServerConnection::class)->handle($server);
    }

    public function test_it_returns_array_with_expected_keys(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();

        $result = app(TestServerConnection::class)->handle($server);

        $this->assertArrayHasKey('success', $result);
        $this->assertArrayHasKey('message', $result);
    }
}
