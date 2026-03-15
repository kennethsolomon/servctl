<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Net\SSH2;
use RuntimeException;

final readonly class ConfigureMailDomain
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

        $ssh = $this->sshService->connectToServer($server, 60);

        if (! $ssh) {
            throw new RuntimeException('SSH authentication failed.');
        }

        try {
            $domain = $mailDomain->domain;
            $safeDomain = escapeshellarg($domain);

            // Add domain to Postfix virtual_mailbox_domains
            $ssh->exec("grep -q {$safeDomain} /etc/postfix/virtual_domains || echo {$safeDomain}' OK' >> /etc/postfix/virtual_domains");
            $ssh->exec('postmap /etc/postfix/virtual_domains');

            // Create maildir directory
            $ssh->exec("mkdir -p /var/mail/vhosts/{$safeDomain}");
            $ssh->exec("chown -R vmail:mail /var/mail/vhosts/{$safeDomain}");

            // Deploy DKIM key for this domain
            if ($mailDomain->dkim_private_key_encrypted) {
                $this->deployDkimKey($ssh, $mailDomain);
            }

            $ssh->exec('systemctl reload postfix 2>&1');
            $ssh->exec('systemctl reload opendkim 2>&1');
        } finally {
            $ssh->disconnect();
        }
    }

    private function deployDkimKey(SSH2 $ssh, MailDomain $mailDomain): void
    {
        $domain = $mailDomain->domain;

        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/', $domain)) {
            throw new RuntimeException("Invalid domain format: {$domain}");
        }

        $safeDomain = escapeshellarg($domain);
        $privateKeyPem = Crypt::decryptString($mailDomain->dkim_private_key_encrypted);

        // Create key directory and write private key
        $ssh->exec("mkdir -p /etc/opendkim/keys/{$safeDomain}");
        $ssh->exec('echo '.escapeshellarg($privateKeyPem)." | tee /etc/opendkim/keys/{$safeDomain}/default.private");
        $ssh->exec("chown -R opendkim:opendkim /etc/opendkim/keys/{$safeDomain}");
        $ssh->exec("chmod 600 /etc/opendkim/keys/{$safeDomain}/default.private");

        // Add to OpenDKIM key table
        $keyTableEntry = "default._domainkey.{$domain} {$domain}:default:/etc/opendkim/keys/{$domain}/default.private";
        $ssh->exec("grep -q {$safeDomain} /etc/opendkim/key.table || echo ".escapeshellarg($keyTableEntry).' >> /etc/opendkim/key.table');

        // Add to OpenDKIM signing table
        $signingTableEntry = "*@{$domain} default._domainkey.{$domain}";
        $ssh->exec("grep -q {$safeDomain} /etc/opendkim/signing.table || echo ".escapeshellarg($signingTableEntry).' >> /etc/opendkim/signing.table');

        // Add domain to trusted hosts
        $ssh->exec("grep -q {$safeDomain} /etc/opendkim/trusted.hosts || echo {$safeDomain} >> /etc/opendkim/trusted.hosts");
    }
}
