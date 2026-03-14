<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class EnableWebmail
{
    public function execute(MailDomain $mailDomain): void
    {
        $server = $mailDomain->server;

        if (! $server) {
            throw new RuntimeException('No server assigned to mail domain.');
        }

        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/', $mailDomain->domain)) {
            throw new RuntimeException("Invalid domain format: {$mailDomain->domain}");
        }

        $ssh = $this->connect($server);

        try {
            $domain = $mailDomain->domain;
            $mailHost = "mail.{$domain}";
            $safeMailHost = escapeshellarg($mailHost);

            // Install Roundcube
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y roundcube roundcube-core roundcube-plugins 2>&1');

            // Reuse persisted des_key or generate a new one
            $desKey = $this->getOrCreateDesKey($mailDomain);

            // Configure Roundcube to use local IMAP/SMTP
            $rcConfig = <<<CONF
<?php
\$config['default_host'] = 'ssl://localhost';
\$config['default_port'] = 993;
\$config['smtp_server'] = 'tls://localhost';
\$config['smtp_port'] = 587;
\$config['product_name'] = 'servctl Webmail';
\$config['des_key'] = '{$desKey}';
\$config['plugins'] = ['archive', 'zipdownload'];
\$config['skin'] = 'elastic';
CONF;

            $ssh->exec('echo '.escapeshellarg($rcConfig).' | tee /etc/roundcube/config.inc.php');

            // Create nginx vhost for webmail
            $nginxConf = <<<NGINX
server {
    listen 80;
    server_name {$mailHost};
    root /var/lib/roundcube/public_html;
    index index.php;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(ht|git|svn) {
        deny all;
    }
}
NGINX;

            $ssh->exec('echo '.escapeshellarg($nginxConf)." | tee /etc/nginx/sites-available/{$safeMailHost}");
            $ssh->exec("ln -sf /etc/nginx/sites-available/{$safeMailHost} /etc/nginx/sites-enabled/");
            $ssh->exec('nginx -t 2>&1 && systemctl reload nginx');

            // Request SSL cert for webmail
            $safeEmail = escapeshellarg("postmaster@{$domain}");
            $ssh->exec("certbot --nginx --non-interactive --agree-tos --email {$safeEmail} -d {$safeMailHost} 2>&1");
        } finally {
            $ssh->disconnect();
        }
    }

    private function getOrCreateDesKey(MailDomain $mailDomain): string
    {
        if ($mailDomain->webmail_des_key_encrypted) {
            return Crypt::decryptString($mailDomain->webmail_des_key_encrypted);
        }

        $desKey = bin2hex(random_bytes(12));
        $mailDomain->forceFill(['webmail_des_key_encrypted' => Crypt::encryptString($desKey)])->save();

        return $desKey;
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
