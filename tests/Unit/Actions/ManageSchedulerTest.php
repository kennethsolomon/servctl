<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ManageScheduler;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class ManageSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_enable_adds_cron_entry(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/crontab.*schedule:run.*crontab/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => false,
        ]);

        app(ManageScheduler::class)->enable($site);

        $this->assertTrue($site->fresh()->scheduler_enabled);
    }

    public function test_enable_includes_site_domain_in_cron(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::on(function (string $cmd): bool {
                return str_contains($cmd, 'example.com') && str_contains($cmd, 'schedule:run');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'domain' => 'example.com',
            'scheduler_enabled' => false,
        ]);

        app(ManageScheduler::class)->enable($site);
    }

    public function test_enable_does_nothing_when_ssh_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => false,
        ]);

        app(ManageScheduler::class)->enable($site);

        $this->assertFalse($site->fresh()->scheduler_enabled);
    }

    public function test_disable_removes_cron_entry(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/crontab.*grep -v.*schedule:run.*crontab/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => true,
        ]);

        app(ManageScheduler::class)->disable($site);

        $this->assertFalse($site->fresh()->scheduler_enabled);
    }

    public function test_disable_does_nothing_when_ssh_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => true,
        ]);

        app(ManageScheduler::class)->disable($site);

        $this->assertTrue($site->fresh()->scheduler_enabled);
    }

    public function test_enable_uses_10_second_timeout(): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')
            ->once()
            ->with(Mockery::any(), 10)
            ->andReturn(null);
        $this->instance(SshService::class, $mock);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => false,
        ]);

        app(ManageScheduler::class)->enable($site);
    }

    public function test_disable_uses_10_second_timeout(): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')
            ->once()
            ->with(Mockery::any(), 10)
            ->andReturn(null);
        $this->instance(SshService::class, $mock);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'scheduler_enabled' => true,
        ]);

        app(ManageScheduler::class)->disable($site);
    }
}
