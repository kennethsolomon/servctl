<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Models\DatabaseBackup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class RestoreDatabase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public DatabaseBackup $backup,
    ) {}

    public function handle(): void
    {
        $database = $this->backup->database;
        $server = $database->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(300);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return;
            }

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
            $filename = $this->backup->filename;

            if ($database->type === 'mysql') {
                $ssh->exec("gunzip -c /home/backups/{$filename} | mysql {$name}");
            } else {
                $ssh->exec("gunzip -c /home/backups/{$filename} | sudo -u postgres psql {$name}");
            }

            $ssh->disconnect();
        } catch (Throwable) {
            // Restore failed silently
        }
    }
}
