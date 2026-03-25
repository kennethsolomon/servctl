<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\BootstrapLogUpdated;
use App\Events\DeployLogUpdated;
use App\Events\ServerMetricsUpdated;
use App\Events\ServiceStatusUpdated;
use App\Models\Server;
use App\Models\ServerMetric;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EventTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_log_updated_implements_should_broadcast(): void
    {
        $event = new BootstrapLogUpdated(1, 'Installing nginx...', 'running');

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
    }

    public function test_bootstrap_log_updated_broadcasts_on_correct_channel(): void
    {
        $event = new BootstrapLogUpdated(42, 'Installing nginx...', 'running');

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-server.42.bootstrap', $channels[0]->name);
    }

    public function test_deploy_log_updated_implements_should_broadcast(): void
    {
        $event = new DeployLogUpdated(1, 'Pulling latest code...', 'running');

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
    }

    public function test_deploy_log_updated_broadcasts_on_correct_channel(): void
    {
        $event = new DeployLogUpdated(99, 'Pulling latest code...', 'running');

        $channels = $event->broadcastOn();
        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-deployment.99', $channels[0]->name);
    }

    public function test_deploy_log_updated_accepts_phase_parameter(): void
    {
        $event = new DeployLogUpdated(1, 'Cloning repository...', 'running', 'clone');

        $this->assertSame('clone', $event->phase);
    }

    public function test_deploy_log_updated_phase_defaults_to_null(): void
    {
        $event = new DeployLogUpdated(1, 'Deploying...', 'running');

        $this->assertNull($event->phase);
    }

    public function test_deploy_log_updated_broadcast_with_includes_phase(): void
    {
        $event = new DeployLogUpdated(5, 'Deploy complete.', 'success', 'health');
        $data = $event->broadcastWith();

        $this->assertArrayHasKey('phase', $data);
        $this->assertSame('health', $data['phase']);
    }

    public function test_deploy_log_updated_broadcast_with_includes_all_fields(): void
    {
        $event = new DeployLogUpdated(5, 'Build complete.', 'running', 'build');
        $data = $event->broadcastWith();

        $this->assertArrayHasKey('deployment_id', $data);
        $this->assertArrayHasKey('log_line', $data);
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('phase', $data);
        $this->assertSame(5, $data['deployment_id']);
        $this->assertSame('Build complete.', $data['log_line']);
        $this->assertSame('running', $data['status']);
        $this->assertSame('build', $data['phase']);
    }

    public function test_deploy_log_updated_broadcast_with_phase_null_when_omitted(): void
    {
        $event = new DeployLogUpdated(1, 'Pulling latest code...', 'running');
        $data = $event->broadcastWith();

        $this->assertArrayHasKey('phase', $data);
        $this->assertNull($data['phase']);
    }

    public function test_server_metrics_updated_implements_should_broadcast(): void
    {
        $server = Server::factory()->create();
        $metric = ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 45.5,
            'ram_percent' => 62.3,
            'disk_percent' => 30.0,
            'load_average' => '1.5',
            'recorded_at' => now(),
        ]);

        $event = new ServerMetricsUpdated($metric);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
    }

    public function test_server_metrics_updated_broadcasts_on_correct_channel(): void
    {
        $server = Server::factory()->create();
        $metric = ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 45.5,
            'ram_percent' => 62.3,
            'disk_percent' => 30.0,
            'load_average' => '1.5',
            'recorded_at' => now(),
        ]);

        $event = new ServerMetricsUpdated($metric);
        $channel = $event->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-server.'.$server->id, $channel->name);
    }

    public function test_server_metrics_updated_broadcast_with_returns_correct_format(): void
    {
        $server = Server::factory()->create();
        $recordedAt = now();
        $metric = ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 45.5,
            'ram_percent' => 62.3,
            'disk_percent' => 30.0,
            'load_average' => '1.5',
            'recorded_at' => $recordedAt,
        ]);

        $event = new ServerMetricsUpdated($metric);
        $data = $event->broadcastWith();

        $this->assertArrayHasKey('cpu_percent', $data);
        $this->assertArrayHasKey('ram_percent', $data);
        $this->assertArrayHasKey('disk_percent', $data);
        $this->assertArrayHasKey('load_average', $data);
        $this->assertArrayHasKey('recorded_at', $data);
        $this->assertSame(45.5, $data['cpu_percent']);
        $this->assertSame(62.3, $data['ram_percent']);
        $this->assertSame(30.0, $data['disk_percent']);
        $this->assertSame('1.5', $data['load_average']);
    }

    public function test_service_status_updated_implements_should_broadcast(): void
    {
        $event = new ServiceStatusUpdated(1, []);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
    }

    public function test_service_status_updated_broadcasts_on_correct_channel(): void
    {
        $services = [
            ['name' => 'nginx', 'type' => 'nginx', 'status' => 'active'],
        ];
        $event = new ServiceStatusUpdated(77, $services);
        $channel = $event->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-server.77.services', $channel->name);
    }
}
