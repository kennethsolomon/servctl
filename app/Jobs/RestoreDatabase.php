<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DatabaseBackup;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RestoreDatabase implements ShouldQueue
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
            $this->backup->update(['status' => 'failed']);

            return;
        }

        try {
            $name = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
            $safeName = escapeshellarg((string) $name);

            $filename = $this->backup->filename;
            if (! preg_match('/^[a-zA-Z0-9_]+_\d{4}_\d{2}_\d{2}_\d{6}\.sql\.gz$/', (string) $filename)) {
                $this->backup->update(['status' => 'failed']);
                $ssh->disconnect();

                return;
            }
            $safeFilename = escapeshellarg($filename);

            if ($database->type === 'mysql') {
                $ssh->exec("gunzip -c /home/backups/{$safeFilename} | mysql {$safeName}");
            } else {
                $ssh->exec("gunzip -c /home/backups/{$safeFilename} | sudo -u postgres psql {$safeName}");
            }

            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::error('Database restore failed', ['backup_id' => $this->backup->id, 'error' => $e->getMessage()]);
            $this->backup->update(['status' => 'failed']);
        }
    }
}
