<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RequestSslCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Site $site,
    ) {}

    public function handle(SshService $sshService): void
    {
        $site = $this->site;

        /** @var Server $server */
        $server = $site->server;

        $ssh = $sshService->connectToServer($server, 60);

        if (! $ssh) {
            $site->update(['ssl_status' => 'failed']);

            return;
        }

        try {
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
