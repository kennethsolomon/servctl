<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ProviderCredential;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class SyncServerStatus
{
    public function handle(Server $server): ?string
    {
        if ($server->provider === null || $server->provider_id === null) {
            return null;
        }

        $credential = ProviderCredential::where('user_id', $server->user_id)
            ->where('provider', $server->provider)
            ->first();

        if ($credential === null) {
            return null;
        }

        try {
            $apiKey = Crypt::decryptString($credential->api_key_encrypted);

            $providerStatus = match ($server->provider) {
                'digitalocean' => $this->fetchDigitalOceanStatus($apiKey, $server->provider_id),
                'vultr' => $this->fetchVultrStatus($apiKey, $server->provider_id),
                'hetzner' => $this->fetchHetznerStatus($apiKey, $server->provider_id),
                default => null,
            };

            if ($providerStatus === null) {
                return null;
            }

            $mappedStatus = $this->mapProviderStatus($server->provider, $providerStatus);

            if ($mappedStatus !== null && $mappedStatus !== $server->status) {
                $server->update(['status' => $mappedStatus]);
            }

            return $mappedStatus;
        } catch (Throwable $e) {
            Log::warning('Failed to sync server status from provider', [
                'server_id' => $server->id,
                'provider' => $server->provider,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function fetchDigitalOceanStatus(string $apiKey, string $providerId): ?string
    {
        $response = Http::withToken($apiKey)
            ->get("https://api.digitalocean.com/v2/droplets/{$providerId}");

        if ($response->failed()) {
            return null;
        }

        $status = $response->json('droplet.status');

        return is_string($status) ? $status : null;
    }

    private function fetchVultrStatus(string $apiKey, string $providerId): ?string
    {
        $response = Http::withToken($apiKey)
            ->get("https://api.vultr.com/v2/instances/{$providerId}");

        if ($response->failed()) {
            return null;
        }

        $status = $response->json('instance.status');

        return is_string($status) ? $status : null;
    }

    private function fetchHetznerStatus(string $apiKey, string $providerId): ?string
    {
        $response = Http::withToken($apiKey)
            ->get("https://api.hetzner.cloud/v1/servers/{$providerId}");

        if ($response->failed()) {
            return null;
        }

        $status = $response->json('server.status');

        return is_string($status) ? $status : null;
    }

    private function mapProviderStatus(string $provider, string $providerStatus): ?string
    {
        return match ($provider) {
            'digitalocean' => match ($providerStatus) {
                'active' => 'active',
                'off', 'archive' => 'offline',
                default => null,
            },
            'vultr' => match ($providerStatus) {
                'active' => 'active',
                'stopped', 'suspended' => 'offline',
                default => null,
            },
            'hetzner' => match ($providerStatus) {
                'running' => 'active',
                'off', 'stopping' => 'offline',
                default => null,
            },
            default => null,
        };
    }
}
