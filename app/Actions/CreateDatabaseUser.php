<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\Common\PrivateKey;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class CreateDatabaseUser
{
    public function handle(Database $database, string $username, string $password): DatabaseUser
    {
        /** @var DatabaseUser $dbUser */
        $dbUser = $database->databaseUsers()->create([
            'username' => $username,
            'password_encrypted' => Crypt::encryptString($password),
        ]);

        $this->sshCreateUser($database, $username, $password);

        return $dbUser;
    }

    private function sshCreateUser(Database $database, string $username, string $password): void
    {
        /** @var Server|null $server */
        $server = $database->server()->first();

        if (! $server) {
            return;
        }

        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, (int) $server->ssh_port);
            $ssh->setTimeout(30);

            /** @var PrivateKey $privateKey */
            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return;
            }

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', $database->name);
            $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);

            if ($database->type === 'mysql') {
                $ssh->exec('MYSQL_PWD='.escapeshellarg($password).' mysql -e '.escapeshellarg("CREATE USER IF NOT EXISTS '{$safeUser}'@'%' IDENTIFIED BY '{$password}'"));
                $ssh->exec('mysql -e '.escapeshellarg("GRANT ALL PRIVILEGES ON \`{$name}\`.* TO '{$safeUser}'@'%'"));
                $ssh->exec('mysql -e "FLUSH PRIVILEGES"');
            } else {
                $ssh->exec('PGPASSWORD='.escapeshellarg($password).' sudo -u postgres psql -c '.escapeshellarg("CREATE USER {$safeUser} WITH PASSWORD '{$password}'"));
                $ssh->exec('sudo -u postgres psql -c '.escapeshellarg("GRANT ALL PRIVILEGES ON DATABASE {$name} TO {$safeUser}"));
            }

            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::error('Failed to create database user via SSH', [
                'database_id' => $database->id,
                'username' => $username,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
