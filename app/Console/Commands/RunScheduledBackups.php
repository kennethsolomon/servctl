<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\BackupDatabase;
use App\Models\Database;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class RunScheduledBackups extends Command
{
    protected $signature = 'backups:run';

    protected $description = 'Run scheduled database backups and clean up expired backups';

    public function handle(): int
    {
        $this->runBackups();
        $this->cleanupExpiredBackups();

        return self::SUCCESS;
    }

    private function runBackups(): void
    {
        $now = Carbon::now();

        $databases = Database::where('backup_frequency', '!=', 'none')
            ->where('status', 'active')
            ->get();

        foreach ($databases as $database) {
            if (! $this->isDue($database, $now)) {
                continue;
            }

            /** @var \App\Models\DatabaseBackup $backup */
            $backup = $database->backups()->create([
                'status' => 'pending',
            ]);

            BackupDatabase::dispatch($backup);

            $database->update(['last_backup_at' => $now]);

            $this->info("Queued backup for database: {$database->name}");
        }
    }

    private function isDue(Database $database, Carbon $now): bool
    {
        /** @var Carbon|null $lastBackup */
        $lastBackup = $database->last_backup_at;

        if ($lastBackup === null) {
            return true;
        }

        return match ($database->backup_frequency) {
            'daily' => $lastBackup->diffInHours($now) >= 24,
            'weekly' => $lastBackup->diffInDays($now) >= 7,
            default => false,
        };
    }

    private function cleanupExpiredBackups(): void
    {
        $sshService = app(SshService::class);

        $databases = Database::where('backup_frequency', '!=', 'none')
            ->where('backup_retention_days', '>', 0)
            ->with('server')
            ->get();

        foreach ($databases as $database) {
            $cutoff = Carbon::now()->subDays($database->backup_retention_days);

            $expired = $database->backups()
                ->where('status', 'completed')
                ->where('created_at', '<', $cutoff)
                ->get();

            if ($expired->isEmpty()) {
                continue;
            }

            /** @var \App\Models\Server|null $server */
            $server = $database->server;
            $ssh = $server ? $sshService->connectToServer($server, 15) : null;

            /** @var \App\Models\DatabaseBackup $backup */
            foreach ($expired as $backup) {
                if ($ssh !== null && $backup->filename !== null) {
                    $safeFilename = escapeshellarg($backup->filename);
                    $ssh->exec("rm -f /home/backups/{$safeFilename}");
                }

                $backup->delete();
            }

            if ($ssh !== null) {
                $ssh->disconnect();
            }

            $this->info("Cleaned up {$expired->count()} expired backups for: {$database->name}");

            if ($ssh === null) {
                Log::warning('RunScheduledBackups: could not SSH to delete backup files', [
                    'database_id' => $database->id,
                    'count' => $expired->count(),
                ]);
            }
        }
    }
}
