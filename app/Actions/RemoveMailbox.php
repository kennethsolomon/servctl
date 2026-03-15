<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Mailbox;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class RemoveMailbox
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function execute(Mailbox $mailbox): void
    {
        $mailDomain = $mailbox->mailDomain;
        $server = $mailDomain->server;

        if (! $server?->sshKey) {
            return;
        }

        try {
            $ssh = $this->sshService->connectToServer($server);

            if (! $ssh) {
                return;
            }

            $email = $mailbox->email;
            $domain = $mailDomain->domain;
            [$user] = explode('@', $email);

            // Escape dots for sed regex patterns
            $sedSafe = str_replace(['.', '@'], ['\.', '\@'], $email);

            // Remove from Dovecot users file
            $ssh->exec('sed -i '.escapeshellarg("/^{$sedSafe}:/d").' /etc/dovecot/users 2>/dev/null');

            // Remove from Postfix virtual mailbox map
            $ssh->exec('sed -i '.escapeshellarg("/^{$sedSafe} /d").' /etc/postfix/virtual_mailboxes 2>/dev/null');
            $ssh->exec('postmap /etc/postfix/virtual_mailboxes 2>/dev/null');

            // Remove maildir data
            $safeDomain = escapeshellarg((string) $domain);
            $safeUser = escapeshellarg($user);
            $ssh->exec("rm -rf /var/mail/vhosts/{$safeDomain}/{$safeUser} 2>/dev/null");

            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::warning('Failed to remove mailbox from server', [
                'mailbox_id' => $mailbox->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
