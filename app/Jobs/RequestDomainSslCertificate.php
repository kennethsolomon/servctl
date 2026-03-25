<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Server;
use App\Models\SiteDomain;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RequestDomainSslCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public SiteDomain $siteDomain,
    ) {}

    public function handle(SshService $sshService): void
    {
        $siteDomain = $this->siteDomain;

        /** @var \App\Models\Site $site */
        $site = $siteDomain->site;

        /** @var Server $server */
        $server = $site->server;

        $ssh = $sshService->connectToServer($server, 60);

        if (! $ssh) {
            $siteDomain->update(['ssl_status' => 'failed']);

            return;
        }

        try {
            $domain = escapeshellarg($siteDomain->domain);
            $output = (string) $ssh->exec("certbot --nginx -d {$domain} --non-interactive --agree-tos --email admin@{$siteDomain->domain} --redirect 2>&1");

            $ssh->disconnect();

            if (str_contains($output, 'Congratulations') || str_contains($output, 'successfully')) {
                $siteDomain->update(['ssl_status' => 'active']);
            } else {
                Log::warning('Domain SSL certificate request failed', [
                    'site_domain_id' => $siteDomain->id,
                    'output' => $output,
                ]);
                $siteDomain->update(['ssl_status' => 'failed']);
            }
        } catch (Throwable $e) {
            Log::error('Domain SSL certificate request error', [
                'site_domain_id' => $siteDomain->id,
                'error' => $e->getMessage(),
            ]);
            $siteDomain->update(['ssl_status' => 'failed']);
        }
    }
}
