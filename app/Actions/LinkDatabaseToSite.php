<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Support\Facades\Crypt;

final class LinkDatabaseToSite
{
    /**
     * @return array{host: string, port: string, database: string, username: string, password: string, connection_string: string}
     */
    public function handle(Database $database, Site $site, DatabaseUser $dbUser): array
    {
        $database->update(['linked_site_id' => $site->id]);

        /** @var Server|null $server */
        $server = $database->server()->first();
        $host = $server ? $server->ip : '127.0.0.1';
        $port = $database->type === 'mysql' ? '3306' : '5432';
        $password = Crypt::decryptString($dbUser->password_encrypted);
        $driver = $database->type === 'mysql' ? 'mysql' : 'postgresql';
        $laravelDriver = $database->type === 'mysql' ? 'mysql' : 'pgsql';

        $connectionString = "{$driver}://{$dbUser->username}:{$password}@{$host}:{$port}/{$database->name}";

        // Laravel-style individual env vars
        $envVars = [
            'DB_CONNECTION' => $laravelDriver,
            'DB_HOST' => $host,
            'DB_PORT' => $port,
            'DB_DATABASE' => $database->name,
            'DB_USERNAME' => $dbUser->username,
            'DB_PASSWORD' => $password,
            'DATABASE_URL' => $connectionString,
        ];

        foreach ($envVars as $key => $value) {
            $site->environmentVariables()->updateOrCreate(
                ['key' => $key],
                ['value_encrypted' => Crypt::encryptString($value)]
            );
        }

        return [
            'host' => $host,
            'port' => $port,
            'database' => $database->name,
            'username' => $dbUser->username,
            'password' => $password,
            'connection_string' => $connectionString,
        ];
    }
}
