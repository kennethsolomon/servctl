<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class RemoveMailDomain
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function execute(MailDomain $mailDomain): void
    {
        /** @var Server|null $server */
        $server = $mailDomain->server;

        if (! $server?->sshKey || ! $mailDomain->mail_server_provisioned) {
            return;
        }

        try {
            $ssh = $this->sshService->connectToServer($server);

            if (! $ssh) {
                return;
            }

            $domain = $mailDomain->domain;
            $safeDomain = escapeshellarg($domain);
            // Escape dots for sed regex patterns
            $sedSafe = str_replace('.', '\.', $domain);

            // Remove from Postfix virtual domains
            $ssh->exec('sed -i '.escapeshellarg("/^{$sedSafe} /d").' /etc/postfix/virtual_domains 2>/dev/null');
            $ssh->exec('postmap /etc/postfix/virtual_domains 2>/dev/null');

            // Remove all mailboxes for this domain from Postfix map
            $ssh->exec('sed -i '.escapeshellarg("/@{$sedSafe} /d").' /etc/postfix/virtual_mailboxes 2>/dev/null');
            $ssh->exec('postmap /etc/postfix/virtual_mailboxes 2>/dev/null');

            // Remove all aliases for this domain from Postfix map
            $ssh->exec('sed -i '.escapeshellarg("/@{$sedSafe} /d").' /etc/postfix/virtual_aliases 2>/dev/null');
            $ssh->exec('postmap /etc/postfix/virtual_aliases 2>/dev/null');

            // Remove from Dovecot users file
            $ssh->exec('sed -i '.escapeshellarg("/@{$sedSafe}:/d").' /etc/dovecot/users 2>/dev/null');

            // Remove DKIM keys
            $ssh->exec("rm -rf /etc/opendkim/keys/{$safeDomain} 2>/dev/null");
            $ssh->exec('sed -i '.escapeshellarg("/{$sedSafe}/d").' /etc/opendkim/key.table 2>/dev/null');
            $ssh->exec('sed -i '.escapeshellarg("/{$sedSafe}/d").' /etc/opendkim/signing.table 2>/dev/null');
            $ssh->exec('sed -i '.escapeshellarg("/{$sedSafe}/d").' /etc/opendkim/trusted.hosts 2>/dev/null');

            // Reload services
            $ssh->exec('systemctl reload postfix opendkim 2>/dev/null');

            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::warning('Failed to remove mail domain from server', [
                'mail_domain_id' => $mailDomain->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
