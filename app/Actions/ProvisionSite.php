<?php

declare(strict_types=1);

namespace App\Actions;

use Throwable;
use App\Models\Site;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class ProvisionSite
{
    public function execute(Site $site): void
    {
        $server = $site->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            $site->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(30);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $site->update(['status' => 'failed']);

                return;
            }

            $domain = $site->domain;
            $safeDomain = escapeshellarg($domain);

            $ssh->exec("mkdir -p /home/deploy/{$safeDomain}/{current,releases,shared}");
            $ssh->exec("mkdir -p /home/deploy/{$safeDomain}/shared/{storage,bootstrap/cache}");

            $nginxConfig = $this->generateNginxConfig($site);
            $ssh->exec("echo " . escapeshellarg($nginxConfig) . " | sudo tee /etc/nginx/sites-available/{$safeDomain}");

            $ssh->exec("sudo ln -sf /etc/nginx/sites-available/{$safeDomain} /etc/nginx/sites-enabled/");

            $testResult = trim($ssh->exec('sudo nginx -t 2>&1'));
            if (str_contains($testResult, 'failed')) {
                $site->update(['status' => 'failed']);
                $ssh->disconnect();

                return;
            }

            $ssh->exec('sudo systemctl reload nginx');
            $ssh->exec("sudo certbot --nginx -d {$safeDomain} --non-interactive --agree-tos --email admin@{$safeDomain} 2>&1");

            $ssh->disconnect();

            $site->update(['status' => 'active']);
        } catch (Throwable) {
            $site->update(['status' => 'failed']);
        }
    }

    private function generateNginxConfig(Site $site): string
    {
        $domain = $site->domain;

        return match ($site->type) {
            'laravel' => $this->laravelConfig($domain, $site->php_version ?? '8.4'),
            'nodejs' => $this->nodejsConfig($domain),
            'static' => $this->staticConfig($domain),
            default => $this->laravelConfig($domain, '8.4'),
        };
    }

    private function laravelConfig(string $domain, string $phpVersion): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$domain};
    root /home/deploy/{$domain}/current/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php{$phpVersion}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX;
    }

    private function nodejsConfig(string $domain): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$domain};

    location / {
        proxy_pass http://localhost:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection 'upgrade';
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_cache_bypass \$http_upgrade;
    }
}
NGINX;
    }

    private function staticConfig(string $domain): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$domain};
    root /home/deploy/{$domain}/current/public;

    index index.html index.htm;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ =404;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX;
    }
}
