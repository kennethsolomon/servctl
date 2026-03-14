<?php

declare(strict_types=1);

namespace App\Actions;

use Throwable;
use App\Models\Database;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class CreateDatabase
{
    public function handle(Database $database): void
    {
        $server = $database->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            $database->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(30);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $database->update(['status' => 'failed']);

                return;
            }

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', $database->name);

            if ($database->type === 'mysql') {
                $ssh->exec("mysql -e \"CREATE DATABASE IF NOT EXISTS \`{$name}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\"");
            } else {
                $ssh->exec("sudo -u postgres psql -c \"CREATE DATABASE {$name} ENCODING 'UTF8'\"");
            }

            $ssh->disconnect();

            $database->update(['status' => 'active']);
        } catch (Throwable) {
            $database->update(['status' => 'failed']);
        }
    }
}
