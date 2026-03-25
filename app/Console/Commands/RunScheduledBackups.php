<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\BackupDatabase;
use App\Models\Database;
use Carbon\Carbon;
use Illuminate\Console\Command;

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
        $databases = Database::where('backup_frequency', '!=', 'none')
            ->where('backup_retention_days', '>', 0)
            ->get();

        foreach ($databases as $database) {
            $cutoff = Carbon::now()->subDays($database->backup_retention_days);

            $expired = $database->backups()
                ->where('status', 'completed')
                ->where('created_at', '<', $cutoff)
                ->get();

            foreach ($expired as $backup) {
                $backup->delete();
            }

            if ($expired->count() > 0) {
                $this->info("Cleaned up {$expired->count()} expired backups for: {$database->name}");
            }
        }
    }
}
