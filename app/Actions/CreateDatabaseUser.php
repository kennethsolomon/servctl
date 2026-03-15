<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class CreateDatabaseUser
{
    public function __construct(
        private SshService $sshService,
    ) {}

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

        $ssh = $this->sshService->connectToServer($server);

        if (! $ssh) {
            return;
        }

        try {

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', $database->name);
            $safeUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username);
            $sqlSafePassword = str_replace("'", "''", $password);

            if ($database->type === 'mysql') {
                $ssh->exec('MYSQL_PWD='.escapeshellarg($password).' mysql -e '.escapeshellarg("CREATE USER IF NOT EXISTS '{$safeUser}'@'%' IDENTIFIED BY '{$sqlSafePassword}'"));
                $ssh->exec('mysql -e '.escapeshellarg("GRANT ALL PRIVILEGES ON \`{$name}\`.* TO '{$safeUser}'@'%'"));
                $ssh->exec('mysql -e "FLUSH PRIVILEGES"');
            } else {
                $ssh->exec('PGPASSWORD='.escapeshellarg($password).' sudo -u postgres psql -c '.escapeshellarg("CREATE USER {$safeUser} WITH PASSWORD '{$sqlSafePassword}'"));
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
