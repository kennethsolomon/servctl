<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use App\Services\SshService;
use RuntimeException;

final readonly class DisableWebmail
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function execute(MailDomain $mailDomain): void
    {
        /** @var Server|null $server */
        $server = $mailDomain->server;

        if (! $server) {
            throw new RuntimeException('No server assigned to mail domain.');
        }

        $ssh = $this->sshService->connectToServer($server);

        if (! $ssh) {
            throw new RuntimeException('SSH authentication failed.');
        }

        try {
            $mailHost = "mail.{$mailDomain->domain}";
            $safeMailHost = escapeshellarg($mailHost);

            // Remove nginx vhost
            $ssh->exec("rm -f /etc/nginx/sites-enabled/{$safeMailHost} /etc/nginx/sites-available/{$safeMailHost} 2>/dev/null");
            $ssh->exec('nginx -t 2>&1 && systemctl reload nginx');
        } finally {
            $ssh->disconnect();
        }
    }
}
