<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use App\Services\SshService;
use RuntimeException;

final readonly class DisableSpamFiltering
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
            // Remove rspamd milter from Postfix (keep only opendkim)
            $ssh->exec("postconf -e 'smtpd_milters = inet:localhost:8891'");
            $ssh->exec("postconf -e 'non_smtpd_milters = inet:localhost:8891'");

            // Stop and disable rspamd (do not uninstall — re-enabling is faster)
            $ssh->exec('systemctl stop rspamd 2>&1');
            $ssh->exec('systemctl disable rspamd 2>&1');
            $ssh->exec('systemctl reload postfix 2>&1');
        } finally {
            $ssh->disconnect();
        }
    }
}
