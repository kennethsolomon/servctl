<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class RequestMailCertificate
{
    public function execute(MailDomain $mailDomain): void
    {
        $server = $mailDomain->server;

        if (! $server) {
            throw new RuntimeException('No server assigned to mail domain.');
        }

        $ssh = $this->connect($server);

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

            // Update Dovecot SSL config
            $dovecotSsl = "ssl_cert = <{$certPath}/fullchain.pem\nssl_key = <{$certPath}/privkey.pem";
            $ssh->exec('echo '.escapeshellarg($dovecotSsl).' | tee /etc/dovecot/conf.d/10-ssl-servctl.conf');

            $ssh->exec('systemctl reload postfix dovecot 2>&1');
        } finally {
            $ssh->disconnect();
        }
    }

    private function connect(Server $server): SSH2
    {
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            throw new RuntimeException('No SSH key found for server.');
        }

        $privateKey = PublicKeyLoader::load(
            Crypt::decryptString($sshKey->private_key_encrypted)
        );

        $ssh = new SSH2($server->ip, $server->ssh_port);
        $ssh->setTimeout(120);

        if (! $ssh->login($server->ssh_user, $privateKey)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        return $ssh;
    }
}
