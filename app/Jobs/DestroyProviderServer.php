<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\DeleteServer;
use App\Models\ProviderCredential;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DestroyProviderServer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public Server $server,
    ) {}

    public function handle(DeleteServer $deleteServer): void
    {
        $provider = (string) $this->server->provider;
        $providerId = (string) $this->server->provider_id;

        $credential = ProviderCredential::where('user_id', $this->server->user_id)
            ->where('provider', $provider)
            ->first();

        if ($credential === null) {
            Log::warning('DestroyProviderServer: no credential found, cleaning up locally', [
                'server_id' => $this->server->id,
                'provider' => $provider,
            ]);

            $deleteServer->execute($this->server, cleanupSsh: true);

            return;
        }

        $apiKey = Crypt::decryptString($credential->api_key_encrypted);

        $response = match ($provider) {
            'digitalocean' => $this->destroyDigitalOceanDroplet($apiKey, $providerId),
            'vultr' => $this->destroyVultrInstance($apiKey, $providerId),
            'hetzner' => $this->destroyHetznerServer($apiKey, $providerId),
            default => throw new \RuntimeException("Unsupported provider: {$provider}"),
        };

        if (! $response['success']) {
            throw new \RuntimeException("Provider API failed: {$response['error']}");
        }

        $deleteServer->execute($this->server, cleanupSsh: false);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('DestroyProviderServer: job failed', [
            'server_id' => $this->server->id,
            'provider' => $this->server->provider,
            'error' => $exception->getMessage(),
        ]);

        $this->server->update(['status' => 'destroy_failed']);
    }

    /**
     * @return array{success: bool, error: string|null}
     */
    private function destroyDigitalOceanDroplet(string $apiKey, string $providerId): array
    {
        $encodedId = rawurlencode($providerId);
        $response = Http::withToken($apiKey)
            ->delete("https://api.digitalocean.com/v2/droplets/{$encodedId}");

        if ($response->status() === 404) {
            return ['success' => true, 'error' => null];
        }

        if ($response->successful()) {
            return ['success' => true, 'error' => null];
        }

        return ['success' => false, 'error' => "HTTP {$response->status()}: {$response->body()}"];
    }

    /**
     * @return array{success: bool, error: string|null}
     */
    private function destroyVultrInstance(string $apiKey, string $providerId): array
    {
        $encodedId = rawurlencode($providerId);
        $response = Http::withToken($apiKey)
            ->delete("https://api.vultr.com/v2/instances/{$encodedId}");

        if ($response->status() === 404) {
            return ['success' => true, 'error' => null];
        }

        if ($response->successful()) {
            return ['success' => true, 'error' => null];
        }

        return ['success' => false, 'error' => "HTTP {$response->status()}: {$response->body()}"];
    }

    /**
     * @return array{success: bool, error: string|null}
     */
    private function destroyHetznerServer(string $apiKey, string $providerId): array
    {
        $encodedId = rawurlencode($providerId);
        $response = Http::withToken($apiKey)
            ->delete("https://api.hetzner.cloud/v1/servers/{$encodedId}");

        if ($response->status() === 404) {
            return ['success' => true, 'error' => null];
        }

        if ($response->successful()) {
            return ['success' => true, 'error' => null];
        }

        return ['success' => false, 'error' => "HTTP {$response->status()}: {$response->body()}"];
    }
}
