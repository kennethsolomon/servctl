<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use phpseclib3\Net\SSH2;
use Throwable;

final class GenerateWpConfig
{
    public function execute(SSH2 $ssh, string $releaseDir, Database $database, DatabaseUser $dbUser): void
    {
        $safeDir = escapeshellarg($releaseDir);

        // Read wp-config-sample.php
        $sample = $ssh->exec("cat {$safeDir}/wp-config-sample.php 2>/dev/null");

        if (empty($sample)) {
            return;
        }

        $dbName = $database->name;
        $dbUserName = $dbUser->username;
        $dbPassword = '';
        try {
            $dbPassword = Crypt::decryptString($dbUser->password_encrypted);
        } catch (Throwable) {
            // password stays empty if decryption fails (e.g., no password was stored)
        }
        $dbHost = '127.0.0.1';

        // Fetch WordPress salts; fall back to random strings if API unavailable
        $salts = $this->fetchSalts();

        $config = (string) $sample;
        $config = str_replace('database_name_here', $dbName, $config);
        $config = str_replace('username_here', $dbUserName, $config);
        $config = str_replace('password_here', $dbPassword, $config);
        $config = str_replace('localhost', $dbHost, $config);

        // Replace salt placeholder block
        $saltPlaceholder = "define( 'AUTH_KEY',         'put your unique phrase here' );";
        if (str_contains($config, $saltPlaceholder)) {
            $config = str_replace($saltPlaceholder, $salts, $config);
        }

        // Write wp-config.php
        $ssh->exec('echo '.escapeshellarg($config)." > {$safeDir}/wp-config.php");
    }

    private function fetchSalts(): string
    {
        try {
            $response = Http::timeout(10)->get('https://api.wordpress.org/secret-key/1.1/salt/');

            if ($response->ok()) {
                return $response->body();
            }
        } catch (Throwable) {
            // Fall through to generated salts
        }

        return $this->generateFallbackSalts();
    }

    private function generateFallbackSalts(): string
    {
        $keys = ['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'];
        $lines = [];

        foreach ($keys as $key) {
            $value = Str::random(64);
            $lines[] = "define( '{$key}', '{$value}' );";
        }

        return implode("\n", $lines);
    }
}
