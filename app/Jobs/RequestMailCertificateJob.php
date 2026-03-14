<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\RequestMailCertificate;
use App\Models\MailDomain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RequestMailCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 1;

    public function __construct(
        public MailDomain $mailDomain,
    ) {}

    public function handle(RequestMailCertificate $requestCert): void
    {
        try {
            $requestCert->execute($this->mailDomain);
        } catch (Throwable $e) {
            Log::error('Mail TLS certificate request failed', [
                'mail_domain_id' => $this->mailDomain->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
