<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Events\ServerMetricsUpdated;
use App\Jobs\CollectServerMetrics;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class CollectServerMetricsHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_metrics_collected_and_stored_on_success(): void
    {
        Event::fake([ServerMetricsUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/top -bn1/"))
            ->once()
            ->andReturn('12.5');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/free/"))
            ->once()
            ->andReturn('65.3');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/df/"))
            ->once()
            ->andReturn('42.1');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern("/uptime/"))
            ->once()
            ->andReturn(' 0.45, 0.62, 0.78');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new CollectServerMetrics($this->server);
        app()->call([$job, 'handle']);

        $this->assertDatabaseHas('server_metrics', [
            'server_id' => $this->server->id,
            'cpu_percent' => 12.5,
            'ram_percent' => 65.3,
            'disk_percent' => 42.1,
            'load_average' => '0.45, 0.62, 0.78',
        ]);

        Event::assertDispatched(ServerMetricsUpdated::class, function (ServerMetricsUpdated $event): bool {
            return $event->metric->server_id === $this->server->id;
        });
    }

    public function test_no_metrics_stored_when_ssh_returns_null(): void
    {
        Event::fake([ServerMetricsUpdated::class]);

        $this->mockSshService(null);

        $job = new CollectServerMetrics($this->server);
        app()->call([$job, 'handle']);

        $this->assertDatabaseCount('server_metrics', 0);
        Event::assertNotDispatched(ServerMetricsUpdated::class);
    }

    public function test_exception_is_silently_caught(): void
    {
        Event::fake([ServerMetricsUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('SSH error'));

        $this->mockSshService($mockSsh);

        $job = new CollectServerMetrics($this->server);
        app()->call([$job, 'handle']);

        $this->assertDatabaseCount('server_metrics', 0);
        Event::assertNotDispatched(ServerMetricsUpdated::class);
    }

    public function test_metrics_recorded_at_is_set(): void
    {
        Event::fake([ServerMetricsUpdated::class]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('0.0');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new CollectServerMetrics($this->server);
        app()->call([$job, 'handle']);

        $metric = $this->server->metrics()->first();
        $this->assertNotNull($metric);
        $this->assertNotNull($metric->recorded_at);
    }
}
