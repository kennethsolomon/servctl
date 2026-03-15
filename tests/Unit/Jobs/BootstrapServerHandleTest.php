<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Events\BootstrapLogUpdated;
use App\Jobs\BootstrapServer;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class BootstrapServerHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'pending',
        ]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_bootstrap_succeeds_and_updates_server_specs(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $mockSsh = $this->createSuccessMockSsh();
        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->server->refresh();
        $this->assertSame('active', $this->server->status);
        $this->assertSame('Ubuntu 22.04.3 LTS', $this->server->os);
        $this->assertSame(4, $this->server->cpu);
        $this->assertSame(8192, $this->server->ram);
        $this->assertSame(160, $this->server->disk);
        $this->assertNotNull($this->server->bootstrap_log);
        $this->assertStringContainsString('Bootstrap complete', $this->server->bootstrap_log);
    }

    public function test_bootstrap_broadcasts_events(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $mockSsh = $this->createSuccessMockSsh();
        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        Event::assertDispatched(BootstrapLogUpdated::class, function (BootstrapLogUpdated $event): bool {
            return $event->server_id === $this->server->id;
        });
    }

    public function test_bootstrap_fails_when_ssh_returns_null(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $this->mockSshService(null);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->server->refresh();
        $this->assertSame('failed', $this->server->status);

        Event::assertDispatched(BootstrapLogUpdated::class, function (BootstrapLogUpdated $event): bool {
            return $event->status === 'failed'
                && str_contains($event->log_line, 'SSH connection failed');
        });
    }

    public function test_bootstrap_sets_status_to_provisioning_during_work(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $statusDuringExec = null;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('cat /etc/os-release')
            ->once()
            ->andReturnUsing(function () use (&$statusDuringExec): string {
                $this->server->refresh();
                $statusDuringExec = $this->server->status;

                return "PRETTY_NAME=\"Ubuntu 22.04.3 LTS\"\n";
            });
        $mockSsh->shouldReceive('exec')
            ->with('nproc')
            ->once()
            ->andReturn('2');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/free -m/"))
            ->once()
            ->andReturn('4096');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/df -BG/"))
            ->once()
            ->andReturn('80G');
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->assertSame('provisioning', $statusDuringExec);
    }

    public function test_bootstrap_fails_on_exception(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('cat /etc/os-release')
            ->once()
            ->andThrow(new \RuntimeException('Network error'));

        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->server->refresh();
        $this->assertSame('failed', $this->server->status);
        $this->assertStringContainsString('Bootstrap failed', $this->server->bootstrap_log);

        Event::assertDispatched(BootstrapLogUpdated::class, function (BootstrapLogUpdated $event): bool {
            return $event->status === 'failed';
        });
    }

    public function test_bootstrap_parses_unknown_os_from_invalid_release(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('cat /etc/os-release')
            ->once()
            ->andReturn('some-random-content');
        $mockSsh->shouldReceive('exec')
            ->with('nproc')
            ->once()
            ->andReturn('1');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/free -m/"))
            ->once()
            ->andReturn('1024');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/df -BG/"))
            ->once()
            ->andReturn('25G');
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->server->refresh();
        $this->assertSame('Unknown', $this->server->os);
        $this->assertSame('active', $this->server->status);
    }

    public function test_it_truncates_verbose_output(): void
    {
        Event::fake([BootstrapLogUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);

        // Spec detection commands return normal values
        $mockSsh->shouldReceive('exec')
            ->with('cat /etc/os-release')
            ->once()
            ->andReturn("PRETTY_NAME=\"Ubuntu 22.04.3 LTS\"\n");
        $mockSsh->shouldReceive('exec')
            ->with('nproc')
            ->once()
            ->andReturn('2');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/free -m/"))
            ->once()
            ->andReturn('4096');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/df -BG/"))
            ->once()
            ->andReturn('80G');

        // For runStep commands (apt-get install, etc.), return multi-line output (>3 lines)
        $verboseOutput = "Reading package lists...\nBuilding dependency tree...\nReading state information...\nThe following NEW packages will be installed:\n  php8.4-fpm";
        $mockSsh->shouldReceive('exec')->andReturn($verboseOutput);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BootstrapServer($this->server);
        app()->call([$job, 'handle']);

        $this->server->refresh();
        $this->assertSame('active', $this->server->status);
        // The verbose output has 5 lines, so it should be truncated
        $this->assertStringContainsString('...(5 lines of output)', $this->server->bootstrap_log);
    }

    private function createSuccessMockSsh(): SSH2&Mockery\MockInterface
    {
        $mockSsh = Mockery::mock(SSH2::class);

        $mockSsh->shouldReceive('exec')
            ->with('cat /etc/os-release')
            ->once()
            ->andReturn("PRETTY_NAME=\"Ubuntu 22.04.3 LTS\"\nID=ubuntu\n");
        $mockSsh->shouldReceive('exec')
            ->with('nproc')
            ->once()
            ->andReturn('4');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/free -m/"))
            ->once()
            ->andReturn('8192');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/df -BG/"))
            ->once()
            ->andReturn('160G');

        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        return $mockSsh;
    }
}
