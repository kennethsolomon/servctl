<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\RebootServer;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RebootServerTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $this->mock(SshService::class, function (Mockery\MockInterface $mock) use ($ssh): void {
            $mock->shouldReceive('connectToServer')->andReturn($ssh);
        });
    }

    public function test_it_sends_sudo_reboot_via_ssh(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with('sudo reboot')
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(RebootServer::class)->handle($server);

        $server->refresh();
        $this->assertEquals('offline', $server->status);
    }

    public function test_it_marks_server_as_offline_after_reboot(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(RebootServer::class)->handle($server);

        $server->refresh();
        $this->assertEquals('offline', $server->status);
    }

    public function test_it_logs_server_rebooted_activity(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        ActivityLog::query()->delete();

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        app(RebootServer::class)->handle($server);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'server.rebooted',
            'subject_type' => Server::class,
            'subject_id' => $server->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_it_handles_ssh_disconnect_gracefully_during_reboot(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('sudo reboot')
            ->andThrow(new \RuntimeException('Connection closed by remote host'));
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        // Should not throw — SSH disconnect during reboot is expected
        app(RebootServer::class)->handle($server);

        $server->refresh();
        $this->assertEquals('offline', $server->status);
    }

    public function test_it_handles_disconnect_throw_gracefully(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')
            ->andThrow(new \RuntimeException('Connection reset'));

        $this->mockSshService($mockSsh);

        app(RebootServer::class)->handle($server);

        $server->refresh();
        $this->assertEquals('offline', $server->status);
    }

    public function test_it_marks_server_offline_when_ssh_connection_fails(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mockSshService(null);

        app(RebootServer::class)->handle($server);

        $server->refresh();
        $this->assertEquals('offline', $server->status);
    }
}
