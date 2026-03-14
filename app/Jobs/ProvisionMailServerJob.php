<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ConfigureMailDomain;
use App\Actions\ProvisionMailServer;
use App\Enums\MailMode;
use App\Models\MailDomain;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProvisionMailServerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(
        public MailDomain $mailDomain,
    ) {}

    public function handle(ProvisionMailServer $provisionMailServer, ConfigureMailDomain $configureMailDomain): void
    {
        /** @var Server|null $server */
        $server = $this->mailDomain->server;

        if (! $server) {
            $this->mailDomain->update(['status' => 'failed', 'provisioning_log' => 'No server assigned.']);

            return;
        }

        try {
            // Step 1: Install mail stack on server (idempotent — skips if already installed)
            if (! $this->mailDomain->mail_server_provisioned) {
                $provisionMailServer->execute($server, $this->mailDomain->mail_mode === MailMode::Full); // @phpstan-ignore identical.alwaysFalse
                $this->mailDomain->update(['mail_server_provisioned' => true]);
            }

            // Step 2: Configure this specific domain
            $configureMailDomain->execute($this->mailDomain);

            $this->mailDomain->update(['status' => 'active']);
        } catch (Throwable $e) {
            Log::error('Mail server provisioning failed', [
                'mail_domain_id' => $this->mailDomain->id,
                'error' => $e->getMessage(),
            ]);
            $this->mailDomain->update([
                'status' => 'failed',
                'provisioning_log' => 'Provisioning failed. Check server logs for details.',
            ]);
        }
    }
}
