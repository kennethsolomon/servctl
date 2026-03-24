<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\ImportProgressUpdated;
use App\Models\Database;
use App\Services\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SFTP;
use Throwable;

final class ImportDatabase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Database $database,
        public string $localFilePath,
        public string $originalFilename,
        public bool $dropExisting = false,
    ) {}

    public function handle(SshService $sshService): void
    {
        Log::info('ImportDatabase started', [
            'database_id' => $this->database->id,
            'filename' => $this->originalFilename,
            'drop_existing' => $this->dropExisting,
        ]);

        try {
            $this->broadcastProgress(5, 'Connecting to server...', 'running');

            /** @var \App\Models\Server $server */
            $server = $this->database->server;
            $sftp = $sshService->connectSftp($server, 300);

            if (! $sftp) {
                Log::error('Import failed: could not connect to server', ['database_id' => $this->database->id]);
                $this->broadcastProgress(0, 'Failed to connect to server', 'failed');
                $this->cleanupLocalFile();

                return;
            }

            try {
                $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->database->name);
                $safeName = escapeshellarg($name);
                $remoteFile = '/tmp/import_'.$name.'_'.now()->format('Ymd_His').($this->isGzipped() ? '.sql.gz' : '.sql');
                $safeRemoteFile = escapeshellarg($remoteFile);

                $this->broadcastProgress(15, 'Uploading file to server...', 'running');

                $sftp->put($remoteFile, $this->localFilePath, SFTP::SOURCE_LOCAL_FILE);

                if ($this->dropExisting) {
                    $this->broadcastProgress(30, 'Dropping existing tables...', 'running');
                    $this->dropAllTables($sftp, $name, $safeName);
                }

                $this->broadcastProgress($this->dropExisting ? 50 : 30, 'Importing SQL...', 'running');

                if ($this->isGzipped()) {
                    $command = $this->database->type === 'mysql'
                        ? "gunzip -c {$safeRemoteFile} | mysql {$safeName}"
                        : "gunzip -c {$safeRemoteFile} | sudo -u postgres psql {$safeName}";
                } else {
                    $command = $this->database->type === 'mysql'
                        ? "mysql {$safeName} < {$safeRemoteFile}"
                        : "sudo -u postgres psql {$safeName} < {$safeRemoteFile}";
                }

                $output = (string) $sftp->exec($command);
                $exitStatus = $sftp->getExitStatus();

                $this->broadcastProgress(90, 'Cleaning up...', 'running');

                if ($exitStatus !== 0 && $exitStatus !== false) {
                    Log::warning('Import command returned non-zero exit status', [
                        'database_id' => $this->database->id,
                        'exit_status' => $exitStatus,
                        'output' => mb_substr($output, 0, 500),
                    ]);
                    $this->broadcastProgress(100, 'Import completed with warnings', 'completed');
                } else {
                    $this->broadcastProgress(100, 'Import completed successfully', 'completed');
                }

                $sftp->exec("rm -f {$safeRemoteFile}");
                $sftp->disconnect();
            } catch (Throwable $e) {
                Log::error('Import failed', ['database_id' => $this->database->id, 'error' => $e->getMessage()]);
                $this->broadcastProgress(0, 'Import failed: '.$e->getMessage(), 'failed');
            }
        } finally {
            $this->cleanupLocalFile();
        }
    }

    private function broadcastProgress(int $percent, string $stage, string $status): void
    {
        // Always write to cache (works without Reverb)
        cache()->put("import-progress-{$this->database->id}", [
            'percent' => $percent,
            'stage' => $stage,
            'status' => $status,
        ], 300);

        // Also try WebSocket (works when Reverb is running)
        try {
            broadcast(new ImportProgressUpdated(
                database_id: $this->database->id,
                percent: $percent,
                stage: $stage,
                status: $status,
            ));
        } catch (Throwable) {
            // Broadcast is non-critical
        }
    }

    private function dropAllTables(SFTP $sftp, string $name, string $safeName): void
    {
        Log::info('Dropping existing tables', ['database_id' => $this->database->id, 'type' => $this->database->type]);

        if ($this->database->type === 'mysql') {
            // Simpler approach: drop and recreate the entire database
            $output = (string) $sftp->exec("mysql -e ".escapeshellarg("DROP DATABASE IF EXISTS `{$name}`; CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")." 2>&1");
            Log::info('Drop/recreate database result', ['output' => $output]);
        } else {
            $output = (string) $sftp->exec("sudo -u postgres psql {$safeName} -c ".escapeshellarg("DROP SCHEMA public CASCADE; CREATE SCHEMA public;")." 2>&1");
            Log::info('Drop schema result', ['output' => $output]);
        }
    }

    private function isGzipped(): bool
    {
        return str_ends_with(strtolower($this->originalFilename), '.gz');
    }

    private function cleanupLocalFile(): void
    {
        if (file_exists($this->localFilePath)) {
            @unlink($this->localFilePath);
        }
    }
}
