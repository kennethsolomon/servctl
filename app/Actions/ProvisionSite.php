<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Throwable;

final readonly class ProvisionSite
{
    public function __construct(
        private SshService $sshService,
    ) {}

    public function execute(Site $site): void
    {
        /** @var Server $server */
        $server = $site->server;
        $ssh = $this->sshService->connectToServer($server);

        if (! $ssh) {
            $site->update(['status' => 'failed']);

            return;
        }

        try {

            $domain = $site->domain;
            $safeDomain = escapeshellarg($domain);

            $ssh->exec("mkdir -p /home/deploy/{$safeDomain}/{releases,shared}");
            $ssh->exec("mkdir -p /home/deploy/{$safeDomain}/shared/{storage,bootstrap/cache}");
            $ssh->exec("mkdir -p /home/deploy/{$safeDomain}/current/public");
            $ssh->exec("chown -R www-data:www-data /home/deploy/{$safeDomain}");
            $ssh->exec('chmod 755 /home/deploy');

            $nginxConfig = $this->generateNginxConfig($site);
            $ssh->exec('echo '.escapeshellarg($nginxConfig)." | sudo tee /etc/nginx/sites-available/{$safeDomain}");

            $ssh->exec("sudo ln -sf /etc/nginx/sites-available/{$safeDomain} /etc/nginx/sites-enabled/");

            $testResult = trim($ssh->exec('sudo nginx -t 2>&1'));
            if (str_contains($testResult, 'failed')) {
                $site->update(['status' => 'failed']);
                $ssh->disconnect();

                return;
            }

            $ssh->exec('sudo systemctl reload nginx');

            // Skip certbot for IP-based sites; for domain-based sites, wait for DNS verification + explicit SSL request
            if (! $site->hasCustomDomain()) {
                $site->update(['dns_verified' => true]);
            }

            $ssh->disconnect();

            $site->update(['status' => 'active']);
        } catch (Throwable) {
            $site->update(['status' => 'failed']);
        }
    }

    private function generateNginxConfig(Site $site): string
    {
        $domain = $site->domain;
        $serverName = $site->hasCustomDomain() ? $domain : $domain;

        return match ($site->type) {
            'laravel' => $this->laravelConfig($serverName, $domain, $site->php_version ?? '8.4'),
            'laravel-echo' => $this->laravelEchoConfig($serverName, $domain, $site->php_version ?? '8.4', $site->getReverbPort()),
            'wordpress' => $this->wordpressConfig($serverName, $domain, $site->php_version ?? '8.4'),
            'nextjs', 'nuxtjs', 'nodejs' => $this->reverseProxyConfig($serverName, $site->getNodePort()),
            'static' => $this->staticConfig($serverName, $domain),
            default => $this->laravelConfig($serverName, $domain, '8.4'),
        };
    }

    private function laravelConfig(string $serverName, string $domain, string $phpVersion): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$serverName};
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

    private function laravelEchoConfig(string $serverName, string $domain, string $phpVersion, int $reverbPort): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$serverName};
    root /home/deploy/{$domain}/current/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location /app {
        proxy_pass http://127.0.0.1:{$reverbPort};
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host \$host;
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

    private function reverseProxyConfig(string $serverName, int $nodePort): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$serverName};

    location / {
        proxy_pass http://127.0.0.1:{$nodePort};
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

    private function wordpressConfig(string $serverName, string $domain, string $phpVersion): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$serverName};
    root /home/deploy/{$domain}/current;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php index.html;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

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

    private function staticConfig(string $serverName, string $domain): string
    {
        return <<<NGINX
server {
    listen 80;
    server_name {$serverName};
    root /home/deploy/{$domain}/current;

    index index.html;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ /index.html;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX;
    }
}
