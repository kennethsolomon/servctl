<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\BootstrapServer;
use App\Jobs\ProvisionServer;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProvisionServerHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_handle_creates_digitalocean_droplet(): void
    {
        Queue::fake([BootstrapServer::class]);

        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-do-key'),
            'label' => 'DO Account',
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets' => Http::response([
                'droplet' => [
                    'id' => 12345,
                    'networks' => ['v4' => [['ip_address' => '10.0.0.1', 'type' => 'public']]],
                ],
            ], 200),
            'api.digitalocean.com/v2/droplets/12345' => Http::response([
                'droplet' => [
                    'status' => 'active',
                    'networks' => ['v4' => [['ip_address' => '10.0.0.1', 'type' => 'public']]],
                ],
            ], 200),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'nyc1', 's-1vcpu-1gb', 'do-test-server');
        $job->handle();

        $server = Server::where('name', 'do-test-server')->first();
        $this->assertNotNull($server);
        $this->assertSame('provisioned', $server->status);
        $this->assertSame('10.0.0.1', $server->ip);
        $this->assertSame('digitalocean', $server->provider);
        $this->assertSame('12345', $server->provider_id);

        Queue::assertPushed(BootstrapServer::class);
    }

    public function test_handle_creates_vultr_instance(): void
    {
        Queue::fake([BootstrapServer::class]);

        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'vultr',
            'api_key_encrypted' => Crypt::encryptString('test-vultr-key'),
            'label' => 'Vultr Account',
        ]);

        Http::fake([
            'api.vultr.com/v2/instances' => Http::response([
                'instance' => [
                    'id' => 'vultr-abc-123',
                    'main_ip' => '10.0.0.2',
                ],
            ], 200),
            'api.vultr.com/v2/instances/vultr-abc-123' => Http::response([
                'instance' => [
                    'status' => 'active',
                    'main_ip' => '10.0.0.2',
                ],
            ], 200),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'ewr', 'vc2-1c-1gb', 'vultr-test-server');
        $job->handle();

        $server = Server::where('name', 'vultr-test-server')->first();
        $this->assertNotNull($server);
        $this->assertSame('provisioned', $server->status);
        $this->assertSame('10.0.0.2', $server->ip);
        $this->assertSame('vultr', $server->provider);
        $this->assertSame('vultr-abc-123', $server->provider_id);

        Queue::assertPushed(BootstrapServer::class);
    }

    public function test_handle_creates_hetzner_server(): void
    {
        Queue::fake([BootstrapServer::class]);

        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'hetzner',
            'api_key_encrypted' => Crypt::encryptString('test-hetzner-key'),
            'label' => 'Hetzner Account',
        ]);

        Http::fake([
            'api.hetzner.cloud/v1/servers' => Http::response([
                'server' => [
                    'id' => 67890,
                    'public_net' => ['ipv4' => ['ip' => '10.0.0.3']],
                ],
            ], 200),
            'api.hetzner.cloud/v1/servers/67890' => Http::response([
                'server' => [
                    'status' => 'running',
                    'public_net' => ['ipv4' => ['ip' => '10.0.0.3']],
                ],
            ], 200),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'fsn1', 'cx11', 'hetzner-test-server');
        $job->handle();

        $server = Server::where('name', 'hetzner-test-server')->first();
        $this->assertNotNull($server);
        $this->assertSame('provisioned', $server->status);
        $this->assertSame('10.0.0.3', $server->ip);
        $this->assertSame('hetzner', $server->provider);
        $this->assertSame('67890', $server->provider_id);

        Queue::assertPushed(BootstrapServer::class);
    }

    public function test_handle_sets_failed_status_on_api_exception(): void
    {
        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-key'),
            'label' => 'DO Account',
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets' => Http::response([
                'droplet' => [
                    'id' => 99999,
                    'networks' => ['v4' => [['ip_address' => '10.0.0.99']]],
                ],
            ], 200),
            'api.digitalocean.com/v2/droplets/99999' => Http::sequence()
                ->push(['droplet' => ['status' => 'new', 'networks' => ['v4' => []]]], 200)
                ->pushStatus(500),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'nyc1', 's-1vcpu-1gb', 'fail-server');
        $job->handle();

        $server = Server::where('name', 'fail-server')->first();
        $this->assertNotNull($server);
        $this->assertSame('failed', $server->status);
    }

    public function test_handle_fails_gracefully_on_create_api_error(): void
    {
        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-key'),
            'label' => 'DO Account',
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets' => Http::response(['id' => 'unauthorized'], 401),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'nyc1', 's-1vcpu-1gb', 'auth-fail-server');
        $job->handle();

        // No server should be created since the API call response won't have the expected structure
        // The exception is caught by the try/catch, and since $server is not set, nothing happens
        $server = Server::where('name', 'auth-fail-server')->first();
        $this->assertNull($server);
    }

    public function test_handle_sets_failed_status_on_poll_timeout(): void
    {
        Queue::fake([BootstrapServer::class]);

        $credential = ProviderCredential::create([
            'user_id' => $this->user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-key'),
            'label' => 'DO Account',
        ]);

        // Create succeeds, but polling always returns 'new' (never 'active')
        // The closure-based fake advances time past the 5-minute timeout on each poll
        Http::fake([
            'api.digitalocean.com/v2/droplets/55555' => function () {
                // Advance time past the 5-minute timeout so the loop exits
                \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(10));

                return Http::response([
                    'droplet' => [
                        'status' => 'new',
                        'networks' => ['v4' => [['ip_address' => '10.0.0.5', 'type' => 'public']]],
                    ],
                ], 200);
            },
            'api.digitalocean.com/v2/droplets' => Http::response([
                'droplet' => [
                    'id' => 55555,
                    'networks' => ['v4' => [['ip_address' => '10.0.0.5', 'type' => 'public']]],
                ],
            ], 200),
        ]);

        $job = new ProvisionServer($this->user->id, $credential, 'nyc1', 's-1vcpu-1gb', 'timeout-server');
        $job->handle();

        $server = Server::where('name', 'timeout-server')->first();
        $this->assertNotNull($server);
        $this->assertSame('failed', $server->status);

        // Bootstrap should NOT have been dispatched since server never became ready
        Queue::assertNotPushed(BootstrapServer::class);

        // Clean up frozen time
        \Illuminate\Support\Carbon::setTestNow();
    }
}
