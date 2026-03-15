<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\CheckServiceStatus;
use App\Events\ServiceStatusUpdated;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class CheckServiceStatusTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh, ?int $expectedTimeout = null): void
    {
        $mock = Mockery::mock(SshService::class);

        if ($expectedTimeout !== null) {
            $mock->shouldReceive('connectToServer')
                ->once()
                ->with(Mockery::any(), $expectedTimeout)
                ->andReturn($ssh);
        } else {
            $mock->shouldReceive('connectToServer')->andReturn($ssh);
        }

        $this->instance(SshService::class, $mock);
    }

    public function test_it_returns_empty_array_when_ssh_connection_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();

        $result = app(CheckServiceStatus::class)->handle($server);

        $this->assertEquals([], $result);
    }

    public function test_it_checks_all_five_services(): void
    {
        Event::fake();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active nginx 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active mysql 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active postgresql 2>/dev/null')
            ->andReturn('inactive');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active redis-server 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active docker 2>/dev/null')
            ->andReturn('failed');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        $result = app(CheckServiceStatus::class)->handle($server);

        $this->assertEquals('active', $result['nginx']);
        $this->assertEquals('active', $result['mysql']);
        $this->assertEquals('inactive', $result['postgresql']);
        $this->assertEquals('active', $result['redis']);
        $this->assertEquals('inactive', $result['docker']);
    }

    public function test_it_falls_back_to_alt_service_name_when_primary_not_installed(): void
    {
        Event::fake();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active nginx 2>/dev/null')
            ->andReturn('active');
        // mysql not installed, fallback to mariadb
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active mysql 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active mariadb 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active postgresql 2>/dev/null')
            ->andReturn('active');
        // redis-server not installed, fallback to redis
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active redis-server 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active redis 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active docker 2>/dev/null')
            ->andReturn('active');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        $result = app(CheckServiceStatus::class)->handle($server);

        $this->assertEquals('active', $result['mysql']);
        $this->assertEquals('active', $result['redis']);
    }

    public function test_it_persists_service_statuses_to_database(): void
    {
        Event::fake();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('active');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        app(CheckServiceStatus::class)->handle($server);

        $this->assertDatabaseHas('services', [
            'server_id' => $server->id,
            'name' => 'nginx',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('services', [
            'server_id' => $server->id,
            'name' => 'mysql',
            'status' => 'active',
        ]);
    }

    public function test_it_dispatches_service_status_updated_event(): void
    {
        Event::fake();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('active');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        app(CheckServiceStatus::class)->handle($server);

        Event::assertDispatched(ServiceStatusUpdated::class, function ($event) use ($server): bool {
            return $event->server_id === $server->id
                && count($event->services) === 5;
        });
    }

    public function test_it_uses_15_second_timeout(): void
    {
        $this->mockSshService(null, 15);

        $server = Server::factory()->create();

        app(CheckServiceStatus::class)->handle($server);
    }

    public function test_it_returns_not_installed_for_unknown_status(): void
    {
        Event::fake();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active nginx 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active mysql 2>/dev/null')
            ->andReturn('could not be found');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active mariadb 2>/dev/null')
            ->andReturn('could not be found');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active postgresql 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active redis-server 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active redis 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with('systemctl is-active docker 2>/dev/null')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        $result = app(CheckServiceStatus::class)->handle($server);

        $this->assertEquals('not-installed', $result['nginx']);
        $this->assertEquals('not-installed', $result['mysql']);
        $this->assertEquals('not-installed', $result['postgresql']);
        $this->assertEquals('not-installed', $result['redis']);
        $this->assertEquals('not-installed', $result['docker']);
    }

    public function test_it_returns_empty_array_when_exec_throws(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('Connection lost'));

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();

        $result = app(CheckServiceStatus::class)->handle($server);

        $this->assertEquals([], $result);
    }
}
