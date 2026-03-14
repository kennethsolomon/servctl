<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

final class ProvisionServer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $userId,
        public ProviderCredential $credential,
        public string $region,
        public string $plan,
        public string $name,
    ) {}

    public function handle(): void
    {
        $apiKey = Crypt::decryptString($this->credential->api_key_encrypted);
        $provider = $this->credential->provider;

        try {
            $result = match ($provider) {
                'digitalocean' => $this->createDigitalOceanDroplet($apiKey),
                'vultr' => $this->createVultrInstance($apiKey),
                'hetzner' => $this->createHetznerServer($apiKey),
            };

            $user = User::findOrFail($this->userId);

            $server = $user->servers()->create([
                'name' => $this->name,
                'ip' => $result['ip'] ?? '0.0.0.0',
                'ssh_port' => 22,
                'ssh_user' => 'root',
                'provider' => $provider,
                'provider_id' => $result['provider_id'],
                'region' => $this->region,
                'status' => 'provisioning',
            ]);

            $this->pollUntilReady($apiKey, $provider, $result['provider_id'], $server);
        } catch (Throwable) {
            if (isset($server)) {
                $server->update(['status' => 'failed']);
            }
        }
    }

    private function createDigitalOceanDroplet(string $apiKey): array
    {
        $response = Http::withToken($apiKey)->post('https://api.digitalocean.com/v2/droplets', [
            'name' => $this->name,
            'region' => $this->region,
            'size' => $this->plan,
            'image' => 'ubuntu-24-04-x64',
        ]);

        $data = $response->json();

        return [
            'provider_id' => (string) $data['droplet']['id'],
            'ip' => $data['droplet']['networks']['v4'][0]['ip_address'] ?? '0.0.0.0',
        ];
    }

    private function createVultrInstance(string $apiKey): array
    {
        $response = Http::withToken($apiKey)->post('https://api.vultr.com/v2/instances', [
            'label' => $this->name,
            'region' => $this->region,
            'plan' => $this->plan,
            'os_id' => 2284,
        ]);

        $data = $response->json();

        return [
            'provider_id' => $data['instance']['id'],
            'ip' => $data['instance']['main_ip'] ?? '0.0.0.0',
        ];
    }

    private function createHetznerServer(string $apiKey): array
    {
        $response = Http::withToken($apiKey)->post('https://api.hetzner.cloud/v1/servers', [
            'name' => $this->name,
            'location' => $this->region,
            'server_type' => $this->plan,
            'image' => 'ubuntu-24.04',
        ]);

        $data = $response->json();

        return [
            'provider_id' => (string) $data['server']['id'],
            'ip' => $data['server']['public_net']['ipv4']['ip'] ?? '0.0.0.0',
        ];
    }

    private function pollUntilReady(string $apiKey, string $provider, string $providerId, Server $server): void
    {
        $timeout = now()->addMinutes(5);

        while (now()->lt($timeout)) {
            sleep(10);

            $ready = match ($provider) {
                'digitalocean' => $this->checkDigitalOcean($apiKey, $providerId),
                'vultr' => $this->checkVultr($apiKey, $providerId),
                'hetzner' => $this->checkHetzner($apiKey, $providerId),
            };

            if ($ready['is_ready']) {
                $server->update([
                    'ip' => $ready['ip'] ?? $server->ip,
                    'status' => 'provisioned',
                ]);

                BootstrapServer::dispatch($server);

                return;
            }
        }

        $server->update(['status' => 'failed']);
    }

    private function checkDigitalOcean(string $apiKey, string $providerId): array
    {
        $response = Http::withToken($apiKey)->get("https://api.digitalocean.com/v2/droplets/{$providerId}");
        $data = $response->json();
        $status = $data['droplet']['status'] ?? 'new';
        $ip = collect($data['droplet']['networks']['v4'] ?? [])->firstWhere('type', 'public')['ip_address'] ?? null;

        return ['is_ready' => $status === 'active', 'ip' => $ip];
    }

    private function checkVultr(string $apiKey, string $providerId): array
    {
        $response = Http::withToken($apiKey)->get("https://api.vultr.com/v2/instances/{$providerId}");
        $data = $response->json();
        $status = $data['instance']['status'] ?? 'pending';
        $ip = $data['instance']['main_ip'] ?? null;

        return ['is_ready' => $status === 'active', 'ip' => $ip];
    }

    private function checkHetzner(string $apiKey, string $providerId): array
    {
        $response = Http::withToken($apiKey)->get("https://api.hetzner.cloud/v1/servers/{$providerId}");
        $data = $response->json();
        $status = $data['server']['status'] ?? 'initializing';
        $ip = $data['server']['public_net']['ipv4']['ip'] ?? null;

        return ['is_ready' => $status === 'running', 'ip' => $ip];
    }
}
