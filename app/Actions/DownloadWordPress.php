<?php

declare(strict_types=1);

namespace App\Actions;

use phpseclib3\Net\SSH2;

final class DownloadWordPress
{
    public function execute(SSH2 $ssh, string $releaseDir): void
    {
        $safeDir = escapeshellarg($releaseDir);
        $tmpZip = escapeshellarg('/tmp/wordpress-latest.zip');

        // Download WordPress
        $ssh->exec("wget -q https://wordpress.org/latest.zip -O {$tmpZip}");

        // Extract to release dir
        $ssh->exec("unzip -q {$tmpZip} -d {$safeDir}");

        // Move files out of nested wordpress/ directory
        $ssh->exec("mv {$safeDir}/wordpress/* {$safeDir}/ 2>/dev/null || true");
        $ssh->exec("rmdir {$safeDir}/wordpress 2>/dev/null || true");

        // Remove the zip
        $ssh->exec("rm -f {$tmpZip}");

        // Set permissions
        $ssh->exec("chown -R www-data:www-data {$safeDir}");
    }
}
