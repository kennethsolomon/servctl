<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Actions\DeleteServer;
use App\Jobs\DestroyProviderServer;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

final class DestroyProviderServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_destroys_digitalocean_droplet_and_cleans_up(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create(['user_id' => $user->id]);
        ProviderCredential::factory()->create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets/*' => Http::response(null, 204),
        ]);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Server $s) => $s->id === $server->id), Mockery::on(fn (bool $cleanupSsh) => $cleanupSsh === false));

        $this->app->instance(DeleteServer::class, $deleteServer);

        $job = new DestroyProviderServer($server);
        $job->handle($deleteServer);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.digitalocean.com/v2/droplets/'));
    }

    public function test_it_destroys_vultr_instance_and_cleans_up(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->vultr()->create(['user_id' => $user->id]);
        ProviderCredential::factory()->create([
            'user_id' => $user->id,
            'provider' => 'vultr',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
        ]);

        Http::fake([
            'api.vultr.com/v2/instances/*' => Http::response(null, 204),
        ]);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')->once();

        $job = new DestroyProviderServer($server);
        $job->handle($deleteServer);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.vultr.com/v2/instances/'));
    }

    public function test_it_destroys_hetzner_server_and_cleans_up(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->hetzner()->create(['user_id' => $user->id]);
        ProviderCredential::factory()->create([
            'user_id' => $user->id,
            'provider' => 'hetzner',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
        ]);

        Http::fake([
            'api.hetzner.cloud/v1/servers/*' => Http::response(['action' => ['id' => 1]], 200),
        ]);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')->once();

        $job = new DestroyProviderServer($server);
        $job->handle($deleteServer);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.hetzner.cloud/v1/servers/'));
    }

    public function test_it_treats_404_as_success(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create(['user_id' => $user->id]);
        ProviderCredential::factory()->create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets/*' => Http::response(['id' => 'not_found', 'message' => 'not found'], 404),
        ]);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')->once();

        $job = new DestroyProviderServer($server);
        $job->handle($deleteServer);
    }

    public function test_it_sets_destroy_failed_on_api_error(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create(['user_id' => $user->id, 'status' => 'deleting']);
        ProviderCredential::factory()->create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
        ]);

        Http::fake([
            'api.digitalocean.com/v2/droplets/*' => Http::response(['message' => 'server error'], 500),
        ]);

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldNotReceive('execute');

        $job = new DestroyProviderServer($server);

        try {
            $job->handle($deleteServer);
        } catch (\RuntimeException) {
            // Expected — the job throws so Laravel can retry
        }

        // Simulate the failed() method being called by the queue worker
        $job->failed(new \RuntimeException('Provider API failed'));

        $server->refresh();
        $this->assertEquals('destroy_failed', $server->status);
    }

    public function test_it_falls_back_to_local_cleanup_when_no_credential(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->digitalocean()->create(['user_id' => $user->id]);

        // No ProviderCredential created

        $deleteServer = Mockery::mock(DeleteServer::class);
        $deleteServer->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Server $s) => $s->id === $server->id), Mockery::on(fn (bool $cleanupSsh) => $cleanupSsh === true));

        $job = new DestroyProviderServer($server);
        $job->handle($deleteServer);

        Http::assertNothingSent();
    }
}
