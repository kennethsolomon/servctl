<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class RequestSslCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Site $site,
    ) {}

    public function handle(): void
    {
        $site = $this->site;
        $server = $site->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            $site->update(['ssl_status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(60);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $site->update(['ssl_status' => 'failed']);

                return;
            }

            $domain = escapeshellarg($site->domain);
            $output = $ssh->exec("certbot --nginx -d {$domain} --non-interactive --agree-tos --email admin@{$site->domain} --redirect 2>&1");

            $ssh->disconnect();

            if (str_contains($output, 'Congratulations') || str_contains($output, 'successfully')) {
                $site->update(['ssl_status' => 'active']);
            } else {
                Log::warning('SSL certificate request failed', ['site_id' => $site->id, 'output' => $output]);
                $site->update(['ssl_status' => 'failed']);
            }
        } catch (Throwable $e) {
            Log::error('SSL certificate request error', ['site_id' => $site->id, 'error' => $e->getMessage()]);
            $site->update(['ssl_status' => 'failed']);
        }
    }
}
