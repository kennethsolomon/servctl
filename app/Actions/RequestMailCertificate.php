<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use App\Services\SshService;
use RuntimeException;

final readonly class RequestMailCertificate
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

        $ssh = $this->sshService->connectToServer($server, 120);

        if (! $ssh) {
            throw new RuntimeException('SSH authentication failed.');
        }

        try {
            $domain = $mailDomain->domain;
            $mailHost = "mail.{$domain}";
            $safeMailHost = escapeshellarg($mailHost);

            // Request certificate for mail subdomain
            $safeEmail = escapeshellarg("postmaster@{$domain}");
            $ssh->exec("certbot certonly --standalone --non-interactive --agree-tos --email {$safeEmail} -d {$safeMailHost} --http-01-port 8080 2>&1");

            // Check if cert already exists or was just issued
            $certPath = "/etc/letsencrypt/live/{$mailHost}";
            $safeCertPath = escapeshellarg("{$certPath}/fullchain.pem");
            $certExists = trim($ssh->exec("test -f {$safeCertPath} && echo 'yes' || echo 'no'"));

            if ($certExists !== 'yes') {
                // Fallback: try nginx plugin
                $ssh->exec("certbot certonly --nginx --non-interactive --agree-tos --email {$safeEmail} -d {$safeMailHost} 2>&1");
            }

            // Update Postfix TLS config
            $ssh->exec('postconf -e '.escapeshellarg("smtpd_tls_cert_file={$certPath}/fullchain.pem"));
            $ssh->exec('postconf -e '.escapeshellarg("smtpd_tls_key_file={$certPath}/privkey.pem"));

            // Update Dovecot SSL config directly in dovecot.conf (conf.d files don't override main config)
            $safeCertFile = escapeshellarg("<{$certPath}/fullchain.pem");
            $safeKeyFile = escapeshellarg("<{$certPath}/privkey.pem");
            $ssh->exec("sed -i 's|^ssl_cert = .*|ssl_cert = {$safeCertFile}|' /etc/dovecot/dovecot.conf 2>&1");
            $ssh->exec("sed -i 's|^ssl_key = .*|ssl_key = {$safeKeyFile}|' /etc/dovecot/dovecot.conf 2>&1");

            $ssh->exec('systemctl restart postfix dovecot 2>&1');
        } finally {
            $ssh->disconnect();
        }
    }
}
