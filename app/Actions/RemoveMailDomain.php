<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

final class RemoveMailDomain
{
    public function execute(MailDomain $mailDomain): void
    {
        $server = $mailDomain->server;

        if (! $server?->sshKey || ! $mailDomain->mail_server_provisioned) {
            return;
        }

        try {
            $ssh = $this->connect($server);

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

    private function connect(Server $server): SSH2
    {
        $sshKey = $server->sshKey;
        $privateKey = PublicKeyLoader::load(
            Crypt::decryptString($sshKey->private_key_encrypted)
        );

        $ssh = new SSH2($server->ip, $server->ssh_port);
        $ssh->setTimeout(30);

        if (! $ssh->login($server->ssh_user, $privateKey)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        return $ssh;
    }
}
