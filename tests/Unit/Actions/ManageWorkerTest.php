<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ManageWorker;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class ManageWorkerTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    // --- Laravel start ---

    public function test_start_executes_queue_work_command(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/queue:work/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);

        $this->assertTrue($site->fresh()->worker_enabled);
    }

    public function test_start_uses_site_worker_connection(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern("/queue:work 'database'/"))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_connection' => 'database',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_defaults_connection_to_redis_from_db_default(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern("/queue:work 'redis'/"))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_rejects_invalid_connection_and_defaults_to_redis(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern("/queue:work 'redis'/"))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_connection' => 'invalid_driver',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_uses_site_worker_queue(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern("/--queue='emails'/"))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_queue' => 'emails',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_defaults_queue_for_invalid_name(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern("/--queue='default'/"))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_queue' => 'invalid;queue',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_uses_worker_tries(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/--tries=5/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_tries' => 5,
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_includes_timeout_flag(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/--timeout=120/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_timeout' => 120,
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_includes_sleep_flag(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/--sleep=5/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_sleep' => 5,
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_uses_default_timeout_and_sleep(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/--timeout=90 --sleep=3/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_does_nothing_when_ssh_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);

        $this->assertFalse($site->fresh()->worker_enabled);
    }

    // --- Node start ---

    public function test_start_node_uses_pm2(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/pm2 start/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nodejs',
            'worker_command' => 'node worker.js',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);

        $this->assertTrue($site->fresh()->worker_enabled);
    }

    public function test_start_node_includes_worker_name(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/--name/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nextjs',
            'domain' => 'myapp.com',
            'worker_command' => 'node worker.js',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }

    public function test_start_node_does_nothing_without_command(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->never();
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nodejs',
            'worker_command' => null,
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);

        $this->assertFalse($site->fresh()->worker_enabled);
    }

    // --- stop ---

    public function test_stop_kills_laravel_worker_process(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/pkill -f/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => true,
        ]);

        app(ManageWorker::class)->stop($site);

        $this->assertFalse($site->fresh()->worker_enabled);
    }

    public function test_stop_node_uses_pm2_delete(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/pm2 delete/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nodejs',
            'worker_enabled' => true,
        ]);

        app(ManageWorker::class)->stop($site);

        $this->assertFalse($site->fresh()->worker_enabled);
    }

    public function test_stop_does_nothing_when_ssh_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => true,
        ]);

        app(ManageWorker::class)->stop($site);

        $this->assertTrue($site->fresh()->worker_enabled);
    }

    // --- restart ---

    public function test_restart_stops_then_starts(): void
    {
        $callOrder = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/pkill -f/'))
            ->andReturnUsing(function () use (&$callOrder) {
                $callOrder[] = 'stop';

                return '';
            });
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/queue:work/'))
            ->andReturnUsing(function () use (&$callOrder) {
                $callOrder[] = 'start';

                return '';
            });
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->restart($site);

        $this->assertEquals(['stop', 'start'], $callOrder);
        $this->assertTrue($site->fresh()->worker_enabled);
    }

    // --- status ---

    public function test_status_returns_true_when_laravel_worker_running(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/pgrep -f/'))
            ->andReturn('12345');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $result = app(ManageWorker::class)->status($site);

        $this->assertTrue($result);
    }

    public function test_status_returns_false_when_worker_not_running(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/pgrep -f/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $result = app(ManageWorker::class)->status($site);

        $this->assertFalse($result);
    }

    public function test_status_node_uses_pm2_show(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/pm2 show/'))
            ->andReturn('1');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nodejs',
        ]);

        $result = app(ManageWorker::class)->status($site);

        $this->assertTrue($result);
    }

    public function test_status_returns_false_when_ssh_fails(): void
    {
        $this->mockSshService(null);

        $server = Server::factory()->create();
        $site = Site::factory()->create(['server_id' => $server->id]);

        $result = app(ManageWorker::class)->status($site);

        $this->assertFalse($result);
    }

    public function test_start_uses_10_second_timeout(): void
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
            'type' => 'laravel',
            'worker_enabled' => false,
        ]);

        app(ManageWorker::class)->start($site);
    }
}
