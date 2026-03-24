<?php

declare(strict_types=1);

namespace App\Jobs;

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
        try {
            /** @var \App\Models\Server $server */
            $server = $this->database->server;
            $sftp = $sshService->connectSftp($server, 300);

            if (! $sftp) {
                Log::error('Import failed: could not connect to server', ['database_id' => $this->database->id]);
                $this->cleanupLocalFile();

                return;
            }

            try {
                $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->database->name);
                $safeName = escapeshellarg($name);
                $remoteFile = '/tmp/import_'.$name.'_'.now()->format('Ymd_His').($this->isGzipped() ? '.sql.gz' : '.sql');
                $safeRemoteFile = escapeshellarg($remoteFile);

                $sftp->put($remoteFile, $this->localFilePath, SFTP::SOURCE_LOCAL_FILE);

                if ($this->dropExisting) {
                    $this->dropAllTables($sftp, $name, $safeName);
                }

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

                if ($exitStatus !== 0 && $exitStatus !== false) {
                    Log::warning('Import command returned non-zero exit status', [
                        'database_id' => $this->database->id,
                        'exit_status' => $exitStatus,
                        'output' => mb_substr($output, 0, 500),
                    ]);
                }

                $sftp->exec("rm -f {$safeRemoteFile}");
                $sftp->disconnect();
            } catch (Throwable $e) {
                Log::error('Import failed', ['database_id' => $this->database->id, 'error' => $e->getMessage()]);
            }
        } finally {
            $this->cleanupLocalFile();
        }
    }

    private function dropAllTables(SFTP $sftp, string $name, string $safeName): void
    {
        if ($this->database->type === 'mysql') {
            $sftp->exec("mysql {$safeName} -e ".escapeshellarg("SET FOREIGN_KEY_CHECKS = 0")." 2>&1");
            $tableList = (string) $sftp->exec("mysql {$safeName} -e 'SHOW TABLES' -B --skip-column-names 2>&1");
            $tableNames = array_filter(explode("\n", trim($tableList)));
            foreach ($tableNames as $table) {
                $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
                $sftp->exec("mysql {$safeName} -e ".escapeshellarg("DROP TABLE IF EXISTS `{$safeTable}`")." 2>&1");
            }
            $sftp->exec("mysql {$safeName} -e ".escapeshellarg("SET FOREIGN_KEY_CHECKS = 1")." 2>&1");
        } else {
            $sftp->exec("sudo -u postgres psql {$safeName} -c ".escapeshellarg("DROP SCHEMA public CASCADE; CREATE SCHEMA public;")." 2>&1");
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
