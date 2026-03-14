<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\BootstrapLogUpdated;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class BootstrapServer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    private string $log = '';

    public function __construct(
        public Server $server,
    ) {}

    public function handle(): void
    {
        $sshKey = $this->server->sshKey;

        if (! $sshKey) {
            $this->logLine('No SSH key found for this server.', 'failed');
            $this->server->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($this->server->ip, $this->server->ssh_port);
            $ssh->setTimeout(300);

            $this->logLine('Connecting to server...');

            if (! $ssh->login($this->server->ssh_user, $privateKey)) {
                $this->logLine('SSH authentication failed.', 'failed');
                $this->server->update(['status' => 'failed']);

                return;
            }

            $this->logLine('Connected.');
            $this->server->update(['status' => 'provisioning', 'bootstrap_log' => $this->log]);

            // 1. Detect specs
            $this->logLine('Detecting server specifications...');
            $osRelease = $ssh->exec('cat /etc/os-release');
            $os = $this->parseOs($osRelease);
            $cpu = (int) trim($ssh->exec('nproc'));
            $ram = (int) trim($ssh->exec("free -m | awk '/^Mem:/{print \$2}'"));
            $diskRaw = trim($ssh->exec("df -BG / | awk 'NR==2{print \$2}'"));
            $disk = (int) str_replace('G', '', $diskRaw);

            $this->logLine("OS: {$os} | CPU: {$cpu} vCPU | RAM: {$ram} MB | Disk: {$disk} GB");
            $this->server->update(['os' => $os, 'cpu' => $cpu, 'ram' => $ram, 'disk' => $disk, 'bootstrap_log' => $this->log]);

            // 2. System update
            $this->runStep($ssh, 'Updating system packages...', 'DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');

            // 3. Core packages
            $this->runStep($ssh, 'Installing core packages (git, curl, unzip)...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y software-properties-common curl git unzip acl 2>&1');

            // 4. PHP
            $this->runStep($ssh, 'Adding PHP repository...', 'DEBIAN_FRONTEND=noninteractive add-apt-repository -y ppa:ondrej/php 2>&1');
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');
            $this->runStep($ssh, 'Installing PHP 8.4 + extensions...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y php8.4-fpm php8.4-cli php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl php8.4-mysql php8.4-pgsql php8.4-gd php8.4-redis php8.4-sqlite3 php8.4-tokenizer 2>&1');

            // 5. Composer
            $this->runStep($ssh, 'Installing Composer...', 'curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer 2>&1');

            // 6. Node.js
            $this->runStep($ssh, 'Installing Node.js 22 LTS...', 'curl -fsSL https://deb.nodesource.com/setup_22.x | bash - 2>&1');
            $this->runStep($ssh, 'Installing npm...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs 2>&1');

            // 7. nginx
            $this->runStep($ssh, 'Installing nginx...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y nginx 2>&1');
            $ssh->exec('systemctl enable nginx 2>&1');
            $ssh->exec('systemctl start nginx 2>&1');

            // 8. Certbot
            $this->runStep($ssh, 'Installing certbot (SSL)...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y certbot python3-certbot-nginx 2>&1');

            // 9. MySQL
            $this->runStep($ssh, 'Installing MySQL...', 'DEBIAN_FRONTEND=noninteractive apt-get install -y mysql-server 2>&1');
            $ssh->exec('systemctl enable mysql 2>&1');
            $ssh->exec('systemctl start mysql 2>&1');

            // 10. Security
            $this->logLine('Configuring firewall (UFW)...');
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y fail2ban ufw 2>&1');
            $ssh->exec('ufw default deny incoming 2>&1');
            $ssh->exec('ufw default allow outgoing 2>&1');
            $ssh->exec('ufw allow ssh 2>&1');
            $ssh->exec('ufw allow 80/tcp 2>&1');
            $ssh->exec('ufw allow 443/tcp 2>&1');
            $ssh->exec('echo "y" | ufw enable 2>&1');
            $ssh->exec('systemctl enable fail2ban 2>&1');
            $ssh->exec('systemctl start fail2ban 2>&1');
            $this->logLine('Firewall configured: SSH, HTTP, HTTPS allowed. fail2ban active.');
            $this->server->update(['bootstrap_log' => $this->log]);

            // 11. SSH hardening
            $this->logLine('Hardening SSH (disabling password auth)...');
            $ssh->exec("sed -i 's/^#\\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config 2>&1");
            $ssh->exec("sed -i 's/^#\\?PermitRootLogin.*/PermitRootLogin prohibit-password/' /etc/ssh/sshd_config 2>&1");
            $ssh->exec('systemctl restart sshd 2>&1');
            $this->logLine('SSH hardened: password auth disabled, key-only access.');
            $this->server->update(['bootstrap_log' => $this->log]);

            // 12. Deploy user
            $ssh->exec('id -u deploy &>/dev/null || useradd -m -s /bin/bash deploy 2>&1');
            $ssh->exec('mkdir -p /home/deploy && chown deploy:deploy /home/deploy 2>&1');

            // 13. Start PHP-FPM
            $ssh->exec('systemctl enable php8.4-fpm 2>&1');
            $ssh->exec('systemctl start php8.4-fpm 2>&1');

            $ssh->disconnect();

            $this->logLine('Bootstrap complete! Server is ready.', 'active');
            $this->server->update(['status' => 'active', 'bootstrap_log' => $this->log]);
        } catch (Throwable $e) {
            Log::error('Server bootstrap failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
            $this->logLine("Bootstrap failed: {$e->getMessage()}", 'failed');
            $this->server->update(['status' => 'failed', 'bootstrap_log' => $this->log]);
        }
    }

    private function runStep(SSH2 $ssh, string $description, string $command): void
    {
        $this->logLine($description);
        $output = trim($ssh->exec($command));

        // Only log last few lines of verbose output
        if ($output !== '') {
            $lines = explode("\n", $output);
            $lineCount = count($lines);

            if ($lineCount > 3) {
                $this->logLine("  ...({$lineCount} lines of output)");
            }
        }

        $this->server->update(['bootstrap_log' => $this->log]);
    }

    private function logLine(string $message, string $status = 'provisioning'): void
    {
        $timestamp = now()->format('H:i:s');
        $this->log .= "[{$timestamp}] {$message}\n";

        broadcast(new BootstrapLogUpdated(
            server_id: $this->server->id,
            log_line: "[{$timestamp}] {$message}",
            status: $status,
        ));
    }

    private function parseOs(string $osRelease): string
    {
        foreach (explode("\n", $osRelease) as $line) {
            if (str_starts_with($line, 'PRETTY_NAME=')) {
                return trim(str_replace(['PRETTY_NAME=', '"'], '', $line));
            }
        }

        return 'Unknown';
    }
}
