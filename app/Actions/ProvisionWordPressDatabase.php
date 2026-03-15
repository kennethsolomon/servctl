<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use phpseclib3\Net\SSH2;

final class ProvisionWordPressDatabase
{
    public function execute(SSH2 $ssh, Site $site, Server $server, string $releaseDir): void
    {
        $slug = preg_replace('/[^a-z0-9]/', '_', strtolower((string) $site->domain));
        $dbName = 'wp_'.substr((string) $slug, 0, 48);
        $username = 'wp_'.substr((string) $slug, 0, 8).'_'.Str::random(4);
        $password = Str::random(24);

        $ssh->exec("mysql -e \"CREATE DATABASE IF NOT EXISTS \`{$dbName}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\"");
        $ssh->exec("mysql -e \"CREATE USER IF NOT EXISTS '{$username}'@'127.0.0.1' IDENTIFIED BY '{$password}'\"");
        $ssh->exec("mysql -e \"GRANT ALL PRIVILEGES ON \`{$dbName}\`.* TO '{$username}'@'127.0.0.1'\"");
        $ssh->exec('mysql -e "FLUSH PRIVILEGES"');

        $database = Database::create([
            'server_id' => $server->id,
            'user_id' => (int) $site->user_id,
            'project_id' => $site->project_id,
            'name' => $dbName,
            'type' => 'mysql',
            'status' => 'active',
            'linked_site_id' => $site->id,
        ]);

        /** @var Database $database */
        $dbUser = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => $username,
            'password_encrypted' => Crypt::encryptString($password),
        ]);

        /** @var DatabaseUser $dbUser */
        app(GenerateWpConfig::class)->execute($ssh, $releaseDir, $database, $dbUser);
    }
}
