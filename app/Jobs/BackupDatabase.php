<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DatabaseBackup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class BackupDatabase implements ShouldQueue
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
            $this->backup->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(300);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                $this->backup->update(['status' => 'failed']);

                return;
            }

            $name = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
            $safeName = escapeshellarg((string) $name);
            $timestamp = now()->format('Y_m_d_His');
            $filename = "{$name}_{$timestamp}.sql.gz";
            $safeFilename = escapeshellarg($filename);

            $ssh->exec('mkdir -p /home/backups');

            if ($database->type === 'mysql') {
                $ssh->exec("mysqldump {$safeName} | gzip > /home/backups/{$safeFilename}");
            } else {
                $ssh->exec("sudo -u postgres pg_dump {$safeName} | gzip > /home/backups/{$safeFilename}");
            }

            $sizeOutput = trim($ssh->exec("stat -c%s /home/backups/{$safeFilename} 2>/dev/null || stat -f%z /home/backups/{$safeFilename} 2>/dev/null"));
            $size = is_numeric($sizeOutput) ? (int) $sizeOutput : null;

            $ssh->disconnect();

            $this->backup->update([
                'filename' => $filename,
                'size_bytes' => $size,
                'status' => 'completed',
            ]);
        } catch (Throwable) {
            $this->backup->update(['status' => 'failed']);
        }
    }
}
