<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\DatabaseBackup;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class BackupCompleted extends Notification
{
    use Queueable;

    public function __construct(
        public DatabaseBackup $backup,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        /** @var \App\Models\Database $database */
        $database = $this->backup->database;

        return [
            'type' => 'backup_completed',
            'title' => 'Backup completed',
            'message' => "Backup for database {$database->name} completed ({$this->backup->filename}).",
            'database_id' => $database->id,
            'database_name' => $database->name,
            'backup_id' => $this->backup->id,
        ];
    }
}
