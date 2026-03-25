<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DatabaseBackup;
use App\Notifications\BackupCompleted;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class BackupDatabase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public DatabaseBackup $backup,
    ) {}

    public function handle(SshService $sshService): void
    {
        $database = $this->backup->database;
        $server = $database->server;

        $ssh = $sshService->connectToServer($server, 300);

        if (! $ssh) {
            $this->backup->update(['status' => 'failed', 'error_message' => 'SSH connection failed.']);

            return;
        }

        try {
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

            $user = $database->user;
            $user?->notify(new BackupCompleted($this->backup));
        } catch (Throwable $e) {
            $this->backup->update(['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 500)]);
        }
    }
}
