<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\DeploySite;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class DeploySiteAutoDetectTest extends TestCase
{
    use RefreshDatabase;

    public function test_detect_queue_usage_returns_redis_connection(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $site->environmentVariables()->create([
            'key' => 'QUEUE_CONNECTION',
            'value_encrypted' => Crypt::encryptString('redis'),
        ]);

        $result = DeploySite::detectQueueUsage($site);

        $this->assertNotNull($result);
        $this->assertSame('redis', $result['connection']);
    }

    public function test_detect_queue_usage_returns_null_for_sync(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $site->environmentVariables()->create([
            'key' => 'QUEUE_CONNECTION',
            'value_encrypted' => Crypt::encryptString('sync'),
        ]);

        $this->assertNull(DeploySite::detectQueueUsage($site));
    }

    public function test_detect_queue_usage_returns_null_for_non_laravel(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'nextjs',
        ]);

        $site->environmentVariables()->create([
            'key' => 'QUEUE_CONNECTION',
            'value_encrypted' => Crypt::encryptString('redis'),
        ]);

        $this->assertNull(DeploySite::detectQueueUsage($site));
    }

    public function test_detect_queue_usage_supports_database_connection(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $site->environmentVariables()->create([
            'key' => 'QUEUE_CONNECTION',
            'value_encrypted' => Crypt::encryptString('database'),
        ]);

        $result = DeploySite::detectQueueUsage($site);

        $this->assertNotNull($result);
        $this->assertSame('database', $result['connection']);
    }

    public function test_detect_queue_usage_returns_null_when_no_env_var(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel',
        ]);

        $this->assertNull(DeploySite::detectQueueUsage($site));
    }

    public function test_detect_queue_usage_supports_sqs(): void
    {
        $server = Server::factory()->create();
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'type' => 'laravel-echo',
        ]);

        $site->environmentVariables()->create([
            'key' => 'QUEUE_CONNECTION',
            'value_encrypted' => Crypt::encryptString('sqs'),
        ]);

        $result = DeploySite::detectQueueUsage($site);

        $this->assertNotNull($result);
        $this->assertSame('sqs', $result['connection']);
    }
}
