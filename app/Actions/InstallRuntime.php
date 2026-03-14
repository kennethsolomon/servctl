<?php

declare(strict_types=1);

namespace App\Actions;

use phpseclib3\Net\SSH2;

final class InstallRuntime
{
    /**
     * @return array{php_installed: bool, node_installed: bool, php_changed: bool, node_changed: bool}
     */
    public function install(SSH2 $ssh, ?string $phpVersion, ?string $nodeVersion): array
    {
        $result = [
            'php_installed' => false,
            'node_installed' => false,
            'php_changed' => false,
            'node_changed' => false,
        ];

        if ($phpVersion !== null) {
            $result = array_merge($result, $this->ensurePhpVersion($ssh, $phpVersion));
        }

        if ($nodeVersion !== null) {
            $result = array_merge($result, $this->ensureNodeVersion($ssh, $nodeVersion));
        }

        return $result;
    }

    /**
     * @return array{php_installed: bool, php_changed: bool}
     */
    private function ensurePhpVersion(SSH2 $ssh, string $version): array
    {
        // Check if the requested PHP-FPM version is already installed
        $installed = trim($ssh->exec("dpkg -l php{$version}-fpm 2>/dev/null | grep '^ii' | wc -l"));

        if ($installed === '1') {
            // Already installed, just make sure it's running
            $ssh->exec("systemctl enable php{$version}-fpm 2>&1");
            $ssh->exec("systemctl start php{$version}-fpm 2>&1");

            return ['php_installed' => true, 'php_changed' => false];
        }

        // Install the PHP version with all needed extensions
        $extensions = [
            'fpm', 'cli', 'mbstring', 'xml', 'curl', 'zip', 'bcmath',
            'intl', 'mysql', 'pgsql', 'gd', 'redis', 'sqlite3', 'tokenizer',
        ];

        $packages = array_map(fn (string $ext): string => "php{$version}-{$ext}", $extensions);
        $packageList = implode(' ', $packages);

        // Ensure the ondrej/php PPA is present
        $ssh->exec('DEBIAN_FRONTEND=noninteractive add-apt-repository -y ppa:ondrej/php 2>&1');
        $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');
        $ssh->exec("DEBIAN_FRONTEND=noninteractive apt-get install -y {$packageList} 2>&1");

        $ssh->exec("systemctl enable php{$version}-fpm 2>&1");
        $ssh->exec("systemctl start php{$version}-fpm 2>&1");

        return ['php_installed' => true, 'php_changed' => true];
    }

    /**
     * @return array{node_installed: bool, node_changed: bool}
     */
    private function ensureNodeVersion(SSH2 $ssh, string $majorVersion): array
    {
        // Check current Node major version
        $currentVersion = trim($ssh->exec("node -v 2>/dev/null | sed 's/v//' | cut -d. -f1"));

        if ($currentVersion === $majorVersion) {
            return ['node_installed' => true, 'node_changed' => false];
        }

        // Install the requested Node version via NodeSource
        $ssh->exec("curl -fsSL https://deb.nodesource.com/setup_{$majorVersion}.x | bash - 2>&1");
        $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs 2>&1');

        return ['node_installed' => true, 'node_changed' => true];
    }
}
